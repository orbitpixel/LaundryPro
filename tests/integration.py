"""Run against a fresh test database with the PHP built-in server running."""
import re
import urllib.parse
import urllib.request
import urllib.error
from http.cookiejar import CookieJar

BASE = "http://127.0.0.1:8000/index.php"
PASSWORD = "test-password-123"

def client():
    jar = CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)), jar

def request(browser, route, data=None, expected=200):
    url = BASE + "?" + urllib.parse.urlencode({"r":route.split("&",1)[0]})
    if "&" in route:
        url += "&" + route.split("&",1)[1]
    try:
        response = browser.open(url, data=None if data is None else urllib.parse.urlencode(data).encode())
    except urllib.error.HTTPError as err:
        response = err
    assert response.code == expected, (route, response.code, expected)
    return response.read().decode()

def csrf(html):
    return re.search(r'name="csrf" value="([a-f0-9]+)"',html).group(1)

def register(browser, number, name):
    token = csrf(request(browser,"register"))
    result = request(browser,"register",dict(csrf=token,name=name,phone=number,password=PASSWORD,confirm_password=PASSWORD,remember="1"))
    assert "Saved addresses" in result

def save(browser, address_id=None, **changes):
    route = "address-edit" + (f"&id={address_id}" if address_id else "")
    token = csrf(request(browser,route))
    address = dict(csrf=token,label="Home",address_line="10 Test Street",locality="Test Area",city="Pune",state="Maharashtra",postal_code="411001",landmark="")
    address.update(changes)
    return request(browser,route,address)

customer, jar = client()
register(customer,"9876543210","Test Customer")
assert any(c.name=="laundrypro_device" for c in jar)
result = save(customer)
assert "Address added" in result and "10 Test Street" in result
aid = re.search(r'address-edit(?:&amp;|&)id=(\d+)',result).group(1)
result = save(customer,aid,label="Work")
assert "Address updated" in result and "Work" in result
# An unauthenticated or differently authenticated customer must not edit it.
other, _ = client()
register(other,"9876543211","Other Customer")
request(other,f"address-edit&id={aid}",expected=404)
token = csrf(request(other,"addresses"))
request(other,"address-delete",dict(csrf=token,id=aid),expected=404)
request(customer,"admin",expected=403)
request(customer,"address-delete",dict(id=aid),expected=403)
# Simulate browser session removal while preserving the remembered-device cookie.
for c in list(jar):
    if c.name=="laundrypro_session":
        jar.clear(c.domain,c.path,c.name)
assert "Test Customer" in request(customer,"dashboard")
token = csrf(request(customer,"addresses"))
assert "Address deleted" in request(customer,"address-delete",dict(csrf=token,id=aid))
# Logout removes remembered sign-in.
token = csrf(request(customer,"dashboard"))
request(customer,"logout",dict(csrf=token))
assert not any(c.name=="laundrypro_device" for c in jar)
assert "Welcome back" in request(customer,"dashboard")
token = csrf(request(customer,"login"))
assert "Test Customer" in request(customer,"login",dict(csrf=token,phone="9876543210",password=PASSWORD))
owner, owner_jar = client()
token = csrf(request(owner,"owner-login"))
result=request(owner,"owner-login",dict(csrf=token,phone="9876543212",password=PASSWORD,remember="1"))
assert "Registered customers" in result and "Good to see you" in result
assert not any(c.name=="laundrypro_device" for c in owner_jar)
request(owner,"addresses",expected=403)
print("Registration, login, device restore, address CRUD, isolation, CSRF, owner roles and logout passed.")
