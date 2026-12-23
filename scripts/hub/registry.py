"""Operator-reviewed packages. Never extract or execute publisher code."""
import hashlib
import io
import json
from pathlib import Path
import re
import runpy
import stat
import subprocess
import tempfile
import zipfile

theme = runpy.run_path(str(Path(__file__).resolve().parents[1] / "platform/theme-package.py"))


def version(value):
    if not re.fullmatch(r"(?:0|[1-9]\d{0,7})(?:\.(?:0|[1-9]\d{0,7})){2}", value, re.ASCII):
        raise ValueError("Expected major.minor.patch")
    return tuple(map(int, value.split(".")))


def identifier(value):
    if not re.fullmatch("[a-z][a-z0-9_-]{0,47}", value):
        raise ValueError("Invalid identifier")
    return value


def inspect(payload):
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        if "theme.json" in archive.namelist():
            return "theme", theme["inspect"](payload)[0]
        seen, total = set(), 0
        for entry in archive.infolist():
            path = entry.filename
            total += entry.file_size
            if (total > 4*1024**2 or len(seen) >= 100 or path.lower() in seen
                    or entry.flag_bits & 1 or stat.S_IFMT(entry.external_attr >> 16) not in (0, stat.S_IFREG)
                    or not re.fullmatch(r"(extension\.json|install\.json|(?:admin|catalog|system)/(?:[\w-]+/)*[\w-]+\.(?:php|twig|css|js))", path, re.ASCII)):
                raise ValueError("Refused extension entry")
            seen.add(path.lower())
            archive.read(entry).decode("utf-8")
        info = json.loads(archive.read("install.json"))
        m = json.loads(archive.read("extension.json"))
        if (not isinstance(info, dict) or not isinstance(m, dict) or len(seen) < 3
                or m.get("dependencies") != [] or m.get("migrations") != []
                or type(m["core_api"]) is not int or type(m["schema_version"]) is not int
                or m["core_api"] != 1 or m["schema_version"] != 1
                or not re.fullmatch(r"8\.[1-3](?:\.0)?", m["min_php"])
                or not isinstance(info.get("name"), str) or not 1 <= len(info["name"]) <= 100):
            raise ValueError("Unsupported extension")
        m["name"] = info["name"]
        return "extension", m


def verify(trust, owner, payload, signature):
    key = trust / (identifier(owner) + ".pem")
    if not key.is_file() or key.is_symlink():
        raise ValueError("Untrusted publisher")
    with tempfile.TemporaryDirectory() as tmp:
        sig = Path(tmp) / "sig"
        sig.write_bytes(signature)
        subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(key), "-signature", str(sig)],
                       input=payload, check=True, capture_output=True, timeout=10)


def submit(db, trust, owner, access, archive, signature):
    if access not in ("free", "restricted"):
        raise ValueError("Unknown access")
    payload = theme["read_regular"](archive, 2*1024**2)
    sig = theme["read_regular"](signature, 8192)
    verify(trust, owner, payload, sig)
    kind, m = inspect(payload)
    code = identifier(m["id"])
    release = version(m["version"])
    digest = hashlib.sha256(payload).hexdigest()
    with db:
        db.execute("BEGIN IMMEDIATE")
        for previous in db.execute("SELECT * FROM package WHERE code=?", (code,)):
            if (previous["owner"] != owner or previous["kind"] != kind
                    or release <= version(previous["version"])):
                raise ValueError("Ownership or version conflict")
        db.execute("INSERT INTO package VALUES(?,?,?,?,?,?,?,?,?,'review')",
                   (code, m["version"], owner, kind, access, json.dumps(m), digest, payload, sig))
    return digest


def checked(db, trust, digest, state):
    row = db.execute("SELECT * FROM package WHERE digest=? AND state=?", (digest, state)).fetchone()
    if not row or hashlib.sha256(row["payload"]).hexdigest() != digest:
        raise ValueError("Package unavailable")
    verify(trust, row["owner"], row["payload"], row["signature"])
    return row


def approve(db, trust, digest):
    with db:
        db.execute("BEGIN IMMEDIATE")
        row = checked(db, trust, digest, "review")
        if any(version(v[0]) >= version(row["version"]) for v in db.execute(
                "SELECT version FROM package WHERE code=? AND state='published'", (row["code"],))):
            raise ValueError("Downgrade refused")
        db.execute("UPDATE package SET state='superseded' WHERE code=? AND state='published'", (row["code"],))
        db.execute("UPDATE package SET state='published' WHERE digest=?", (digest,))


def download(db, trust, digest, client, current):
    row = checked(db, trust, digest, "published")
    if current and version(row["version"]) <= version(current):
        raise ValueError("Already installed or newer")
    if row["access"] != "free" and not db.execute("SELECT 1 FROM grant_access WHERE client=? AND code=?",
                                                (client, row["code"])).fetchone():
        raise PermissionError("Grant required")
    return row
