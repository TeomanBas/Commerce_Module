#!/usr/bin/env python3
"""Offline theme package contract v1. Only trusted, signed, presentation-only packages."""
import argparse
import fcntl
import io
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
from zipfile import BadZipFile, ZipFile

ROUTES = {"common/home", "common/footer", "product/category", "product/search", "information/information"}
RESERVED = {"classic", "modern"}
LIMIT = 2 * 1024 * 1024


def read_regular(path, limit):
    meta = path.lstat()
    if not stat.S_ISREG(meta.st_mode) or meta.st_size < 1 or meta.st_size > limit:
        raise ValueError("Invalid package file")
    with path.open("rb") as source:
        value = source.read(limit + 1)
    if not 0 < len(value) <= limit:
        raise ValueError("Invalid package size")
    return value


def inspect(payload):
    with ZipFile(io.BytesIO(payload)) as archive:
        entries = archive.infolist()
        if not 1 <= len(entries) <= 8:
            raise ValueError("Invalid entry count")
        files = {}
        for info in entries:
            name = info.filename
            kind = (info.external_attr >> 16) & 0o170000
            if (info.is_dir() or kind not in (0, stat.S_IFREG) or info.flag_bits & 1
                    or name in files or not 0 < info.file_size <= 262144
                    or not (name in ("theme.json", "assets/theme.css")
                            or name in {"templates/" + route + ".twig" for route in ROUTES})):
                raise ValueError("Unapproved theme file")
            files[name] = archive.read(info)
        if "theme.json" not in files or len(files["theme.json"]) > 65536:
            raise ValueError("Missing theme manifest")
        manifest = json.loads(files["theme.json"])
        if not isinstance(manifest, dict):
            raise ValueError("Invalid manifest")
        code, version, name = (manifest.get(k) for k in ("id", "version", "name"))
        routes, css = manifest.get("templates"), manifest.get("stylesheet")
        if (type(manifest.get("schema_version")) is not int or manifest["schema_version"] != 1
                or type(manifest.get("core_api")) is not int or manifest["core_api"] != 1
                or not isinstance(code, str) or not re.fullmatch(r"[a-z][a-z0-9_-]{0,47}", code)
                or code in RESERVED or not isinstance(version, str) or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version)
                or not isinstance(name, str) or not re.fullmatch(r"[a-zA-Z0-9 _-]{1,60}", name)
                or not isinstance(routes, list) or not routes
                or any(not isinstance(route, str) or route not in ROUTES for route in routes)
                or len(set(routes)) != len(routes) or css not in ("", "assets/theme.css")):
            raise ValueError("Incompatible theme manifest")
        expected = {"theme.json", *("templates/" + route + ".twig" for route in routes)}
        if css:
            expected.add(css)
        if set(files) != expected:
            raise ValueError("Undeclared or missing file")
        for data in files.values():
            data.decode("utf-8")
        return manifest, files


def verify(archive, signature, public_key):
    payload = read_regular(archive, LIMIT)
    sig = read_regular(signature, 8192)
    key = read_regular(public_key, 16384)
    # Verify and inspect the same snapshot; trust anchor is supplied separately.
    with tempfile.TemporaryDirectory(prefix="cm-theme-verify-") as temp:
        base = Path(temp)
        (base / "archive.zip").write_bytes(payload)
        (base / "signature").write_bytes(sig)
        (base / "trusted.pem").write_bytes(key)
        subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(base / "trusted.pem"),
                        "-signature", str(base / "signature"), str(base / "archive.zip")],
                       check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    return inspect(payload)


def install(root, manifest, files):
    # The operator owns a real directory. No in-place upgrades or untrusted web writes.
    if root.is_symlink() or not root.is_dir() or root.stat().st_uid != os.getuid() or root.stat().st_mode & 0o022:
        raise ValueError("Theme root must be owned by the operator and not group/world writable")
    target = root / manifest["id"]
    # The directory itself is the lock; no lock file is published into the web tree.
    fd = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX)
        if os.path.lexists(target):
            raise ValueError("Existing theme is immutable; install another ID")
        stage = Path(tempfile.mkdtemp(prefix=".cm-theme-", dir=root))
        try:
            for name, data in files.items():
                path = stage / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(data)
                path.chmod(0o644)
            for directory, _, _ in os.walk(stage):
                os.chmod(directory, 0o755)
            stage.rename(target)
        finally:
            if stage.exists():
                shutil.rmtree(stage)
    finally:
        os.close(fd)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=("verify", "install"))
    parser.add_argument("--archive", type=Path, required=True)
    parser.add_argument("--signature", type=Path, required=True)
    parser.add_argument("--public-key", type=Path, required=True)
    parser.add_argument("--theme-root", type=Path)
    args = parser.parse_args()
    try:
        manifest, files = verify(args.archive, args.signature, args.public_key)
        if args.command == "install":
            if args.theme_root is None:
                raise ValueError("Theme root is required")
            install(args.theme_root, manifest, files)
        print(json.dumps({"id": manifest["id"], "version": manifest["version"], "status": "verified" if args.command == "verify" else "installed"}))
    except (BadZipFile, OSError, ValueError, TypeError, KeyError, subprocess.CalledProcessError, RuntimeError) as error:
        print("Theme package refused: " + type(error).__name__, file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
