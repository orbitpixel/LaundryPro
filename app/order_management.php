<?php
declare(strict_types=1);

require_once __DIR__.'/qr.php';

function operations_ready(): bool {
    static $ready=null;
    if ($ready===null) {
        $ready=(int)db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
            AND table_name IN ('laundry_payment_settings','laundry_payments','laundry_order_events')")->fetchColumn()===3;
    }
    return $ready;
}
function order_progression(): array {
    return ['placed','confirmed','collected','processing','ready','delivered'];
}
function order_next_states(string $state): array {
    return match($state) {
        'placed'=>['confirmed','cancelled'],
        'confirmed'=>['collected','cancelled'],
        'collected'=>['processing'],
        'processing'=>['ready'],
        'ready'=>['delivered'],
        default=>[]
    };
}
function order_payable(string $status): bool {
    return in_array($status,['confirmed','collected','processing','ready','delivered'],true);
}
function order_payment_status(array $order,?array $payment): string {
    if ($order['status']==='cancelled') return 'cancelled';
    if (booking_paise((string)$order['total_amount'])===0) return 'free';
    return $payment['state']??'unpaid';
}
function payment_status_label(string $state): string {
    return match($state) {
        'pending'=>'Awaiting verification','paid'=>'Paid','free'=>'No charge','cancelled'=>'Cancelled',
        default=>'Unpaid'
    };
}
function payment_method_label(?string $method): string {
    return match($method) {'cash'=>'Cash','upi'=>'UPI',default=>'Not selected'};
}
function payment_utr(string $value): ?string {
    return preg_match('/^[0-9]{12}$/D',$value)&&$value!=='000000000000'?$value:null;
}
function payment_id_valid(string $value): bool {
    return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}@[A-Za-z0-9][A-Za-z0-9.-]{0,31}$/D',$value)===1;
}
function payment_uri(string $upi,string $name,string $amount,int $orderId): string {
    if (!payment_id_valid($upi)||!preg_match('//u',$name)||trim($name)===''||strlen($name)>80||
        preg_match('/[\x00-\x1f\x7f]/',$name)||booking_paise($amount)<=0||$orderId<1) {
        throw new InvalidArgumentException('Invalid UPI payment details.');
    }
    $uri='upi://pay?'.http_build_query([
        'pa'=>$upi,'pn'=>$name,'am'=>$amount,'cu'=>'INR','tn'=>booking_reference($orderId)
    ],'','&',PHP_QUERY_RFC3986);
    if (strlen($uri)>LP_QR_MAX_BYTES) throw new InvalidArgumentException('UPI QR details are too long. Shorten the payee name or UPI ID.');
    return $uri;
}
function payment_settings(?PDO $pdo=null,bool $lock=false): array {
    $pdo=$pdo??db();
    $result=$pdo->query('SELECT * FROM laundry_payment_settings WHERE id=1'.($lock?' FOR UPDATE':''))->fetch();
    return $result?:['upi_enabled'=>0,'upi_id'=>'','payee_name'=>''];
}
function payment_settings_values(): array {
    $enabled=field('upi_enabled')==='1'?1:0;
    $upi=field('upi_id');$name=field('payee_name');$errors=[];
    if ($enabled||$upi!==''||$name!=='') {
        try {
            // Check capacity against the maximum possible stored order amount and reference length.
            payment_uri($upi,$name,'999999999999.99',PHP_INT_MAX);
        } catch (InvalidArgumentException $ex) {
            $errors[]=$ex->getMessage().' Enter a valid UPI ID and short payee name.';
        }
    }
    return [['upi_enabled'=>$enabled,'upi_id'=>$upi,'payee_name'=>$name],$errors];
}
function payment_settings_save(int $ownerId,array $values): void {
    $stmt=db()->prepare('INSERT INTO laundry_payment_settings(id,upi_enabled,upi_id,payee_name,updated_by) VALUES(1,?,?,?,?)
        ON DUPLICATE KEY UPDATE upi_enabled=VALUES(upi_enabled),upi_id=VALUES(upi_id),payee_name=VALUES(payee_name),updated_by=VALUES(updated_by)');
    $stmt->execute([$values['upi_enabled'],$values['upi_id'],$values['payee_name'],$ownerId]);
}
function order_payment(int $orderId,?PDO $pdo=null,bool $lock=false): ?array {
    $pdo=$pdo??db();
    $stmt=$pdo->prepare('SELECT * FROM laundry_payments WHERE order_id=?'.($lock?' FOR UPDATE':''));
    $stmt->execute([$orderId]);
    return $stmt->fetch()?:null;
}
function order_events(int $orderId): array {
    $stmt=db()->prepare('SELECT event_type,old_state,new_state,method,utr,note,created_at FROM laundry_order_events WHERE order_id=? ORDER BY id');
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}
function order_event(PDO $pdo,int $orderId,int $actor,string $event,?string $from,string $to,?string $method=null,?string $utr=null,?string $note=null): void {
    $stmt=$pdo->prepare('INSERT INTO laundry_order_events(order_id,actor_user_id,event_type,old_state,new_state,method,utr,note) VALUES(?,?,?,?,?,?,?,?)');
    $stmt->execute([$orderId,$actor,$event,$from,$to,$method,$utr,$note]);
    notification_event($pdo,$orderId,(int)$pdo->lastInsertId(),$event,$to);
}
function order_timestamp(string $value): string {
    return (new DateTimeImmutable($value,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('j M Y, g:i A');
}

/**
 * Every mutation acquires the order lock before looking at payment state.
 * This serializes actions on the same order, validates the current role and state,
 * and commits the corresponding audit event atomically.
 */
function order_action(array $user,int $orderId,string $action,array $input): string {
    $owner=$user['role']==='owner';
    $actor=(int)$user['id'];
    $allowed=$owner?['status','verify','reject','reset']:['select','submit'];
    if ($owner&&manager_order_meta($orderId)) array_push($allowed,'select','submit');
    if (!in_array($action,$allowed,true)) throw new DomainException('This action is not available for your account.');
    $pdo=db();$pdo->beginTransaction();
    try {
        if (!$owner) customer_require_active_locked($pdo,$actor);
        $stmt=$pdo->prepare('SELECT * FROM laundry_orders WHERE id=?'.($owner?'':' AND user_id=?').' FOR UPDATE');
        $stmt->execute($owner?[$orderId]:[$orderId,$actor]);
        $order=$stmt->fetch();
        if (!$order) throw new DomainException('Order not found.');
        $payment=order_payment($orderId,$pdo,true);
        $state=$payment['state']??'unpaid';
        $status=$order['status'];
        $amount=(string)$order['total_amount'];
        $free=booking_paise($amount)===0;
        if ($payment&&$payment['amount']!==$amount) throw new DomainException('Payment amount does not match the order. Contact support before proceeding.');
        if ($action==='status') {
            $next=$input['next']??'';
            if (($input['current']??'')!==$status || !in_array($next,order_next_states($status),true)) {
                throw new DomainException('Order status has changed or this transition is not allowed. Reload the order.');
            }
            $note=null;
            if ($next==='cancelled') {
                $note=$input['reason']??'';
                if ($state!=='unpaid') throw new DomainException('An order with a pending or verified payment cannot be cancelled here. Resolve payment separately.');
                if (($input['confirm']??'')!=='1'||$note===''||strlen($note)>240) throw new DomainException('Enter a cancellation reason and confirm you have checked that no payment was received.');
            }
            if ($next==='delivered'&&!$free&&$state!=='paid') throw new DomainException('Verify the full payment before marking this order delivered.');
            $pdo->prepare('UPDATE laundry_orders SET status=? WHERE id=?')->execute([$next,$orderId]);
            order_event($pdo,$orderId,$actor,'status',$status,$next,null,null,$note);
            $order['status']=$next;
            if ($next==='cancelled') billing_void_locked($pdo,$orderId,$actor,(string)$note);
            else billing_issue_locked($pdo,$order,$actor);
            $message='Order status updated.';
        } else {
            if ($status==='cancelled'||$free) throw new DomainException('Payment is not required for this order.');
            if ($status==='delivered') throw new DomainException('This order is already complete.');
            if ($action==='select') {
                if ($payment) throw new DomainException('A payment method is already selected for this order.');
                $method=$input['method']??'';
                if (!in_array($method,['cash','upi'],true)) throw new DomainException('Choose cash or UPI.');
                $upi=null;$name=null;
                if ($method==='upi') {
                    $settings=payment_settings($pdo,true);
                    if (!(int)$settings['upi_enabled']) throw new DomainException('UPI is not available. Choose cash.');
                    $upi=$settings['upi_id'];$name=$settings['payee_name'];
                    payment_uri($upi,$name,$amount,$orderId);
                }
                $pdo->prepare('INSERT INTO laundry_payments(order_id,method,amount,upi_id,payee_name) VALUES(?,?,?,?,?)')
                    ->execute([$orderId,$method,$amount,$upi,$name]);
                order_event($pdo,$orderId,$actor,'payment_selected',null,'unpaid',$method);
                $message='Payment method selected.';
            } elseif ($action==='reset') {
                $reason=$input['reason']??'';
                if (!$payment||$state!=='unpaid'||($input['method']??'')!==$payment['method']) throw new DomainException('Only the matching unpaid payment method can be reset.');
                if (($input['confirm']??'')!=='1'||$reason===''||strlen($reason)>240) throw new DomainException('Confirm no payment was received and enter a reason before resetting the method.');
                $pdo->prepare('DELETE FROM laundry_payments WHERE order_id=?')->execute([$orderId]);
                order_event($pdo,$orderId,$actor,'payment_reset','unpaid','unpaid',$payment['method'],null,$reason);
                $message='Unpaid method reset. The customer can choose another method.';
            } else {
                if (!order_payable($status)) throw new DomainException('Wait until the owner confirms your pickup before paying.');
                if (!$payment) throw new DomainException('The customer must select a payment method first.');
                $method=$payment['method'];
                if ($action==='submit') {
                    if ($method!=='upi'||$state!=='unpaid') throw new DomainException('A UPI reference cannot be submitted in the current payment state.');
                    $utr=payment_utr($input['utr']??'');
                    if (!$utr) throw new DomainException('Enter the 12-digit UPI transaction reference (RRN) from your payment app.');
                    $pdo->prepare("UPDATE laundry_payments SET state='pending',utr=?,submitted_at=UTC_TIMESTAMP(),rejection_reason=NULL WHERE order_id=?")
                        ->execute([$utr,$orderId]);
                    order_event($pdo,$orderId,$actor,'upi_submitted','unpaid','pending','upi',$utr);
                    $message='Reference submitted. The owner must verify the bank credit.';
                } elseif ($action==='verify') {
                    if (($input['confirm']??'')!=='1') throw new DomainException('Confirm that you received the exact full amount before marking paid.');
                    $expected=$method==='cash'?'unpaid':'pending';
                    if ($state!==$expected||($input['method']??'')!==$method||
                        ($method==='upi'&&($input['utr']??'')!==$payment['utr'])) {
                        throw new DomainException('The payment details have changed or payment is already verified. Reload the order.');
                    }
                    $pdo->prepare("UPDATE laundry_payments SET state='paid',verified_at=UTC_TIMESTAMP(),verified_by=?,rejection_reason=NULL WHERE order_id=?")
                        ->execute([$actor,$orderId]);
                    order_event($pdo,$orderId,$actor,'payment_paid',$state,'paid',$method,$payment['utr']);
                    billing_issue_locked($pdo,$order,$actor);
                    $message='Payment verified and marked paid.';
                } elseif ($action==='reject') {
                    $reason=$input['reason']??'';
                    if ($method!=='upi'||$state!=='pending'||($input['utr']??'')!==$payment['utr']) throw new DomainException('There is no matching pending UPI reference to reject.');
                    if ($reason===''||strlen($reason)>240) throw new DomainException('Enter the reason the reference could not be verified (up to 240 bytes).');
                    // The rejected reference remains in the audit event; it is no longer reserved.
                    $pdo->prepare("UPDATE laundry_payments SET state='unpaid',utr=NULL,submitted_at=NULL,rejection_reason=? WHERE order_id=?")
                        ->execute([$reason,$orderId]);
                    order_event($pdo,$orderId,$actor,'upi_rejected','pending','unpaid','upi',$payment['utr'],$reason);
                    $message='Reference rejected. The customer can submit a corrected reference.';
                } else throw new DomainException('Unknown payment action.');
            }
        }
        $pdo->commit();
        return $message;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex instanceof PDOException&&$ex->getCode()==='23000'&&$action==='submit') {
            throw new DomainException('This transaction reference is already assigned to a payment. Contact the owner if it is yours.');
        }
        throw $ex;
    }
}
function payment_overview(): array {
    return db()->query("SELECT
        COALESCE(SUM(CASE WHEN p.state='paid' THEN p.amount ELSE 0 END),0) received,
        COALESCE(SUM(CASE WHEN o.status<>'cancelled' AND o.total_amount>0 AND COALESCE(p.state,'unpaid')<>'paid' THEN o.total_amount ELSE 0 END),0) outstanding,
        COALESCE(SUM(CASE WHEN p.state='pending' THEN 1 ELSE 0 END),0) pending_count
        FROM laundry_orders o LEFT JOIN laundry_payments p ON p.order_id=o.id")->fetch();
}
