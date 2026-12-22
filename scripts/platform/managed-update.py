#!/usr/bin/env python3
"""Offline code-only activation for a preprovisioned managed release layout."""
import argparse
import fcntl
import importlib.util
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile

import release

spec = importlib.util.spec_from_file_location("portable_backup", Path(__file__).resolve().parents[1] / "dev/portable-backup.py")
backup_tool = importlib.util.module_from_spec(spec)
spec.loader.exec_module(backup_tool)
DATA_PATHS = {
    "image/catalog": "media",
    "system/storage/download": "storage/download",
    "system/storage/upload": "storage/upload",
    "system/storage/marketplace": "storage/marketplace",
}
RUNTIME_PATHS = ("image/cache", "system/storage/cache", "system/storage/logs",
                 "system/storage/session", "system/storage/backup")


def managed_root(root):
    if root.is_symlink() or not root.is_dir() or root.stat().st_uid != os.getuid() or root.stat().st_mode & 0o022:
        raise ValueError("Managed root must be a protected operator-owned directory")
    root = root.resolve()
    for name in ("releases", "data"):
        path = root / name
        if path.is_symlink() or not path.is_dir():
            raise ValueError("Expected managed releases and data directories")
    return root


def pointer(root):
    link = root / "current"
    if not link.is_symlink():
        raise ValueError("Expected current symlink; existing in-place installs are unsupported")
    value = os.readlink(link)
    if not re.fullmatch(r"releases/\d{1,6}\.\d{1,6}\.\d{1,6}(?:-dev)?", value):
        raise ValueError("Current must point to a managed release")
    target = root / value
    if target.is_symlink() or not target.is_dir():
        raise ValueError("Current release directory missing")
    return value


def lock(root):
    fd = os.open(root / ".cm-update.lock", os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW, 0o600)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        return os.fdopen(fd, "r+")
    except BaseException:
        os.close(fd)
        raise


def journal(root, data):
    fd, tmp = tempfile.mkstemp(dir=root, prefix=".transition-")
    try:
        with os.fdopen(fd, "w") as out:
            json.dump(data, out, sort_keys=True)
            out.flush()
            os.fsync(out.fileno())
        os.replace(tmp, root / "transition.json")
    finally:
        if os.path.lexists(tmp):
            os.unlink(tmp)


def read_journal(root):
    path = root / "transition.json"
    if not path.exists():
        return {}
    if path.is_symlink() or not path.is_file() or path.stat().st_size > 4096:
        raise ValueError("Invalid update journal")
    value = json.loads(path.read_text())
    if not isinstance(value, dict) or value.get("state") not in ("pending", "active", "rolled_back"):
        raise ValueError("Invalid update state")
    for field in ("previous", "candidate"):
        name = value.get(field, "")
        if not isinstance(name, str) or not re.fullmatch(r"releases/\d{1,6}\.\d{1,6}\.\d{1,6}(?:-dev)?", name):
            raise ValueError("Invalid release journal path")
    return value


def switch(root, target):
    directory = root / target
    if directory.is_symlink() or not directory.is_dir():
        raise ValueError("Release target not available")
    # Private managed root plus exclusive lock, atomic rename on the same filesystem.
    with tempfile.TemporaryDirectory(dir=root, prefix=".pointer-") as temp:
        temporary = Path(temp) / "link"
        temporary.symlink_to(target, target_is_directory=True)
        os.replace(temporary, root / "current")


def verify_layout(root, previous):
    for local, shared in DATA_PATHS.items():
        path = root / previous / local
        data = root / "data" / shared
        if data.is_symlink() or not data.is_dir() or not path.is_symlink() or path.resolve() != data.resolve():
            raise ValueError("Previous release must already use the managed shared data layout")
    extensions = root / previous / "extension"
    if not extensions.is_dir() or any(p.name != "opencart" and p.is_dir() for p in extensions.iterdir()):
        raise ValueError("Custom extension migration is not supported by code-only switch")


def configure(root, candidate, config_dir, prefix):
    """Use operator-generated configs with stable current paths, never package-supplied configs."""
    target = root / candidate
    expected = {
        "DIR_OPENCART": (root / "current").as_posix() + "/",
        "DIR_STORAGE": (root / "current/system/storage").as_posix() + "/",
        "DB_PREFIX": prefix
    }
    for name, dest in (("catalog-config.php", "config.php"), ("admin-config.php", "admin/config.php")):
        src = config_dir / name
        st = src.lstat()
        if not stat.S_ISREG(st.st_mode) or st.st_uid != os.getuid() or st.st_mode & 0o077 or st.st_size > 65536:
            raise ValueError("Use protected operator-generated target configs")
        contents = src.read_text()
        for key, val in expected.items():
            literal = "'" + val.replace("\\", "\\\\").replace("'", "\\'") + "'"
            if f"define('{key}', {literal});" not in contents:
                raise ValueError("Stable config path or prefix does not match managed layout")
        with (target / dest).open("xb") as out:
            out.write(contents.encode("utf-8"))
    for local, shared in DATA_PATHS.items():
        path = target / local
        path.parent.mkdir(parents=True, exist_ok=True)
        path.symlink_to(root / "data" / shared, target_is_directory=True)
    for rel in RUNTIME_PATHS:
        (target / rel).mkdir(parents=True, exist_ok=True)
    (target / "install.lock").touch(exist_ok=False)


def activate(root, package, key, backup, version, prefix, config_dir, smoke):
    previous = pointer(root)
    if previous != "releases/" + version:
        raise ValueError("Current pointer does not match the declared version")
    if read_journal(root).get("state") == "pending":
        raise ValueError("Interrupted update: recover before starting another")
    verify_layout(root, previous)
    verified = backup_tool.verify(backup)
    if (verified.get("format") != 2 or verified.get("version") != version
            or verified.get("db_prefix") != prefix):
        raise ValueError("A verified source-version backup is required")
    manifest = release.stage(package, key, version)
    if manifest["migration_required"]:
        raise ValueError("Database migrations require a separately reviewed operation")
    candidate = "releases/" + manifest["version"]
    actual = release.stage(package, key, version, root / candidate)
    if actual != manifest:
        raise ValueError("Release changed during staging; leave candidate for inspection")
    configure(root, candidate, config_dir, prefix)
    data = {"previous": previous, "candidate": candidate, "state": "pending"}
    journal(root, data)
    try:
        switch(root, candidate)
        # Only an explicitly supplied operator smoke command; never a package hook.
        subprocess.run(smoke, cwd=root, check=True, timeout=120)
        data["state"] = "active"
        journal(root, data)
    except BaseException:
        switch(root, previous)
        data["state"] = "rolled_back"
        journal(root, data)
        raise


def rollback(root):
    data = read_journal(root)
    if data.get("state") not in ("pending", "active"):
        raise ValueError("No active or interrupted transition")
    current = pointer(root)
    if current not in (data["previous"], data["candidate"]):
        raise ValueError("Current pointer has changed outside the recorded transition")
    switch(root, data["previous"])
    data["state"] = "rolled_back"
    journal(root, data)


def main():
    os.umask(0o077)
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("--root", required=True, type=Path)
    cli.add_argument("--offline-confirmed", action="store_true", required=True)
    sub = cli.add_subparsers(dest="command", required=True)
    apply = sub.add_parser("activate")
    for field in ("package", "public-key", "backup", "config-dir"):
        apply.add_argument("--" + field, required=True, type=Path)
    apply.add_argument("--current-version", required=True)
    apply.add_argument("--db-prefix", required=True)
    apply.add_argument("--smoke-command", required=True, nargs=argparse.REMAINDER)
    sub.add_parser("rollback")
    args = cli.parse_args()
    try:
        root = managed_root(args.root)
        with lock(root):
            if args.command == "activate":
                if not args.smoke_command:
                    raise ValueError("Provide a smoke command")
                activate(root, args.package, args.public_key, args.backup, args.current_version,
                         args.db_prefix, args.config_dir, args.smoke_command)
                print("Code pointer switched and operator smoke passed. Review before reopening traffic.")
            else:
                rollback(root)
                print("Previous code pointer restored. Database/data changes require separate recovery.")
    except (OSError, ValueError, KeyError, TypeError, RuntimeError, subprocess.SubprocessError):
        print("Update refused or failed; keep traffic stopped and inspect journal. No database rollback was attempted.",
              file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
