#!/usr/bin/env python3
"""Offline theme package contracts v1 and v2. Only trusted, signed, presentation-only packages."""
import argparse
import fcntl
import io
import json
import math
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
RESERVED = {"classic", "modern", "studio"}
LIMIT = 16 * 1024 * 1024
EXPANDED_LIMIT = 32 * 1024 * 1024
ROUTE = re.compile(r"[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*")
CUSTOM_ASSET = re.compile(r"assets/custom/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:css|js)")
FIXED_ASSETS = {"assets/storefront.css", "assets/storefront.js", "assets/custom.css", "assets/custom.js"}


def read_regular(path, limit):
    meta = path.lstat()
    if not stat.S_ISREG(meta.st_mode) or meta.st_size < 1 or meta.st_size > limit:
        raise ValueError("Invalid package file")
    with path.open("rb") as source:
        value = source.read(limit + 1)
    if not 0 < len(value) <= limit:
        raise ValueError("Invalid package size")
    return value


def public_document(data):
    if len(data) > 65536:
        raise ValueError("Theme JSON too large")
    def reject_constant(value):
        raise ValueError("Invalid JSON number")
    value = json.loads(data.decode("utf-8"), parse_constant=reject_constant)
    def valid(item, depth=0):
        if depth >= 15:
            return False
        if isinstance(item, dict):
            return len(item) <= 1000 and all(
                re.fullmatch(r"[a-zA-Z][a-zA-Z0-9_-]{0,63}", key)
                and not re.fullmatch(r"(?:password|secret|token|api[_-]?key|private[_-]?key|credential)s?", key, re.I)
                and valid(child, depth + 1) for key, child in item.items()
            )
        if isinstance(item, list):
            return len(item) <= 1000 and all(valid(child, depth + 1) for child in item)
        if isinstance(item, str):
            return len(item.encode("utf-8")) <= 8192
        if isinstance(item, float):
            return math.isfinite(item)
        if type(item) is int:
            try:
                return math.isfinite(float(item))
            except OverflowError:
                return False
        return item is None or isinstance(item, bool)
    if not isinstance(value, dict) or not valid(value):
        raise ValueError("Invalid public theme JSON")
    return value


def inspect(payload):
    with ZipFile(io.BytesIO(payload)) as archive:
        entries = archive.infolist()
        if not 1 <= len(entries) <= 3502 or sum(info.file_size for info in entries) > EXPANDED_LIMIT:
            raise ValueError("Invalid entry count")
        files = {}
        directories = set()
        for info in entries:
            name = info.filename
            kind = (info.external_attr >> 16) & 0o170000
            if info.is_dir():
                if (info.file_size != 0 or len(name) > 180 or name in directories
                        or kind not in (0, stat.S_IFDIR) or info.flag_bits & 1
                        or not re.fullmatch(r"(?:templates|assets)/(?:[a-zA-Z0-9_-]+/)*", name)):
                    raise ValueError("Invalid theme directory")
                directories.add(name)
                continue
            if (len(files) >= 1504 or kind not in (0, stat.S_IFREG) or info.flag_bits & 1
                    or name in files or not 0 <= info.file_size <= 262144 or len(name) > 180
                    or not (name in {"theme.json", "config.json", "data.json", "assets/theme.css"} | FIXED_ASSETS
                            or (name.startswith("templates/") and name.endswith(".twig") and ROUTE.fullmatch(name[10:-5]))
                            or CUSTOM_ASSET.fullmatch(name))):
                raise ValueError("Unapproved theme file")
            files[name] = archive.read(info)
        if "theme.json" not in files or len(files["theme.json"]) > 65536:
            raise ValueError("Missing theme manifest")
        manifest = json.loads(files["theme.json"])
        if not isinstance(manifest, dict):
            raise ValueError("Invalid manifest")
        code, version, name = (manifest.get(k) for k in ("id", "version", "name"))
        routes, css = manifest.get("templates"), manifest.get("stylesheet")
        schema = manifest.get("schema_version")
        assets = manifest.get("assets", []) if schema == 2 else []
        if (type(manifest.get("schema_version")) is not int or schema not in (1, 2)
                or type(manifest.get("core_api")) is not int or manifest["core_api"] != 1
                or not isinstance(code, str) or not re.fullmatch(r"[a-z][a-z0-9_-]{0,47}", code)
                or code in RESERVED or not isinstance(version, str) or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version)
                or not isinstance(name, str) or not re.fullmatch(r"[a-zA-Z0-9 _-]{1,60}", name)
                or not isinstance(routes, list) or not 1 <= len(routes) <= 1000
                or any(not isinstance(route, str) or (route not in ROUTES if schema == 1 else
                        len(route) > 165 or not ROUTE.fullmatch(route)) for route in routes)
                or not isinstance(assets, list) or len(assets) > 500
                or any(not isinstance(asset, str) or len(asset) > 180 or
                       not (asset in FIXED_ASSETS or CUSTOM_ASSET.fullmatch(asset)) for asset in assets)
                or len(set(assets)) != len(assets)
                or len(set(routes)) != len(routes) or css not in ("", "assets/theme.css")):
            raise ValueError("Incompatible theme manifest")
        expected = {"theme.json", *("templates/" + route + ".twig" for route in routes), *assets}
        if css:
            expected.add(css)
        for key, document in (("config", "config.json"), ("data", "data.json")):
            if key in manifest:
                if schema != 2 or manifest[key] != document or document not in files:
                    raise ValueError("Invalid theme document")
                public_document(files[document])
                expected.add(document)
        if set(files) != expected or (schema == 1 and any(not data for data in files.values())):
            raise ValueError("Undeclared or missing file")
        parents = set()
        for path in expected:
            while "/" in path:
                path = path.rsplit("/", 1)[0]
                parents.add(path + "/")
        if not directories <= parents:
            raise ValueError("Undeclared theme directory")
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

