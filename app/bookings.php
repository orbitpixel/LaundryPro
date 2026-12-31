<?php
declare(strict_types=1);

const BOOKING_MAX_QUANTITY = 500;
const BOOKING_MAX_LINES = 50;
const BOOKING_MAX_LINE_QUANTITY = 99;

function booking_ready(): bool {
    $stmt = db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name IN ('laundry_orders','laundry_order_items')");
    return (int)$stmt->fetchColumn() === 2;
}
function booking_slots(): array {
    return ['morning'=>'9 AM – 12 PM','afternoon'=>'12 PM – 3 PM','evening'=>'3 PM – 6 PM'];
}
function booking_date_bounds(): array {
    $today = new DateTimeImmutable('today');
    return [$today->modify('+1 day')->format('Y-m-d'),$today->modify('+30 days')->format('Y-m-d')];
}
function booking_date_valid(string $date): bool {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)) return false;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) return false;
    [$min,$max] = booking_date_bounds();
    return $date >= $min && $date <= $max;
}
function booking_paise(string $amount): int {
    // MySQL DECIMAL returns exact strings. No floats are involved.
    if (!preg_match('/^(0|[1-9][0-9]{0,11})\.([0-9]{2})$/D',$amount,$m)) {
        throw new InvalidArgumentException('Invalid stored money amount');
    }
    return (int)$m[1]*100+(int)$m[2];
}
function booking_decimal(int $paise): string {
    if ($paise < 0) throw new InvalidArgumentException('Invalid amount');
    return intdiv($paise,100).'.'.str_pad((string)($paise%100),2,'0',STR_PAD_LEFT);
}
function booking_reference(int $id): string {
    return 'LP-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);
}
function booking_rate_snapshot(array $rate): array {
    return [(string)$rate['amount'],(string)$rate['category_name'],(string)$rate['item_name'],(string)$rate['service_name']];
}
function booking_issue_quote(array $rates): string {
    $quotes = $_SESSION['booking_quotes'] ?? [];
    $quotes = array_filter($quotes,fn($q)=>$q['expires'] >= time());
    while (count($quotes)>=5) array_shift($quotes);
    $prices = [];
    foreach ($rates as $rate) $prices[(int)$rate['id']] = booking_rate_snapshot($rate);
    $token = bin2hex(random_bytes(32));
    $quotes[$token] = ['expires'=>time()+1800,'rates'=>$prices];
    $_SESSION['booking_quotes'] = $quotes;
    return $token;
}
function booking_find_quote(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $quote = $_SESSION['booking_quotes'][$token] ?? null;
    return $quote && $quote['expires'] >= time() ? $quote['rates'] : null;
}
function booking_quantities(mixed $raw): array {
    $errors = [];
    $selected = [];
    $total = 0;
    if (!is_array($raw)) return [[],['Select at least one laundry item.']];
    foreach ($raw as $key=>$value) {
        $id = catalog_id((string)$key);
        if (!$id || !is_string($value) || !preg_match('/^(?:0|[1-9][0-9]?)$/D',$value)) {
            $errors[] = 'Enter whole quantities between 0 and 99.';
            break;
        }
        $qty = (int)$value;
        if ($qty === 0) continue;
        $selected[$id] = $qty;
        $total += $qty;
        if (count($selected)>BOOKING_MAX_LINES || $total>BOOKING_MAX_QUANTITY) {
            $errors[] = 'Maximum 50 different rates and 500 garments per booking.';
            break;
        }
    }
    if (!$selected && !$errors) $errors[] = 'Select at least one laundry item.';
    ksort($selected);
    return [$selected,$errors];
}
function booking_values(): array {
    [$quantities,$errors] = booking_quantities($_POST['quantity'] ?? null);
    $addressId = catalog_id(field('address_id'));
    $date = field('pickup_date');
    $slot = field('pickup_slot');
    $notes = field('notes');
    if (!$addressId) $errors[] = 'Choose one of your saved addresses.';
    if (!booking_date_valid($date)) $errors[] = 'Choose a pickup date from tomorrow through the next 30 days.';
    if (!isset(booking_slots()[$slot])) $errors[] = 'Choose a pickup time window.';
    if (strlen($notes)>500) $errors[] = 'Notes must be 500 bytes or fewer.';
    // The marker after all quantity controls detects PHP form-input truncation.
    if (field('form_end') !== '1') $errors[] = 'The booking form was incomplete. Reload and try again.';
    return [['quantities'=>$quantities,'address_id'=>$addressId,'pickup_date'=>$date,'pickup_slot'=>$slot,'notes'=>$notes],$errors];
}

function booking_existing(int $userId,string $token): ?int {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $stmt = db()->prepare('SELECT id FROM laundry_orders WHERE user_id=? AND request_key=?');
    $stmt->execute([$userId,$token]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int)$id;
}

function booking_locked_lines(PDO $pdo,array $quantities,array $quote): array {
    if (!$quantities) throw new DomainException('Select at least one laundry item.');
    $ids = array_keys($quantities);
    $placeholders = implode(',',array_fill(0,count($ids),'?'));
    $stmt = $pdo->prepare("SELECT p.id,p.amount,c.name category_name,i.name item_name,s.name service_name
        FROM laundry_prices p JOIN laundry_items i ON i.id=p.item_id
        JOIN laundry_categories c ON c.id=i.category_id
        JOIN laundry_services s ON s.id=p.service_id
        WHERE p.id IN ($placeholders) AND p.is_active=1 AND i.is_active=1 AND c.is_active=1 AND s.is_active=1
        ORDER BY p.id FOR UPDATE");
    $stmt->execute($ids);
    $rates = $stmt->fetchAll();
    if (count($rates)!==count($ids)) throw new DomainException('One or more selected rates are no longer available. Review the current price list.');
    $total = 0;
    $lines = [];
    foreach ($rates as $rate) {
        $id = (int)$rate['id'];
        if (!isset($quote[$id]) || $quote[$id] !== booking_rate_snapshot($rate)) {
            throw new DomainException('A selected price or catalogue entry has changed. Review the updated rates before submitting again.');
        }
        $qty = $quantities[$id];
        $line = booking_paise($rate['amount'])*$qty;
        $total += $line;
        $lines[] = [$id,$rate['category_name'],$rate['item_name'],$rate['service_name'],$qty,$rate['amount'],booking_decimal($line)];
    }
    return [$lines,$total];
}

function booking_create(int $userId,string $token,array $values,array $quote): int {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        customer_require_active_locked($pdo,$userId);
        // Serialize against concurrent price edits and address deletion.
        $stmt = $pdo->prepare('SELECT * FROM addresses WHERE id=? AND user_id=? FOR UPDATE');
        $stmt->execute([$values['address_id'],$userId]);
        $address = $stmt->fetch();
        if (!$address) throw new DomainException('Choose a saved pickup address belonging to your account.');
        if (!booking_date_valid($values['pickup_date'])) throw new DomainException('The pickup date is no longer available. Choose another date.');
        $quantities = $values['quantities'];
        [$lines,$total] = booking_locked_lines($pdo,$quantities,$quote);
        $stmt = $pdo->prepare('INSERT INTO laundry_orders
            (user_id,request_key,address_id,pickup_label,pickup_address_line,pickup_locality,pickup_city,pickup_state,pickup_postal_code,pickup_landmark,pickup_date,pickup_slot,notes,total_quantity,total_amount)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$userId,$token,$address['id'],$address['label'],$address['address_line'],$address['locality'],$address['city'],$address['state'],$address['postal_code'],$address['landmark'],$values['pickup_date'],$values['pickup_slot'],$values['notes'],array_sum($quantities),booking_decimal($total)]);
        $orderId = (int)$pdo->lastInsertId();
        $stmt = $pdo->prepare('INSERT INTO laundry_order_items(order_id,price_id,category_name,item_name,service_name,quantity,unit_price,line_total) VALUES(?,?,?,?,?,?,?,?)');
        foreach ($lines as $line) $stmt->execute([$orderId,...$line]);
        notification_enqueue($pdo,$orderId,'booking:'.$orderId,'new_booking','owner');
        $pdo->commit();
        return $orderId;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // A repeated submission cannot create a duplicate order.
        if ($ex instanceof PDOException && $ex->getCode()==='23000') {
            $existing = booking_existing($userId,$token);
            if ($existing !== null) return $existing;
        }
        throw $ex;
    }
}

function booking_orders(array $user,int $page,string $filter='',string $statusFilter=''): array {
    $owner = $user['role']==='owner';
    $ready=operations_ready();
    $join=$ready?' LEFT JOIN laundry_payments p ON p.order_id=o.id':'';
    $conditions=$owner?[]:['o.user_id=?'];
    $args=$owner?[]:[(int)$user['id']];
    $paymentState="CASE WHEN o.status='cancelled' THEN 'cancelled' WHEN o.total_amount=0 THEN 'free' ELSE COALESCE(p.state,'unpaid') END";
    if ($ready&&$owner&&in_array($filter,['unpaid','pending','paid'],true)) {
        $conditions[]="($paymentState)=?";
        $args[]=$filter;
    }
    if ($owner&&$statusFilter==='active') $conditions[]="o.status IN ('placed','confirmed','collected','processing','ready')";
    if ($owner&&$statusFilter==='delivered') $conditions[]="o.status='delivered'";
    $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
    $stmt = db()->prepare('SELECT COUNT(*) FROM laundry_orders o'.$join.$where);
    $stmt->execute($args);
    $count = (int)$stmt->fetchColumn();
    $pages = max(1,(int)ceil($count/25));
    $page = min(max(1,$page),$pages);
    $offset = ($page-1)*25;
    $select=$ready?", $paymentState payment_state,p.method payment_method":", NULL payment_state,NULL payment_method";
    $stmt = db()->prepare('SELECT o.id,o.pickup_label,o.pickup_date,o.pickup_slot,o.status,o.total_quantity,o.total_amount,u.name customer_name'.$select.'
        FROM laundry_orders o JOIN users u ON u.id=o.user_id'.$join.$where.' ORDER BY o.id DESC LIMIT 25 OFFSET '.$offset);
    $stmt->execute($args);
    return [$stmt->fetchAll(),$page,$pages];
}
function booking_order(array $user,int $id): ?array {
    $owner = $user['role']==='owner';
    $stmt = db()->prepare('SELECT o.*,u.name customer_name,u.phone customer_phone FROM laundry_orders o
        JOIN users u ON u.id=o.user_id WHERE o.id=?'.($owner?'':' AND o.user_id=?'));
    $stmt->execute($owner?[$id]:[$id,(int)$user['id']]);
    $order = $stmt->fetch();
    if (!$order) return null;
    $stmt = db()->prepare('SELECT * FROM laundry_order_items WHERE order_id=? ORDER BY id');
    $stmt->execute([$id]);
    return ['order'=>$order,'lines'=>$stmt->fetchAll()];
}
