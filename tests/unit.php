<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
function check(bool $condition,string $description): void {
    if (!$condition) throw new RuntimeException($description);
}
check(normalized_phone('98765 43210') === '+919876543210','Normalize mobile number');
check(normalized_phone('+91 9876543210') === '+919876543210','Normalize country code');
check(normalized_phone('1234') === null,'Reject invalid number');
check(valid_password('strong-test-password'),'Accept valid password');
check(valid_password('aB3!xY'),'Accept exactly six ASCII password characters');
check(!valid_password('short'),'Reject five-character password');
check(valid_password(str_repeat('x',72)),'Accept maximum 72-byte password');
check(!valid_owner_password('aB3!xY'),'Reject short privileged owner password');
check(valid_owner_password('strong-test-password'),'Accept valid owner password');
check(!valid_password(str_repeat('x',73)),'Reject truncated passwords');
check(!valid_password("abcde\0fghij"),'Reject NUL in password');
check(e('<script>') === '&lt;script&gt;','Escape output');
echo "Unit checks passed.\n";

require dirname(__DIR__) . '/app/catalog.php';
check(catalog_price_amount('35') === '35.00','Integer amount normalization');
check(catalog_price_amount('35.5') === '35.50','Fractional amount normalization');
check(catalog_price_amount('0.00') === '0.00','Zero amount is explicit');
check(catalog_price_amount('99999999.99') === '99999999.99','DECIMAL upper limit');
foreach (['','-1','1.234','1e2','100000000','3,000','01','NaN','1.','+2'] as $invalid) {
    check(catalog_price_amount($invalid) === null,'Reject invalid amount '.$invalid);
}
check(!catalog_effective_active('prices',['is_active'=>1,'category_active'=>0,'item_active'=>1,'service_active'=>1]),'Hide inactive category price');
check(catalog_effective_active('prices',['is_active'=>1,'category_active'=>1,'item_active'=>1,'service_active'=>1]),'Show active price');
echo "Catalogue checks passed.\n";

require dirname(__DIR__) . '/app/bookings.php';
check(booking_paise('0.10')+booking_paise('0.20')===30,'Exact decimal arithmetic');
check(booking_decimal(booking_paise('42.25')*3)==='126.75','Exact line total');
check(booking_decimal(booking_paise('99999999.99')*500)==='49999999995.00','Maximum order fits exact monetary arithmetic');
[$minimum,$maximum]=booking_date_bounds();
check(booking_date_valid($minimum)&&booking_date_valid($maximum),'Booking date bounds accepted');
check(!booking_date_valid((new DateTimeImmutable('today'))->format('Y-m-d')),'Reject same-day booking');
check(!booking_date_valid('2026-02-30'),'Reject invalid date');
check(!booking_date_valid("2026-01-01\0"),'Reject malformed date');
[$qty,$errors]=booking_quantities(['7'=>'3','8'=>'0','2'=>'1']);
check(!$errors&&$qty===[2=>1,7=>3],'Normalize only selected positive quantities');
foreach ([['7'=>'-1'],['7'=>'1.5'],['7'=>'100'],['7'=>['x']],['bad'=>'1'],['7'=>'0'],array_fill(1,6,'99'),array_fill(1,51,'1')] as $bad) {
    [, $errors]=booking_quantities($bad);
    check((bool)$errors,'Reject malformed, empty or excessive quantities');
}
echo "Booking checks passed.\n";

require dirname(__DIR__) . '/app/order_management.php';
check(order_next_states('placed')===['confirmed','cancelled'],'Initial transitions');
check(order_next_states('ready')===['delivered'],'Ready may only be delivered');
check(order_next_states('delivered')===[]&&order_next_states('cancelled')===[],'Terminal statuses cannot be reopened');
check(!order_payable('placed')&&!order_payable('cancelled')&&order_payable('confirmed'),'Payments are available only after confirmation');
check(order_payment_status(['status'=>'placed','total_amount'=>'0.00'],null)==='free','Free orders need no payment');
check(order_payment_status(['status'=>'cancelled','total_amount'=>'10.00'],null)==='cancelled','Cancelled orders cannot be paid');
check(payment_utr('012345678901')==='012345678901','Keep leading zeros in UPI reference');
foreach (['', '000000000000','12345','1234567890123','ABCDEFGHIJKL','12345678901x'] as $bad) check(payment_utr($bad)===null,'Reject malformed UPI reference');
check(payment_id_valid('demo.test@bank')&&!payment_id_valid('upi://pay?pa=evil')&&!payment_id_valid('too many spaces@bank'),'Validate UPI address');
$uri=payment_uri('demo.test@bank','Sample Laundry','136.50',42);
check($uri==='upi://pay?pa=demo.test%40bank&pn=Sample%20Laundry&am=136.50&cu=INR&tn=LP-000042','Exact immutable amount and order reference in UPI URI');
$matrix=lp_qr_matrix($uri);
check(count($matrix)===57&&count($matrix[0])===57,'Version 10 QR dimensions');
check(count(lp_qr_codewords($uri))===346,'QR interleaved codeword count');
check(count(lp_qr_codewords(str_repeat('x',LP_QR_MAX_BYTES)))===346,'QR maximum byte capacity');
try {lp_qr_codewords(str_repeat('x',LP_QR_MAX_BYTES+1));throw new RuntimeException('Expected oversize QR to fail');} catch (InvalidArgumentException $ex) {}
check(str_contains(lp_qr_svg($uri),'viewBox="0 0 65 65"'),'Four-module quiet zone');
echo "Order transition, money, UPI reference and local QR checks passed.\n";

require dirname(__DIR__) . '/app/billing.php';
check(billing_number('invoice',42)==='INV-LP-000042','Stable invoice number');
check(billing_number('receipt',42)==='RCP-LP-000042','Stable receipt number');
check(billing_prefix_normalize('  rl-2026-  ')==='RL-2026','Normalize case and optional trailing separator');
check(billing_number('invoice',42,'RL')==='RL-000042','Configured invoice prefix');
check(billing_number('invoice',1234567,'RL-2026')==='RL-2026-1234567','Keep order ID beyond six digits');
check(billing_number('receipt',42,'RL')==='RCP-LP-000042','Custom invoice prefix does not change receipts');
check(strlen(billing_number('invoice',PHP_INT_MAX,str_repeat('A',24)))<=48,'Maximum generated number fits existing database column');
foreach (['','-RL','RL--','RL--2026','RL 2026','RL/2026','<script>',str_repeat('A',25)] as $badPrefix) {
    check(billing_prefix_normalize($badPrefix)===null,'Reject invalid invoice prefix');
}
try { billing_number('invoice',1,'rl');throw new RuntimeException('Expected canonical prefix validation'); } catch (InvalidArgumentException $ex) {}

check(!billing_invoice_eligible('placed')&&!billing_invoice_eligible('cancelled')&&billing_invoice_eligible('confirmed')&&billing_invoice_eligible('delivered'),'Only confirmed/non-cancelled orders have invoices');
[$bill,$billErrors]=billing_settings_validate(['business_name'=>'  Test Laundry  ','business_address'=>"10 Street\r\nPune",'business_phone'=>'+91 98765 43212','business_email'=>'test@example.com']);
check(!$billErrors&&$bill['business_name']==='Test Laundry'&&$bill['business_address']==="10 Street\nPune",'Business contact validation and newline normalization');
[, $billErrors]=billing_settings_validate(['business_name'=>['bad'],'business_address'=>'','business_phone'=>'abc','business_email'=>'bad']);
check(count($billErrors)===4,'Reject empty or malformed business details');
check(billing_pickup_address_lines(['version'=>1,'address'=>['42 Pickup','42 Pickup Avenue','Test Area','Pune, Maharashtra - 411001','Near park']])===['42 Pickup Avenue','Test Area','Pune, Maharashtra - 411001','Near park'],'Postal address excludes the saved label; retains all postal lines and landmark');
check(billing_pickup_address_lines(['version'=>1,'address'=>['Same address','Same address','Area','Pune, Maharashtra - 411001','']])===['Same address','Area','Pune, Maharashtra - 411001'],'Identical label and street still prints the street once; empty landmark omitted');
echo "Billing number and business details checks passed.\n";

require dirname(__DIR__) . '/app/reports.php';
$originalTz=date_default_timezone_get();
date_default_timezone_set('Asia/Kolkata');
$reportToday=new DateTimeImmutable('2024-06-20');
$r=report_range(['preset'=>'today'],$reportToday);
check($r['from']==='2024-06-20'&&$r['to']==='2024-06-20'&&$r['days']===1,'Today preset is a single local calendar date');
$r=report_range(['preset'=>'custom','from'=>'2024-06-15','to'=>'2024-06-15'],$reportToday);
check($r['start_utc']==='2024-06-14 18:30:00'&&$r['end_utc']==='2024-06-15 18:30:00','Report date bounds are half-open UTC in IST');
check(report_range(['preset'=>'7d'],$reportToday)['days']===7,'Last 7 days is inclusive');
check(report_range(['preset'=>'30d'],$reportToday)['days']===30,'Last 30 days is inclusive');
check(report_range(['preset'=>'month'],$reportToday)['from']==='2024-06-01','This month starts on first local day');
foreach ([
    ['preset'=>'custom','from'=>'2024-02-30','to'=>'2024-06-15'],
    ['preset'=>'custom','from'=>'2024-06-15','to'=>'2024-06-14'],
    ['preset'=>'custom','from'=>'2023-01-01','to'=>'2024-06-15'],
    ['preset'=>'custom','from'=>['2024-06-15'],'to'=>'2024-06-16'],
    ['preset'=>'custom','from'=>'2024-06-15','to'=>'2024-06-21'],
    ['preset'=>'not-a-preset']
] as $bad) {
    try { report_range($bad,$reportToday);throw new RuntimeException('Expected invalid report dates to fail.'); } catch (DomainException $ex) {}
}
$daily=report_period_buckets(report_range(['preset'=>'30d'],$reportToday));
check($daily['kind']==='daily'&&count($daily['buckets'])===30,'Daily trend buckets');
$weekly=report_period_buckets(report_range(['preset'=>'custom','from'=>'2024-04-01','to'=>'2024-06-20'],$reportToday));
check($weekly['kind']==='weekly'&&$weekly['buckets'][count($weekly['buckets'])-1]['to']==='2024-06-20','Weekly buckets respect partial last period');
$monthly=report_period_buckets(report_range(['preset'=>'custom','from'=>'2024-01-15','to'=>'2024-06-16'],$reportToday));
check($monthly['kind']==='monthly'&&count($monthly['buckets'])===6&&$monthly['buckets'][0]['from']==='2024-01-15'&&$monthly['buckets'][5]['to']==='2024-06-16','Monthly partial periods');
foreach ([$daily,$weekly,$monthly] as $series) for ($i=1;$i<count($series['buckets']);$i++) {
    check($series['buckets'][$i-1]['end_utc']===$series['buckets'][$i]['start_utc'],'Report buckets have no gaps or overlap');
}
date_default_timezone_set('America/New_York');
$dst=report_range(['preset'=>'custom','from'=>'2024-03-10','to'=>'2024-03-10'],new DateTimeImmutable('2024-03-11'));
check($dst['start_utc']==='2024-03-10 05:00:00'&&$dst['end_utc']==='2024-03-11 04:00:00','DST-local calendar day has correct UTC boundaries');
date_default_timezone_set($originalTz);
check(report_decimal('12345678901234567890.1200')==='12345678901234567890.12','Preserve large exact report decimals');
check(report_money('12345678901234567890.12')==='₹12,345,678,901,234,567,890.12','Format large totals without floats');
foreach (['=1+1','+SUM(1)','-2','@HYPERLINK','  =1+1',"\tNormal","＝1+1"] as $unsafe) {
    check(report_csv_cell($unsafe)==="'".$unsafe,'CSV formula protection');
}
check(report_csv_cell('Wash & Fold')==='Wash & Fold'&&report_csv_cell('123.45')==='123.45','Preserve normal CSV values');
echo "Report calendar bounds, trend buckets, exact amounts and CSV security checks passed.\n";

require dirname(__DIR__) . '/app/notifications.php';
foreach (['new_booking','confirmed','collected','processing','ready','delivered','cancelled','upi_submitted','payment_paid','upi_rejected','payment_reset'] as $kind) {
    check(count(notification_copy($kind))===3,'Known notification copy');
}
check(notification_copy('unknown')===null,'Unknown kind is rejected');
foreach (['0','1','123456789',(string)PHP_INT_MAX] as $id) check(notification_id_valid($id),'Valid notification ID');
foreach (['-1','1.5','1e3','01','9999999999999999999','',null,[]] as $id) check(!notification_id_valid($id),'Reject invalid notification ID');
echo "Notification kinds and ID validation passed.\n";

require dirname(__DIR__) . '/app/branding.php';
check(app_brand_initial('Paper Mug Lab')==='P','Configured brand initial');
check(app_brand_initial('धुलाई')==='धु','Unicode brand initial');
check(app_brand_initial('***')==='L','Safe brand initial fallback');
$brandManifest=app_manifest('Pune & Sons <Laundry>');
check($brandManifest['name']==='Pune & Sons <Laundry>'&&$brandManifest['short_name']===$brandManifest['name'],'Manifest uses full trading name');
check($brandManifest['id']==='./'&&$brandManifest['scope']==='./','Rename retains PWA identity');
echo "Branding and manifest checks passed.\n";

require dirname(__DIR__) . '/app/accounts.php';
check(account_name_valid('Atul Bhalerao')&&account_name_valid('धुलाई'),'Valid profile names');
foreach (['',str_repeat('x',101),"Bad\nName"] as $badName) check(!account_name_valid($badName),'Reject malformed profile names');
echo "Customer account profile validation passed.\n";
