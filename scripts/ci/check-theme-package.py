"""Offline signed theme package regression: never touches the checkout's real theme root."""
import json
import base64
import hashlib
from pathlib import Path
import subprocess
import stat
import warnings
import sys
import tempfile
from zipfile import ZipFile, ZipInfo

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

    def package(name, extra=None, changed=None, directories=False, extra_entries=()):
        archive = root / (name + ".zip")
        signature = root / (name + ".sig")
        with ZipFile(archive, "w") as z:
            if directories:
                for folder in EXAMPLE.rglob("*"):
                    if folder.is_dir():
                        z.writestr(folder.relative_to(EXAMPLE).as_posix() + "/", "")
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
            for entry, content in extra_entries:
                with warnings.catch_warnings():
                    warnings.simplefilter("ignore", UserWarning)  # deliberate duplicate entry fixture
                    z.writestr(entry, content)
        subprocess.run(["openssl", "dgst", "-sha256", "-sign", str(private), "-out", str(signature), str(archive)], check=True)
        return archive, signature

    def check(command, archive, signature, ok=True):
        result = subprocess.run([sys.executable, str(TOOL), command, "--archive", str(archive),
                                 "--signature", str(signature), "--public-key", str(public),
                                 "--theme-root", str(themes)], capture_output=True)
        assert (result.returncode == 0) == ok, result.stderr.decode()

    valid, signature = package("valid", directories=True)
    check("verify", valid, signature)
    check("install", valid, signature)
    assert (themes / "sample-theme/templates/common/home.twig").is_file()
    check("install", valid, signature, False)
    flat, flat_sig = package("flat")
    check("verify", flat, flat_sig)
    for name, extra, changed in [
        ("unsafe", "../file.php", None), ("php", "index.php", None),
        ("checkout", None, {"templates": ["checkout/checkout"]}),
        ("wrong-core", None, {"core_api": 2}), ("reserved", None, {"id": "modern"}), ("reserved-studio", None, {"id": "studio"}),
        ("missing", None, {"stylesheet": ""})
    ]:
        archive, sig = package(name, extra, changed)
        check("install", archive, sig, False)
    # Explicit directory entries are metadata only: no undeclared directories,
    # duplicate entries, traversal, symlinks, or directory payload bytes.
    link = ZipInfo("templates/common/")
    link.create_system = 3
    link.external_attr = (stat.S_IFLNK | 0o777) << 16
    for name, extra_entries in [
        ("directory-traversal", [("templates/../", "")]),
        ("directory-unlisted", [("templates/unlisted/", "")]),
        ("directory-payload", [("templates/common/", "unexpected")]),
        ("directory-link", [(link, "")]),
        ("directory-duplicate", [("templates/common/", ""), ("templates/common/", "")]),
    ]:
        archive, sig = package(name, extra_entries=extra_entries)
        check("verify", archive, sig, False)
    pixel = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGMQMgkDAAD4AJ3MaiF4AAAAAElFTkSuQmCC")
    scss = "assets/custom.scss"
    compiled = "compiled/" + hashlib.sha256(scss.encode()).hexdigest() + ".css"
    full = root / "full.zip"
    full_sig = root / "full.sig"
    with ZipFile(full, "w") as z:
        for folder in ("templates/", "templates/checkout/", "templates/sections/", "assets/",
                       "assets/custom/", "assets/custom/scripts/", "media/", "compiled/"):
            z.writestr(folder, "")
        manifest = {"schema_version": 2, "core_api": 1, "id": "full-theme", "name": "Full Theme",
                    "version": "1.0.0", "stylesheet": "", "templates": ["checkout/cart", "sections/hero"],
                    "assets": ["assets/custom/scripts/store.js", scss], "config": "config.json", "data": "data.json", "media": ["media/icon.png"]}
        z.writestr("theme.json", json.dumps(manifest))
        z.writestr("templates/checkout/cart.twig", "")
        z.writestr("templates/sections/hero.twig", "<p>Hero</p>")
        z.writestr("assets/custom/scripts/store.js", "/* script */")
        z.writestr(scss, "$tone: red; p { color: $tone; }")
        z.writestr(compiled, "p { color: red; }")
        z.writestr("media/icon.png", pixel)
        z.writestr("config.json", '{"accent":"blue","compact":true}')
        z.writestr("data.json", '{"headline":"Welcome","tags":["one","two"]}')
    subprocess.run(["openssl", "dgst", "-sha256", "-sign", str(private), "-out", str(full_sig), str(full)], check=True)
    check("verify", full, full_sig)
    check("install", full, full_sig)
    assert (themes / "full-theme/templates/checkout/cart.twig").read_bytes() == b""
    assert (themes / "full-theme/assets/custom/scripts/store.js").is_file()
    assert (themes / "full-theme/media/icon.png").read_bytes() == pixel
    assert (themes / "full-theme" / compiled).is_file()
    for name, changed in [("bad-media", {"media/icon.png": b"<svg/>"}),
                          ("missing-css", {compiled: None}), ("sass-import", {scss: b'@import "secret";'})]:
        archive, sig = root / (name + ".zip"), root / (name + ".sig")
        with ZipFile(full) as original, ZipFile(archive, "w") as z:
            for entry in original.namelist():
                value = changed.get(entry, original.read(entry))
                if value is not None:
                    z.writestr(entry, value)
        subprocess.run(["openssl", "dgst", "-sha256", "-sign", str(private), "-out", str(sig), str(archive)], check=True)
        check("verify", archive, sig, False)
    assert json.loads((themes / "full-theme/config.json").read_text())["compact"] is True
    assert json.loads((themes / "full-theme/data.json").read_text())["headline"] == "Welcome"
    # v1 packages must not smuggle v2 public-document fields.
    archive, sig = package("v1-json", changed={"config":"config.json"}, extra_entries=[("config.json", "{}")])
    check("verify", archive, sig, False)
    for name, source in [("invalid-array", "[]"), ("secret-key", '{"password":"example"}'), ("invalid-json", "{")]:
        archive = root / (name + ".zip")
        sig = root / (name + ".sig")
        with ZipFile(archive, "w") as z:
            z.writestr("theme.json", json.dumps({"schema_version":2,"core_api":1,"id":"test-theme","name":"Test Theme","version":"1.0.0","stylesheet":"","templates":["common/home"],"config":"config.json"}))
            z.writestr("templates/common/home.twig", "<p>Test</p>")
            z.writestr("config.json", source)
        subprocess.run(["openssl", "dgst", "-sha256", "-sign", str(private), "-out", str(sig), str(archive)], check=True)
        check("verify", archive, sig, False)

    valid.write_bytes(valid.read_bytes() + b"tampered")
    check("verify", valid, signature, False)
    assert sorted(p.name for p in themes.iterdir()) == ["full-theme", "sample-theme"]
print("Signed theme verification, installation and refusal checks passed.")

