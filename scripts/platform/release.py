#!/usr/bin/env python3
"""Sign or stage Commerce Module release artifacts; never overwrite the running application."""
import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import stat
import subprocess
import sys
import tarfile
import tempfile
import zipfile

PRODUCT = "commerce_module"
REPOSITORY = "TeomanBas/Commerce_Module"
MAX_ARCHIVE = 2 * 1024 ** 3
MAX_UNPACKED = 8 * 1024 ** 3
MAX_ENTRIES = 100_000
REQUIRED = {"index.php", "admin/index.php", "system/framework.php",
            "system/config/product.php", "system/storage/vendor/autoload.php"}


def version(value, dev=False):
    if not isinstance(value, str) or not re.fullmatch(r"\d{1,6}\.\d{1,6}\.\d{1,6}" + (r"(?:-dev)?" if dev else ""), value):
        raise ValueError("Invalid version")
    return tuple(map(int, value.removesuffix("-dev").split("."))) + (not value.endswith("-dev"),)


def regular(path, maximum):
    st = path.lstat()
    if not stat.S_ISREG(st.st_mode) or not 0 < st.st_size <= maximum:
        raise ValueError("Missing, unsafe or oversized release file")
    return st.st_size


def sha256(path):
    with path.open("rb") as src:
        return hashlib.file_digest(src, "sha256").hexdigest()


def allowed(name):
    p = PurePosixPath(name)
    if (p.is_absolute() or p.as_posix() != name or "\\" in name or
            any(part in ("", ".", "..") or part.startswith(".") or part.endswith((".", " "))
                or ":" in part or any(ord(ch) < 32 or ord(ch) == 127 for ch in part)
                for part in p.parts)):
        return False
    parts = tuple(x.casefold() for x in p.parts)
    if not parts:
        return False
    if parts in (("index.php",), ("config-dist.php",)):
        return True
    if parts[0] in ("admin", "catalog"):
        return len(parts) > 1 and parts != ("admin", "config.php")
    if parts[0] == "extension":
        return len(parts) > 2 and parts[1] == "opencart"
    if parts[0] == "image":
        return len(parts) > 1 and parts[1] not in ("catalog", "cache")
    if parts[0] == "system":
        return len(parts) > 1 and (parts[1] != "storage" or (len(parts) > 2 and parts[2] == "vendor"))
    if parts[0] == "legal":
        return len(parts) > 1
    return False


def checked_entries(z, expected_version):
    infos = z.infolist()
    if not 1 <= len(infos) <= MAX_ENTRIES or sum(i.file_size for i in infos) > MAX_UNPACKED:
        raise ValueError("Release size or entry limit exceeded")
    seen = set()
    files = []
    for info in infos:
        name = info.filename
        kind = stat.S_IFMT(info.external_attr >> 16)
        if (info.is_dir() or kind not in (0, stat.S_IFREG) or not allowed(name)
                or info.flag_bits & 1 or name.casefold() in seen):
            raise ValueError("Unsafe, duplicate or unapproved release path")
        seen.add(name.casefold())
        files.append(info)
    for info in files:
        if any(p.as_posix().casefold() in seen for p in PurePosixPath(info.filename).parents):
            raise ValueError("File/directory collision")
    if not REQUIRED.issubset({f.filename for f in files}):
        raise ValueError("Incomplete release application")
    identity = z.getinfo("system/config/product.php")
    if identity.file_size > 16384:
        raise ValueError("Oversized identity")
    raw = z.read(identity).decode("utf-8")
    actual = re.findall(r"'version'\s*=>\s*'([^']+)'", raw)
    if actual != [expected_version]:
        raise ValueError("Packaged product version does not match signed version")
    return files


def build(source, commit, output, target):
    """Build only from a pinned Git commit, not from live/untracked files."""
    if not re.fullmatch(r"[a-f0-9]{40}", commit):
        raise ValueError("Provide a complete reviewed Git commit SHA")
    version(target)
    fd = os.open(output, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, "wb") as out, zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
            with subprocess.Popen(["git", "-C", str(source), "archive", "--format=tar", commit, "upload"],
                                  stdout=subprocess.PIPE, stderr=subprocess.DEVNULL) as git:
                with tarfile.open(fileobj=git.stdout, mode="r|") as tar:
                    for entry in tar:
                        if not entry.name.startswith("upload/"):
                            continue
                        name = entry.name[len("upload/"):]
                        if not allowed(name):
                            continue
                        if entry.isdir():
                            continue
                        if not entry.isfile():
                            raise ValueError("Unsupported Git release entry")
                        with tar.extractfile(entry) as src, z.open(name, "w") as dst:
                            shutil.copyfileobj(src, dst, 1024 * 1024)
                if git.wait() != 0:
                    raise ValueError("Git archive failed")
        regular(output, MAX_ARCHIVE)
        with zipfile.ZipFile(output) as z:
            checked_entries(z, target)
    except BaseException:
        output.unlink(missing_ok=True)
        raise


def sign(archive, private_key, output, current, target, migration):
    if version(target) <= version(current, dev=True):
        raise ValueError("Release must upgrade the declared source version")
    regular(archive, MAX_ARCHIVE)
    regular(private_key, 65536)
    if private_key.stat().st_mode & 0o077:
        raise ValueError("Private signing key must be owner-only")
    output.mkdir(mode=0o700)
    try:
        packaged = output / "release.zip"
        shutil.copyfile(archive, packaged)
        regular(packaged, MAX_ARCHIVE)
        with zipfile.ZipFile(packaged) as z:
            checked_entries(z, target)
            if z.testzip() is not None:
                raise ValueError("Invalid ZIP")
        manifest = {"format": 2, "product": PRODUCT, "repository": REPOSITORY,
                    "version": target, "compatible_from": current,
                    "migration_required": migration, "size": packaged.stat().st_size,
                    "sha256": sha256(packaged)}
        raw = output / "manifest.json"
        raw.write_text(json.dumps(manifest, sort_keys=True), encoding="utf-8")
        subprocess.run(["openssl", "dgst", "-sha256", "-sign", str(private_key.resolve()),
                        "-out", str(output / "manifest.sig"), str(raw)], check=True)
    except BaseException:
        shutil.rmtree(output)
        raise


def snapshot(package, key, scratch, current):
    """Copy inputs into a private scratch directory before signature and archive checks."""
    if key.resolve().is_relative_to(package.resolve()):
        raise ValueError("Provision the trusted public key independently of the package")
    for path, maximum in (("manifest.json", 16384), ("manifest.sig", 16384), ("release.zip", MAX_ARCHIVE)):
        source = package / path
        regular(source, maximum)
        shutil.copyfile(source, scratch / path)
        regular(scratch / path, maximum)
    regular(key, 65536)
    trusted = scratch / "trusted.pem"
    shutil.copyfile(key, trusted)
    regular(trusted, 65536)
    raw = scratch / "manifest.json"
    subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(trusted),
                    "-signature", str(scratch / "manifest.sig"), str(raw)],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    manifest = json.loads(raw.read_text(encoding="utf-8"))
    if (not isinstance(manifest, dict) or manifest.get("format") != 2
            or manifest.get("product") != PRODUCT or manifest.get("repository") != REPOSITORY
            or manifest.get("compatible_from") != current
            or version(manifest.get("version")) <= version(current, dev=True)
            or type(manifest.get("migration_required")) is not bool
            or type(manifest.get("size")) is not int
            or manifest["size"] != (scratch / "release.zip").stat().st_size
            or manifest.get("sha256") != sha256(scratch / "release.zip")):
        raise ValueError("Signature is not for this product, source version or archive")
    return manifest


def stage(package, key, current, destination=None):
    # No mutable input is read again once the signed snapshot is validated.
    with tempfile.TemporaryDirectory(prefix="cm-release-") as temp:
        scratch = Path(temp)
        manifest = snapshot(package, key, scratch, current)
        with zipfile.ZipFile(scratch / "release.zip") as z:
            infos = checked_entries(z, manifest["version"])
            if destination is None:
                if z.testzip() is not None:
                    raise ValueError("Invalid ZIP")
            else:
                if shutil.disk_usage(destination.parent).free < sum(i.file_size for i in infos):
                    raise ValueError("Insufficient disk space")
                destination.mkdir(mode=0o700)
                try:
                    for info in infos:
                        path = destination.joinpath(*PurePosixPath(info.filename).parts)
                        path.parent.mkdir(parents=True, exist_ok=True)
                        with z.open(info) as src, path.open("xb") as dst:
                            shutil.copyfileobj(src, dst, 1024 * 1024)
                    # Keep the signed source manifest with the candidate (outside web root).
                    (destination / "cm-release-manifest.json").write_text(json.dumps(manifest, sort_keys=True))
                except BaseException:
                    shutil.rmtree(destination)
                    raise
        return manifest


def main():
    os.umask(0o077)
    cli = argparse.ArgumentParser(description=__doc__)
    sub = cli.add_subparsers(dest="command", required=True)
    packing = sub.add_parser("build")
    packing.add_argument("--source", required=True, type=Path)
    packing.add_argument("--commit", required=True)
    packing.add_argument("--output", required=True, type=Path)
    packing.add_argument("--version", required=True)
    signing = sub.add_parser("sign")
    signing.add_argument("--archive", required=True, type=Path)
    signing.add_argument("--private-key", required=True, type=Path)
    signing.add_argument("--output", required=True, type=Path)
    signing.add_argument("--current", required=True)
    signing.add_argument("--version", required=True)
    signing.add_argument("--migration-required", action="store_true")
    for cmd in ("verify", "stage"):
        action = sub.add_parser(cmd)
        action.add_argument("--package", required=True, type=Path)
        action.add_argument("--public-key", required=True, type=Path)
        action.add_argument("--current", required=True)
        if cmd == "stage":
            action.add_argument("--destination", required=True, type=Path)
    args = cli.parse_args()
    try:
        if args.command == "build":
            build(args.source, args.commit, args.output, args.version)
            print("Pinned Git release archive built; not yet signed.")
        elif args.command == "sign":
            sign(args.archive, args.private_key, args.output, args.current, args.version, args.migration_required)
            print("Signed release artifact created; distribute only after review.")
        else:
            manifest = stage(args.package, args.public_key, args.current, getattr(args, "destination", None))
            print(json.dumps({"version": manifest["version"], "migration_required": manifest["migration_required"],
                              "status": "staged" if args.command == "stage" else "verified"}))
    except (OSError, ValueError, KeyError, TypeError, UnicodeError, zipfile.BadZipFile, RuntimeError, subprocess.CalledProcessError):
        print("Release operation refused or failed. No running application files were changed.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
