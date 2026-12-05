"""Exercise the real application endpoints with isolated users and a disposable database."""
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

source = Path(__file__).resolve().parents[1]
php = os.environ.get("PHP", "php")
password = "fixture-password-only"

with tempfile.TemporaryDirectory() as temp:
    root = Path(temp)
    for folder in ["public_html", "private"]:
        shutil.copytree(source/folder, root/folder,
                        ignore=shutil.ignore_patterns("config.local.php", "*.db", "*.sqlite", "img"))
    db = sqlite3.connect(root/"fixture.sqlite")
    db.executescript((root/"private/schema.sqlite.sql").read_text())
    migration = (root/"private/migrations/dealer_workspace.sql").read_text()
    db.executescript(migration)
    db.executescript(migration)
    hashed = subprocess.check_output([php, "-r", "echo password_hash($argv[1],PASSWORD_DEFAULT);", password]).decode()
    db.execute("INSERT INTO users(name,email,role,password_hash) VALUES(?,?,?,?)",("Owner","owner@example.test","admin",hashed))
    db.execute("INSERT INTO parts(id,name,oem) VALUES('P1','Brake pad','OEM-1')")
    db.commit()
    (root/"private/config.local.php").write_text("<?php return ['jwt_secret'=>'local-workspace-fixture-key','db'=>['driver'=>'sqlite','sqlite'=>__DIR__.'/../fixture.sqlite']];")
    with socket.socket() as sock:
        sock.bind(("127.0.0.1",0))
        port = sock.getsockname()[1]
    base = f"http://127.0.0.1:{port}"
    server = subprocess.Popen([php,"-S",f"127.0.0.1:{port}","-t","public_html"],cwd=root,stderr=subprocess.DEVNULL)
    def call(path, body=None, token=None, expected=200):
        headers = {"Content-Type":"application/json"}
        if token:
            headers["Authorization"] = "Bearer "+token
        req = urllib.request.Request(base+"/api/index.php?r="+path,
                                     data=json.dumps(body).encode() if body is not None else None,headers=headers)
        try:
            resp = urllib.request.urlopen(req)
        except urllib.error.HTTPError as err:
            resp = err
        with resp:
            result = json.load(resp)
            assert resp.status == expected, (path,resp.status,result)
            return result
    def login(name):
        return call("auth/login",{"login":name+"@example.test","password":password})["token"]
    def overview(token):
        return call("workspace/overview",token=token)
    try:
        for _ in range(50):
            try:
                urllib.request.urlopen(base+"/workspace/").close()
                break
            except OSError:
                time.sleep(.05)
        owner = login("owner")
        leader = call("workspace/employee",{"role":"catalog","name":"Reviewer","email":"staff@example.test","password":password},owner)["id"]
        staff = login("staff")
        offer = {"part_id":"P1","cond":"OEM","stock":5,"price":"571.25"}
        dealers = []
        for name in ["north","south"]:
            call("workspace/apply",{"name":name,"city":"Pune","pickup":"Test pickup 411001","email":name+"@example.test","password":password})
            dealer = login(name)
            app = overview(dealer)["application"]
            call("workspace/submit",offer,dealer,403)
            call("workspace/dealer_review",{"id":app["user_id"],"decision":"approved"},owner)
            dealers.append(dealer)
        listing = call("workspace/submit",offer,dealers[0])["id"]
        assert not overview(dealers[1])["reviews"]
        assert not call("bootstrap")["catalog"]["parts"][0]["offers"]
        call("workspace/listing_review",{"id":listing,"decision":"approved"},dealers[0],403)
        call("workspace/listing_review",{"id":listing,"decision":"approved"},staff)
        call("workspace/listing_review",{"id":listing,"decision":"approved"},staff,409)
        published = call("bootstrap")["catalog"]["parts"][0]["offers"]
        assert len(published)==1 and published[0]["price"]==571.25 and published[0]["stock"]==5
        assert published[0]["seller"]==overview(dealers[0])["application"]["seller_id"]
        call("workspace/access",{"role":"dispatch","id":leader,"active":"1"},owner)
        assert "queue" in overview(staff) and "reviews" not in overview(staff)
        call("workspace/listing_review",{"id":listing,"decision":"approved"},staff,403)
        call("workspace/access",{"role":"dispatch","id":leader,"active":"0"},owner)
        call("workspace/overview",token=staff,expected=401)
        if os.environ.get("CHROMIUM"):
            from playwright.sync_api import sync_playwright
            with sync_playwright() as pw:
                browser = pw.chromium.launch(executable_path=os.environ["CHROMIUM"],args=["--no-sandbox"])
                def sign_in(name):
                    page=browser.new_page(viewport={"width":390,"height":844})
                    page.goto(base+"/workspace/")
                    f=page.locator('form[data-op="login"]')
                    f.locator('[name=email]').fill(name+"@example.test")
                    f.locator('[name=password]').fill(password)
                    f.get_by_role("button").click()
                    return page
                dealer_page=sign_in("south")
                f=dealer_page.locator('form[data-op="submit"]')
                f.locator('[name=price]').fill("812")
                f.locator('[name=stock]').fill("7")
                f.get_by_role("button").click()
                dealer_page.get_by_text("7 units",exact=False).wait_for()
                owner_page=sign_in("owner")
                owner_page.locator('form[data-op="listing_review"] button[value="approved"]').click()
                owner_page.locator('form[data-op="listing_review"]').wait_for(state="detached")
                assert any(o["price"]==812 for o in call("bootstrap")["catalog"]["parts"][0]["offers"])
                assert dealer_page.evaluate("document.documentElement.scrollWidth <= innerWidth")
                browser.close()
                print("PASS: isolated mobile browser sessions submit and approve a second dealer offer")
        print("PASS: employee provisioning and revocation, dealer applications and isolation, scoped review, one-time publication, storefront catalogue response")
    finally:
        server.terminate()
        server.wait()
