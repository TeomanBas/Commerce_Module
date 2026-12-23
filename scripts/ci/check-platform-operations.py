"""Isolated end-to-end fixtures for portability, trust and code pointer rollback."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
from zipfile import ZipFile

root = Path(__file__).resolve().parents[2]
backup = root / "scripts/dev/portable-backup.py"
platform = root / "scripts/platform"


def run(script, *args, ok=True):
    result = subprocess.run([sys.executable, str(script), *map(str, args)],
                            capture_output=True)
    assert (result.returncode == 0) == ok, result.stderr.decode()
    return result


with tempfile.TemporaryDirectory() as temp:
    directory = Path(temp)
    managed = directory / "managed"
    managed.mkdir(mode=0o700)
    releases = managed / "releases"
    releases.mkdir()
    old = releases / "0.1.0-dev"
    old.mkdir()
    (old / "extension/opencart").mkdir(parents=True)
    data = managed / "data"
    media = data / "media"
    media.mkdir(parents=True)
    (media / "test.jpg").write_bytes(b"media fixture")
    storage = data / "storage"
    for name in ("download", "upload", "marketplace", "logs", "cache", "session"):
        (storage / name).mkdir(parents=True)
        (storage / name / "data.txt").write_text(name)
    for local, shared in [("image/catalog", "media"), *[
            ("system/storage/" + name, "storage/" + name)
            for name in ("download", "upload", "marketplace")]]:
        p = old / local
        p.parent.mkdir(parents=True, exist_ok=True)
        p.symlink_to(data / shared, target_is_directory=True)
    (managed / "current").symlink_to("releases/0.1.0-dev", target_is_directory=True)
    sql = directory / "db.sql"
    sql.write_text("SELECT 1;")
    bundle = directory / "backup.zip"
    run(backup, "create", "--database", sql, "--media", media, "--storage", storage,
        "--version", "0.1.0-dev", "--db-prefix", "cm_", "--output", bundle)
    stage = directory / "restored"
    run(backup, "restore-stage", bundle, "--destination", stage, "--version", "0.1.0-dev", "--db-prefix", "cm_")
    assert (stage / "database.sql").read_bytes() == sql.read_bytes()
    assert (stage / "media/test.jpg").read_bytes() == b"media fixture"
    assert (stage / "storage/download/data.txt").read_text() == "download"
    assert not (stage / "storage/logs").exists()
    assert not (stage / "storage/session").exists()
    run(backup, "restore-stage", bundle, "--destination", stage, ok=False)
    run(backup, "restore-stage", bundle, "--destination", directory / "wrong", "--db-prefix", "other_", ok=False)
    assert not (directory / "wrong").exists()
    with ZipFile(bundle) as src, ZipFile(directory / "corrupt.zip", "w") as dst:
        for n in src.namelist():
            dst.writestr(n, b"media altered" if n == "media/test.jpg" else src.read(n))
    run(backup, "restore-stage", directory / "corrupt.zip", "--destination", directory / "bad-restore", ok=False)
    assert not (directory / "bad-restore").exists()

    secret = directory / "password"
    secret.write_text("fixture'\\password\n")
    secret.chmod(0o600)
    config = directory / "config"
    run(platform / "instance-config.py", "--web-root", managed / "current", "--storage",
        managed / "current/system/storage", "--url", "https://store.example.invalid/",
        "--db-host", "db", "--db-user", "fixture", "--db-name", "cm_restore_fixture",
        "--db-prefix", "cm_", "--db-password-file", secret, "--output", config)
    assert (config / "catalog-config.php").stat().st_mode & 0o077 == 0
    assert "define('DB_PREFIX', 'cm_');" in (config / "admin-config.php").read_text()
    assert "https://store.example.invalid/admin/" in (config / "admin-config.php").read_text()
    assert not (old / "config.php").exists()

    keys = directory / "trust"
    keys.mkdir()
    private = keys / "private.pem"
    public = keys / "public.pem"
    subprocess.run(["openssl", "genpkey", "-algorithm", "RSA", "-pkeyopt", "rsa_keygen_bits:2048",
                    "-out", private], check=True, capture_output=True)
    private.chmod(0o600)
    subprocess.run(["openssl", "pkey", "-in", private, "-pubout", "-out", public], check=True, capture_output=True)
    tool = platform / "release.py"

    def package(target, name, extra=None, migration=False):
        archive = directory / (name + ".zip")
        with ZipFile(archive, "w") as z:
            for file in ("index.php", "admin/index.php", "system/framework.php", "system/storage/vendor/autoload.php"):
                z.writestr(file, "<?php // fixture")
            z.writestr("system/config/product.php", "<?php return ['version' => '" + target + "'];")
            z.writestr("extension/opencart/test.php", "<?php // fixture")
            if extra:
                z.writestr(extra, "unsafe")
        args = ["sign", "--archive", archive, "--private-key", private, "--output", directory / name,
                "--current", "0.1.0-dev", "--version", target]
        if migration:
            args.append("--migration-required")
        return args

    run(tool, *package("0.2.0", "bad", "../escape.php"), ok=False)
    run(tool, *package("0.2.0", "secret", "admin/config.php"), ok=False)
    run(tool, *package("0.2.0", "runtime", "system/storage/logs/error.log"), ok=False)
    run(tool, *package("0.2.0", "valid"))
    signed = directory / "valid"
    run(tool, "verify", "--package", signed, "--public-key", public, "--current", "0.1.0-dev")
    run(tool, "verify", "--package", signed, "--public-key", public, "--current", "0.2.0", ok=False)
    (signed / "public.pem").write_bytes(public.read_bytes())
    run(tool, "verify", "--package", signed, "--public-key", signed / "public.pem", "--current", "0.1.0-dev", ok=False)
    candidate = directory / "candidate"
    run(tool, "stage", "--package", signed, "--public-key", public, "--current", "0.1.0-dev",
        "--destination", candidate)
    assert (candidate / "system/config/product.php").is_file()
    assert not (candidate / "config.php").exists()
    run(tool, "stage", "--package", signed, "--public-key", public, "--current", "0.1.0-dev",
        "--destination", candidate, ok=False)

    # Pinned Git builder never includes untracked files or runtime directories.
    repo = directory / "repo"
    repo.mkdir()
    subprocess.run(["git", "init", "-q", repo], check=True)
    with ZipFile(signed / "release.zip") as z:
        z.extractall(repo / "upload")
    (repo / "upload/config.php").write_text("SECRET")
    subprocess.run(["git", "-C", repo, "add", "upload"], check=True)
    subprocess.run(["git", "-C", repo, "-c", "user.name=fixture", "-c", "user.email=fixture@example.invalid",
                    "commit", "-qm", "fixture"], check=True)
    sha = subprocess.check_output(["git", "-C", repo, "rev-parse", "HEAD"], text=True).strip()
    built = directory / "built.zip"
    run(tool, "build", "--source", repo, "--commit", sha, "--version", "0.2.0", "--output", built)
    with ZipFile(built) as z:
        assert "config.php" not in z.namelist()

    switcher = platform / "managed-update.py"
    def activate(pkg, command, ok=True):
        run(switcher, "--root", managed, "--offline-confirmed", "activate", "--package", pkg,
            "--public-key", public, "--backup", bundle, "--current-version", "0.1.0-dev",
            "--db-prefix", "cm_", "--config-dir", config, "--smoke-command",
            sys.executable, "-c", command, ok=ok)

    activate(signed, "from pathlib import Path; assert Path('current/image/catalog/test.jpg').read_bytes() == b'media fixture'")
    assert os.readlink(managed / "current") == "releases/0.2.0"
    assert json.loads((managed / "transition.json").read_text())["state"] == "active"
    run(switcher, "--root", managed, "--offline-confirmed", "rollback")
    assert os.readlink(managed / "current") == "releases/0.1.0-dev"
    run(tool, *package("0.3.0", "next"))
    activate(directory / "next", "raise SystemExit(1)", ok=False)
    assert os.readlink(managed / "current") == "releases/0.1.0-dev"
    assert json.loads((managed / "transition.json").read_text())["state"] == "rolled_back"
    run(tool, *package("0.4.0", "migration", migration=True))
    activate(directory / "migration", "pass", ok=False)
    assert not (releases / "0.4.0").exists()
    (signed / "release.zip").write_bytes(b"tampered")
    run(tool, "verify", "--package", signed, "--public-key", public, "--current", "0.1.0-dev", ok=False)
print("Portable restoration, pinned release build, signing, staging and code switch/rollback checks passed.")
