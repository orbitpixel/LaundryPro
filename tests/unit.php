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
check(!valid_password('short'),'Reject short password');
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
