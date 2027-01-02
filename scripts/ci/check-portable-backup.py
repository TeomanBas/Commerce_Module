import subprocess
import sys
import tempfile
from pathlib import Path
from zipfile import ZipFile

script = Path(__file__).resolve().parents[1] / "dev" / "portable-backup.py"

def run(*args, expected=True):
    result = subprocess.run([sys.executable, str(script), *map(str, args)],
                            capture_output=True)
    assert (result.returncode == 0) == expected, result.stderr.decode()

with tempfile.TemporaryDirectory() as temp:
    root = Path(temp)
    media = root / "media"
    media.mkdir()
    (media / "photo.txt").write_text("valid")
    database = root / "database.sql"
    database.write_text("SELECT 1;")
    bundle = root / "backup.zip"
    run("create", "--database", database, "--media", media, "--output", bundle)
    run("verify", bundle)
    run("create", "--database", database, "--media", media, "--output", bundle, expected=False)
    with ZipFile(bundle) as src, ZipFile(root / "tampered.zip", "w") as dst:
        for name in src.namelist():
            dst.writestr(name, b"wrong" if name == "media/photo.txt" else src.read(name))
    run("verify", root / "tampered.zip", expected=False)
    # Offline transfer after theme installation/archive keeps the state
    # and package contents but not process coordination lock files.
    storage = root / "storage"
    packages = storage / "upload" / "theme-packages"
    theme = packages / "sample"
    theme.mkdir(parents=True)
    (theme / "theme.json").write_text('{"id":"sample"}')
    (theme / "archive.state").touch()
    (packages / ".install.lock").touch()
    (packages / "lifecycle.lock").touch()
    portable = root / "theme-backup.zip"
    run("create", "--database", database, "--media", media, "--storage", storage,
        "--version", "1.0.0", "--db-prefix", "cm_", "--output", portable)
    run("verify", portable)
    run("restore-stage", portable, "--destination", root / "staged",
        "--version", "1.0.0", "--db-prefix", "cm_")
    restored = root / "staged" / "storage" / "upload" / "theme-packages"
    assert (restored / "sample" / "archive.state").is_file()
    assert (restored / "sample" / "theme.json").read_text() == '{"id":"sample"}'
    assert not (restored / ".install.lock").exists()
    assert not (restored / "lifecycle.lock").exists()
    (theme / ".unexpected").touch()
    run("create", "--database", database, "--media", media, "--storage", storage,
        "--version", "1.0.0", "--db-prefix", "cm_", "--output", root / "unsafe.zip", expected=False)
print("Portable bundle checks passed.")
