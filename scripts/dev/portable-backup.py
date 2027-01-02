#!/usr/bin/env python3
"""Offline Commerce Module bundle: create, verify and restore to a new private staging directory."""
import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import stat
import sys
import zipfile

MANIFEST = "manifest.json"
PRODUCT = "commerce_module"
PRIVATE_DIRS = ("download", "upload", "marketplace")
MAX_TOTAL = 64 * 1024 ** 3
MAX_FILES = 200_000


def digest(stream, target=None):
    h = hashlib.sha256()
    for block in iter(lambda: stream.read(1024 * 1024), b""):
        h.update(block)
        if target is not None:
            target.write(block)
    return h.hexdigest()


def safe_name(name):
    p = PurePosixPath(name)
    return (name == p.as_posix() and not p.is_absolute()
            and all(part not in ("", ".", "..") and ":" not in part
                    and not part.startswith(".") and not part.endswith((" ", "."))
                    and not any(ord(ch) < 32 or ord(ch) == 127 for ch in part)
                    for part in p.parts)
            and "\\" not in name
            and (name == "database.sql" or
                 (len(p.parts) > 1 and p.parts[0] == "media") or
                 (len(p.parts) > 2 and p.parts[0] == "storage" and p.parts[1] in PRIVATE_DIRS)))


def valid_metadata(version, prefix):
    return (isinstance(version, str) and re.fullmatch(r"\d+\.\d+\.\d+(?:-dev)?", version)
            and isinstance(prefix, str) and re.fullmatch(r"[a-z0-9_]{0,48}", prefix))


def read_manifest(z):
    infos = z.infolist()
    if not 1 <= len(infos) <= MAX_FILES:
        raise ValueError("Too many archive entries")
    names = [i.filename for i in infos]
    if len(names) != len(set(n.casefold() for n in names)):
        raise ValueError("Duplicate archive paths")
    if MANIFEST not in names or z.getinfo(MANIFEST).file_size > 16 * 1024 * 1024:
        raise ValueError("Missing or oversized manifest")
    if sum(i.file_size for i in infos) > MAX_TOTAL:
        raise ValueError("Archive exceeds configured size limit")
    manifest = json.loads(z.read(MANIFEST))
    if not isinstance(manifest, dict) or manifest.get("format") not in (1, 2) or not isinstance(manifest.get("files"), dict):
        raise ValueError("Unknown manifest format")
    if manifest["format"] == 2 and (manifest.get("product") != PRODUCT or
            not valid_metadata(manifest.get("version"), manifest.get("db_prefix"))):
        raise ValueError("Invalid product, release or database prefix")
    files = manifest["files"]
    if set(names) != {MANIFEST, *files} or "database.sql" not in files:
        raise ValueError("Archive does not match manifest")
    folded = {name.casefold() for name in files}
    for name, expected in files.items():
        info = z.getinfo(name)
        kind = stat.S_IFMT(info.external_attr >> 16)
        if not safe_name(name) or info.is_dir() or kind not in (0, stat.S_IFREG):
            raise ValueError("Unsafe archive entry")
        if any(parent.as_posix().casefold() in folded for parent in PurePosixPath(name).parents):
            raise ValueError("File/directory collision")
        if not isinstance(expected, dict) or type(expected.get("size")) is not int or info.file_size != expected["size"]:
            raise ValueError("Size mismatch")
        if not isinstance(expected.get("sha256"), str) or not re.fullmatch(r"[a-f0-9]{64}", expected["sha256"]):
            raise ValueError("Invalid checksum metadata")
    if z.getinfo("database.sql").file_size == 0:
        raise ValueError("Empty database dump")
    return manifest


def verify(path):
    with zipfile.ZipFile(path) as z:
        manifest = read_manifest(z)
        for name, expected in manifest["files"].items():
            with z.open(name) as src:
                if digest(src) != expected["sha256"]:
                    raise ValueError("Checksum mismatch")
        return manifest


def collect(entries, directory, prefix, output):
    if not directory.is_dir() or directory.is_symlink():
        raise ValueError("Provide a regular data directory")
    if output.resolve().is_relative_to(directory.resolve()):
        raise ValueError("Archive must be outside input directories")
    for path in sorted(directory.rglob("*")):
        if path.is_symlink() or not (path.is_dir() or path.is_file()):
            raise ValueError("Unsupported data entry")
        if path.is_file():
            name = prefix + "/" + path.relative_to(directory).as_posix()
            # Theme lock files are empty process coordination files, never
            # customer data. Restore recreates them on first use; archive.state
            # remains part of the private package.

            if name in ("storage/upload/theme-packages/.install.lock",
                        "storage/upload/theme-packages/lifecycle.lock") and path.stat().st_size == 0:
                continue
            if not safe_name(name):
                raise ValueError("Unsupported data path")
            entries[name] = path


def create(output, database, media, storage=None, version=None, db_prefix=None):
    if not database.is_file() or database.is_symlink() or database.stat().st_size == 0:
        raise ValueError("Provide a non-empty regular SQL dump")
    if (version is not None or db_prefix is not None or storage is not None) and not valid_metadata(version, db_prefix):
        raise ValueError("Supply release version and database prefix together")
    entries = {"database.sql": database}
    collect(entries, media, "media", output)
    if storage is not None:
        if not storage.is_dir() or storage.is_symlink() or output.resolve().is_relative_to(storage.resolve()):
            raise ValueError("Invalid storage directory or output location")
        for name in PRIVATE_DIRS:
            path = storage / name
            if path.exists() or path.is_symlink():
                collect(entries, path, "storage/" + name, output)
    if len(entries) >= MAX_FILES or sum(p.stat().st_size for p in entries.values()) > MAX_TOTAL:
        raise ValueError("Backup exceeds configured limits")
    fd = os.open(output, os.O_RDWR | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, "w+b") as out, zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
            for name, path in entries.items():
                z.write(path, name)
            files = {}
            for info in z.infolist():
                with z.open(info) as src:
                    files[info.filename] = {"size": info.file_size, "sha256": digest(src)}
            manifest = {"format": 1, "files": files}
            if version is not None:
                manifest.update(format=2, product=PRODUCT, version=version, db_prefix=db_prefix)
            z.writestr(MANIFEST, json.dumps(manifest, sort_keys=True))
        verify(output)
    except BaseException:
        output.unlink(missing_ok=True)
        raise


def restore(archive, destination, version=None, db_prefix=None):
    """Never import SQL or replace existing files; extract and verify an isolated copy."""
    with zipfile.ZipFile(archive) as z:
        manifest = read_manifest(z)
        if version is not None and manifest.get("version") != version:
            raise ValueError("Release version mismatch")
        if db_prefix is not None and manifest.get("db_prefix") != db_prefix:
            raise ValueError("Database prefix mismatch")
        if shutil.disk_usage(destination.parent).free < sum(f["size"] for f in manifest["files"].values()):
            raise ValueError("Insufficient free disk space")
        destination.mkdir(mode=0o700)  # exclusive, refuses all existing targets
        try:
            for name, expected in manifest["files"].items():
                target = destination.joinpath(*PurePosixPath(name).parts)
                target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
                fd = os.open(target, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
                with os.fdopen(fd, "wb") as out, z.open(name) as src:
                    if digest(src, out) != expected["sha256"]:
                        raise ValueError("Checksum mismatch")
            for name in ("media", *("storage/" + item for item in PRIVATE_DIRS)):
                destination.joinpath(*name.split("/")).mkdir(mode=0o700, parents=True, exist_ok=True)
            with (destination / MANIFEST).open("x", encoding="utf-8") as out:
                json.dump(manifest, out, sort_keys=True)
            os.chmod(destination / MANIFEST, 0o600)
        except BaseException:
            shutil.rmtree(destination)
            raise
    return manifest


def main():
    os.umask(0o077)
    cli = argparse.ArgumentParser(description=__doc__)
    sub = cli.add_subparsers(dest="command", required=True)
    pack = sub.add_parser("create")
    pack.add_argument("--database", required=True, type=Path)
    pack.add_argument("--media", required=True, type=Path)
    pack.add_argument("--storage", type=Path)
    pack.add_argument("--version")
    pack.add_argument("--db-prefix")
    pack.add_argument("--output", required=True, type=Path)
    check = sub.add_parser("verify")
    check.add_argument("archive", type=Path)
    unpack = sub.add_parser("restore-stage")
    unpack.add_argument("archive", type=Path)
    unpack.add_argument("--destination", required=True, type=Path)
    unpack.add_argument("--version")
    unpack.add_argument("--db-prefix")
    args = cli.parse_args()
    try:
        if args.command == "create":
            create(args.output, args.database, args.media, args.storage, args.version, args.db_prefix)
            print("Bundle created and verified.")
        elif args.command == "verify":
            manifest = verify(args.archive)
            print(f"Verified {len(manifest['files'])} files.")
        else:
            restore(args.archive, args.destination, args.version, args.db_prefix)
            print("Verified staging copy created; database was not imported.")
    except (OSError, ValueError, KeyError, TypeError, zipfile.BadZipFile, RuntimeError):
        print("Backup operation refused or failed; inspect inputs and private staging paths.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
