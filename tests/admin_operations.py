"""Exercise the PHP front controller against a disposable SQLite database."""
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import sys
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
    reviewer = login("catalogue")
    dealer = call("dealer/login","POST",{"email":"seller@test.invalid","password":"fixture-password-123"})["token"]
    offer = {"part_id":"P101","cond":"OEM","price":149,"stock":4}
    offer_id = call("dealer/offers","POST",offer,dealer)["offer_id"]
    cart = {"items":[{"pid":"P101","seller":"s1","cond":"OEM","qty":1}]}
    assert call("products&q=P101")["total"] == 0
    call("products/P101", expected=404)
    call("cart/validate","POST",cart,expected=409)
    decision = {"id":offer_id,"previous":"pending","status":"approved"}
    call("admin/catalogue-review","POST",decision,buyer,403)
    call("admin/catalogue-review","POST",decision,reviewer)
    call("admin/catalogue-review","POST",decision,reviewer,409)
    call("products/P101", expected=404)
    call("admin/sellers/s1","PUT",{"verified":1},owner)
    assert call("products/P101")["product"]["offers"][0]["price"] == 149
    assert len(call("shop/s1")["offers"]) == 1
    call("cart/validate","POST",cart)
    pause = {"id":offer_id,"previous":"approved","status":"paused"}
    call("admin/catalogue-review","POST",pause,reviewer,422)
    call("admin/catalogue-review","POST",dict(pause,reason="Check fitment"),reviewer)
    assert call("shop/s1")["offers"] == []
    call("cart/validate","POST",cart,expected=409)
    assert not any(p["id"]=="P101" for p in call("bootstrap")["catalog"]["parts"])
    csv = "part_id,cond,price,stock,eta,preorder,low_th\nP102,OEM,150,3,3,0,2"
    assert call("dealer/bulk_upload","POST",{"csv":csv},dealer)["created"] == 1
    assert call("admin/catalogue-review",token=reviewer)["offers"][0]["part_id"] == "P102"
    print("Dealer verification, offer review, visibility and basket checks passed")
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


def browser_check(host):
    from playwright.sync_api import sync_playwright
    with sync_playwright() as runner:
        browser = runner.chromium.launch(channel="chrome", args=["--no-sandbox"])
        page = browser.new_page()
        errors = []
        page.on("pageerror", lambda error: errors.append(str(error)))
        page.goto("http://" + host + "/admin/#/employees")
        page.locator("#liEmail").fill("owner@test.invalid")
        page.locator("#liPass").fill("fixture-password-123")
        page.locator("#lgBtn").click()
        form = page.locator("#newEmployee")
        form.locator("[name=name]").fill("Warehouse")
        form.locator("[name=email]").fill("warehouse@test.invalid")
        form.locator("[name=password]").fill("fixture-password-123")
        form.locator("[name=role]").select_option("dispatch")
        form.locator("button").click()
        page.get_by_role("cell", name="warehouse@test.invalid").wait_for()
        page.locator("[data-r=catalogue_review]").click()
        page.locator("[data-review=approved]").click()
        page.locator("#reviewStatus").select_option("approved")
        page.get_by_text("Brake part P102",exact=True).wait_for()
        assert page.request.get("http://"+host+"/api/products/P102").json()["product"]["offers"][0]["price"] == 150
        page.locator("[data-r=returns]").click()
        page.locator("#returnStatus").wait_for()
        page.locator("#btnLogout").click()
        page.locator("#liEmail").fill("warehouse@test.invalid")
        page.locator("#liPass").fill("fixture-password-123")
        page.locator("#lgBtn").click()
        page.locator("#oq").fill("FD-03")
        page.locator("#oGo").click()
        page.locator("button[data-view='FD-03']").click()
        for seller in ["s1","s2"]:
            parcel = page.locator(f"form[data-dispatch='{seller}']")
            parcel.locator("[name=courier]").fill("Parcel Co")
            parcel.locator("[name=tracking_no]").fill("BROWSER-" + seller)
            parcel.locator("button").click()
            page.locator(".modal").get_by_text("BROWSER-" + seller, exact=False).first.wait_for()
        assert not page.locator("[data-r=employees]").count()
        assert not errors, errors
        browser.close()
        print("Owner and dispatch browser journeys passed")


def main():
    with tempfile.TemporaryDirectory() as tmp:
        app = Path(tmp)
        shutil.copytree(ROOT / "private", app / "private")
        shutil.copytree(ROOT / "public_html/api", app / "public_html/api")
        shutil.copytree(ROOT / "public_html/admin", app / "public_html/admin")
        router = app / "router.php"
        router.write_text("""<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/api/') && $path !== '/api/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    require __DIR__.'/public_html/api/index.php';
    return true;
}
return false;
""")
        config = app / "private/config.php"
        config.rename(config.with_name("defaults.php"))
        config.write_text("<?php $c=require __DIR__.'/defaults.php'; $c['db']['driver']='sqlite'; "
                          "$c['db']['sqlite']=getenv('TEST_DB'); return $c;")
        dbfile = str(app / "fixture.sqlite")
        hashed = subprocess.check_output(["php", "-r", 'echo password_hash("fixture-password-123", PASSWORD_DEFAULT);']).decode()
        with sqlite3.connect(dbfile) as db:
            db.executescript((ROOT / "private/schema.sqlite.sql").read_text())
            db.executescript((ROOT / "private/upgrade-v5.sql").read_text())
            for name, role in [("owner", "admin"), ("buyer", "customer"), ("catalogue","catalogue")]:
                db.execute("INSERT INTO users (name,email,role,password_hash) VALUES (?,?,?,?)",
                           (name, name + "@test.invalid", role, hashed))
            db.execute("INSERT INTO sellers(id,name,email,password_hash) VALUES ('s1','Dealer One','seller@test.invalid',?)",(hashed,))
            for pid in ["P101","P102"]:
                db.execute("INSERT INTO parts(id,name,oem) VALUES (?,?,?)",(pid,"Brake part "+pid,pid))
            for oid, status in [(1, "paid"), (2, "pending"), (3, "paid")]:
                db.execute("INSERT INTO orders (id,order_no,user_id,payment_method,payment_status) VALUES (?,?,2,'razorpay',?)",
                           (oid, "FD-0" + str(oid), status))
                for seller in ["s1", "s2"]:
                    db.execute("INSERT INTO order_items(order_id,seller_id,price) VALUES (?,?,100)", (oid, seller))
        if os.getenv("ADMIN_TEST_MYSQL") == "1":
            import pymysql
            mysql = pymysql.connect(host="127.0.0.1", user="root", password="fixture", database="fixit_test")
            try:
                with sqlite3.connect(dbfile) as source, mysql.cursor() as dest:
                    for table in ["users","sellers","parts","orders","order_items"]:
                        rows = source.execute("SELECT * FROM " + table)
                        columns = [column[0] for column in rows.description]
                        names = ",".join("`" + col + "`" for col in columns)
                        placeholders = ",".join(["%s"] * len(columns))
                        dest.executemany(f"INSERT INTO {table} ({names}) VALUES ({placeholders})", rows.fetchall())
                mysql.commit()
            finally:
                mysql.close()
            config.write_text("<?php $c=require __DIR__.'/defaults.php'; "
                              "$c['db']=array_merge($c['db'],['driver'=>'mysql','host'=>'127.0.0.1',"
                              "'user'=>'root','pass'=>'fixture','name'=>'fixit_test']); return $c;")
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        host = "127.0.0.1:" + str(port)
        proc = subprocess.Popen(["php", "-S", host, "-t", str(app / "public_html"), str(router)], env=dict(os.environ, TEST_DB=dbfile))
        try:
            for _ in range(80):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=.2):
                        break
                except OSError:
                    time.sleep(.05)
            exercise("http://" + host + "/api/index.php?r=")
            print("Admin operations integration checks passed")
            if "--browser" in sys.argv:
                browser_check(host)
        finally:
            proc.terminate()
            proc.wait()


if __name__ == "__main__":
    main()
