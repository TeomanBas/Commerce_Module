"""Operator-only Linux theme replacement. Existing directory must match a signed release."""
import ctypes
import fcntl
import os
from pathlib import Path
import tempfile

import registry


def matches(root, files):
    if root.is_symlink() or not root.is_dir():
        return False
    seen = set()
    for item in root.rglob("*"):
        if item.is_symlink():
            return False
        if item.is_dir():
            continue
        key = item.relative_to(root).as_posix()
        if key not in files or not item.is_file() or item.stat().st_size != len(files[key]):
            return False
        if item.read_bytes() != files[key]:
            return False
        seen.add(key)
    return seen == files.keys()


def exchange(current, prepared):
    # No non-atomic fallback on filesystems without RENAME_EXCHANGE.
    libc = ctypes.CDLL(None, use_errno=True)
    if libc.renameat2(-100, os.fsencode(current), -100, os.fsencode(prepared), 2):
        raise OSError(ctypes.get_errno(), "Atomic exchange refused")


def replace(db, trust, client, source_digest, target_digest, directory, rollback=False):
    root = Path(directory)
    if (not root.is_absolute() or root.resolve() != root or not root.is_dir()
            or root.stat().st_uid != os.getuid() or root.stat().st_mode & 0o022):
        raise ValueError("Expected operator-owned theme root")
    backups = trust.parent / "theme-backups"
    if backups.resolve().is_relative_to(root):
        raise ValueError("Backup must be outside theme root")
    backups.mkdir(mode=0o700, exist_ok=True)
    if backups.is_symlink() or backups.stat().st_mode & 0o077:
        raise ValueError("Unsafe backup directory")
    fd = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX)
        with db:
            db.execute("BEGIN IMMEDIATE")
            if rollback:
                old = registry.checked(db, trust, source_digest, "published")
                new = registry.checked(db, trust, target_digest, "superseded")
                if new["access"] != "free" and not db.execute(
                        "SELECT 1 FROM grant_access WHERE client=? AND code=?", (client, new["code"])).fetchone():
                    raise PermissionError()
            else:
                old = registry.checked(db, trust, source_digest, "superseded")
                new = registry.download(db, trust, target_digest, client, old["version"])
            if old["kind"] != "theme" or new["kind"] != "theme" or new["code"] != old["code"]:
                raise ValueError("Theme identity mismatch")
            old_manifest, original = registry.theme["inspect"](old["payload"])
            manifest, files = registry.theme["inspect"](new["payload"])
            if old_manifest["id"] != manifest["id"] or manifest["id"] != new["code"]:
                raise ValueError("Manifest identity mismatch")
            current = root / manifest["id"]
            if not matches(current, original):
                raise ValueError("Local edits detected")
            if rollback and not any(matches(path / manifest["id"], files)
                                    for path in backups.glob(target_digest+"-*") if not path.is_symlink()):
                raise ValueError("Missing matching local backup")
            work = Path(tempfile.mkdtemp(prefix=source_digest+"-", dir=backups))
            registry.theme["install"](work, manifest, files)
            prepared = work / manifest["id"]
            if not matches(prepared, files) or not matches(current, original):
                raise ValueError("Files changed during staging")
            exchange(current, prepared)
            try:
                if not matches(current, files):
                    raise ValueError("Verification failed")
            except Exception:
                exchange(current, prepared)
                raise
            return work
    finally:
        os.close(fd)
