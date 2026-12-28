"""Smoke test against the disposable Apache/XAMPP-style test container."""
from http.client import HTTPConnection
from urllib.parse import urljoin, urlsplit
import time

BASE = "http://127.0.0.1:8081/LaundryPro/"


def request(path, method="GET"):
    connection = HTTPConnection("127.0.0.1", 8081, timeout=5)
    try:
        connection.request(method, path)
        response = connection.getresponse()
        return response.status, response.getheader("Location"), response.read()
    finally:
        connection.close()


def target(path, location):
    assert location, f"Missing Location header for {path}"
    url = urlsplit(urljoin("http://127.0.0.1:8081" + path, location))
    assert url.hostname == "127.0.0.1", f"Unexpected redirect host: {location}"
    return url.path + ("?" + url.query if url.query else "")


root = urlsplit(BASE).path
for attempt in range(30):
    try:
        status, _, _ = request(root)
        if status != 503:
            break
    except OSError:
        pass
    time.sleep(1)
else:
    raise AssertionError("Apache did not respond")

for entry in (root, root + "index.php"):
    status, location, _ = request(entry)
    assert status == 302, (entry, status)
    public = target(entry, location)
    assert public == root + "public/index.php", public
    status, location, _ = request(public)
    assert status == 303, status
    login = target(public, location)
    assert login == root + "public/index.php?r=login", login
    status, _, body = request(login)
    assert status == 200 and b'name="phone"' in body, status

assert request(root, "HEAD")[0] == 302
assert request(root + "index.php", "POST")[0] == 405
assert request(root + "public/assets/customer.css")[0] == 200
assert request(root + "public/index.php?r=owner-login")[0] == 200

# All non-public project paths must be inaccessible, including existing files.
for private in ("app/", "app/bootstrap.php", "bin/", "database/",
                "database/schema.sql", "tests/", "tests/unit.php", "README.md",
                "config.example.php", "config.local.php", ".git/config",
                ".github/workflows/php.yml", ".gitignore"):
    status, _, _ = request(root + private)
    assert status in (403, 404), (private, status)

print("Apache root redirect, login, owner route, assets and private path protection passed.")
