<?php
declare(strict_types=1);
// The owner creation command is CLI-only. Never put bin/ in the web root.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
if ($argc !== 3) {
    fwrite(STDERR,"Usage: php bin/create-owner.php 'Owner name' '9876543210'\nSupply password through standard input.\n");
    exit(1);
}
$name = trim($argv[1]);
$phone = normalized_phone($argv[2]);
$password = rtrim((string)fgets(STDIN),"\r\n");
if ($name === '' || strlen($name)>100 || !$phone || !valid_owner_password($password)) {
    fwrite(STDERR,"Invalid name, mobile number or password (10–72 bytes required).\n");
    exit(1);
}
try {
    $stmt = db()->prepare("INSERT INTO users(name,phone,password_hash,role) VALUES(?,?,?,'owner')");
    $stmt->execute([$name,$phone,password_hash($password,PASSWORD_DEFAULT)]);
    echo "Owner created. Sign in via Owner portal.\n";
} catch (PDOException $ex) {
    fwrite(STDERR,$ex->getCode()==='23000' ? "An owner or account with this number already exists.\n" : "Database setup failed. Check configuration.\n");
    exit(1);
}
