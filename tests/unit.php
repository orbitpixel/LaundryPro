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
