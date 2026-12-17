"""Smoke-test the local PHP router with an isolated database."""
import http.cookiejar
import json
import os
from pathlib import Path
import secrets
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

client = urllib.request.build_opener(
    urllib.request.ProxyHandler({}),
    urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
)


def request(path, status=200, body=None, token=""):
    headers = {"X-CSRF-Token": token, "Content-Type": "application/json"}
    data = None if body is None else json.dumps(body).encode()
    try:
        res = client.open(
            urllib.request.Request(base + path, data, headers), timeout=5
        )
    except urllib.error.HTTPError as err:
        res = err
    with res:
        raw = res.read()
        assert res.status == status, (path, res.status, status)
        return json.loads(raw) if res.headers.get_content_type() == "application/json" else raw


def test(directory):
    password = secrets.token_urlsafe(16)
    login = dict(email="test@example.test", password=password)
    signup = dict(login, name="Test Customer", confirm=password, terms=True, role="admin")
    request("/admin/dashboard.html", 401)
    request("/var/xp.sqlite", 404)
    request("/api/auth/register", 403, signup)
    token = request("/api/auth/me")["csrfToken"]
    created = request("/api/auth/register", 201, signup, token)
    assert created["user"]["role"] == "customer"
    request("/admin/dashboard.html", 403)
    token = created["csrfToken"]
    request("/api/auth/register", 409, signup, token)
    request("/api/auth/logout", 200, {}, token)
    session = request("/api/auth/me")
    assert session["user"] is None
    token = session["csrfToken"]
    request("/api/auth/login", 401, dict(login, password=password + "x"), token)
    assert request("/api/auth/login", 200, login, token)["user"] == created["user"]
    db = sqlite3.connect(Path(directory) / "xp.sqlite")
    with db:
        db.execute("UPDATE users SET role='admin' WHERE email=?", (login["email"],))
    db.close()
    for page in ["dashboard", "events", "bookings", "payments", "qr-scanner"]:
        assert b"adminSidebar" in request(f"/admin/{page}.html")


with tempfile.TemporaryDirectory() as directory:
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        address = "127.0.0.1:%d" % sock.getsockname()[1]
    base = "http://" + address
    server = subprocess.Popen(
        [os.getenv("PHP_BIN", "php"), "-S", address, "router.php"],
        cwd=Path(__file__).resolve().parents[1],
        env=dict(os.environ, XP_DATA_DIR=directory),
    )
    try:
        for attempt in range(50):
            try:
                request("/")
                break
            except urllib.error.URLError:
                time.sleep(0.1)
        test(directory)
        print("Authentication and admin checks passed")
    finally:
        server.terminate()
        server.wait()
