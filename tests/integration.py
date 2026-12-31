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

# Phase 2: exercise catalogue management and effective customer visibility.
def option_id(html, label):
    escaped = re.escape(label)
    return re.search(r'<option value="(\d+)"[^>]*>'+escaped+r'</option>',html).group(1)

def entry_edit(section, entry_id=None):
    return f"catalog-edit&section={section}" + (f"&id={entry_id}" if entry_id else "")

def catalog_submit(section, values, entry_id=None):
    route = entry_edit(section,entry_id)
    token = csrf(request(owner,route))
    return request(owner,route,dict(csrf=token,**values))

def entry_id_from_row(html, name, section):
    row = next(r for r in re.findall(r'<tr>.*?</tr>',html,flags=re.S) if re.search(r'>\s*'+re.escape(name)+r'\s*</th>',r))
    return re.search(r'catalog-edit&amp;section='+section+r'&amp;id=(\d+)',row).group(1)

request(customer,"catalog&section=categories",expected=403)
request(customer,"catalog-edit&section=prices",expected=403)
request(customer,"catalog-edit&section=categories",dict(csrf=csrf(request(customer,"dashboard")),name="Forbidden",is_active="1"),expected=403)
request(owner,"price-list",expected=403)
request(owner,"catalog&section=not-a-table",expected=404)
request(owner,"catalog-edit&section=categories",dict(name="Missing CSRF",is_active="1"),expected=403)
assert "No rates available yet" in request(customer,"price-list")
# Test preloaded items are present but are not assigned unapproved prices.
assert "Saree" in request(owner,"catalog&section=items")
assert "Wash &amp; Fold" in request(owner,"catalog&section=services")
assert "Catalogue entry added" in catalog_submit("categories",dict(name="Test category",is_active="1"))
assert "already exists" in catalog_submit("categories",dict(name="Test category",is_active="1"))
category_id = entry_id_from_row(request(owner,"catalog&section=categories"),"Test category","categories")
assert "Catalogue entry added" in catalog_submit("items",dict(name="Test garment",category_id=category_id,is_active="1"))
assert "Catalogue entry added" in catalog_submit("services",dict(name="Test service",is_active="1"))
form = request(owner,entry_edit("prices"))
item_id = option_id(form,"Test category / Test garment")
service_id = option_id(form,"Test service")
data = dict(item_id=item_id,service_id=service_id,amount="35.50",is_active="1")
assert "valid non-negative INR amount" in catalog_submit("prices",dict(data,amount="-1"))
assert "valid non-negative INR amount" in catalog_submit("prices",dict(data,amount="1.234"))
assert "Catalogue entry added" in catalog_submit("prices",data)
assert "already exists" in catalog_submit("prices",data)
result=request(customer,"price-list")
assert "Test garment" in result and "Test service" in result and "35.50" in result
# Existing price pair is immutable during edit; amount and availability are editable.
price_rows=request(owner,"catalog&section=prices")
price_id=re.search(r'catalog-edit&amp;section=prices&amp;id=(\d+)',price_rows).group(1)
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="42.25",is_active="1",item_id="99999",service_id="99999"),price_id)
assert "42.25" in request(customer,"price-list")
assert "Catalogue entry updated" in catalog_submit("categories",dict(name="Test category",is_active="0"),category_id)
assert "Test garment" not in request(customer,"price-list")
assert "Parent inactive" in request(owner,"catalog&section=prices")
assert "Catalogue entry updated" in catalog_submit("categories",dict(name="Test category",is_active="1"),category_id)
assert "Test garment" in request(customer,"price-list")
assert "Catalogue entry updated" in catalog_submit("services",dict(name="Test service",is_active="0"),service_id)
assert "Test garment" not in request(customer,"price-list")
assert "Catalogue entry updated" in catalog_submit("services",dict(name="Test service",is_active="1"),service_id)
assert "Catalogue entry updated" in catalog_submit("items",dict(name="Test garment",category_id=category_id,is_active="0"),item_id)
assert "Test garment" not in request(customer,"price-list")
assert "Catalogue entry updated" in catalog_submit("items",dict(name="Test garment",category_id=category_id,is_active="1"),item_id)
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="42.25",is_active="0"),price_id)
assert "Test garment" not in request(customer,"price-list")
assert "Inactive" in request(owner,"catalog&section=prices")
assert "Test Customer" in request(customer,"dashboard")
assert "Saved addresses" in request(customer,"addresses")
print("Catalogue CRUD, price validation, duplicate prevention, role/CSRF protection and visibility checks passed.")

# Phase 3: bookings, immutable snapshots and customer/owner access.
request(owner,"book-pickup",expected=403)
request(customer,"book-pickup",dict(),expected=403)
assert "Add a pickup address" in request(customer,"book-pickup")
assert "No laundry rates available yet" in request(customer,"book-pickup")
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="42.25",is_active="1"),price_id)
booking_address = save(customer,label="42 Pickup",address_line="42 Pickup Avenue",landmark="Near test park")
booking_address_id = re.search(r'address-edit(?:&amp;|&)id=(\d+)',booking_address).group(1)
other_address = save(other,label="Other Home",address_line="99 Other Street")
other_address_id = re.search(r'address-edit(?:&amp;|&)id=(\d+)',other_address).group(1)
def booking_data(html,**changes):
    data = dict(csrf=csrf(html),booking_token=re.search(r'name="booking_token" value="([a-f0-9]+)"',html).group(1),
        address_id=booking_address_id,pickup_date=re.search(r'id="pickup_date" name="pickup_date" type="date" min="([0-9-]+)"',html).group(1),
        pickup_slot="morning",notes="Please ring the bell",form_end="1")
    data[f"quantity[{price_id}]"]="3"
    data.update(changes)
    return data
form = request(customer,"book-pickup")
assert "Test garment" in form and "42.25" in form
assert "Select at least one laundry item" in request(customer,"book-pickup",booking_data(form,**{f"quantity[{price_id}]":"0"}))
form = request(customer,"book-pickup")
assert "whole quantities" in request(customer,"book-pickup",booking_data(form,**{f"quantity[{price_id}]":"100"}))
form = request(customer,"book-pickup")
assert "pickup date" in request(customer,"book-pickup",booking_data(form,pickup_date="2000-01-01"))
form = request(customer,"book-pickup")
assert "belonging to your account" in request(customer,"book-pickup",booking_data(form,address_id=other_address_id))
form = request(customer,"book-pickup")
assert "no longer available" in request(customer,"book-pickup",booking_data(form,**{f"quantity[{price_id}]":"0","quantity[999999]":"1"}))
# Price changes after the quote must require customer review rather than charging a surprise amount.
form = request(customer,"book-pickup")
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="45.50",is_active="1"),price_id)
response=request(customer,"book-pickup",booking_data(form))
assert "selected price or catalogue entry has changed" in response
assert "You have no orders yet" in request(customer,"orders")
# Submit renewed quote, ignoring forged client total and verifying exact server price.
data=booking_data(response,total_amount="0.01")
result=request(customer,"book-pickup",data)
assert "Pickup requested successfully" in result and "136.50" in result and "42 Pickup Avenue" in result
assert "3 garments" in result and "45.50" in result and "Please ring the bell" in result
ref=re.search(r'LP-(\d+)',result).group(0)
order_id=int(ref.split("-")[1])
# Replaying exactly the same token returns the same order.
result=request(customer,"book-pickup",data)
assert ref in result and "136.50" in result
history=request(customer,"orders")
assert history.count(ref)==1
assert ref in request(owner,"orders")
assert "Test Customer" in request(owner,f"order-detail&id={order_id}")
assert ref not in request(other,"orders")
request(other,f"order-detail&id={order_id}",expected=404)
request(customer,f"order-detail&id={order_id}",dict(csrf=csrf(request(customer,"orders"))),expected=405)
# Snapshot is independent of later price, name and address revisions/deletion.
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="99.99",is_active="1"),price_id)
assert "Catalogue entry updated" in catalog_submit("items",dict(name="Renamed garment",category_id=category_id,is_active="1"),item_id)
assert "Address updated" in save(customer,booking_address_id,label="New Address",address_line="10 New Road")
token=csrf(request(customer,"addresses"))
assert "Address deleted" in request(customer,"address-delete",dict(csrf=token,id=booking_address_id))
result=request(customer,f"order-detail&id={order_id}")
assert "42 Pickup Avenue" in result and "Test garment" in result and "136.50" in result and "99.99" not in result
print("Booking validation, stale-price rejection, server totals, replay prevention, order access and snapshots passed.")

# UI refresh: roles load separate visual layouts without changing permissions.
owner_html = request(owner,"admin")
assert 'class="owner-app"' in owner_html and 'id="owner-sidebar"' in owner_html
assert "/assets/admin.css" in owner_html and "Plus+Jakarta+Sans" in owner_html
assert "/assets/customer.css" not in owner_html and 'class="customer-nav"' not in owner_html
assert "Registered customers" in owner_html and "Recent pickup requests" in owner_html
assert ref in owner_html and "Catalogue overview" in owner_html
assert 'owner-nav-link is-active' in owner_html and 'aria-current="page"' in owner_html
owner_order_html = request(owner,"orders")
assert 'owner-requests-table' in owner_order_html and ref in owner_order_html
owner_catalog_html = request(owner,"catalog&section=prices")
assert 'owner-app' in owner_catalog_html and 'owner-nav-link is-active' in owner_catalog_html
for route in ("dashboard","addresses","address-edit","price-list","book-pickup","orders",f"order-detail&id={order_id}"):
    html = request(customer,route)
    assert 'class="customer-app"' in html and "/assets/customer.css" in html
    assert 'class="customer-nav"' in html
    assert "/assets/admin.css" not in html and "Plus+Jakarta+Sans" in html
    assert 'id="owner-sidebar"' not in html
guest, _ = client()
assert 'class="customer-app"' in request(guest,"login")
assert 'class="customer-app"' in request(guest,"register")
admin_login = request(guest,"owner-login")
assert 'class="owner-auth"' in admin_login and "/assets/admin.css" in admin_login
assert 'id="owner-sidebar"' not in admin_login
print("Owner/customer theme separation, admin tables and navigation markup passed.")

# Phase 4: verified payment decisions, server-owned order status and QR snapshots.
import html as html_lib
import base64
def order_detail(browser, oid):
    return request(browser,f"order-detail&id={oid}")
def action(browser, oid, name, expected=200, **values):
    token=csrf(request(browser,"orders"))
    return request(browser,"order-action",dict(csrf=token,id=oid,action=name,**values),expected)
def status(browser, oid, current, next_status, **values):
    return action(browser,oid,"status",current=current,next=next_status,**values)
def configure_upi(vpa, name, enabled="1"):
    return request(owner,"payment-settings",dict(csrf=csrf(request(owner,"payment-settings")),upi_enabled=enabled,upi_id=vpa,payee_name=name))
def make_order(browser, address_id):
    form=request(browser,"book-pickup")
    result=request(browser,"book-pickup",booking_data(form,address_id=address_id))
    assert "Pickup requested successfully" in result
    return int(re.search(r"LP-(\d+)",result).group(1))

request(customer,"payment-settings",expected=403)
request(customer,"payment-settings",dict(csrf=csrf(request(customer,"dashboard")),upi_id="forbidden@bank",payee_name="Forbidden",upi_enabled="1"),expected=403)
assert "Invalid UPI payment details" in configure_upi("not-a-vpa","Test Laundry")
assert "Select payment method" in order_detail(customer,order_id)
assert 'value="upi"' not in order_detail(customer,order_id)
assert "UPI is not available" in action(customer,order_id,"select",method="upi")
assert "Payment settings saved" in configure_upi("test.laundry@bank","Test Laundry")
assert 'value="upi"' in order_detail(customer,order_id)
request(customer,"order-action",dict(id=order_id,action="select",method="upi"),expected=403)
request(customer,"order-action",expected=405)
action(other,order_id,"select",expected=404,method="cash")
action(customer,order_id,"status",expected=403,current="placed",next="confirmed")
action(owner,order_id,"select",expected=403,method="cash")
assert "Payment method selected" in action(customer,order_id,"select",method="upi",amount="0.01")
assert "already selected" in action(customer,order_id,"select",method="cash")
assert "Wait until the owner confirms" in action(customer,order_id,"submit",utr="123456789012")
assert "this transition is not allowed" in status(owner,order_id,"placed","processing")
assert "Order status updated" in status(owner,order_id,"placed","confirmed")
assert "this transition is not allowed" in status(owner,order_id,"placed","confirmed")
result=order_detail(customer,order_id)
assert "Pickup confirmed" in result and 'class="payment-qr"' in result and "₹136.50" in result
uri=html_lib.unescape(re.search(r'href="(upi://pay\?[^"]+)"',result).group(1))
query=urllib.parse.parse_qs(urllib.parse.urlsplit(uri).query)
assert query=={"pa":["test.laundry@bank"],"pn":["Test Laundry"],"am":["136.50"],"cu":["INR"],"tn":[ref]}
svg=base64.b64decode(re.search(r'src="data:image/svg\+xml;base64,([A-Za-z0-9+/=]+)"',result).group(1)).decode()
assert 'viewBox="0 0 65 65"' in svg and '<path fill="#000"' in svg
assert "Payment settings saved" in configure_upi("new.laundry@bank","New Laundry")
assert "test.laundry@bank" in order_detail(customer,order_id)
assert "new.laundry@bank" not in order_detail(customer,order_id)
assert "Enter the 12-digit" in action(customer,order_id,"submit",utr="123")
assert "Reference submitted" in action(customer,order_id,"submit",utr="123456789012")
assert "Awaiting verification" in order_detail(customer,order_id)
assert 'class="payment-qr"' not in order_detail(customer,order_id)
assert ref in request(owner,"orders&payment=pending")
action(customer,order_id,"verify",expected=403,method="upi",utr="123456789012",confirm="1")
assert "cannot be cancelled" in status(owner,order_id,"confirmed","cancelled",reason="Test",confirm="1")
assert "Only the matching unpaid" in action(owner,order_id,"reset",method="upi",reason="Test",confirm="1")
assert "Confirm that you received" in action(owner,order_id,"verify",method="upi",utr="123456789012")
assert "payment details have changed" in action(owner,order_id,"verify",method="upi",utr="111111111111",confirm="1")
assert "Reference rejected" in action(owner,order_id,"reject",utr="123456789012",reason="Reference not credited")
assert "Reference not credited" in order_detail(customer,order_id)
assert "Reference submitted" in action(customer,order_id,"submit",utr="123456789013")
assert "Payment verified" in action(owner,order_id,"verify",method="upi",utr="123456789013",confirm="1",amount="0.01")
assert "already verified" in action(owner,order_id,"verify",method="upi",utr="123456789013",confirm="1")
assert "owner has verified receipt" in order_detail(customer,order_id)
assert ref in request(owner,"orders&payment=paid")
assert ref not in request(owner,"orders&payment=pending")
for old,new in [("confirmed","collected"),("collected","processing"),("processing","ready"),("ready","delivered")]:
    assert "Order status updated" in status(owner,order_id,old,new)
assert 'aria-current="step"' in order_detail(customer,order_id) and "Delivered" in order_detail(customer,order_id)
assert "Activity log" in order_detail(owner,order_id)
assert "UPI reference rejected" in order_detail(owner,order_id)
assert "136.50" in request(owner,"admin")
# A second customer's UPI payment cannot reuse the previously verified reference.
second=make_order(other,other_address_id)
second_ref=f"LP-{second:06d}"
assert "Payment method selected" in action(other,second,"select",method="upi")
assert "Order status updated" in status(owner,second,"placed","confirmed")
assert "new.laundry@bank" in order_detail(other,second)
assert "already assigned" in action(other,second,"submit",utr="123456789013")
assert "Confirm no payment was received" in action(owner,second,"reset",method="upi",reason="Test")
assert "Unpaid method reset" in action(owner,second,"reset",method="upi",reason="No funds, requested cash",confirm="1")
assert "Payment method selected" in action(other,second,"select",method="cash")
for old,new in [("confirmed","collected"),("collected","processing"),("processing","ready")]:
    assert "Order status updated" in status(owner,second,old,new)
assert "Verify the full payment" in status(owner,second,"ready","delivered")
assert "Confirm that you received" in action(owner,second,"verify",method="cash")
assert "Payment verified" in action(owner,second,"verify",method="cash",confirm="1")
assert "Order status updated" in status(owner,second,"ready","delivered")
assert second_ref in request(owner,"orders&payment=paid")
assert "No matching payments" in request(owner,"orders&payment=pending")
assert "436.47" in request(owner,"admin") # 136.50 + 3 × 99.99
# Cancellation only before collection, only when no verified or pending payment exists.
cancelled=make_order(other,other_address_id)
assert "Enter a cancellation reason" in status(owner,cancelled,"placed","cancelled",reason="Unavailable")
assert "Order status updated" in status(owner,cancelled,"placed","cancelled",reason="Unavailable",confirm="1")
assert "This order is cancelled" in order_detail(other,cancelled)
assert "Payment is not required" in action(other,cancelled,"select",method="cash")
assert "this transition is not allowed" in status(owner,cancelled,"cancelled","confirmed")
assert f"LP-{cancelled:06d}" not in request(owner,"orders&payment=unpaid")
# Explicit zero-price orders require no payment and may be delivered normally.
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="0.00",is_active="1"),price_id)
free_order=make_order(other,other_address_id)
assert "No charge" in order_detail(other,free_order)
assert "Payment is not required" in action(other,free_order,"select",method="cash")
for old,new in [("placed","confirmed"),("confirmed","collected"),("collected","processing"),("processing","ready"),("ready","delivered")]:
    assert "Order status updated" in status(owner,free_order,old,new)
assert "Catalogue entry updated" in catalog_submit("prices",dict(amount="99.99",is_active="1"),price_id)
print("Phase 4: migrations, roles, CSRF, immutable QR amount/payee, UTR deduplication, manual verification, reset, state transitions, cancellation, free orders and dashboard totals passed.")

# Phase 5: upgrade an existing Phase 4 test dataset, without resetting any orders or payments.
import os
import subprocess
from pathlib import Path

def test_db_sql(sql=None, migration=False):
    # This migration harness is deliberately restricted to the disposable CI database.
    assert os.environ.get("LP_DB_NAME")=="laundrypro_test", "Do not run this harness on a live database"
    env=os.environ.copy()
    env["MYSQL_PWD"]=env["LP_DB_PASSWORD"]
    args=["mysql","-h",env["LP_DB_HOST"],"-P",env.get("LP_DB_PORT","3306"),"-u",env["LP_DB_USER"],"--batch","--skip-column-names",env["LP_DB_NAME"]]
    if migration:
        script=Path(__file__).resolve().parent.parent/"database/migrations"/("005_billing.sql" if migration is True else migration)
        subprocess.run(args,input=script.read_bytes(),env=env,check=True)
    else:
        return subprocess.check_output(args+["-e",sql],env=env,text=True).strip()

upgrade=os.environ.get("LP_TEST_APPLY_BILLING_MIGRATION")=="1"
if upgrade:
    request(owner,"billing-settings",expected=503)
    old_counts="SELECT (SELECT COUNT(*) FROM users),(SELECT COUNT(*) FROM addresses),(SELECT COUNT(*) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_payments),(SELECT COUNT(*) FROM laundry_order_events)"
    before=test_db_sql(old_counts)
    test_db_sql(migration=True)
    test_db_sql(migration=True)
    assert before==test_db_sql(old_counts),"Additive billing migration modified earlier data"
    assert "136.50" in order_detail(customer,order_id)

def billing_settings_post(name="Test Laundry & Care",address="10 Laundry Road\nPune, Maharashtra 411001",phone="+91 98765 43212",email="billing@example.com"):
    return request(owner,"billing-settings",dict(csrf=csrf(request(owner,"billing-settings")),business_name=name,business_address=address,business_phone=phone,business_email=email))

def issue(browser, oid, expected=200):
    return request(browser,"billing-issue",dict(csrf=csrf(request(browser,"orders")),id=oid),expected)

def document(browser, oid, doc_type, expected=200):
    return request(browser,f"billing-document&id={oid}&type={doc_type}",expected=expected)

def paper(html):
    return re.search(r'<article class="billing-paper".*?</article>',html,re.S).group(0)

request(customer,"billing-settings",expected=403)
request(customer,"billing-documents",expected=403)
request(customer,"billing-issue",dict(csrf=csrf(request(customer,"orders")),id=order_id),expected=403)
request(owner,"billing-issue",expected=405)
request(owner,"billing-issue",dict(id=order_id),expected=403)
request(owner,"billing-issue",dict(csrf=csrf(request(owner,"orders")),id="999999999"),expected=404)
assert "Save your business details" in issue(owner,order_id)
document(customer,order_id,"invoice",404)
document(customer,order_id,"receipt",404)
assert "Enter a business name" in billing_settings_post(name="",phone="invalid")
assert "Enter a valid business email" in billing_settings_post(email="invalid")
# Before a trading name is saved, public pages and PWA use the default.
manifest_guest, manifest_jar=client()
assert "LaundryPro" in request(manifest_guest,"manifest")
assert not any(c.name=="laundrypro_session" for c in manifest_jar)
assert "LaundryPro" in request(guest,"login")
assert "Application developed by" in request(guest,"login")
assert "Paper Mug Lab" in request(guest,"owner-login")
assert "Business details saved" in billing_settings_post()
# All roles use the saved trading name; manifests contain no contact or billing data.
import json
for browser,route in [(guest,"login"),(guest,"owner-login"),(customer,"dashboard"),(owner,"admin")]:
    branded=request(browser,route)
    assert 'data-app-name="Test Laundry &amp; Care"' in branded
    assert 'Test Laundry &amp; Care</title>' in branded
    assert 'Application developed by <a href="https://papermuglab.com/"' in branded
brand_manifest=json.loads(request(manifest_guest,"manifest"))
assert brand_manifest["name"]==brand_manifest["short_name"]=="Test Laundry & Care"
assert set(brand_manifest)=={"id","name","short_name","description","start_url","scope","display","background_color","theme_color","icons"}
assert brand_manifest["id"]=="./" and brand_manifest["scope"]=="./"
request(guest,"manifest",dict(),expected=405)

assert "Needs issuance" in request(owner,"billing-documents&filter=missing")
assert "Invoice and receipt issued" in issue(owner,order_id)
invoice_number=f"INV-LP-{order_id:06d}"
receipt_number=f"RCP-LP-{order_id:06d}"
invoice=paper(document(customer,order_id,"invoice"))
receipt=paper(document(customer,order_id,"receipt"))
assert invoice_number in invoice and "136.50" in invoice and "Test garment" in invoice and "45.50" in invoice
assert "42 Pickup Avenue" in invoice and "Test Customer" in invoice and "Test Laundry &amp; Care" in invoice
# The saved nickname (even when it is a prefix of the street) is not a postal line.
def pickup_lines(document_html):
    block=re.search(r'<p class="billing-pickup-address">(.*?)</p>',document_html,re.S).group(1)
    return [html_lib.unescape(line) for line in re.findall(r'<span class="d-block">(.*?)</span>',block,re.S)]
expected_pickup=["42 Pickup Avenue","Test Area","Pune, Maharashtra - 411001","Near test park"]
assert pickup_lines(invoice)==expected_pickup
assert pickup_lines(receipt)==expected_pickup
assert pickup_lines(paper(document(owner,order_id,"invoice")))==expected_pickup
assert pickup_lines(paper(document(owner,order_id,"receipt")))==expected_pickup
if upgrade:
    # The presentation fix must not rewrite a historical invoice snapshot.
    saved_snapshot=json.loads(test_db_sql(f"SELECT order_snapshot FROM laundry_invoices WHERE order_id={order_id}"))
    assert saved_snapshot["address"]==["42 Pickup",*expected_pickup]
    assert pickup_lines(paper(document(customer,order_id,"invoice")))==expected_pickup
    assert saved_snapshot==json.loads(test_db_sql(f"SELECT order_snapshot FROM laundry_invoices WHERE order_id={order_id}"))

assert "99.99" not in invoice and "10 New Road" not in invoice
assert "Service invoice" in invoice and "not a GST tax invoice" in invoice
assert receipt_number in receipt and invoice_number in receipt and "136.50" in receipt and "123456789013" in receipt
assert "UPI" in receipt and "Received and verified by laundry owner" in receipt
assert invoice_number in paper(document(owner,order_id,"invoice"))
assert receipt_number in paper(document(owner,order_id,"receipt"))
document(other,order_id,"invoice",404)
document(other,order_id,"receipt",404)
document(customer,order_id,"unknown",404)
document(customer,999999999,"invoice",404)
request(customer,f"billing-document&id={order_id}&type=invoice",dict(csrf=csrf(request(customer,"orders"))),expected=405)
assert "Available documents are already issued" in issue(owner,order_id)
assert invoice==paper(document(customer,order_id,"invoice"))
assert receipt==paper(document(customer,order_id,"receipt"))
assert "Business details saved" in billing_settings_post(name="Updated Laundry",address="99 Newly Updated Street")
assert json.loads(request(manifest_guest,"manifest"))["name"]=="Updated Laundry"
assert 'data-app-name="Updated Laundry"' in request(customer,"dashboard")
assert 'data-app-name="Updated Laundry"' in request(owner,"admin")

assert invoice==paper(document(customer,order_id,"invoice")),"Issued invoice changed with business details"
assert receipt==paper(document(customer,order_id,"receipt")),"Issued receipt changed with business details"
assert "Invoice and receipt issued" in issue(owner,second)
cash_receipt=paper(document(other,second,"receipt"))
assert "Cash" in cash_receipt and "299.97" in cash_receipt and "Updated Laundry" in cash_receipt and "UPI reference" not in cash_receipt
assert "Invoice issued" in issue(owner,free_order)
assert "₹0.00" in paper(document(other,free_order,"invoice"))
document(other,free_order,"receipt",404)
assert "Confirm a non-cancelled pickup" in issue(owner,cancelled)
document(other,cancelled,"invoice",404)
# A new confirmed order generates an invoice automatically, and only paid orders get receipts.
new_bill=make_order(other,other_address_id)
assert "Confirm a non-cancelled pickup" in issue(owner,new_bill)
document(other,new_bill,"invoice",404)
assert "Payment method selected" in action(other,new_bill,"select",method="cash")
assert "Order status updated" in status(owner,new_bill,"placed","confirmed")
assert "Updated Laundry" in paper(document(other,new_bill,"invoice"))
document(other,new_bill,"receipt",404)
assert "Business details saved" in billing_settings_post(name="Changed After Confirmation",address="12 New Office")
assert "Confirm that you received" in action(owner,new_bill,"verify",method="cash")
document(other,new_bill,"receipt",404)
assert "Payment verified" in action(owner,new_bill,"verify",method="cash",confirm="1")
assert "Verified payment receipt" in order_detail(other,new_bill)
assert "Cash" in paper(document(other,new_bill,"receipt"))
assert "Updated Laundry" in paper(document(other,new_bill,"receipt"))
assert "Changed After Confirmation" not in paper(document(other,new_bill,"receipt"))
assert "Business details saved" in billing_settings_post(name="Updated Laundry",address="99 Newly Updated Street")
assert json.loads(request(manifest_guest,"manifest"))["name"]=="Updated Laundry"
assert 'data-app-name="Updated Laundry"' in request(customer,"dashboard")
assert 'data-app-name="Updated Laundry"' in request(owner,"admin")

# An issued invoice is retained and visibly voided on an eligible cancellation.
void_order=make_order(other,other_address_id)
assert "Order status updated" in status(owner,void_order,"placed","confirmed")
void_number=f"INV-LP-{void_order:06d}"
assert void_number in paper(document(other,void_order,"invoice"))
assert "Order status updated" in status(owner,void_order,"confirmed","cancelled",reason="Customer requested cancellation",confirm="1")
void_document=paper(document(other,void_order,"invoice"))
assert "VOID — order cancelled" in void_document and "Customer requested cancellation" in void_document and void_number in void_document
assert "not payable" in void_document
document(other,void_order,"receipt",404)
assert void_number in request(owner,"billing-documents&filter=void")
assert receipt_number in request(owner,"billing-documents&filter=receipts")
assert "Service invoice issued" in order_detail(owner,new_bill)
assert "Payment receipt issued" in order_detail(owner,new_bill)
assert "Service invoice voided" in order_detail(owner,void_order)
if upgrade:
    document_counts="SELECT (SELECT COUNT(*) FROM laundry_invoices),(SELECT COUNT(*) FROM laundry_receipts),(SELECT COUNT(*) FROM laundry_invoices WHERE voided_at IS NOT NULL)"
    before=test_db_sql(document_counts)
    test_db_sql(migration=True)
    assert before==test_db_sql(document_counts),"Reapplying billing migration changed documents"
    assert invoice==paper(document(customer,order_id,"invoice"))
print("Phase 5: existing-data upgrade, settings, account/CSRF isolation, immutable invoice and receipt snapshots, idempotent issuance, payment verification, zero-charge and void cases passed.")

# Phase 6: reporting authorization, valid ranges, exact totals, CSV and timezone boundaries.
import csv
import io
from decimal import Decimal

def report_page(browser, from_date=None, to_date=None, expected=200):
    route="reports"
    if from_date is not None:
        route += f"&preset=custom&from={from_date}&to={to_date}"
    return request(browser,route,expected=expected)

def metric(html, key):
    return html_lib.unescape(re.search(r'data-report-metric="'+re.escape(key)+r'">([^<]+)',html).group(1))

def csv_report(browser, kind, from_date, to_date, expected=200):
    route=f"reports-export&type={kind}&preset=custom&from={from_date}&to={to_date}"
    if expected!=200:
        return request(browser,route,expected=expected)
    url=BASE+"?"+route.replace("reports-export","r=reports-export",1)
    response=browser.open(url)
    assert response.code==200 and response.headers.get_content_type()=="text/csv"
    assert f'laundrypro-{kind}-{from_date}-to-{to_date}.csv' in response.headers["Content-Disposition"]
    raw=response.read()
    assert raw.startswith(b"\xef\xbb\xbf"),"CSV should be UTF-8 with BOM"
    return list(csv.DictReader(io.StringIO(raw.decode("utf-8-sig"))))

request(customer,"reports",expected=403)
request(customer,"reports-export&type=orders&preset=today",expected=403)
request(guest,"reports") # Not signed in: redirected to owner login.
assert "Owner sign in" in request(guest,"reports") or "owner" in request(guest,"reports").lower()
request(owner,"reports",dict(csrf=csrf(request(owner,"admin"))),expected=405)
request(owner,"reports-export&type=orders&preset=today",dict(csrf=csrf(request(owner,"admin"))),expected=405)
assert "valid dates" in report_page(owner,"2024-02-30","2024-03-01",400)
assert "valid dates" in report_page(owner,"2024-06-15","2024-06-14",400)
assert "366 days or fewer" in report_page(owner,"2024-01-01","2025-01-01",400)
assert "valid dates" in request(owner,"reports&preset=custom&from%5B%5D=2024-06-15&to=2024-06-16",expected=400)
request(owner,"reports&preset=invalid",expected=400)
request(owner,"reports-export&type=invalid&preset=today",expected=404)
csv_report(owner,"orders","2024-02-30","2024-03-01",400)
assert "Reports &amp; analytics" in report_page(owner)
assert "Verified collections" in report_page(owner)
assert "reports.css" not in request(customer,"dashboard")
assert "reports.js" not in request(customer,"dashboard")

# On the disposable CI database only, build a known reporting cohort through
# normal booking/payment actions, then move its timestamps to historical UTC
# boundaries. All production report routes are read-only.
if upgrade:
    historical_paid=make_order(other,other_address_id)
    assert "Payment method selected" in action(other,historical_paid,"select",method="cash")
    assert "Order status updated" in status(owner,historical_paid,"placed","confirmed")
    assert "Payment verified" in action(owner,historical_paid,"verify",method="cash",confirm="1")
    for old,new in [("confirmed","collected"),("collected","processing"),("processing","ready"),("ready","delivered")]:
        assert "Order status updated" in status(owner,historical_paid,old,new)

    pending=make_order(other,other_address_id)
    assert "Payment method selected" in action(other,pending,"select",method="upi")
    assert "Order status updated" in status(owner,pending,"placed","confirmed")
    assert "Reference submitted" in action(other,pending,"submit",utr="222333444555")

    cancelled_report=make_order(other,other_address_id)
    assert "Order status updated" in status(owner,cancelled_report,"placed","cancelled",reason="Test cancellation",confirm="1")
    unpaid_report=make_order(other,other_address_id)

    paid_elsewhere=make_order(other,other_address_id)
    assert "Payment method selected" in action(other,paid_elsewhere,"select",method="upi")
    assert "Order status updated" in status(owner,paid_elsewhere,"placed","confirmed")
    assert "Reference submitted" in action(other,paid_elsewhere,"submit",utr="333444555666")
    assert "Payment verified" in action(owner,paid_elsewhere,"verify",method="upi",utr="333444555666",confirm="1")

    # MySQL CLI session has its own timezone; explicitly set UTC for TIMESTAMP.
    # June 15 in IST spans June 14 18:30:00 UTC to June 15 18:30:00 UTC (exclusive).
    sql=f"""
    SET time_zone='+00:00';
    UPDATE laundry_orders SET created_at='2024-06-14 18:30:00' WHERE id={historical_paid};
    UPDATE laundry_orders SET created_at='2024-06-15 18:29:59' WHERE id={pending};
    UPDATE laundry_orders SET created_at='2024-06-15 12:00:00' WHERE id={cancelled_report};
    UPDATE laundry_orders SET created_at='2024-06-15 10:00:00' WHERE id={unpaid_report};
    UPDATE laundry_orders SET created_at='2024-06-14 18:29:59' WHERE id={paid_elsewhere};
    UPDATE laundry_payments SET verified_at='2024-06-15 18:30:00' WHERE order_id={historical_paid};
    UPDATE laundry_payments SET verified_at='2024-06-14 18:30:00' WHERE order_id={paid_elsewhere};
    UPDATE laundry_receipts SET verified_at='2024-06-15 18:30:00' WHERE order_id={historical_paid};
    UPDATE laundry_receipts SET verified_at='2024-06-14 18:30:00' WHERE order_id={paid_elsewhere};
    """
    test_db_sql(sql)
    tracked="SELECT (SELECT COUNT(*) FROM laundry_orders),(SELECT SUM(total_amount) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_payments),(SELECT SUM(amount) FROM laundry_payments WHERE state='paid'),(SELECT COUNT(*) FROM laundry_invoices),(SELECT COUNT(*) FROM laundry_receipts),(SELECT COUNT(*) FROM laundry_order_events)"
    before=test_db_sql(tracked)
    june15=report_page(owner,"2024-06-15","2024-06-15")
    expected={"received":"₹299.97","booked":"₹899.91","outstanding":"₹599.94","orders":"4",
              "unpaid":"₹299.97","pending":"₹299.97","pending-count":"1","new-customers":"0",
              "ordering-customers":"1","repeat-customers":"1","garments":"9","avg-value":"₹299.97"}
    for key,value in expected.items(): assert metric(june15,key)==value,(key,metric(june15,key),value)
    assert 'data-report-method="cash">₹0.00' in june15
    assert 'data-report-method="upi">₹299.97' in june15
    for state,count in [("placed",1),("confirmed",1),("delivered",1),("cancelled",1)]:
        assert f'data-report-status="{state}">{count}<' in june15
    assert 'data-orders="4" data-collections="299.97"' in june15
    june16=report_page(owner,"2024-06-16","2024-06-16")
    assert metric(june16,"orders")=="0" and metric(june16,"received")=="₹299.97" and metric(june16,"booked")=="₹0.00"
    june14=report_page(owner,"2024-06-14","2024-06-14")
    assert metric(june14,"orders")=="1" and metric(june14,"received")=="₹0.00"
    empty=report_page(owner,"2024-06-17","2024-06-17")
    assert metric(empty,"orders")=="0" and metric(empty,"received")=="₹0.00"
    assert "No non-cancelled service bookings" in empty
    order_rows=csv_report(owner,"orders","2024-06-15","2024-06-15")
    assert len(order_rows)==4
    refs={r["Order reference"] for r in order_rows}
    assert refs=={f"LP-{oid:06d}" for oid in [historical_paid,pending,cancelled_report,unpaid_report]}
    assert f"LP-{paid_elsewhere:06d}" not in refs
    assert all(r["Timezone"]=="Asia/Kolkata" for r in order_rows)
    assert any(r["Booked at (local)"]=="2024-06-15 00:00:00" for r in order_rows)
    assert any(r["Booked at (local)"]=="2024-06-15 23:59:59" for r in order_rows)
    assert all("Customer" not in key and "Phone" not in key for key in order_rows[0])
    payment_rows=csv_report(owner,"payments","2024-06-15","2024-06-15")
    assert len(payment_rows)==1 and payment_rows[0]["Order reference"]==f"LP-{paid_elsewhere:06d}"
    assert payment_rows[0]["Method"]=="UPI" and payment_rows[0]["Verified received INR"]=="299.97"
    assert payment_rows[0]["Verified at (local)"]=="2024-06-15 00:00:00"
    assert "UTR" not in payment_rows[0] and "Customer" not in payment_rows[0]
    cash_rows=csv_report(owner,"payments","2024-06-16","2024-06-16")
    assert len(cash_rows)==1 and cash_rows[0]["Method"]=="Cash" and cash_rows[0]["Order reference"]==f"LP-{historical_paid:06d}"
    for kind in ["services","items"]:
        rows=csv_report(owner,kind,"2024-06-15","2024-06-15")
        assert sum(int(r["Garments"]) for r in rows)==9
        assert sum(Decimal(r["Booked value INR"]) for r in rows)==Decimal("899.91")
    trend=csv_report(owner,"trend","2024-06-15","2024-06-16")
    assert len(trend)==2 and trend[0]["Pickup requests"]=="4" and trend[1]["Pickup requests"]=="0"
    assert all(r["Verified received INR"]=="299.97" for r in trend)
    assert csv_report(owner,"orders","2024-06-17","2024-06-17")==[]
    assert before==test_db_sql(tracked),"Report access must not change business records"
print("Phase 6: owner-only reports and CSVs, validated date ranges, IST boundaries, independent collections, cancellation exclusion, exact totals, empty periods and read-only behavior passed.")


# Phase 7: enable notifications after earlier data has been exercised.
import json
def summary(browser):
    return json.loads(request(browser,"notifications-summary"))
def inbox(browser, unread=False):
    return request(browser,"notifications"+("&filter=unread" if unread else ""))
def notice_ids(page):
    return [int(v) for v in re.findall(r'data-notice-id="(\d+)"',page)]
def mark_all(browser, latest=None):
    data=summary(browser)
    return request(browser,"notifications-read-all",dict(csrf=csrf(inbox(browser)),latest=data["latest"] if latest is None else latest))
def open_notice(browser, nid, expected=200):
    return request(browser,"notifications-open",dict(csrf=csrf(inbox(browser)),id=nid),expected)

if os.environ.get("LP_TEST_APPLY_NOTIFICATIONS_MIGRATION")=="1":
    assert summary(owner)["available"] is False
    assert "Notifications are not enabled yet" in inbox(owner)
    assert "Notifications are not enabled yet" in inbox(customer)
    prior=test_db_sql("SELECT (SELECT COUNT(*) FROM users),(SELECT COUNT(*) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_payments),(SELECT COUNT(*) FROM laundry_order_events)")
    test_db_sql(migration="006_notifications.sql")
    test_db_sql(migration="006_notifications.sql")
    assert prior==test_db_sql("SELECT (SELECT COUNT(*) FROM users),(SELECT COUNT(*) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_payments),(SELECT COUNT(*) FROM laundry_order_events)")
    assert summary(owner)["available"] is True and summary(owner)["unread"]==0
    assert summary(customer)["unread"]==0 and summary(other)["unread"]==0
    request(guest,"notifications-summary",expected=403)
    request(guest,"notifications",expected=403)
    request(owner,"notifications-open",expected=405)
    request(owner,"notifications-read-all",expected=405)
    request(owner,"notifications-summary",dict(csrf=csrf(inbox(owner))),expected=405)
    request(owner,"notifications-read-all",dict(latest="99"),expected=403)
    request(owner,"notifications-read-all",dict(csrf=csrf(inbox(owner)),latest="-1"),expected=400)

    # Booking replay cannot create another owner notification.
    new_address=save(customer,label="Notification Home",address_line="12 Test Avenue")
    customer_address_id=re.search(r'address-edit(?:&amp;|&)id=(\d+)',new_address).group(1)
    f=request(customer,"book-pickup")
    data=booking_data(f,address_id=customer_address_id)
    created=request(customer,"book-pickup",data)
    notification_order=int(re.search(r"LP-(\d+)",created).group(1))
    request(customer,"book-pickup",data)
    assert summary(owner)["unread"]==1 and summary(customer)["unread"]==0
    owner_inbox=inbox(owner)
    assert "New pickup request" in owner_inbox
    owner_notice=notice_ids(owner_inbox)[0]
    open_notice(customer,owner_notice,404)
    open_notice(other,owner_notice,404)
    assert summary(owner)["unread"]==1
    assert f"LP-{notification_order:06d}" in open_notice(owner,owner_notice)
    assert summary(owner)["unread"]==0
    open_notice(owner,owner_notice)
    assert summary(owner)["unread"]==0

    assert "Payment method selected" in action(customer,notification_order,"select",method="upi")
    assert "Order status updated" in status(owner,notification_order,"placed","confirmed")
    assert "Order status updated" not in status(owner,notification_order,"placed","confirmed")
    assert summary(customer)["unread"]==1 and summary(other)["unread"]==0
    assert "Pickup confirmed" in inbox(customer)
    marker=summary(customer)["latest"]
    assert "Reference submitted" in action(customer,notification_order,"submit",utr="444555666777")
    assert summary(owner)["unread"]==1
    assert "UPI payment awaiting verification" in inbox(owner)
    assert "444555666777" not in inbox(owner)
    assert "Reference rejected" in action(owner,notification_order,"reject",method="upi",utr="444555666777",reason="Bank credit not found")
    assert summary(customer)["unread"]==2
    assert "UPI payment needs attention" in inbox(customer)
    assert "Bank credit not found" not in inbox(customer)
    mark_all(customer,marker)
    assert summary(customer)["unread"]==1
    assert "UPI payment needs attention" in inbox(customer,True)
    assert "Pickup confirmed" not in inbox(customer,True)
    assert "Reference submitted" in action(customer,notification_order,"submit",utr="444555666778")
    assert "Payment verified" in action(owner,notification_order,"verify",method="upi",utr="444555666778",confirm="1")
    assert "Payment verified" in inbox(customer)
    for old,new in [("confirmed","collected"),("collected","processing"),("processing","ready"),("ready","delivered")]:
        assert "Order status updated" in status(owner,notification_order,old,new)
    assert summary(customer)["unread"]==6 and summary(other)["unread"]==0
    for phrase in ["Laundry collected","Laundry in progress","Ready for delivery","Laundry delivered"]:
        assert phrase in inbox(customer)
    mark_all(customer)
    assert summary(customer)["unread"]==0
    assert "You are all caught up" in inbox(customer,True)
    assert summary(owner)["unread"]==2
    assert summary(other)["unread"]==0
    assert summary(customer)["session"]!=summary(other)["session"]
    print("Phase 7: additive upgrade, booking replay, notification delivery, ownership, CSRF/method checks, scoped read state, privacy and lifecycle passed.")

# Custom names must remain plain text in HTML, JSON and all account portals.
unusual="Pune & Sons <Laundry> धुलाई"
assert "Business details saved" in billing_settings_post(name=unusual,address="99 Newly Updated Street")
for browser,route in [(guest,"login"),(customer,"dashboard"),(owner,"admin")]:
    branded=request(browser,route)
    assert 'data-app-name="Pune &amp; Sons &lt;Laundry&gt; धुलाई"' in branded
    assert unusual not in branded
assert json.loads(request(manifest_guest,"manifest"))["name"]==unusual
assert "Business details saved" in billing_settings_post(name="Updated Laundry",address="99 Newly Updated Street")
assert invoice==paper(document(customer,order_id,"invoice"))
assert receipt==paper(document(customer,order_id,"receipt"))
print("Branding: fallback, public manifest privacy, stored business names, escaped HTML, live rename and immutable historical documents passed.")

# Owner profile and customer administration: apply the migration to existing data.
from copy import copy
def admin_customer_edit(customer_id, name, phone, expected=200):
    route=f"customer-edit&id={customer_id}"
    return request(owner,route,dict(csrf=csrf(request(owner,route)),name=name,phone=phone),expected)
def admin_customer_action(customer_id, action_name, confirm="1", expected=200):
    return request(owner,f"customer-state&id={customer_id}",dict(csrf=csrf(request(owner,"customers")),action=action_name,confirm=confirm),expected)
def login_customer(browser, phone, remember="1"):
    return request(browser,"login",dict(csrf=csrf(request(browser,"login")),phone=phone,password=PASSWORD,remember=remember))
def clone_browser(jar,device_only=False):
    browser,new_jar=client()
    for cookie in jar:
        if not device_only or cookie.name=="laundrypro_device":
            new_jar.set_cookie(copy(cookie))
    return browser,new_jar

if os.environ.get("LP_TEST_APPLY_CUSTOMER_MIGRATION")=="1":
    request(owner,"customers",expected=503)
    request(owner,"customer-create",expected=503)
    before=test_db_sql("SELECT (SELECT COUNT(*) FROM users),(SELECT COUNT(*) FROM addresses),(SELECT COUNT(*) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_payments),(SELECT COUNT(*) FROM laundry_invoices),(SELECT COUNT(*) FROM laundry_receipts)")
    test_db_sql(migration="007_customer_management.sql")
    test_db_sql(migration="007_customer_management.sql")
    assert before==test_db_sql("SELECT (SELECT COUNT(*) FROM users),(SELECT COUNT(*) FROM addresses),(SELECT COUNT(*) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_payments),(SELECT COUNT(*) FROM laundry_invoices),(SELECT COUNT(*) FROM laundry_receipts)")
    assert "Test Customer" in request(customer,"dashboard"), "Pre-upgrade active session remains valid"
    request(customer,"customers",expected=403)
    request(customer,"owner-profile",expected=403)
    request(guest,"customers") # Guest redirected to owner login.
    owner_id=int(test_db_sql("SELECT id FROM users WHERE role='owner'"))
    request(owner,f"customer-edit&id={owner_id}",expected=404)
    request(owner,"customers",dict(csrf=csrf(request(owner,"admin"))),expected=405)
    token=csrf(request(owner,"owner-profile"))
    assert "Enter a valid profile name" in request(owner,"owner-profile",dict(csrf=token,name=""))
    assert "Profile updated" in request(owner,"owner-profile",dict(csrf=token,name="Updated Owner"))
    assert "Good to see you, Updated Owner" in request(owner,"admin")
    assert "Profile updated" in request(owner,"owner-profile",dict(csrf=csrf(request(owner,"owner-profile")),name="Test Owner"))
    assert test_db_sql("SELECT COUNT(*) FROM users WHERE role='owner'")=="1"

    managed, managed_jar=client()
    register(managed,"9876543213","Manage Me")
    addr=save(managed,label="Editable Home",address_line="10 Original Road")
    managed_address=int(re.search(r'address-edit(?:&amp;|&)id=(\d+)',addr).group(1))
    managed_id=int(test_db_sql("SELECT id FROM users WHERE phone='+919876543213'"))
    target_route=f"customer-edit&id={managed_id}"
    assert f'data-customer-id="{managed_id}"' in request(owner,"customers&q=Manage+Me&status=active")
    assert f'data-customer-id="{managed_id}"' not in request(owner,"customers&q=Manage+Me&status=disabled")
    assert "No customers match" in request(owner,"customers&q=%25")
    request(owner,"customers&status=unknown",expected=400)
    request(customer,target_route,expected=403)
    request(owner,f"customer-state&id={managed_id}",expected=405)
    request(owner,f"customer-state&id={managed_id}",dict(action="disable"),expected=403)
    request(owner,f"customer-state&id={owner_id}",dict(csrf=csrf(request(owner,"customers")),action="disable"),expected=404)
    request(owner,f"customer-state&id={managed_id}",dict(csrf=csrf(request(owner,"customers")),action="delete"),expected=400)
    assert "already registered" in admin_customer_edit(managed_id,"Manage Me","9876543210")
    assert "valid Indian mobile" in admin_customer_edit(managed_id,"Manage Me","invalid")
    assert "Customer updated" in admin_customer_edit(managed_id,"Updated Customer","9876543213")
    assert "Updated Customer" in request(managed,"dashboard")

    # Admin address actions must remain scoped to the selected customer.
    other_id=int(test_db_sql("SELECT id FROM users WHERE phone='+919876543211'"))
    request(owner,f"customer-address-edit&id={other_id}&address_id={managed_address}",expected=404)
    request(owner,f"customer-address-delete&id={other_id}",dict(csrf=csrf(request(owner,"customers")),address_id=managed_address),expected=404)
    request(customer,f"customer-address-edit&id={managed_id}&address_id={managed_address}",expected=403)
    address_route=f"customer-address-edit&id={managed_id}&address_id={managed_address}"
    form=dict(csrf=csrf(request(owner,address_route)),label="Edited Home",address_line="20 Updated Road",locality="Test Area",city="Pune",state="Maharashtra",postal_code="411002",landmark="Near park")
    assert "Address updated" in request(owner,address_route,form)
    assert "20 Updated Road" in request(managed,"addresses")
    add_route=f"customer-address-edit&id={managed_id}"
    form.update(csrf=csrf(request(owner,add_route)),label="Office",address_line="30 Office Road")
    assert "Address added" in request(owner,add_route,form)
    assert "30 Office Road" in request(managed,"addresses")
    added_id=int(test_db_sql(f"SELECT id FROM addresses WHERE user_id={managed_id} AND label='Office'"))
    assert "Address deleted" in request(owner,f"customer-address-delete&id={managed_id}",dict(csrf=csrf(request(owner,target_route)),address_id=added_id))
    assert "30 Office Road" not in request(managed,"addresses")
    assert "20 Updated Road" in request(managed,"addresses")

    # Name updates preserve access; phone updates invalidate existing and remembered sessions.
    stale_phone,_=clone_browser(managed_jar)
    stale_phone_device,_=clone_browser(managed_jar,True)
    assert "Customer updated" in admin_customer_edit(managed_id,"Updated Customer","9876543214")
    assert "Welcome back" in request(stale_phone,"dashboard")
    assert "Welcome back" in request(stale_phone_device,"dashboard")
    assert "The mobile number or password is incorrect" in login_customer(managed,"9876543213")
    assert "Updated Customer" in login_customer(managed,"9876543214")
    stale_session,_=clone_browser(managed_jar)
    stale_device,_=clone_browser(managed_jar,True)
    # A new browser with a copied session must fail after disable and after re-enable.
    assert "Customer disabled" in admin_customer_action(managed_id,"disable")
    assert f'data-customer-id="{managed_id}"' in request(owner,"customers&q=Updated+Customer&status=disabled")
    assert "Welcome back" in request(managed,"dashboard")
    request(managed,"notifications-summary",expected=403)
    assert "The mobile number or password is incorrect" in login_customer(managed,"9876543214")
    assert test_db_sql(f"SELECT COUNT(*) FROM remembered_devices WHERE user_id={managed_id}")=="0"
    assert "Customer enabled" in admin_customer_action(managed_id,"enable")
    assert "Welcome back" in request(stale_session,"dashboard")
    assert "Welcome back" in request(stale_device,"dashboard")
    assert "Updated Customer" in login_customer(managed,"9876543214")

    # Owner password reset must validate the request and revoke both sessions and remembered devices.
    reset_route=f"customer-password-reset&id={managed_id}"
    reset_page=request(owner,target_route)
    assert "Reset password" in reset_page and 'name="confirm_password"' in reset_page
    reset_password="p6X!9z"
    reset_data=dict(csrf=csrf(reset_page),password=reset_password,confirm_password=reset_password,confirm="1")
    original_hash=test_db_sql(f"SELECT password_hash FROM users WHERE id={managed_id}")
    other_hash=test_db_sql(f"SELECT password_hash FROM users WHERE id={other_id}")
    request(owner,reset_route,expected=405)
    request(owner,reset_route,dict(password=reset_password),expected=403)
    request(customer,reset_route,dict(reset_data,csrf=csrf(request(customer,"dashboard"))),expected=403)
    anonymous,_=client()
    request(anonymous,reset_route,dict(reset_data,csrf=csrf(request(anonymous,"owner-login"))))
    request(owner,f"customer-password-reset&id={owner_id}",reset_data,expected=404)
    request(owner,reset_route,dict(reset_data,confirm=""),expected=400)
    assert "Passwords do not match" in request(owner,reset_route,dict(reset_data,confirm_password="different-password"))
    assert "Choose a password" in request(owner,reset_route,dict(reset_data,password="short",confirm_password="short"))
    assert original_hash==test_db_sql(f"SELECT password_hash FROM users WHERE id={managed_id}")
    assert "Updated Customer" in request(managed,"dashboard")
    stale_password_session,_=clone_browser(managed_jar)
    stale_password_device,_=clone_browser(managed_jar,True)
    version=int(test_db_sql(f"SELECT session_version FROM laundry_customer_access WHERE user_id={managed_id}"))
    assert "Customer password reset" in request(owner,reset_route,reset_data)
    new_hash=test_db_sql(f"SELECT password_hash FROM users WHERE id={managed_id}")
    assert new_hash!=original_hash and reset_password not in new_hash
    assert other_hash==test_db_sql(f"SELECT password_hash FROM users WHERE id={other_id}")
    assert test_db_sql(f"SELECT state,session_version FROM laundry_customer_access WHERE user_id={managed_id}")==f"active\t{version+1}"
    assert test_db_sql(f"SELECT COUNT(*) FROM remembered_devices WHERE user_id={managed_id}")=="0"
    assert "Welcome back" in request(stale_password_session,"dashboard")
    assert "Welcome back" in request(stale_password_device,"dashboard")
    assert "Welcome back" in request(managed,"dashboard")
    # Avoid rate-limit interference from earlier login scenarios in the disposable test DB.
    test_db_sql("DELETE FROM login_attempts")
    assert "The mobile number or password is incorrect" in login_customer(managed,"9876543214")
    assert "Updated Customer" in request(managed,"login",dict(csrf=csrf(request(managed,"login")),phone="9876543214",password=reset_password))
    assert "20 Updated Road" in request(managed,"addresses")
    assert reset_password not in request(owner,target_route)
    assert "Customer disabled" in admin_customer_action(managed_id,"disable")
    assert "Reset password" not in request(owner,target_route)
    assert "Only active customers" in request(owner,reset_route,reset_data)
    assert new_hash==test_db_sql(f"SELECT password_hash FROM users WHERE id={managed_id}")
    assert "Customer enabled" in admin_customer_action(managed_id,"enable")

    # No-history deletion cascades only the account's own saved addresses/devices.
    assert "Customer deleted" in admin_customer_action(managed_id,"delete")
    assert test_db_sql(f"SELECT COUNT(*) FROM users WHERE id={managed_id}")=="0"
    assert test_db_sql(f"SELECT COUNT(*) FROM addresses WHERE user_id={managed_id}")=="0"
    assert test_db_sql(f"SELECT COUNT(*) FROM remembered_devices WHERE user_id={managed_id}")=="0"
    assert "Welcome back" in request(managed,"dashboard")
    request(owner,target_route,expected=404)

    # Registration accepts six ASCII characters, but not five; the new credential can sign in.
    six_user,_=client()
    six_password="s7Y!2k"
    six_data=dict(csrf=csrf(request(six_user,"register")),name="Six Character Customer",phone="9876543216",password="short",confirm_password="short")
    assert "6–72 bytes" in request(six_user,"register",six_data)
    six_data.update(csrf=csrf(request(six_user,"register")),password=six_password,confirm_password=six_password)
    assert "Saved addresses" in request(six_user,"register",six_data)
    request(six_user,"logout",dict(csrf=csrf(request(six_user,"dashboard"))))
    assert "Six Character Customer" in request(six_user,"login",dict(csrf=csrf(request(six_user,"login")),phone="9876543216",password=six_password))
    six_id=int(test_db_sql("SELECT id FROM users WHERE phone='+919876543216'"))
    assert "Customer deleted" in admin_customer_action(six_id,"delete")

    # Admin/manager creation uses the normal customer role and preserves the owner's session.
    create_route="customer-create"
    assert "Add customer" in request(owner,"customers")
    create_page=request(owner,create_route)
    assert 'name="confirm_password"' in create_page and 'name="role"' not in create_page
    panel_password="c8!A6z"
    panel_data=dict(csrf=csrf(create_page),name="Panel Customer",phone="+91 98765 43217",password=panel_password,confirm_password=panel_password,confirm="1")
    initial_count=test_db_sql("SELECT COUNT(*) FROM users")
    request(customer,create_route,expected=403)
    request(customer,create_route,dict(panel_data,csrf=csrf(request(customer,"dashboard"))),expected=403)
    request(guest,create_route)
    request(guest,create_route,dict(panel_data,csrf=csrf(request(guest,"owner-login"))))
    request(owner,create_route,dict(panel_data,csrf=""),expected=403)
    assert "valid full name" in request(owner,create_route,dict(panel_data,name=""))
    assert "valid Indian mobile" in request(owner,create_route,dict(panel_data,phone="invalid"))
    assert "6–72 bytes" in request(owner,create_route,dict(panel_data,password="short",confirm_password="short"))
    assert "Passwords do not match" in request(owner,create_route,dict(panel_data,confirm_password="different"))
    assert "have permission" in request(owner,create_route,dict(panel_data,confirm=""))
    assert "already registered" in request(owner,create_route,dict(panel_data,phone="9876543212"))
    assert "already registered" in request(owner,create_route,dict(panel_data,phone="9876543210"))
    assert initial_count==test_db_sql("SELECT COUNT(*) FROM users")
    result=request(owner,create_route,dict(panel_data,role="owner"))
    assert "Customer created" in result and "Panel Customer" in result and "Add address" in result
    assert panel_password not in result
    panel_id=int(test_db_sql("SELECT id FROM users WHERE phone='+919876543217'"))
    assert test_db_sql(f"SELECT role FROM users WHERE id={panel_id}")=="customer"
    panel_hash=test_db_sql(f"SELECT password_hash FROM users WHERE id={panel_id}")
    assert panel_password not in panel_hash
    assert "already registered" in request(owner,create_route,dict(panel_data,name="Duplicate",password="otherpw",confirm_password="otherpw"))
    assert test_db_sql(f"SELECT name,password_hash FROM users WHERE id={panel_id}")==f"Panel Customer\t{panel_hash}"
    assert "Good to see you, Test Owner" in request(owner,"admin")
    assert test_db_sql("SELECT COUNT(*) FROM users WHERE role='owner'")=="1"
    assert f'data-customer-id="{panel_id}"' in request(owner,"customers&q=Panel+Customer&status=active")
    panel_browser,_=client()
    assert "Panel Customer" in request(panel_browser,"login",dict(csrf=csrf(request(panel_browser,"login")),phone="9876543217",password=panel_password))
    panel_address_route=f"customer-address-edit&id={panel_id}"
    panel_address_data=dict(csrf=csrf(request(owner,panel_address_route)),label="Home",address_line="17 Panel Road",locality="Test Area",city="Pune",state="Maharashtra",postal_code="411001",landmark="")
    assert "Address added" in request(owner,panel_address_route,panel_address_data)
    assert "17 Panel Road" in request(panel_browser,"addresses")
    assert "Customer deleted" in admin_customer_action(panel_id,"delete")
    assert initial_count==test_db_sql("SELECT COUNT(*) FROM users")

    # A customer with orders is archived, not hard-deleted; records remain visible.
    other_count=test_db_sql(f"SELECT COUNT(*) FROM laundry_orders WHERE user_id={other_id}")
    historical_receipt=paper(document(owner,second,"receipt"))
    assert "Customer archived" in admin_customer_action(other_id,"delete")
    assert f'data-customer-id="{other_id}"' in request(owner,"customers&q=Other+Customer&status=archived")
    assert "Welcome back" in request(other,"dashboard")
    assert "The mobile number or password is incorrect" in login_customer(other,"9876543211")
    assert test_db_sql(f"SELECT COUNT(*) FROM laundry_orders WHERE user_id={other_id}")==other_count
    assert historical_receipt==paper(document(owner,second,"receipt"))
    assert "Customer restored and enabled" in admin_customer_action(other_id,"restore")
    assert "Other Customer" in login_customer(other,"9876543211")

    # Editing saved addresses must not rewrite pickup or billing history.
    original_history=paper(document(owner,notification_order,"invoice"))
    original_snapshot=test_db_sql(f"SELECT order_snapshot FROM laundry_invoices WHERE order_id={notification_order}")
    client_id=int(test_db_sql("SELECT id FROM users WHERE phone='+919876543210'"))
    edit_route=f"customer-address-edit&id={client_id}&address_id={customer_address_id}"
    f=dict(csrf=csrf(request(owner,edit_route)),label="Updated Notification Home",address_line="88 Future Road",locality="Test Area",city="Pune",state="Maharashtra",postal_code="411001",landmark="")
    assert "Address updated" in request(owner,edit_route,f)
    assert "88 Future Road" in request(customer,"addresses")
    assert original_history==paper(document(owner,notification_order,"invoice"))
    assert original_snapshot==test_db_sql(f"SELECT order_snapshot FROM laundry_invoices WHERE order_id={notification_order}")
    print("Customer administration: migration, profile, role isolation, customer creation, edit validation, scoped addresses, session/device revocation, password reset, deletion, reversible archival and immutable billing passed.")

# Invoice prefix settings on an upgraded database.
def save_prefix(prefix, browser=owner, expected=200):
    return request(browser,"invoice-prefix-settings",dict(csrf=csrf(request(browser,"admin" if browser is owner else "dashboard")),invoice_prefix=prefix),expected)

if os.environ.get("LP_TEST_APPLY_PREFIX_MIGRATION")=="1":
    assert "008_invoice_prefix.sql" in request(owner,"billing-settings")
    preexisting_invoice=paper(document(owner,order_id,"invoice"))
    preexisting_receipt=paper(document(owner,order_id,"receipt"))
    original_count=test_db_sql("SELECT COUNT(*) FROM laundry_invoices")
    test_db_sql(migration="008_invoice_prefix.sql")
    test_db_sql(migration="008_invoice_prefix.sql")
    assert original_count==test_db_sql("SELECT COUNT(*) FROM laundry_invoices")
    assert 'name="invoice_prefix"' in request(owner,"billing-settings")
    assert "INV-LP-000001" in request(owner,"billing-settings")
    request(owner,"invoice-prefix-settings",expected=405)
    request(owner,"invoice-prefix-settings",dict(invoice_prefix="NO"),expected=403)
    save_prefix("FORBIDDEN",customer,403)
    for invalid in ["","-RL","RL--","RL 2026","RL/2026","<script>", "X"*25]:
        assert "Enter an invoice prefix" in save_prefix(invalid)
        assert "INV-LP-000001" in request(owner,"billing-settings")
    # Create before the change: its invoice takes the prefix at actual issuance.
    custom_order=make_order(other,other_address_id)
    assert "Invoice prefix saved" in save_prefix("raj-2026-")
    assert "RAJ-2026-000001" in request(owner,"billing-settings")
    assert "Payment method selected" in action(other,custom_order,"select",method="cash")
    assert "Order status updated" in status(owner,custom_order,"placed","confirmed")
    custom_number=f"RAJ-2026-{custom_order:06d}"
    custom_invoice=paper(document(owner,custom_order,"invoice"))
    assert custom_number in custom_invoice and f"LP-{custom_order:06d}" in custom_invoice
    assert custom_invoice==paper(document(other,custom_order,"invoice"))
    document(other,custom_order,"receipt",404)
    assert "Invoice prefix saved" in save_prefix("RL")
    assert "Business details saved" in billing_settings_post(name="Updated Laundry",address="99 Newly Updated Street")
    assert "RL-000001" in request(owner,"billing-settings")
    assert custom_invoice==paper(document(owner,custom_order,"invoice"))
    assert "Payment verified" in action(owner,custom_order,"verify",method="cash",confirm="1")
    custom_receipt=paper(document(owner,custom_order,"receipt"))
    assert f"RCP-LP-{custom_order:06d}" in custom_receipt and custom_number in custom_receipt
    assert "Available documents are already issued" in issue(owner,custom_order)
    assert custom_invoice==paper(document(owner,custom_order,"invoice"))
    assert custom_receipt==paper(document(other,custom_order,"receipt"))
    fresh=make_order(other,other_address_id)
    assert "Order status updated" in status(owner,fresh,"placed","confirmed")
    assert f"RL-{fresh:06d}" in paper(document(other,fresh,"invoice"))
    assert preexisting_invoice==paper(document(owner,order_id,"invoice"))
    assert preexisting_receipt==paper(document(owner,order_id,"receipt"))
    test_db_sql(migration="008_invoice_prefix.sql")
    assert "RL-000001" in request(owner,"billing-settings")
    assert "Invoice prefix saved" in save_prefix("INV-LP")
    print("Invoice prefix: migration, defaults, validation, owner-only access, changed numbering, immutable historical invoices, receipt linkage and idempotent save passed.")

# Guest PWA reminder state is independent of remembered authentication.
if os.environ.get("LP_TEST_APPLY_PWA_MIGRATION")=="1":
    import json
    import time
    import hashlib
    guest, pwa_jar=client()
    login=request(guest,"login")
    assert 'data-install-card' in login and 'data-install-not-now' in login
    token=csrf(login)
    def pwa(browser,token,action,expected=200):
        result=request(browser,"pwa-install-state",dict(csrf=token,action=action),expected)
        return json.loads(result) if expected==200 else result
    assert pwa(guest,token,"status")["ready"] is False
    count=test_db_sql("SELECT COUNT(*) FROM users")
    test_db_sql(migration="010_pwa_install_tracking.sql")
    test_db_sql(migration="010_pwa_install_tracking.sql")
    assert test_db_sql("SELECT COUNT(*) FROM users")==count
    request(guest,"pwa-install-state",expected=405)
    request(guest,"pwa-install-state",dict(action="not_now"),expected=403)
    pwa(guest,token,"bad",400)
    start=pwa(guest,token,"status")
    assert start==dict(ready=True,active_session=False,installed=False,dismissed_until=0)
    cookie=next(c.value for c in pwa_jar if c.name=="laundrypro_pwa_device")
    device=hashlib.sha256(cookie.encode()).hexdigest()
    assert test_db_sql(f"SELECT COUNT(*) FROM laundry_pwa_devices WHERE device_key='{device}'")=="0"
    dismissed=pwa(guest,token,"not_now")
    assert not dismissed["installed"] and 86390<=dismissed["dismissed_until"]-time.time()<=86405
    assert pwa(guest,token,"status")==dismissed
    assert test_db_sql(f"SELECT last_action FROM laundry_pwa_devices WHERE device_key='{device}'")=="not_now"
    added=pwa(guest,token,"add")
    assert not added["installed"] and added["dismissed_until"]>=dismissed["dismissed_until"]
    assert test_db_sql(f"SELECT last_action FROM laundry_pwa_devices WHERE device_key='{device}'")=="add"
    confirmed=pwa(guest,token,"installed")
    assert confirmed["installed"] and confirmed["dismissed_until"]==added["dismissed_until"]
    assert pwa(guest,token,"status")==confirmed
    assert not pwa(guest,token,"available")["installed"]
    assert pwa(guest,token,"status")["dismissed_until"]==added["dismissed_until"]
    second,_=client()
    assert pwa(second,csrf(request(second,"login")),"status")["dismissed_until"]==0
    # Authenticate this same browser; the preference becomes linked but the UI is absent.
    signed=request(guest,"login",dict(csrf=token,phone="9876543210",password=PASSWORD))
    assert "data-install-card" not in signed and "data-install-dialog" not in signed
    signed_token=csrf(signed)
    assert pwa(guest,signed_token,"status")["active_session"]
    assert test_db_sql(f"SELECT COUNT(*) FROM laundry_pwa_devices d JOIN users u ON u.id=d.user_id WHERE d.device_key='{device}' AND u.phone='+919876543210'")=="1"
    assert pwa(guest,signed_token,"installed")["installed"]
    pwa(guest,signed_token,"not_now",409)
    pwa(owner,csrf(request(owner,"admin")),"status",403)
    assert 'data-install-card' not in request(second,"owner-login")
    assert 'data-install-card' not in request(second,"register")
    test_db_sql(migration="010_pwa_install_tracking.sql")
    assert pwa(guest,signed_token,"status")["installed"]
    print("PWA tracking: additive migration, CSRF, anonymous cookie, 24-hour actions, confirmation, separate devices, account linkage and session suppression passed.")
