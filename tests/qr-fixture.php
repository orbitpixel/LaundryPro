<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/bookings.php';
require dirname(__DIR__).'/app/order_management.php';
$payloads=[
    payment_uri('test@bank','Sample Laundry','136.50',42),
    payment_uri('shop.name@bank','Laundry & Dry Cleaning','49999999995.00',PHP_INT_MAX),
    str_repeat('x',LP_QR_MAX_BYTES)
];
foreach ($payloads as $payload) {
    echo json_encode(['payload'=>$payload,'matrix'=>lp_qr_matrix($payload),'mask0'=>lp_qr_matrix($payload,0)],JSON_THROW_ON_ERROR)."\n";
}
