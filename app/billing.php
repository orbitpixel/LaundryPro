<?php
declare(strict_types=1);

/** Service invoices and receipts; no tax calculation or bank integration. */
function billing_ready(): bool {
    static $ready=null;
    if ($ready===null) {
        $ready=(int)db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
            AND table_name IN ('laundry_billing_settings','laundry_invoices','laundry_receipts')")->fetchColumn()===3;
    }
    return $ready;
}
const BILLING_DEFAULT_INVOICE_PREFIX='INV-LP';
const BILLING_MAX_INVOICE_PREFIX=24;

function billing_prefix_normalize(string $value): ?string {
    $prefix=strtoupper(trim($value));
    // A single optional trailing hyphen is convenient when entering a prefix.
    if (str_ends_with($prefix,'-')) $prefix=substr($prefix,0,-1);
    if (strlen($prefix)>BILLING_MAX_INVOICE_PREFIX||!preg_match('/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/D',$prefix)) return null;
    return $prefix;
}
function billing_invoice_prefix_ready(): bool {
    static $ready=null;
    if ($ready===null) {
        $ready=(bool)db()->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='laundry_invoice_number_settings'")->fetchColumn();
    }
    return $ready;
}
function billing_invoice_prefix(?PDO $pdo=null,bool $lock=false): string {
    if (!billing_invoice_prefix_ready()) return BILLING_DEFAULT_INVOICE_PREFIX;
    $pdo=$pdo??db();
    $row=$pdo->query('SELECT invoice_prefix FROM laundry_invoice_number_settings WHERE id=1'.($lock?' FOR UPDATE':''))->fetchColumn();
    if ($row===false) return BILLING_DEFAULT_INVOICE_PREFIX;
    $prefix=billing_prefix_normalize((string)$row);
    if ($prefix===null||$prefix!==$row) throw new LogicException('Invalid stored invoice prefix.');
    return $prefix;
}
function billing_save_invoice_prefix(int $ownerId,string $prefix): void {
    $normalized=billing_prefix_normalize($prefix);
    if ($normalized===null||$normalized!==$prefix) throw new DomainException('Enter a valid invoice prefix.');
    if (!billing_invoice_prefix_ready()) throw new DomainException('Import the invoice prefix migration first.');
    db()->prepare('INSERT INTO laundry_invoice_number_settings(id,invoice_prefix,updated_by) VALUES(1,?,?)
        ON DUPLICATE KEY UPDATE invoice_prefix=VALUES(invoice_prefix),updated_by=VALUES(updated_by)')
        ->execute([$prefix,$ownerId]);
}
function billing_number(string $type,int $orderId,string $invoicePrefix=BILLING_DEFAULT_INVOICE_PREFIX): string {
    if ($orderId<1||!in_array($type,['invoice','receipt'],true)) throw new InvalidArgumentException('Invalid document reference.');
    if ($type==='receipt') return 'RCP-'.booking_reference($orderId);
    if (billing_prefix_normalize($invoicePrefix)!==$invoicePrefix) throw new InvalidArgumentException('Invalid invoice prefix.');
    return $invoicePrefix.'-'.str_pad((string)$orderId,6,'0',STR_PAD_LEFT);
}
function billing_invoice_eligible(string $status): bool {
    return in_array($status,['confirmed','collected','processing','ready','delivered'],true);
}
function billing_settings(?PDO $pdo=null,bool $lock=false): ?array {
    $pdo=$pdo??db();
    $row=$pdo->query('SELECT * FROM laundry_billing_settings WHERE id=1'.($lock?' FOR UPDATE':''))->fetch();
    return $row?:null;
}
function billing_settings_validate(array $raw): array {
    $values=[];
    foreach (['business_name','business_address','business_phone','business_email'] as $key) {
        $values[$key]=is_string($raw[$key]??null)?trim($raw[$key]):'';
    }
    $values['business_address']=str_replace(["\r\n","\r"],"\n",$values['business_address']);
    $errors=[];
    $name=$values['business_name'];$address=$values['business_address'];$phone=$values['business_phone'];$email=$values['business_email'];
    if ($name===''||strlen($name)>100||!preg_match('//u',$name)||preg_match('/[\x00-\x1f\x7f]/',$name)) {
        $errors[]='Enter a business name of up to 100 bytes.';
    }
    if ($address===''||strlen($address)>500||!preg_match('//u',$address)||preg_match('/[\x00-\x09\x0b-\x1f\x7f]/',$address)) {
        $errors[]='Enter a business address of up to 500 bytes.';
    }
    $digits=preg_replace('/[^0-9]/','',$phone);
    if (!preg_match('/^[+0-9 ()-]{7,30}$/D',$phone)||strlen($digits)<7||strlen($digits)>15) {
        $errors[]='Enter a valid business contact number.';
    }
    if ($email!==''&&(strlen($email)>160||!filter_var($email,FILTER_VALIDATE_EMAIL))) {
        $errors[]='Enter a valid business email or leave it blank.';
    }
    return [$values,$errors];
}
function billing_save_settings(int $ownerId,array $values): void {
    db()->prepare('INSERT INTO laundry_billing_settings(id,business_name,business_address,business_phone,business_email,updated_by)
        VALUES(1,?,?,?,?,?) ON DUPLICATE KEY UPDATE business_name=VALUES(business_name),business_address=VALUES(business_address),
        business_phone=VALUES(business_phone),business_email=VALUES(business_email),updated_by=VALUES(updated_by)')
        ->execute([$values['business_name'],$values['business_address'],$values['business_phone'],$values['business_email'],$ownerId]);
}
function billing_invoice(int $orderId,?PDO $pdo=null): ?array {
    $pdo=$pdo??db();
    $stmt=$pdo->prepare('SELECT * FROM laundry_invoices WHERE order_id=?');
    $stmt->execute([$orderId]);
    return $stmt->fetch()?:null;
}
function billing_receipt(int $orderId,?PDO $pdo=null): ?array {
    $pdo=$pdo??db();
    $stmt=$pdo->prepare('SELECT * FROM laundry_receipts WHERE order_id=?');
    $stmt->execute([$orderId]);
    return $stmt->fetch()?:null;
}
function billing_snapshot(PDO $pdo,array $order): string {
    $id=(int)$order['id'];
    $stmt=$pdo->prepare('SELECT name,phone FROM users WHERE id=?');
    $stmt->execute([$order['user_id']]);
    $customer=$stmt->fetch();
    if (!$customer) throw new LogicException('Missing invoice customer.');
    $stmt=$pdo->prepare('SELECT category_name,item_name,service_name,quantity,unit_price,line_total FROM laundry_order_items WHERE order_id=? ORDER BY id');
    $stmt->execute([$id]);
    $lines=$stmt->fetchAll();
    $sum=0;$quantity=0;$items=[];
    foreach ($lines as $line) {
        $qty=(int)$line['quantity'];
        $lineTotal=booking_paise((string)$line['line_total']);
        if ($qty<1||$lineTotal!==booking_paise((string)$line['unit_price'])*$qty) throw new LogicException('Invalid invoice line amount.');
        $sum+=$lineTotal;$quantity+=$qty;
        $items[]=[
            'category'=>(string)$line['category_name'],'item'=>(string)$line['item_name'],'service'=>(string)$line['service_name'],
            'quantity'=>$qty,'unit_price'=>(string)$line['unit_price'],'line_total'=>(string)$line['line_total']
        ];
    }
    if (!$items||$sum!==booking_paise((string)$order['total_amount'])||$quantity!==(int)$order['total_quantity'])
        throw new LogicException('Invoice total does not match immutable order lines.');
    return json_encode([
        'version'=>1,'order_reference'=>booking_reference($id),'ordered_at'=>(string)$order['created_at'],
        'pickup_date'=>(string)$order['pickup_date'],'pickup_window'=>booking_slots()[$order['pickup_slot']]??$order['pickup_slot'],
        'customer_name'=>(string)$customer['name'],'customer_phone'=>(string)$customer['phone'],
        'address'=>$order['pickup_slot']==='Shop drop-off'
            ? ['Walk-in','Laundry shop (walk-in)']
            : [(string)$order['pickup_label'],(string)$order['pickup_address_line'],(string)$order['pickup_locality'],
                (string)$order['pickup_city'].', '.$order['pickup_state'].' - '.$order['pickup_postal_code'],(string)$order['pickup_landmark']],
        'quantity'=>$quantity,'lines'=>$items
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}

/**
 * Caller must hold the laundry_orders row lock and be inside its transaction.
 * Both automatic and explicit issuance use this same path; one PK per order
 * prevents duplicate invoices/receipts. Existing documents are never rebuilt.
 */
function billing_issue_locked(PDO $pdo,array $order,int $actor,bool $strict=false): array {
    if (!billing_ready()) {
        if ($strict) throw new DomainException('Import Phase 5 database migration first.');
        return [false,false];
    }
    if (!billing_invoice_eligible($order['status'])) {
        if ($strict) throw new DomainException('Confirm a non-cancelled pickup before issuing documents.');
        return [false,false];
    }
    $id=(int)$order['id'];$createdInvoice=false;$createdReceipt=false;
    $invoice=billing_invoice($id,$pdo);
    if (!$invoice) {
        $settings=billing_settings($pdo,true);
        if (!$settings) {
            if ($strict) throw new DomainException('Save your business details before issuing documents.');
            return [false,false];
        }
        $number=billing_number('invoice',$id,billing_invoice_prefix($pdo,true));
        $snapshot=billing_snapshot($pdo,$order);
        $pdo->prepare('INSERT INTO laundry_invoices
            (order_id,invoice_number,issued_at,issued_by,business_name,business_address,business_phone,business_email,order_snapshot,amount)
            VALUES(?,?,UTC_TIMESTAMP(),?,?,?,?,?,?,?)')
            ->execute([$id,$number,$actor,$settings['business_name'],$settings['business_address'],$settings['business_phone'],
                $settings['business_email'],$snapshot,$order['total_amount']]);
        order_event($pdo,$id,$actor,'invoice_issued',null,'issued',null,null,$number);
        $invoice=billing_invoice($id,$pdo);
        $createdInvoice=true;
    }
    if (!$invoice||$invoice['voided_at']!==null||$invoice['amount']!==$order['total_amount'])
        throw new LogicException('Cannot issue receipt for inconsistent invoice.');
    $payment=order_payment($id,$pdo,true);
    if ($payment&&$payment['state']==='paid'&&!billing_receipt($id,$pdo)) {
        if ($payment['amount']!==$invoice['amount']||booking_paise((string)$payment['amount'])<=0||
            !$payment['verified_at']||!$payment['verified_by']||!in_array($payment['method'],['cash','upi'],true)||
            ($payment['method']==='upi'&&payment_utr((string)$payment['utr'])===null)) {
            throw new LogicException('Cannot issue receipt without a verified matching payment.');
        }
        $number=billing_number('receipt',$id);
        $pdo->prepare('INSERT INTO laundry_receipts
            (order_id,receipt_number,issued_at,issued_by,method,amount,utr,verified_at,verified_by)
            VALUES(?,?,UTC_TIMESTAMP(),?,?,?,?,?,?)')
            ->execute([$id,$number,$actor,$payment['method'],$payment['amount'],$payment['utr'],$payment['verified_at'],$payment['verified_by']]);
        order_event($pdo,$id,$actor,'receipt_issued',null,'issued',$payment['method'],null,$number);
        $createdReceipt=true;
    }
    return [$createdInvoice,$createdReceipt];
}
function billing_issue_order(int $orderId,int $ownerId): string {
    $pdo=db();$pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare('SELECT * FROM laundry_orders WHERE id=? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order=$stmt->fetch();
        if (!$order) throw new DomainException('Order not found.');
        [$invoice,$receipt]=billing_issue_locked($pdo,$order,$ownerId,true);
        $pdo->commit();
        return $invoice&&$receipt?'Invoice and receipt issued.':($receipt?'Receipt issued.':($invoice?'Invoice issued.':'Available documents are already issued.'));
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
function billing_void_locked(PDO $pdo,int $orderId,int $actor,string $reason): void {
    if (!billing_ready()) return;
    if (billing_receipt($orderId,$pdo)) throw new DomainException('An order with a payment receipt cannot be cancelled.');
    $stmt=$pdo->prepare('UPDATE laundry_invoices SET voided_at=UTC_TIMESTAMP(),void_reason=? WHERE order_id=? AND voided_at IS NULL');
    $stmt->execute([$reason,$orderId]);
    if ($stmt->rowCount()===1) order_event($pdo,$orderId,$actor,'invoice_voided','issued','void',null,null,$reason);
}
/** Version-1 snapshots keep the saved address nickname at position zero.
 * It is not a postal address line; retain it in storage, but omit it on documents.
 */
function billing_pickup_address_lines(array $snapshot): array {
    return array_values(array_filter(array_slice($snapshot['address'],1),static fn($part)=>$part!==''));
}
function billing_get_document(array $user,int $orderId,string $type): ?array {
    if (!in_array($type,['invoice','receipt'],true)) return null;
    $owner=$user['role']==='owner';
    $stmt=db()->prepare('SELECT i.* FROM laundry_invoices i JOIN laundry_orders o ON o.id=i.order_id
        WHERE i.order_id=?'.($owner?'':' AND o.user_id=?'));
    $stmt->execute($owner?[$orderId]:[$orderId,(int)$user['id']]);
    $invoice=$stmt->fetch();
    if (!$invoice) return null;
    $receipt=$type==='receipt'?billing_receipt($orderId):null;
    if ($type==='receipt'&&(!$receipt||$invoice['voided_at']!==null)) return null;
    $snapshot=json_decode($invoice['order_snapshot'],true,512,JSON_THROW_ON_ERROR);
    if (($snapshot['version']??null)!==1) throw new LogicException('Unsupported invoice snapshot.');
    return ['invoice'=>$invoice,'snapshot'=>$snapshot,'receipt'=>$receipt,'type'=>$type];
}
function billing_list(int $page,string $filter): array {
    $filters=[
        'all'=>'','issued'=>'i.order_id IS NOT NULL AND i.voided_at IS NULL',
        'receipts'=>'r.order_id IS NOT NULL','void'=>'i.voided_at IS NOT NULL',
        'missing'=>"o.status IN ('confirmed','collected','processing','ready','delivered') AND (i.order_id IS NULL OR (p.state='paid' AND r.order_id IS NULL))"
    ];
    $where=$filters[$filter]??'';
    $from=' FROM laundry_orders o JOIN users u ON u.id=o.user_id
        LEFT JOIN laundry_payments p ON p.order_id=o.id
        LEFT JOIN laundry_invoices i ON i.order_id=o.id LEFT JOIN laundry_receipts r ON r.order_id=o.id'.($where!==''?' WHERE '.$where:'');
    $count=(int)db()->query('SELECT COUNT(*)'.$from)->fetchColumn();
    $pages=max(1,(int)ceil($count/25));$page=min(max(1,$page),$pages);$offset=($page-1)*25;
    $rows=db()->query('SELECT o.id,o.status,o.total_amount,u.name customer_name,p.state payment_state,
        i.invoice_number,i.voided_at,r.receipt_number'.$from.' ORDER BY o.id DESC LIMIT 25 OFFSET '.$offset)->fetchAll();
    return [$rows,$page,$pages];
}
