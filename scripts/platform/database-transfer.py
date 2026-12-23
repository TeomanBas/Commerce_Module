#!/usr/bin/env python3
"""Operator-only MariaDB dump/empty-target import; requires a scoped client option file."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
from urllib.parse import urlsplit


def name(value):
    if not re.fullmatch(r"[a-zA-Z0-9_]{1,64}", value):
        raise ValueError("Invalid database identifier")
    return value


def option_file(path):
    st = path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid != os.getuid() or st.st_mode & 0o077:
        raise ValueError("Use an owner-only regular client option file")
    return "--defaults-file=" + str(path.resolve())


def execute(command, **kwargs):
    return subprocess.run(command, check=True, stderr=subprocess.DEVNULL, **kwargs)


def dump(options, database, output):
    database = name(database)
    fd = os.open(output, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, "wb") as out:
            execute(["mariadb-dump", options, "--single-transaction", "--skip-lock-tables",
                     "--skip-add-drop-table", "--skip-triggers", "--skip-events",
                     "--skip-routines", "--hex-blob", "--", database], stdout=out)
        if not output.stat().st_size:
            raise ValueError("Empty dump")
    except BaseException:
        output.unlink(missing_ok=True)
        raise


def verified_dump(stage, version, prefix):
    if stage.is_symlink() or not stage.is_dir():
        raise ValueError("Provide a private restored staging directory")
    manifest_path = stage / "manifest.json"
    sql = stage / "database.sql"
    if (manifest_path.is_symlink() or sql.is_symlink() or not sql.is_file()
            or not manifest_path.is_file() or manifest_path.stat().st_size > 16 * 1024 * 1024):
        raise ValueError("Missing staging files")
    manifest = json.loads(manifest_path.read_text())
    if (manifest.get("format") != 2 or manifest.get("product") != "commerce_module"
            or manifest.get("version") != version or manifest.get("db_prefix") != prefix):
        raise ValueError("Staging identity, version or prefix mismatch")
    expected = manifest["files"]["database.sql"]
    # Keep the same open handle for the checksum and import (private operator staging).
    src = sql.open("rb")
    try:
        h = hashlib.sha256()
        for chunk in iter(lambda: src.read(1024 * 1024), b""):
            h.update(chunk)
        if src.tell() != expected["size"] or src.tell() == 0 or h.hexdigest() != expected["sha256"]:
            raise ValueError("SQL checksum mismatch")
        src.seek(0)
        return src
    except BaseException:
        src.close()
        raise


def restore(options, database, stage, version, prefix, confirmation, new_url=None):
    database = name(database)
    # Only a new isolated restore schema, not the live database; operator must
    # provision a user with grants to this schema alone.
    if not database.startswith("cm_restore_") or confirmation != database:
        raise ValueError("Restore target must be a confirmed cm_restore_* database")
    if not re.fullmatch(r"[a-z0-9_]{0,48}", prefix):
        raise ValueError("Invalid table prefix")
    client = ["mariadb", options, "--batch", "--skip-column-names", "--binary-mode",
              "--local-infile=0", "--skip-reconnect", "--database=" + database]
    with verified_dump(stage, version, prefix) as src:
        sql = ("SELECT (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE())"
               "+(SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema=DATABASE())"
               "+(SELECT COUNT(*) FROM information_schema.events WHERE event_schema=DATABASE());")
        result = execute(client + ["--execute=" + sql], stdout=subprocess.PIPE)
        if result.stdout.strip() != b"0":
            raise ValueError("Restore target is not empty")
        # A partial import is deliberately left in the isolated schema on failure.
        execute(client, stdin=src, stdout=subprocess.DEVNULL)
        required = ",".join("'" + prefix + table + "'" for table in
                            ("setting", "product", "order", "session", "user_authorize", "customer_token", "store"))
        check = execute(client + ["--execute=SELECT COUNT(*) FROM information_schema.tables "
                                 "WHERE table_schema=DATABASE() AND table_name IN (" + required + ");"],
                        stdout=subprocess.PIPE)
        if check.stdout.strip() != b"7":
            raise ValueError("Expected Commerce tables missing; do not activate target")
        updates = ["START TRANSACTION"]
        # File sessions/cache are not present in the portable archive; invalidate DB tokens as well.
        updates.extend("DELETE FROM `" + prefix + table + "`" for table in
                       ("session", "user_authorize", "customer_token"))
        if new_url is not None:
            # Only the default store; never guess a mapping for additional store domains.
            count = execute(client + ["--execute=SELECT COUNT(*) FROM `" + prefix + "store`;"],
                            stdout=subprocess.PIPE)
            if count.stdout.strip() != b"0":
                raise ValueError("Additional store domains require explicit migration")
            parts = urlsplit(new_url)
            if (parts.scheme not in ("http", "https") or not parts.hostname or parts.username
                    or parts.password or parts.query or parts.fragment or not new_url.endswith("/")
                    or any(ch.isspace() or ord(ch) < 32 for ch in new_url) or "\\" in new_url):
                raise ValueError("Invalid target URL")
            literal = "CONVERT(0x" + new_url.encode("utf-8").hex() + " USING utf8mb4)"
            updates.append("UPDATE `" + prefix + "setting` SET value=" + literal +
                           " WHERE store_id=0 AND `key`='config_url'")
        updates.append("COMMIT")
        execute(client + ["--execute=" + ";".join(updates) + ";"], stdout=subprocess.DEVNULL)


def main():
    os.umask(0o077)
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("--client-options", required=True, type=Path)
    sub = cli.add_subparsers(dest="command", required=True)
    create = sub.add_parser("dump")
    create.add_argument("--database", required=True)
    create.add_argument("--output", required=True, type=Path)
    imp = sub.add_parser("restore")
    imp.add_argument("--database", required=True)
    imp.add_argument("--stage", required=True, type=Path)
    imp.add_argument("--version", required=True)
    imp.add_argument("--db-prefix", required=True)
    imp.add_argument("--confirm-empty-target", required=True)
    imp.add_argument("--new-url")
    args = cli.parse_args()
    try:
        options = option_file(args.client_options)
        if args.command == "dump":
            dump(options, args.database, args.output)
            print("Database dump created; keep it private.")
        else:
            restore(options, args.database, args.stage, args.version, args.db_prefix, args.confirm_empty_target, args.new_url)
            print("Imported into isolated target; verify records and media before activation.")
    except (OSError, ValueError, KeyError, TypeError, subprocess.CalledProcessError):
        print("Database operation refused or failed. A failed import may leave data in the isolated target.",
              file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
