"""Offline signed theme package regression: never touches the checkout's real theme root."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[2]
TOOL = ROOT / "scripts/platform/theme-package.py"
EXAMPLE = ROOT / "sdk/examples/theme-starter"


with tempfile.TemporaryDirectory() as directory:
    root = Path(directory)
    themes = root / "theme"
    themes.mkdir(mode=0o700)
    private = root / "private.pem"
    public = root / "trusted.pem"
    subprocess.run(["openssl", "genpkey", "-algorithm", "RSA", "-pkeyopt", "rsa_keygen_bits:2048", "-out", str(private)],
                   check=True, capture_output=True)
    subprocess.run(["openssl", "pkey", "-in", str(private), "-pubout", "-out", str(public)], check=True, capture_output=True)

    def package(name, extra=None, changed=None):
        archive = root / (name + ".zip")
        signature = root / (name + ".sig")
        with ZipFile(archive, "w") as z:
            for file in EXAMPLE.rglob("*"):
                if file.is_file():
                    if file.name == "theme.json" and changed:
                        value = json.loads(file.read_text())
                        value.update(changed)
                        z.writestr("theme.json", json.dumps(value))
                    else:
                        z.write(file, file.relative_to(EXAMPLE).as_posix())
            if extra:
                z.writestr(extra, "invalid")
        subprocess.run(["openssl", "dgst", "-sha256", "-sign", str(private), "-out", str(signature), str(archive)], check=True)
        return archive, signature

    def check(command, archive, signature, ok=True):
        result = subprocess.run([sys.executable, str(TOOL), command, "--archive", str(archive),
                                 "--signature", str(signature), "--public-key", str(public),
                                 "--theme-root", str(themes)], capture_output=True)
        assert (result.returncode == 0) == ok, result.stderr.decode()

    valid, signature = package("valid")
    check("verify", valid, signature)
    check("install", valid, signature)
    assert (themes / "sample-theme/templates/common/home.twig").is_file()
    check("install", valid, signature, False)
    for name, extra, changed in [
        ("unsafe", "../file.php", None), ("php", "index.php", None),
        ("checkout", None, {"templates": ["checkout/checkout"]}),
        ("wrong-core", None, {"core_api": 2}), ("reserved", None, {"id": "modern"}),
        ("missing", None, {"stylesheet": ""})
    ]:
        archive, sig = package(name, extra, changed)
        check("install", archive, sig, False)
    valid.write_bytes(valid.read_bytes() + b"tampered")
    check("verify", valid, signature, False)
    assert sorted(p.name for p in themes.iterdir()) == ["sample-theme"]
print("Signed theme verification, installation and refusal checks passed.")
