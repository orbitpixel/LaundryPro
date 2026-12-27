<?php
declare(strict_types=1);

const NOTICE_PAGE_SIZE=20;

function notifications_ready(): bool {
    static $ready=null;
    if ($ready===null) {
        $ready=(bool)db()->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='laundry_notifications'")->fetchColumn();
    }
    return $ready;
}
function notification_copy(string $kind): ?array {
    return match($kind) {
        'new_booking'=>['New pickup request','Review the requested pickup and confirm availability.','orders'],
        'upi_submitted'=>['UPI payment awaiting verification','Check the actual bank credit before marking the order paid.','payment'],
        'confirmed'=>['Pickup confirmed','Your laundry pickup has been confirmed.','calendar'],
        'collected'=>['Laundry collected','Your laundry has been collected.','orders'],
        'processing'=>['Laundry in progress','Your garments are being cleaned.','services'],
        'ready'=>['Ready for delivery','Your laundry is ready for delivery.','check'],
        'delivered'=>['Laundry delivered','Your order has been delivered.','check'],
        'cancelled'=>['Pickup cancelled','Open your order to see the cancellation details.','close'],
        'payment_paid'=>['Payment verified','Your payment has been verified by the laundry owner.','payment'],
        'upi_rejected'=>['UPI payment needs attention','Your payment reference could not be verified. Open the order for details.','payment'],
        'payment_reset'=>['Payment method reset','You can choose a payment method again from your order.','payment'],
        default=>null
    };
}
/** Called in the same database transaction as the booking or audit event. */
function notification_enqueue(PDO $pdo,int $orderId,string $key,string $kind,string $role): void {
    if (!notifications_ready()) return;
    if (!notification_copy($kind)||!in_array($role,['owner','customer'],true)) throw new LogicException('Invalid notification.');
    if ($role==='owner') {
        $sql="INSERT INTO laundry_notifications(recipient_id,order_id,event_key,kind)
            SELECT u.id,?,?,? FROM users u WHERE u.role='owner'
            ON DUPLICATE KEY UPDATE id=laundry_notifications.id";
    } else {
        $sql="INSERT INTO laundry_notifications(recipient_id,order_id,event_key,kind)
            SELECT o.user_id,o.id,?,? FROM laundry_orders o WHERE o.id=?
            ON DUPLICATE KEY UPDATE id=laundry_notifications.id";
    }
    $pdo->prepare($sql)->execute($role==='owner'?[$orderId,$key,$kind]:[$key,$kind,$orderId]);
}
function notification_event(PDO $pdo,int $orderId,int $eventId,string $event,string $state): void {
    $kind=match($event) {
        'status'=>$state,
        'upi_submitted','payment_paid','upi_rejected','payment_reset'=>$event,
        default=>null
    };
    if ($kind!==null&&notification_copy($kind)) {
        notification_enqueue($pdo,$orderId,'event:'.$eventId,$kind,$kind==='upi_submitted'?'owner':'customer');
    }
}
function notification_summary(int $recipient): array {
    if (!notifications_ready()) return ['available'=>false,'unread'=>0,'latest'=>'0'];
    $stmt=db()->prepare('SELECT COUNT(CASE WHEN read_at IS NULL THEN 1 END) unread, COALESCE(MAX(id),0) latest
        FROM laundry_notifications WHERE recipient_id=?');
    $stmt->execute([$recipient]);$row=$stmt->fetch();
    return ['available'=>true,'unread'=>(int)$row['unread'],'latest'=>(string)$row['latest']];
}
function notification_list(int $recipient,bool $unread,int $page): array {
    $where='recipient_id=?'.($unread?' AND read_at IS NULL':'');
    $pdo=db();$stmt=$pdo->prepare("SELECT COUNT(*) FROM laundry_notifications WHERE $where");$stmt->execute([$recipient]);
    $pages=max(1,(int)ceil((int)$stmt->fetchColumn()/NOTICE_PAGE_SIZE));$page=min(max(1,$page),$pages);
    $offset=($page-1)*NOTICE_PAGE_SIZE;
    $stmt=$pdo->prepare("SELECT id,order_id,kind,created_at,read_at FROM laundry_notifications WHERE $where ORDER BY id DESC LIMIT ".NOTICE_PAGE_SIZE." OFFSET ".$offset);
    $stmt->execute([$recipient]);
    return [$stmt->fetchAll(),$page,$pages];
}
function notification_open(array $user,int $id): ?int {
    $recipient=(int)$user['id'];$pdo=db();
    $stmt=$pdo->prepare('SELECT order_id FROM laundry_notifications WHERE id=? AND recipient_id=?');
    $stmt->execute([$id,$recipient]);$order=$stmt->fetchColumn();
    if (!$order||!booking_order($user,(int)$order)) return null;
    $pdo->prepare('UPDATE laundry_notifications SET read_at=COALESCE(read_at,UTC_TIMESTAMP()) WHERE id=? AND recipient_id=?')
        ->execute([$id,$recipient]);
    return (int)$order;
}
function notification_mark_all(int $recipient,string $latest): void {
    // Mark only the rows that existed when the inbox was shown. Concurrent new alerts stay unread.
    $stmt=db()->prepare('UPDATE laundry_notifications SET read_at=UTC_TIMESTAMP() WHERE recipient_id=? AND read_at IS NULL AND id<=?');
    $stmt->execute([$recipient,$latest]);
}
function notification_id_valid(mixed $value): bool {
    return is_string($value)&&preg_match('/^(?:0|[1-9][0-9]{0,18})$/D',$value)===1
        && (strlen($value)<19||strcmp($value,(string)PHP_INT_MAX)<=0);
}
