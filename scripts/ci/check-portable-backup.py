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
print("Portable bundle checks passed.")
