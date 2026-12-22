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
