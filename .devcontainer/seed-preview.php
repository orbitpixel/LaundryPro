<?php
declare(strict_types=1);
// Preview only. Never use this command on a real customer or production database.
if (PHP_SAPI !== 'cli' || getenv('LP_PREVIEW') !== '1'
    || getenv('LP_DB_NAME') !== 'laundrypro_preview' || getenv('LP_DB_HOST') !== 'db') {
    fwrite(STDERR, "This script is restricted to the isolated preview container.\n");
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = db();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'laundrypro_preview') {
    throw new RuntimeException('Unexpected preview database.');
}
// Docker initializes migrations for a new volume only. Apply these additive
// CREATE TABLE IF NOT EXISTS migrations on existing preview volumes too.
foreach (['009_manager_pickups.sql','010_pwa_install_tracking.sql'] as $filename) {
    $migration = file_get_contents(dirname(__DIR__) . '/database/migrations/' . $filename);
    if ($migration === false) {
        throw new RuntimeException('Preview migration is missing: '.$filename);
    }
    foreach (explode(';', $migration) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
}
$credentialFile = rtrim((string)getenv('HOME'), '/') . '/.laundrypro-preview-credentials.json';
if (!is_dir(dirname($credentialFile)) || dirname($credentialFile) === '/') {
    throw new RuntimeException('No private home directory.');
}
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    echo "Existing preview accounts retained.\n";
    if (is_file($credentialFile)) echo "Credentials: cat ~/.laundrypro-preview-credentials.json\n";
    exit(0);
}
$ownerPhone = '+919999999991';
$customerPhone = '+919999999992';
$credentials = [
    'owner_phone' => $ownerPhone,
    'owner_password' => bin2hex(random_bytes(16)),
    'customer_phone' => $customerPhone,
    'customer_password' => bin2hex(random_bytes(16)),
];
umask(0077);
if (file_put_contents($credentialFile, json_encode($credentials, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n", LOCK_EX) === false) {
    throw new RuntimeException('Unable to save private demo credentials.');
}
chmod($credentialFile, 0600);
$pdo->beginTransaction();
try {
    $insert = $pdo->prepare('INSERT INTO users (role,name,phone,password_hash) VALUES (?,?,?,?)');
    $insert->execute(['owner','Demo Owner',$ownerPhone,password_hash($credentials['owner_password'], PASSWORD_DEFAULT)]);
    $owner = (int)$pdo->lastInsertId();
    $insert->execute(['customer','Demo Customer',$customerPhone,password_hash($credentials['customer_password'], PASSWORD_DEFAULT)]);
    $customer = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO addresses (user_id,label,address_line,locality,city,state,postal_code,landmark) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$customer,'Demo address','Example street 1','Test locality','Pune','Maharashtra','411001','']);
    // Example prices, not real rates. UPI remains disabled so no real transactions occur.
    $pdo->exec("INSERT INTO laundry_prices (item_id,service_id,amount)
        SELECT i.id,s.id,CASE s.name WHEN 'Ironing' THEN 10.00 WHEN 'Wash & Fold' THEN 25.00 WHEN 'Wash & Iron' THEN 40.00 ELSE 90.00 END
        FROM laundry_items i CROSS JOIN laundry_services s");
    $pdo->prepare('INSERT INTO laundry_billing_settings (id,business_name,business_address,business_phone,business_email,updated_by) VALUES (1,?,?,?,?,?)')
        ->execute(['LaundryPro Demo','Example business address, Pune','+919999999991','',$owner]);
    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    throw $ex;
}
echo "Demo catalogue and accounts created. No real customer data imported.\n";
echo "Credentials: cat ~/.laundrypro-preview-credentials.json\n";
