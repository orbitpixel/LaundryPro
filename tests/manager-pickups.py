"""Phase 8 HTTP/DB integration; run only against the disposable workflow database."""
import os
import re
import subprocess
import urllib.parse
import urllib.request
import urllib.error
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo
from pathlib import Path
from http.cookiejar import CookieJar

assert os.environ.get("LP_DB_NAME") == "laundrypro_test", "Disposable test database only"
env = os.environ.copy()
env["MYSQL_PWD"] = env["LP_DB_PASSWORD"]
args = ["mysql", "-h", env["LP_DB_HOST"], "-P", env.get("LP_DB_PORT", "3306"), "-u", env["LP_DB_USER"], "--batch", "--skip-column-names", env["LP_DB_NAME"]]
def sql(statement):
    return subprocess.check_output(args + ["-e", statement], env=env, text=True).strip()
def migrate():
    path = Path(__file__).parent.parent / "database/migrations/009_manager_pickups.sql"
    subprocess.run(args, env=env, input=path.read_bytes(), check=True)
def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()))
def get(browser, route, data=None, expected=200):
    address = "http://127.0.0.1:8000/index.php?r=" + route
    try:
        resp = browser.open(address, data=None if data is None else urllib.parse.urlencode(data).encode())
    except urllib.error.HTTPError as err:
        resp = err
    body = resp.read().decode()
    assert resp.code == expected, (route, resp.code, expected, body[:500])
    return body
def token(html, name="csrf"):
    return re.search(r'name="' + name + r'" value="([a-f0-9]+)"', html).group(1)
def post(browser, route, fields, expected=200):
    form = get(browser, "admin" if browser is owner else "dashboard")
    return get(browser, route, {"csrf": token(form), **fields}, expected)
def login(browser, number, owner_login=False, password="test-password-123"):
    r = "owner-login" if owner_login else "login"
    return get(browser, r, {"csrf":token(get(browser,r)), "phone":number, "password":password})
def register(browser, number, name):
    html=get(browser,"register")
    assert "Saved addresses" in get(browser,"register",{"csrf":token(html),"phone":number,"name":name,"password":"test-password-123","confirm_password":"test-password-123"})
def lookup(phone, mode="pickup"):
    route="manager-order&mode="+mode
    return get(owner,route,{"csrf":token(get(owner,route)),"step":"lookup","phone":phone})
def create_data(html, phone, customer_id="", **kwargs):
    return {"csrf":token(html),"step":"create","booking_token":token(html,"booking_token"),"phone":phone,"customer_id":customer_id,
            "form_end":"1","expected_delivery":today.isoformat(),"quantity["+price+"]":"3","line_notes["+price+"]":"Starch lightly",**kwargs}
def oid_for(phone):
    return int(sql("SELECT MAX(o.id) FROM laundry_orders o JOIN users u ON u.id=o.user_id WHERE u.phone='+91"+phone+"'"))
def pay_action(browser, oid, action, **values):
    return post(browser,"order-action",{"id":oid,"action":action,**values})

# Additive upgrade, existing customer/payment/invoice records untouched.
counts="SELECT (SELECT COUNT(*) FROM users),(SELECT COUNT(*) FROM laundry_orders),(SELECT COUNT(*) FROM laundry_invoices),(SELECT COUNT(*) FROM laundry_payments)"
before=sql(counts);migrate();migrate();assert sql(counts)==before
sql("DELETE FROM login_attempts")
today=datetime.now(ZoneInfo("Asia/Kolkata")).date()
# Use an active positive rate, not a hard-coded catalogue ID or price.
price, amount=sql("SELECT p.id,p.amount FROM laundry_prices p JOIN laundry_items i ON i.id=p.item_id JOIN laundry_categories c ON c.id=i.category_id JOIN laundry_services s ON s.id=p.service_id WHERE p.is_active=1 AND i.is_active=1 AND c.is_active=1 AND s.is_active=1 AND p.amount>0 ORDER BY p.id LIMIT 1").split("\t")
from decimal import Decimal
total=f"{Decimal(amount)*3:.2f}"
owner=client();assert "Create pickup" in login(owner,"9876543212",True)
customer=client();register(customer,"9000008011","Phase Eight Customer")
other=client();register(other,"9000008012","Phase Eight Other")
address={"label":"Home","address_line":"80 Phase Eight Street","locality":"Test Area","city":"Pune","state":"Maharashtra","postal_code":"411001","landmark":""}
for browser in (customer,other):
    assert "Address added" in get(browser,"address-edit",{"csrf":token(get(browser,"address-edit")),**address})
customer_id=sql("SELECT id FROM users WHERE phone='+919000008011'")
aid=sql("SELECT id FROM addresses WHERE user_id="+customer_id)
other_aid=sql("SELECT a.id FROM addresses a JOIN users u ON u.id=a.user_id WHERE u.phone='+919000008012'")
request_form=get(customer,"book-pickup")
assert 'name="quantity[' not in request_form and "manager will count" in request_form
request_data={"csrf":token(request_form),"pickup_token":token(request_form,"pickup_token"),"address_id":aid,"pickup_date":(today+timedelta(days=1)).isoformat(),"pickup_slot":"morning","notes":"Doorstep collection"}
assert "belonging to your account" in get(customer,"book-pickup",{**request_data,"address_id":other_aid})
request_form=get(customer,"book-pickup")
request_data.update(csrf=token(request_form),pickup_token=token(request_form,"pickup_token"))
orders_before=sql("SELECT COUNT(*) FROM laundry_orders")
assert "Pickup requested" in get(customer,"book-pickup",request_data)
get(customer,"book-pickup",request_data)
rid=sql("SELECT id FROM laundry_pickup_requests WHERE user_id="+customer_id)
assert sql("SELECT COUNT(*) FROM laundry_pickup_requests WHERE user_id="+customer_id)=="1"
assert sql("SELECT COUNT(*) FROM laundry_orders")==orders_before
assert "Count &amp; collect" in get(owner,"pickup-requests")
assert "Phase Eight Customer" not in get(other,"pickup-requests")
get(customer,"manager-order",expected=403)
get(customer,"delivery-queue",expected=403)
get(other,"pickup-cancel",{"csrf":token(get(other,"dashboard")),"id":rid},expected=404)
route="manager-order&request="+rid
form=get(owner,route)
data=create_data(form,"9000008011",customer_id)
assert "Clothes collected" in get(owner,route,data)
oid=oid_for("9000008011")
assert sql(f"SELECT status,total_quantity,total_amount FROM laundry_orders WHERE id={oid}")==f"collected\t3\t{total}"
assert sql(f"SELECT status,order_id FROM laundry_pickup_requests WHERE id={rid}")==f"converted\t{oid}"
assert "Starch lightly" in get(customer,f"order-detail&id={oid}")
assert "View collected order" in get(customer,"pickup-requests&status=converted")
assert sql(f"SELECT COUNT(*) FROM laundry_invoices WHERE order_id={oid}")=="1"
get(owner,route,data)
assert sql("SELECT COUNT(*) FROM laundry_orders WHERE user_id="+customer_id)=="1"
get(other,f"order-detail&id={oid}",expected=404)
assert "Phase Eight Customer" in get(owner,"delivery-queue&day=today")
assert "Outstanding balance" in get(owner,"customer-edit&id="+customer_id)
assert "Payment method selected" in pay_action(owner,oid,"select",method="cash")
assert "Payment verified" in pay_action(owner,oid,"verify",method="cash",confirm="1")
assert sql(f"SELECT COUNT(*) FROM laundry_receipts WHERE order_id={oid}")=="1"
for current,nxt in [("collected","processing"),("processing","ready"),("ready","delivered")]:
    assert "Order status updated" in pay_action(owner,oid,"status",current=current,next=nxt)
assert "Phase Eight Customer" in get(owner,"orders&order_status=delivered")
# A direct pickup with an existing customer: foreign address and stale rate rejected.
form=lookup("9000008011");data=create_data(form,"9000008011",customer_id,address_id=other_aid)
assert "belonging to this customer" in get(owner,"manager-order",data)
form=lookup("9000008011");data=create_data(form,"9000008011",customer_id,address_id=aid)
sql(f"UPDATE laundry_prices SET amount=amount+1 WHERE id={price}")
try:
    assert "price or catalogue entry has changed" in get(owner,"manager-order",data)
finally:
    sql(f"UPDATE laundry_prices SET amount={amount} WHERE id={price}")
form=lookup("9000008011");data=create_data(form,"9000008011",customer_id,address_id=aid)
assert "Clothes collected" in get(owner,"manager-order",data)
get(owner,"manager-order",data)
assert sql("SELECT COUNT(*) FROM laundry_orders WHERE user_id="+customer_id)=="2"
# New guest pickup: invalid pricing must not create a partial customer or address.
form=lookup("9000008013");data=create_data(form,"9000008013",name="Guest Pickup",address_id="new",**address)
invalid={**data,"quantity[99999999]":"1"}
assert "no longer available" in get(owner,"manager-order",invalid)
assert sql("SELECT COUNT(*) FROM users WHERE phone='+919000008013'")=="0"
form=lookup("9000008013");data=create_data(form,"9000008013",name="Guest Pickup",address_id="new",**address)
assert "Clothes collected" in get(owner,"manager-order",data)
guest_id=sql("SELECT id FROM users WHERE phone='+919000008013'")
guest_order=oid_for("9000008013")
get(owner,"manager-order",data)
assert sql("SELECT COUNT(*) FROM laundry_orders WHERE user_id="+guest_id)=="1"
assert sql("SELECT COUNT(*) FROM addresses WHERE user_id="+guest_id)=="1"
assert sql("SELECT COUNT(*) FROM laundry_guest_customers WHERE user_id="+guest_id)=="1"
# Guest cannot claim history with an unverified phone or sign in with a guessed password.
guest=client();assert "incorrect" in login(guest,"9000008013")
reg=get(guest,"register")
assert "An account could not be created" in get(guest,"register",{"csrf":token(reg),"phone":"9000008013","name":"Imposter","password":"test-password-123","confirm_password":"test-password-123"})
# A password reset cannot bypass the guest's identity-verified activation flow.
assert "Reset password" not in get(owner,"customer-edit&id="+guest_id)
guest_hash=sql("SELECT password_hash FROM users WHERE id="+guest_id)
# Add customer cannot overwrite an existing guest or bypass the activation flow.
assert "already registered" in post(owner,"customer-create",{"name":"Duplicate Guest","phone":"9000008013","password":"test-password-456","confirm_password":"test-password-456","confirm":"1"})
assert sql("SELECT password_hash FROM users WHERE id="+guest_id)==guest_hash
assert sql("SELECT COUNT(*) FROM laundry_guest_customers WHERE user_id="+guest_id)=="1"

assert "Activate this customer account" in post(owner,"customer-password-reset&id="+guest_id,{"confirm":"1","password":"test-password-456","confirm_password":"test-password-456"})
assert sql("SELECT password_hash FROM users WHERE id="+guest_id)==guest_hash
invite=post(owner,"guest-invite",{"id":guest_id,"confirm":"1"})
code=re.search(r"activation code \(valid 24 hours\): ([a-f0-9]{32})",invite).group(1)
act=get(guest,"activate-customer")
assert "incorrect or expired" in get(guest,"activate-customer",{"csrf":token(act),"phone":"9000008013","code":"0"*32,"password":"test-password-123","confirm_password":"test-password-123"})
act=get(guest,"activate-customer")
assert "6–72 bytes" in get(guest,"activate-customer",{"csrf":token(act),"phone":"9000008013","code":code,"password":"short","confirm_password":"short"})
act=get(guest,"activate-customer")
assert "Account activated" in get(guest,"activate-customer",{"csrf":token(act),"phone":"9000008013","code":code,"password":"g6X!2z","confirm_password":"g6X!2z"})
assert "Guest Pickup" in login(guest,"9000008013",password="g6X!2z")
assert f"LP-{guest_order:06d}" in get(guest,"orders")
assert sql("SELECT COUNT(*) FROM laundry_guest_customers WHERE user_id="+guest_id)=="0"
assert "Reset password" in get(owner,"customer-edit&id="+guest_id)
# Walk-in order has no fabricated residential address and uses normal payment processing.
form=lookup("9000008014","walkin")
data=create_data(form,"9000008014",name="Walk-in Guest")
assert "Walk-in order" in get(owner,"manager-order&mode=walkin",data)
walk=oid_for("9000008014")
assert sql(f"SELECT pickup_label,address_id IS NULL FROM laundry_orders WHERE id={walk}")=="Walk-in\t1"
invoice=get(owner,f"billing-document&id={walk}&type=invoice")
assert "Laundry shop (walk-in)" in invoice and "Collection type" in invoice
# Explicit UPI selection, reference and bank verification from owner for a guest.
assert "Payment settings saved" in post(owner,"payment-settings",{"upi_enabled":"1","upi_id":"laundry@bank","payee_name":"Laundry Test"})
assert "Payment method selected" in pay_action(owner,walk,"select",method="upi")
assert "UPI payment QR" in get(owner,f"order-detail&id={walk}")
assert "Reference submitted" in pay_action(owner,walk,"submit",utr="987654321099")
assert "Payment verified" in pay_action(owner,walk,"verify",method="upi",utr="987654321099",confirm="1")
print("Phase 8: additive migration, request-only customer flow, scoped conversion, exact rates, replay protection, direct pickup, guest activation, walk-in, invoice, cash and UPI passed.")
