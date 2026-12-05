"""Exercise the PHP front controller against a disposable SQLite database."""
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
from urllib.error import HTTPError
from urllib.request import Request, urlopen

ROOT = Path(__file__).resolve().parents[1]


def exercise(url):
    def call(route, method="GET", body=None, token=None, expected=200):
        headers = {"Content-Type": "application/json"}
        if token:
            headers["Authorization"] = "Bearer " + token
        req = Request(url + route, data=json.dumps(body).encode() if body is not None else None,
                      headers=headers, method=method)
        try:
            res = urlopen(req)
        except HTTPError as error:
            res = error
        with res:
            result = json.load(res)
            assert res.status == expected, (route, res.status, result)
            return result

    def login(name):
        return call("auth/login", "POST", {"login": name + "@test.invalid", "password": "fixture-password-123"})["token"]

    owner = login("owner")
    buyer = login("buyer")
    employee = {"name": "Dispatch", "role": "dispatch", "email": "dispatch@test.invalid", "password": "fixture-password-123"}
    uid = call("admin/employees", "POST", employee, owner)["id"]
    dispatch = login("dispatch")
    call("admin/employees", token=dispatch, expected=403)
    call("admin/orders", token=buyer, expected=403)
    call("admin/orders", token=dispatch)
    parcel = {"seller_id": "s1", "courier": "Carrier A", "tracking_no": "TRACK-A"}
    call("admin/dispatch/2", "POST", parcel, dispatch, 409)
    call("admin/orders/2", "PUT", {"payment_status": "paid"}, owner, 409)
    assert call("admin/dispatch/1", "POST", parcel, dispatch)["order_status"] == "placed"
    call("admin/dispatch/1", "POST", parcel, dispatch)
    call("admin/dispatch/1", "POST", dict(parcel, tracking_no="OTHER"), dispatch, 409)
    call("admin/orders/1", "PUT", {"order_status": "cancelled"}, owner, 409)
    assert call("admin/dispatch/1", "POST", dict(parcel, seller_id="s2", tracking_no="TRACK-B"), dispatch)["order_status"] == "shipped"
    order = call("orders/FD-01", token=buyer)["order"]
    assert [(s["seller_id"], s["tracking_no"]) for s in order["shipments"]] == [("s1", "TRACK-A"), ("s2", "TRACK-B")]
    assert len(order["events"]) == 2
    assert call("admin/orders&q=TRACK-B", token=dispatch)["total"] == 1
    call("admin/employees", "PUT", {"id": uid, "role": "support", "active": True}, owner)
    call("admin/dispatch/1", "POST", parcel, dispatch, 403)
    call("admin/employees", "PUT", {"id": uid, "role": "support", "active": False}, owner)
    call("admin/orders", token=dispatch, expected=401)


def main():
    with tempfile.TemporaryDirectory() as tmp:
        app = Path(tmp)
        shutil.copytree(ROOT / "private", app / "private")
        shutil.copytree(ROOT / "public_html/api", app / "public_html/api")
        config = app / "private/config.php"
        config.rename(config.with_name("defaults.php"))
        config.write_text("<?php $c=require __DIR__.'/defaults.php'; $c['db']['driver']='sqlite'; "
                          "$c['db']['sqlite']=getenv('TEST_DB'); return $c;")
        dbfile = str(app / "fixture.sqlite")
        hashed = subprocess.check_output(["php", "-r", 'echo password_hash("fixture-password-123", PASSWORD_DEFAULT);']).decode()
        with sqlite3.connect(dbfile) as db:
            db.executescript((ROOT / "private/schema.sqlite.sql").read_text())
            db.executescript((ROOT / "private/upgrade-v5.sql").read_text())
            for name, role in [("owner", "admin"), ("buyer", "customer")]:
                db.execute("INSERT INTO users (name,email,role,password_hash) VALUES (?,?,?,?)",
                           (name, name + "@test.invalid", role, hashed))
            for oid, status in [(1, "paid"), (2, "pending")]:
                db.execute("INSERT INTO orders (id,order_no,user_id,payment_method,payment_status) VALUES (?,?,2,'razorpay',?)",
                           (oid, "FD-0" + str(oid), status))
                for seller in ["s1", "s2"]:
                    db.execute("INSERT INTO order_items(order_id,seller_id,price) VALUES (?,?,100)", (oid, seller))
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        host = "127.0.0.1:" + str(port)
        proc = subprocess.Popen(["php", "-S", host, "-t", str(app / "public_html")], env=dict(os.environ, TEST_DB=dbfile))
        try:
            for _ in range(80):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=.2):
                        break
                except OSError:
                    time.sleep(.05)
            exercise("http://" + host + "/api/index.php?r=")
            print("Admin operations integration checks passed")
        finally:
            proc.terminate()
            proc.wait()


if __name__ == "__main__":
    main()
