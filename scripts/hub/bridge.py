"""Local commerce snapshot, reconciliation and signed delivery. No provider writes."""
import csv
import hashlib
import hmac
import http.client
import json
import os
import re
import sqlite3
import time
from decimal import Decimal
from urllib.parse import urlsplit


def connect(path):
    db = sqlite3.connect(path, timeout=10)
    db.row_factory = sqlite3.Row
    db.executescript("""
    CREATE TABLE IF NOT EXISTS product(id INTEGER PRIMARY KEY,sku TEXT,quantity INTEGER,currency TEXT,amount TEXT);
    CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY,currency TEXT,minor INTEGER,created TEXT,status INTEGER);
    CREATE TABLE IF NOT EXISTS event(id TEXT PRIMARY KEY,body TEXT,state TEXT,attempt INTEGER,due INTEGER);
    CREATE TABLE IF NOT EXISTS package(code TEXT,version TEXT,owner TEXT,kind TEXT,access TEXT,
      manifest TEXT,digest TEXT UNIQUE,payload BLOB,signature BLOB,state TEXT,PRIMARY KEY(code,version));
    CREATE TABLE IF NOT EXISTS grant_access(client TEXT,code TEXT,PRIMARY KEY(client,code));
    """)
    return db


def ingest(db, data):
    with db:
        db.execute("DELETE FROM product")
        for p in data["products"]:
            db.execute("INSERT INTO product VALUES(?,?,?,?,?)",
                       (int(p["product_id"]), p["sku"], int(p["quantity"]), p["currency"], p["amount"]))
        seen = set()
        for o in data["orders"]:
            key = int(o["order_id"])
            row = (o["currency"], int(o["amount_minor"]), o["date_added"])
            old = db.execute("SELECT currency,minor,created FROM orders WHERE id=?", (key,)).fetchone()
            if key in seen or (old and tuple(old) != row):
                raise ValueError("Conflicting order snapshot")
            seen.add(key)
            db.execute("""INSERT INTO orders VALUES(?,?,?,?,?) ON CONFLICT(id)
                          DO UPDATE SET status=excluded.status""", (key, *row, int(o["order_status_id"])))


def reconcile(db, source, output):
    reader = csv.DictReader(source)
    if reader.fieldnames != ["sku", "quantity", "currency", "amount"]:
        raise ValueError("Expected sku,quantity,currency,amount")
    changes, seen, differences = [], set(), []
    for item in reader:
        sku = item["sku"].strip()
        matches = db.execute("SELECT * FROM product WHERE sku=?", (sku,)).fetchall()
        if not sku or sku in seen or len(matches) != 1:
            raise ValueError("Unknown, duplicate or ambiguous model")
        seen.add(sku)
        p = matches[0]
        if not re.fullmatch(r"[0-9]{1,9}", item["quantity"]) or not re.fullmatch(
                r"[0-9]{1,12}(?:\.[0-9]{1,8})?", item["amount"]):
            raise ValueError("Invalid quantity or amount")
        if item["currency"] != p["currency"] or not p["amount"] or Decimal(p["amount"]) != Decimal(item["amount"]):
            differences.append(p["id"])
        if p["quantity"] != int(item["quantity"]):
            changes.append((p["id"], p["quantity"], int(item["quantity"])))
    writer = csv.writer(output, lineterminator="\n")
    writer.writerow(["product_id", "expected_quantity", "quantity"])
    writer.writerows(changes)
    return differences


def enqueue(db, key, data):
    if not re.fullmatch("[A-Za-z0-9_.-]{1,80}", key) or not isinstance(data, dict):
        raise ValueError("Invalid key")
    if set(data) != {"type", "order_id"} or type(data["order_id"]) is not int or data["type"] not in (
            "channel.order", "channel.cancel", "document.issue", "document.cancel", "document.refund"):
        raise ValueError("Invalid event")
    with db:
        db.execute("BEGIN IMMEDIATE")
        order = db.execute("SELECT id,currency,minor FROM orders WHERE id=?", (data["order_id"],)).fetchone()
        if not order:
            raise ValueError("Order snapshot required")
        body = json.dumps({**data, "currency": order["currency"], "amount_minor": order["minor"]}, sort_keys=True)
        previous = db.execute("SELECT body FROM event WHERE id=?", (key,)).fetchone()
        if previous:
            if previous[0] != body:
                raise ValueError("Key conflict")
            return False
        if db.execute("SELECT 1 FROM event WHERE body=?", (body,)).fetchone():
            raise ValueError("Duplicate business event")
        db.execute("INSERT INTO event VALUES(?,?,'pending',0,0)", (key, body))
        return True


def deliver(key, body, now):
    url = urlsplit(os.environ["CM_ENDPOINT"])
    secret = os.environ["CM_SIGNING_SECRET"].encode()
    if url.scheme != "https" or not url.hostname or url.username or url.fragment or len(secret) < 32:
        raise ValueError("HTTPS endpoint and signing secret required")
    mac = hmac.new(secret, f"{now}.{key}.{body}".encode(), hashlib.sha256).hexdigest()
    conn = http.client.HTTPSConnection(url.hostname, url.port, timeout=8)
    try:
        conn.request("POST", (url.path or "/") + ("?" + url.query if url.query else ""), body.encode(),
                     {"Content-Type": "application/json", "Idempotency-Key": key,
                      "X-CM-Time": str(now), "X-CM-Signature": mac})
        return 200 <= conn.getresponse().status < 300
    finally:
        conn.close()


def work(db, send=deliver, now=None):
    now = int(time.time()) if now is None else now
    with db:
        db.execute("BEGIN IMMEDIATE")
        row = db.execute("""SELECT * FROM event WHERE state IN ('pending','leased')
                            AND due<=? ORDER BY due,rowid LIMIT 1""", (now,)).fetchone()
        if not row:
            return "idle"
        attempt = row["attempt"] + 1
        db.execute("UPDATE event SET state='leased',attempt=?,due=? WHERE id=?", (attempt, now+120, row["id"]))
    try:
        ok = send(row["id"], row["body"], now)
    except (OSError, http.client.HTTPException):
        ok = False
    state = "sent" if ok else "dead" if attempt >= 5 else "pending"
    with db:
        db.execute("UPDATE event SET state=?,due=? WHERE id=? AND attempt=?",
                   (state, now + 30 * 2**(attempt-1), row["id"], attempt))
    return state


QUERIES = {
    "products": "SELECT * FROM product ORDER BY id",
    "orders": "SELECT * FROM orders ORDER BY id",
    "events": "SELECT id,state,attempt,due FROM event ORDER BY rowid",
    "reports": """SELECT substr(created,1,7) AS month,currency,status,count(*) AS orders,
        sum(minor) AS snapshot_minor FROM orders GROUP BY month,currency,status ORDER BY month,currency,status"""
}
