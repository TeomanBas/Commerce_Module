"""Local operator service. Set CM_HOME to a private, per-store directory."""
import argparse
import base64
from contextlib import closing
import hmac
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import os
from pathlib import Path
import subprocess
import sys
from urllib.parse import parse_qs, urlsplit

import bridge
import registry


def route(db, trust, client, scopes, method, url, key="", raw=b""):
    path = urlsplit(url)
    args = parse_qs(path.query, max_num_fields=8)
    get = lambda k, default="": args.get(k, [default])[0]
    if not path.path.startswith("/v1/"):
        raise ValueError()
    resource = path.path[4:]
    if resource not in scopes:
        raise PermissionError()
    if method == "POST" and resource == "events":
        return {"queued": bridge.enqueue(db, key, json.loads(raw))}
    if method != "GET":
        raise ValueError()
    limit, page = int(get("limit", "25")), int(get("page", "1"))
    if not 1 <= limit <= 100 or not 1 <= page <= 100000:
        raise ValueError()
    offset = (page-1)*limit
    if resource in bridge.QUERIES:
        return [dict(row) for row in db.execute(bridge.QUERIES[resource]+" LIMIT ? OFFSET ?", (limit, offset))]
    if resource == "packages":
        kind = get("kind")
        rows = db.execute("""SELECT code,version,kind,owner,access,digest,manifest FROM package
            WHERE state='published' AND (?='' OR kind=?) AND instr(lower(code),lower(?))>0
            ORDER BY code LIMIT ? OFFSET ?""", (kind, kind, get("q"), limit, offset))
        return [dict(row, manifest=json.loads(row["manifest"]),
                     trusted=(trust / (row["owner"]+".pem")).is_file()) for row in rows]
    if resource == "download":
        row = registry.download(db, trust, get("digest"), client, get("current"))
        return {k: base64.b64encode(row[k]).decode() for k in ("payload", "signature")}
    raise ValueError()


class Handler(BaseHTTPRequestHandler):
    timeout = 10

    def log_message(self, *args):
        pass

    def handle_request(self):
        if self.command == "GET" and self.path in ("/", "/catalog.js"):
            html = self.path == "/"
            data = Path(__file__).with_name("catalog.html" if html else "catalog.js").read_bytes()
            self.send_response(200)
            self.send_header("Content-Type", "text/html; charset=utf-8" if html else "text/javascript; charset=utf-8")
            self.send_header("Content-Security-Policy", "default-src 'none'; style-src 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; form-action 'none'")
            self.send_header("Cache-Control", "no-store")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            self.wfile.write(data)
            return
        try:
            auth = self.headers.get("Authorization", "").encode()
            account = next((c for c in self.server.accounts if hmac.compare_digest(
                auth, ("Bearer " + c["token"]).encode())), None)
            if not account:
                raise PermissionError()
            length = int(self.headers.get("Content-Length", 0))
            if self.headers.get("Transfer-Encoding") or not 0 <= length <= 4096:
                raise ValueError()
            value = route(self.server.db, self.server.trust, account["id"], account["scopes"],
                          self.command, self.path, self.headers.get("Idempotency-Key", ""), self.rfile.read(length))
            code = 200
        except PermissionError:
            code, value = 403, {"error": "forbidden"}
        except (ValueError, KeyError, TypeError, OverflowError, RecursionError, subprocess.SubprocessError):
            code, value = 400, {"error": "invalid_request"}
        except Exception:
            code, value = 503, {"error": "unavailable"}
        payload = json.dumps(value).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    do_GET = do_POST = handle_request


def run(db, trust, cmd, args):
    if cmd == "serve":
        accounts = json.loads(os.environ["CM_ACCOUNTS"])
        tokens, identities = set(), set()
        for account in accounts:
            registry.identifier(account["id"])
            token = account["token"]
            if not isinstance(account["scopes"], list) or len(token) < 32 or not token.isascii() or token in tokens:
                raise ValueError("Use unique strong tokens and explicit scope lists")
            if account["id"] in identities:
                raise ValueError("Duplicate account")
            tokens.add(token)
            identities.add(account["id"])
        with HTTPServer(("127.0.0.1", 8787), Handler) as server:
            server.db, server.trust, server.accounts = db, trust, accounts
            server.serve_forever()
    elif cmd == "ingest":
        bridge.ingest(db, json.load(sys.stdin))
    elif cmd == "reconcile":
        changes = bridge.reconcile(db, sys.stdin, sys.stdout)
        print(json.dumps({"price_review_product_ids": changes}), file=sys.stderr)
    elif cmd == "consent":
        bridge.preference(db, *args)
    elif cmd == "worker":
        print(bridge.work(db))
    elif cmd == "submit":
        owner, access, archive, signature = args
        print(registry.submit(db, trust, owner, access, Path(archive), Path(signature)))
    elif cmd == "review":
        for row in db.execute("SELECT code,version,owner,access,digest,state FROM package ORDER BY rowid DESC"):
            print(json.dumps(dict(row)))
    elif cmd == "approve":
        registry.approve(db, trust, *args)
    elif cmd in ("theme-update", "theme-rollback"):
        import rollout
        print(rollout.replace(db, trust, *args, rollback=cmd == "theme-rollback"))
    elif cmd == "stage":
        client, digest, current, folder = args
        row = registry.download(db, trust, digest, client, current)
        target = Path(folder)
        target.mkdir(mode=0o700)
        suffix = ".cmext.zip" if row["kind"] == "extension" else ".zip"
        (target / (row["code"] + suffix)).write_bytes(row["payload"])
        (target / "signature").write_bytes(row["signature"])
    else:
        with db:
            db.execute({
                "revoke": "UPDATE package SET state='revoked' WHERE digest=?",
                "grant": "INSERT OR IGNORE INTO grant_access VALUES(?,?)",
                "deny": "DELETE FROM grant_access WHERE client=? AND code=?",
                "retry": "UPDATE event SET state='pending',due=0,attempt=0 WHERE id=? AND state='dead'"
            }[cmd], args)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices="serve ingest reconcile consent worker submit review approve stage theme-update theme-rollback revoke grant deny retry".split())
    parser.add_argument("args", nargs="*")
    options = parser.parse_args()
    os.umask(0o077)
    home = Path(os.environ["CM_HOME"])
    home.mkdir(mode=0o700, exist_ok=True)
    if not home.is_absolute() or home.is_symlink() or home.stat().st_uid != os.getuid() or home.stat().st_mode & 0o077:
        sys.exit("Use a private absolute CM_HOME directory")
    (home / "trust").mkdir(exist_ok=True)
    with closing(bridge.connect(home / "hub.sqlite")) as connection:
        run(connection, home / "trust", options.command, options.args)
