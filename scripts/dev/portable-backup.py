#!/usr/bin/env python3
"""Offline database dump + catalog media bundle. Does not restore live data."""
import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import stat
import zipfile

MANIFEST = "manifest.json"


def digest(stream):
    h = hashlib.sha256()
    for block in iter(lambda: stream.read(1024 * 1024), b""):
        h.update(block)
    return h.hexdigest()


def safe_name(name):
    p = PurePosixPath(name)
    return (name == p.as_posix() and not p.is_absolute()
            and all(part not in ("", ".", "..") and ":" not in part
                    and not part.startswith(".") for part in p.parts)
            and "\\" not in name and (name == "database.sql" or
                                       name.startswith("media/")))


def verify(path):
    with zipfile.ZipFile(path) as z:
        names = z.namelist()
        if len(names) != len(set(names)) or len(names) != len(set(n.casefold() for n in names)):
            raise ValueError("Duplicate archive paths")
        if MANIFEST not in names or z.getinfo(MANIFEST).file_size > 16 * 1024 * 1024:
            raise ValueError("Missing or oversized manifest")
        manifest = json.loads(z.read(MANIFEST))
        if manifest.get("format") != 1 or not isinstance(manifest.get("files"), dict):
            raise ValueError("Unknown manifest format")
        files = manifest["files"]
        if set(names) != {MANIFEST, *files} or "database.sql" not in files:
            raise ValueError("Archive does not match manifest")
        for name, expected in files.items():
            info = z.getinfo(name)
            kind = stat.S_IFMT(info.external_attr >> 16)
            if not safe_name(name) or info.is_dir() or kind not in (0, stat.S_IFREG):
                raise ValueError(f"Unsafe archive entry: {name}")
            if info.file_size != expected["size"]:
                raise ValueError(f"Size mismatch: {name}")
            with z.open(info) as src:
                if digest(src) != expected["sha256"]:
                    raise ValueError(f"Checksum mismatch: {name}")
        if z.getinfo("database.sql").file_size == 0:
            raise ValueError("Empty database dump")
        return manifest


def create(output, database, media):
    if not database.is_file() or database.is_symlink() or database.stat().st_size == 0:
        raise ValueError("Provide a non-empty regular SQL dump")
    if not media.is_dir() or media.is_symlink():
        raise ValueError("Provide the catalog media directory")
    if output.resolve().is_relative_to(media.resolve()):
        raise ValueError("Archive must be outside the media directory")
    entries = {"database.sql": database}
    for path in sorted(media.rglob("*")):
        if path.is_symlink() or not (path.is_dir() or path.is_file()):
            raise ValueError(f"Unsupported media entry: {path}")
        if path.is_file():
            name = "media/" + path.relative_to(media).as_posix()
            if not safe_name(name):
                raise ValueError(f"Unsupported media path: {path}")
            entries[name] = path
    fd = os.open(output, os.O_RDWR | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, "w+b") as out, zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
            for name, path in entries.items():
                z.write(path, name)
            files = {}
            for info in z.infolist():
                with z.open(info) as src:
                    files[info.filename] = {"size": info.file_size, "sha256": digest(src)}
            z.writestr(MANIFEST, json.dumps({"format": 1, "files": files}, sort_keys=True))
        verify(output)
    except BaseException:
        output.unlink(missing_ok=True)
        raise


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    sub = cli.add_subparsers(dest="command", required=True)
    pack = sub.add_parser("create")
    pack.add_argument("--database", required=True, type=Path)
    pack.add_argument("--media", required=True, type=Path)
    pack.add_argument("--output", required=True, type=Path)
    check = sub.add_parser("verify")
    check.add_argument("archive", type=Path)
    args = cli.parse_args()
    if args.command == "create":
        create(args.output, args.database, args.media)
        print("Bundle created and verified.")
    else:
        manifest = verify(args.archive)
        print(f"Verified {len(manifest['files'])} files.")


if __name__ == "__main__":
    main()
