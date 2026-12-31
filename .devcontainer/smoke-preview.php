<?php
// Verifies the seeded accounts, complete migration set, and sample catalogue without printing passwords.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('LP_PREVIEW') !== '1' || getenv('LP_DB_NAME') !== 'laundrypro_preview' || getenv('LP_DB_HOST') !== 'db') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$pdo=db();
$credentials=json_decode(file_get_contents(getenv('HOME').'/.laundrypro-preview-credentials.json'),true,512,JSON_THROW_ON_ERROR);
foreach (['owner','customer'] as $role) {
    $stmt=$pdo->prepare('SELECT password_hash FROM users WHERE role=? AND phone=?');
    $stmt->execute([$role,$credentials[$role.'_phone']]);
    $hash=$stmt->fetchColumn();
    if (!is_string($hash)||!password_verify($credentials[$role.'_password'],$hash)) throw new RuntimeException('Account was not seeded correctly');
}
foreach (['laundry_prices','laundry_orders','laundry_payments','laundry_invoices','laundry_invoice_number_settings','laundry_pickup_requests','laundry_manager_orders','laundry_manager_line_notes','laundry_guest_customers','laundry_pwa_devices'] as $table) {
    $pdo->query("SELECT COUNT(*) FROM $table");
}
if (!(int)$pdo->query('SELECT COUNT(*) FROM laundry_prices')->fetchColumn()) throw new RuntimeException('No sample prices');
if ((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()!==2) throw new RuntimeException('Unexpected duplicate users');
if ((int)$pdo->query("SELECT COUNT(*) FROM laundry_payment_settings WHERE upi_enabled=1")->fetchColumn()!==0) throw new RuntimeException('Real UPI should not be enabled');
echo "Preview accounts, sample catalogue, and schema checks passed.\n";

function preview_request(string $route,?array $post=null,?string $cookie=null):array {
    $options=['method'=>$post===null?'GET':'POST','ignore_errors'=>true,'follow_location'=>0,'timeout'=>10];
    if ($post!==null) {
        $options['content']=http_build_query($post);
        $options['header']="Content-Type: application/x-www-form-urlencoded\r\nCookie: ".$cookie;
    }
    $body=file_get_contents('http://127.0.0.1:8000/index.php?r='.$route,false,stream_context_create(['http'=>$options]));
    return [$body,$http_response_header??[]];
}
foreach (['owner'=>'owner-login','customer'=>'login'] as $role=>$route) {
    [$body,$headers]=preview_request($route);
    if (!is_string($body)||!preg_match('/name="csrf" value="([^"]+)"/',$body,$token)) throw new RuntimeException('Missing login form CSRF');
    $cookie=null;
    foreach ($headers as $header) if (preg_match('/^Set-Cookie: (laundrypro_session=[^;]+)/i',$header,$match)) $cookie=$match[1];
    if ($cookie===null) throw new RuntimeException('No session cookie');
    [,$headers]=preview_request($route,['csrf'=>$token[1],'phone'=>$credentials[$role.'_phone'],'password'=>$credentials[$role.'_password']],$cookie);
    $expected=$role==='owner'?'admin':'dashboard';
    if (!str_contains($headers[0]??'','303')||!in_array('Location: /index.php?r='.$expected,$headers,true)) throw new RuntimeException('Preview sign-in failed for '.$role);
}
echo "Both demo accounts can sign in via the HTTP application.\n";
