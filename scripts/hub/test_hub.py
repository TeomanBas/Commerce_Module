import io
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
import zipfile
from unittest.mock import patch

import bridge
import hub
import registry


class Checks(unittest.TestCase):
    def setUp(self):
        self.db = bridge.connect(":memory:")
        self.addCleanup(self.db.close)
        self.snapshot = {"products": [dict(product_id=2, sku="X", quantity=4, currency="EUR", amount="12.00")],
                         "orders": [dict(order_id=i, currency=c, amount_minor=100*i, date_added="2026-01-01", order_status_id=2)
                                    for i, c in enumerate(["TRY", "USD"], 1)]}
        bridge.ingest(self.db, self.snapshot)

    def test_snapshot(self):
        route = lambda path: hub.route(self.db, None, "store", ["reports"], "GET", path)
        self.assertEqual(len(route("/v1/reports")), 2)
        self.assertEqual(route("/v1/reports?page=2&limit=1")[0]["snapshot_minor"], 200)
        with self.assertRaises(PermissionError):
            route("/v1/orders")
        self.snapshot["orders"][0]["currency"] = "USD"
        self.snapshot["products"] = []
        with self.assertRaises(ValueError):
            bridge.ingest(self.db, self.snapshot)
        self.assertEqual(self.db.execute("SELECT count(*) FROM product").fetchone()[0], 1)

    def test_marketing(self):
        self.snapshot["descriptions"] = [dict(product_id=2, locale="tr-tr", name="Deneme", image="",
            meta_title="Deneme", meta_description="", description_length=10)]
        bridge.ingest(self.db, self.snapshot)
        self.assertEqual(self.db.execute(bridge.QUERIES["seo"]).fetchone()["score"], 60)
        self.assertEqual(self.db.execute(bridge.QUERIES["feed"]).fetchone()["source_currency"], "EUR")
        bridge.preference(self.db, "a"*64, "email", "allow", "b"*64)
        bridge.preference(self.db, "a"*64, "email", "withdraw", "c"*64)
        rows = self.db.execute(bridge.QUERIES["consents"]).fetchall()
        self.assertEqual(len(rows), 1)
        self.assertEqual(rows[0]["decision"], "withdraw")
        with self.assertRaises(ValueError):
            bridge.preference(self.db, "person@example.test", "email", "allow", "d"*64)

    def test_reconcile(self):
        out = io.StringIO()
        csv = "sku,quantity,currency,amount\nX,6,EUR,10\n"
        self.assertEqual(bridge.reconcile(self.db, io.StringIO(csv), out), [2])
        self.assertIn("2,4,6", out.getvalue())
        with self.assertRaises(ValueError):
            bridge.reconcile(self.db, io.StringIO(csv+"X,4,EUR,12\n"), out)

    def test_outbox(self):
        data = {"order_id": 1, "type": "document.issue"}
        self.assertTrue(bridge.enqueue(self.db, "invoice", data))
        self.assertFalse(bridge.enqueue(self.db, "invoice", data))
        with self.assertRaises(ValueError):
            bridge.enqueue(self.db, "invoice", dict(data, order_id=2))
        with self.assertRaises(ValueError):
            bridge.enqueue(self.db, "duplicate", data)
        for i in range(5):
            self.assertEqual(bridge.work(self.db, lambda *_: False, 1000*i), "pending" if i < 4 else "dead")
        self.assertEqual(bridge.work(self.db, lambda *_: True, 6000), "idle")
        hub.run(self.db, None, "retry", ["invoice"])
        self.assertEqual(bridge.work(self.db, lambda *_: True, 6001), "sent")

    @patch.dict("os.environ", CM_ENDPOINT="https://example.test/events", CM_SIGNING_SECRET="s"*32)
    @patch("http.client.HTTPSConnection")
    def test_delivery(self, conn):
        conn.return_value.getresponse.return_value.status = 302
        self.assertFalse(bridge.deliver("stock", "{}", 42))
        headers = conn.return_value.request.call_args.args[3]
        self.assertEqual(len(headers["X-CM-Signature"]), 64)
        self.assertEqual(headers["Idempotency-Key"], "stock")

    def test_theme_exchange(self):
        import rollout
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            trust = root / "trust"
            trust.mkdir()
            live = root / "themes"
            live.mkdir(mode=0o700)
            key, pub, archive, sig = [root/"key", trust/"studio.pem", root/"pack.zip", root/"sig"]
            def ssl(*args):
                subprocess.run(["openssl", *args], capture_output=True, check=True)
            ssl("genrsa", "-out", key, "2048")
            ssl("rsa", "-in", key, "-pubout", "-out", pub)
            def release(v):
                m = dict(id="spring", name="Spring", version=v, templates=["common/home"],
                         core_api=1, schema_version=1, stylesheet="")
                with zipfile.ZipFile(archive, "w") as z:
                    z.writestr("theme.json", json.dumps(m))
                    z.writestr("templates/common/home.twig", v)
                ssl("dgst", "-sha256", "-sign", key, "-out", sig, archive)
                digest = registry.submit(self.db, trust, "studio", "free", archive, sig)
                registry.approve(self.db, trust, digest)
                return digest
            old = release("1.0.0")
            registry.theme["install"](live, *registry.theme["inspect"](archive.read_bytes()))
            new = release("1.1.0")
            page = live/"spring/templates/common/home.twig"
            page.write_text("custom")
            with self.assertRaises(ValueError):
                rollout.replace(self.db, trust, "local", old, new, live)
            self.assertEqual(page.read_text(), "custom")
            page.write_text("1.0.0")
            rollout.replace(self.db, trust, "local", old, new, live)
            self.assertEqual(page.read_text(), "1.1.0")
            rollout.replace(self.db, trust, "local", new, old, live, rollback=True)
            self.assertEqual(page.read_text(), "1.0.0")

    def test_packages(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            key, pub, archive, sig = [root / n for n in ("private", "studio.pem", "file.zip", "signature")]
            def ssl(*args):
                subprocess.run(["openssl", *args], capture_output=True, check=True)
            ssl("genrsa", "-out", key, "2048")
            ssl("rsa", "-in", key, "-pubout", "-out", pub)
            def publish(release, malicious=False):
                with zipfile.ZipFile(archive, "w") as z:
                    z.writestr("extension.json", json.dumps(dict(id="tools", version=release, core_api=1,
                               schema_version=1, min_php="8.1", dependencies=[], migrations=[])))
                    z.writestr("install.json", '{"name":"Tools"}')
                    z.writestr("../escape" if malicious else "catalog/view/test.css", "body{}")
                ssl("dgst", "-sha256", "-sign", key, "-out", sig, archive)
                return registry.submit(self.db, root, "studio", "restricted", archive, sig)
            digest = publish("1.1.0")
            get = lambda: registry.download(self.db, root, digest, "local", "1.0.0")
            with self.assertRaises(ValueError):
                get()
            registry.approve(self.db, root, digest)
            with self.assertRaises(PermissionError):
                get()
            hub.run(self.db, root, "grant", ["local", "tools"])
            self.assertEqual(get()["payload"], archive.read_bytes())
            with self.assertRaises(ValueError):
                publish("1.0.0")
            with self.assertRaises(ValueError):
                publish("1.2.0", True)
            archive.write_bytes(b"changed")
            with self.assertRaises(subprocess.CalledProcessError):
                registry.submit(self.db, root, "studio", "free", archive, sig)
            pub.unlink()
            with self.assertRaises(ValueError):
                get()
            hub.run(self.db, root, "revoke", [digest])
            self.assertEqual(hub.route(self.db, root, "local", ["packages"], "GET", "/v1/packages"), [])


if __name__ == "__main__":
    unittest.main()
