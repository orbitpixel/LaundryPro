<?php
declare(strict_types=1);

function manager_pickups_ready(): bool {
    static $ready=null;
    if ($ready===null) {
        try {$ready=accounts_ready() && booking_ready() && operations_ready() &&
            (int)db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
                AND table_name IN ('laundry_pickup_requests','laundry_manager_orders','laundry_manager_line_notes','laundry_guest_customers')")->fetchColumn()===4;}
        catch (PDOException $ex) {$ready=false;} // Guest pages remain accessible before DB setup.
    }
    return $ready;
}
function pickup_pending_count(): int {
    return manager_pickups_ready()?(int)db()->query("SELECT COUNT(*) FROM laundry_pickup_requests WHERE status='pending'")->fetchColumn():0;
}
function pickup_request_history(int $userId,?PDO $pdo=null): bool {
    if (!manager_pickups_ready()) return false;
    $stmt=($pdo??db())->prepare('SELECT 1 FROM laundry_pickup_requests WHERE user_id=? LIMIT 1');
    $stmt->execute([$userId]);return (bool)$stmt->fetchColumn();
}
function pickup_request_get(array $user,int $id): ?array {
    $owner=$user['role']==='owner';
    $stmt=db()->prepare("SELECT r.*,u.name customer_name,u.phone customer_phone FROM laundry_pickup_requests r JOIN users u ON u.id=r.user_id WHERE r.id=?".($owner?'':' AND r.user_id=?'));
    $stmt->execute($owner?[$id]:[$id,(int)$user['id']]);
    return $stmt->fetch()?:null;
}
function pickup_request_list(array $user,string $filter,int $page,bool $todayOnly=false): array {
    $owner=$user['role']==='owner';$where=[];$args=[];
    if (!$owner) {$where[]='r.user_id=?';$args[]=(int)$user['id'];}
    if ($owner&&$todayOnly) {$where[]='r.pickup_date=?';$args[]=date('Y-m-d');}
    if (in_array($filter,['pending','converted','cancelled'],true)) {$where[]='r.status=?';$args[]=$filter;}
    $sql=' FROM laundry_pickup_requests r JOIN users u ON u.id=r.user_id'.($where?' WHERE '.implode(' AND ',$where):'');
    $stmt=db()->prepare('SELECT COUNT(*)'.$sql);$stmt->execute($args);
    $pages=max(1,(int)ceil((int)$stmt->fetchColumn()/25));$page=min(max(1,$page),$pages);
    $offset=25*($page-1);
    $stmt=db()->prepare('SELECT r.*,u.name customer_name,u.phone customer_phone'.$sql.' ORDER BY '.($filter==='pending'?'r.pickup_date ASC,r.id ASC':'r.id DESC').' LIMIT 25 OFFSET '.$offset);
    $stmt->execute($args);return [$stmt->fetchAll(),$page,$pages];
}
function pickup_request_existing(int $userId,string $token): ?int {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $stmt=db()->prepare('SELECT id FROM laundry_pickup_requests WHERE user_id=? AND request_key=?');
    $stmt->execute([$userId,$token]);$id=$stmt->fetchColumn();return $id===false?null:(int)$id;
}
function pickup_request_values(): array {
    $v=['address_id'=>catalog_id(field('address_id')),'pickup_date'=>field('pickup_date'),'pickup_slot'=>field('pickup_slot'),'notes'=>field('notes')];
    $errors=[];
    if (!$v['address_id']) $errors[]='Choose one of your saved addresses.';
    if (!booking_date_valid($v['pickup_date'])) $errors[]='Choose a pickup date from tomorrow through the next 30 days.';
    if (!isset(booking_slots()[$v['pickup_slot']])) $errors[]='Choose a pickup time window.';
    if (strlen($v['notes'])>500 || !preg_match('//u',$v['notes'])) $errors[]='Pickup instructions must be valid text of at most 500 bytes.';
    return [$v,$errors];
}
function pickup_request_create(int $userId,string $token,array $v): int {
    $pdo=db();$pdo->beginTransaction();
    try {
        customer_require_active_locked($pdo,$userId);
        if ($existing=pickup_request_existing($userId,$token)) {$pdo->commit();return $existing;}
        $stmt=$pdo->prepare('SELECT * FROM addresses WHERE id=? AND user_id=? FOR UPDATE');$stmt->execute([$v['address_id'],$userId]);
        $a=$stmt->fetch();if (!$a) throw new DomainException('Choose a saved address belonging to your account.');
        if (!booking_date_valid($v['pickup_date'])) throw new DomainException('Choose another pickup date.');
        $stmt=$pdo->prepare("SELECT id FROM laundry_pickup_requests WHERE user_id=? AND address_id=? AND pickup_date=? AND pickup_slot=? AND status='pending'");
        $stmt->execute([$userId,$a['id'],$v['pickup_date'],$v['pickup_slot']]);
        if ($id=$stmt->fetchColumn()) {$pdo->commit();return (int)$id;}
        $pdo->prepare('INSERT INTO laundry_pickup_requests(user_id,request_key,address_id,label,address_line,locality,city,state,postal_code,landmark,pickup_date,pickup_slot,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$userId,$token,$a['id'],$a['label'],$a['address_line'],$a['locality'],$a['city'],$a['state'],$a['postal_code'],$a['landmark'],$v['pickup_date'],$v['pickup_slot'],$v['notes']]);
        $id=(int)$pdo->lastInsertId();$pdo->commit();return $id;
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}
function pickup_request_cancel(array $user,int $id): void {
    $pdo=db();$row=pickup_request_get($user,$id);
    if (!$row) throw new OutOfBoundsException('Pickup request not found.');
    $pdo->beginTransaction();
    try {
        if ($user['role']==='customer') customer_require_active_locked($pdo,(int)$user['id']);
        else customer_lock($pdo,(int)$row['user_id']);
        $stmt=$pdo->prepare("UPDATE laundry_pickup_requests SET status='cancelled' WHERE id=? AND status='pending'");
        $stmt->execute([$id]);if (!$stmt->rowCount()) throw new DomainException('Only a pending request can be cancelled.');
        $pdo->commit();
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}
function manager_customer_phone(string $phone): ?array {
    $stmt=db()->prepare(account_select('u.id,u.name,u.phone,u.role')." WHERE u.phone=?");
    $stmt->execute([$phone]);return $stmt->fetch()?:null;
}
function manager_order_meta(int $id): ?array {
    if (!manager_pickups_ready()) return null;
    $stmt=db()->prepare('SELECT * FROM laundry_manager_orders WHERE order_id=?');$stmt->execute([$id]);return $stmt->fetch()?:null;
}
function manager_order_existing(string $token): ?int {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $stmt=db()->prepare('SELECT order_id FROM laundry_manager_orders WHERE request_key=?');$stmt->execute([$token]);
    $id=$stmt->fetchColumn();return $id===false?null:(int)$id;
}
function manager_line_notes(int $id): array {
    if (!manager_pickups_ready()) return [];
    $stmt=db()->prepare('SELECT l.id,n.instructions FROM laundry_order_items l JOIN laundry_manager_line_notes n ON n.line_id=l.id WHERE l.order_id=?');
    $stmt->execute([$id]);return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}
function manager_delivery_valid(string $value): bool {
    if ($value==='') return true;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);$today=new DateTimeImmutable('today');
    return $date && $date->format('Y-m-d')===$value && $date >= $today && $date <= $today->modify('+90 days');
}
function manager_order_values(string $mode,?array $customer,?array $request): array {
    [$quantities,$errors]=booking_quantities($_POST['quantity']??null);
    $v=['quantities'=>$quantities,'phone'=>normalized_phone(field('phone')),'customer_id'=>catalog_id(field('customer_id')),
        'name'=>field('name'),'address_id'=>catalog_id(field('address_id')),'address_choice'=>field('address_id'),
        'notes'=>field('notes'),'expected_delivery'=>field('expected_delivery'),'line_notes'=>[],'new_address'=>[]];
    if (!$v['phone']) $errors[]='Enter a valid Indian mobile number.';
    if ($customer && ($customer['role']!=='customer'||$customer['account_state']!=='active')) $errors[]='This mobile number is not an active customer.';
    if ($customer && (int)$customer['id']!==$v['customer_id']) $errors[]='Customer details changed. Search again.';
    if (!$customer && ($v['customer_id'] || !account_name_valid($v['name']))) $errors[]='Enter the new customer name, or search again.';
    if (!$request && $mode==='pickup') {
        if ($v['address_choice']==='new') {
            [$v['new_address'],$ae]=address_values();$errors=array_merge($errors,$ae);
        } elseif (!$customer||!$v['address_id']) $errors[]='Select or add a pickup address.';
    }
    if (!manager_delivery_valid($v['expected_delivery'])) $errors[]='Choose an expected delivery date from today through 90 days.';
    if (strlen($v['notes'])>500||!preg_match('//u',$v['notes'])) $errors[]='Instructions must be valid text of at most 500 bytes.';
    $raw=$_POST['line_notes']??[];
    if (!is_array($raw)) $errors[]='Invalid garment instructions.';
    else foreach ($raw as $key=>$note) {
        $id=catalog_id((string)$key);
        if (!$id||!is_string($note)||strlen($note)>240||!preg_match('//u',$note)) {$errors[]='Each garment instruction must be valid text up to 240 bytes.';break;}
        if (isset($quantities[$id])&&trim($note)!=='') $v['line_notes'][$id]=trim($note);
    }
    if (field('form_end')!=='1') $errors[]='The order form was incomplete. Reload and try again.';
    return [$v,$errors];
}
/** Atomic owner-assisted collection: customer, address, priced lines, audit and invoice. */
function manager_order_create(array $owner,string $mode,?array $request,string $token,array $v,array $quote): int {
    if ($owner['role']!=='owner'||!in_array($mode,['pickup','walkin'],true)) throw new DomainException('Not permitted.');
    $pdo=db();$pdo->beginTransaction();
    try {
        // Serialize manager form retries even when the customer does not yet exist.
        $stmt=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='owner' FOR UPDATE");$stmt->execute([$owner['id']]);
        if (!$stmt->fetchColumn()) throw new DomainException('Manager account is no longer available.');
        if ($id=manager_order_existing($token)) {$pdo->commit();return $id;}
        $stmt=$pdo->prepare('SELECT id,role,phone FROM users WHERE phone=? FOR UPDATE');$stmt->execute([$v['phone']]);$found=$stmt->fetch();
        if ($found) {
            if ($found['role']!=='customer'||(int)$found['id']!==$v['customer_id']) throw new DomainException('Customer information changed. Search again.');
            $userId=(int)$found['id'];$c=customer_lock($pdo,$userId);
            if ($c['state']!=='active') throw new DomainException('This customer is disabled or archived.');
        } else {
            if ($request||$v['customer_id']||!account_name_valid($v['name'])) throw new DomainException('Customer information changed. Search again.');
            $pdo->prepare("INSERT INTO users(name,phone,password_hash,role) VALUES(?,?,?,'customer')")
                ->execute([$v['name'],$v['phone'],password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
            $userId=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO laundry_guest_customers(user_id) VALUES(?)')->execute([$userId]);
        }
        $source=$mode;
        if ($request) {
            $stmt=$pdo->prepare('SELECT * FROM laundry_pickup_requests WHERE id=? AND user_id=? FOR UPDATE');$stmt->execute([$request['id'],$userId]);$r=$stmt->fetch();
            if (!$r || $r['status']!=='pending') throw new DomainException('This pickup request is no longer pending.');
            $a=$r;$a['id']=$r['address_id'];$source='request';
        } elseif ($mode==='walkin') {
            $a=['id'=>null,'label'=>'Walk-in','address_line'=>'Laundry shop (walk-in)','locality'=>'','city'=>'','state'=>'','postal_code'=>'','landmark'=>''];
        } else {
            if ($v['address_choice']==='new') {
                address_save($userId,null,$v['new_address']);$aid=(int)$pdo->lastInsertId();
            } else $aid=$v['address_id'];
            $stmt=$pdo->prepare('SELECT * FROM addresses WHERE id=? AND user_id=? FOR UPDATE');$stmt->execute([$aid,$userId]);$a=$stmt->fetch();
            if (!$a) throw new DomainException('Choose an address belonging to this customer.');
        }
        [$lines,$total]=booking_locked_lines($pdo,$v['quantities'],$quote);
        $pdo->prepare("INSERT INTO laundry_orders(user_id,request_key,address_id,pickup_label,pickup_address_line,pickup_locality,pickup_city,pickup_state,pickup_postal_code,pickup_landmark,pickup_date,pickup_slot,notes,status,total_quantity,total_amount)
             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,'collected',?,?)")->execute([$userId,$token,$a['id'],$a['label'],$a['address_line'],$a['locality'],$a['city'],$a['state'],$a['postal_code'],$a['landmark'],date('Y-m-d'),$mode==='walkin'?'Shop drop-off':'Collected now',$v['notes'],array_sum($v['quantities']),booking_decimal($total)]);
        $id=(int)$pdo->lastInsertId();
        $stmt=$pdo->prepare('INSERT INTO laundry_order_items(order_id,price_id,category_name,item_name,service_name,quantity,unit_price,line_total) VALUES(?,?,?,?,?,?,?,?)');
        foreach ($lines as $line) {
            $stmt->execute([$id,...$line]);$lineId=(int)$pdo->lastInsertId();
            if (isset($v['line_notes'][$line[0]])) $pdo->prepare('INSERT INTO laundry_manager_line_notes(line_id,instructions) VALUES(?,?)')->execute([$lineId,$v['line_notes'][$line[0]]]);
        }
        $pdo->prepare('INSERT INTO laundry_manager_orders(order_id,actor_id,request_key,source,expected_delivery) VALUES(?,?,?,?,?)')
            ->execute([$id,$owner['id'],$token,$source,$v['expected_delivery']?:null]);
        if ($request) $pdo->prepare("UPDATE laundry_pickup_requests SET status='converted',order_id=? WHERE id=?")->execute([$id,$request['id']]);
        order_event($pdo,$id,(int)$owner['id'],'status',null,'collected',null,null,$source==='walkin'?'Manager recorded shop drop-off.':'Manager counted and collected garments.');
        $stmt=$pdo->prepare('SELECT * FROM laundry_orders WHERE id=?');$stmt->execute([$id]);billing_issue_locked($pdo,$stmt->fetch(),(int)$owner['id']);
        $pdo->commit();return $id;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex instanceof PDOException&&$ex->getCode()==='23000') {
            if ($id=manager_order_existing($token)) return $id;
            throw new DomainException('Customer or order information changed. Reload and try again.');
        }
        throw $ex;
    }
}
function manager_guest(int $userId): bool {
    if (!manager_pickups_ready()) return false;
    $stmt=db()->prepare('SELECT 1 FROM laundry_guest_customers WHERE user_id=?');$stmt->execute([$userId]);return (bool)$stmt->fetchColumn();
}
function manager_guest_invite(int $userId): string {
    $pdo=db();$pdo->beginTransaction();
    try {
        $c=customer_lock($pdo,$userId);
        if ($c['state']!=='active'||!manager_guest($userId)) throw new DomainException('Only an active unregistered customer can be invited.');
        $code=bin2hex(random_bytes(16));
        $pdo->prepare('UPDATE laundry_guest_customers SET activation_hash=?,expires_at=UTC_TIMESTAMP()+INTERVAL 24 HOUR WHERE user_id=?')->execute([hash('sha256',$code),$userId]);
        $pdo->commit();return $code;
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}
function manager_guest_activate(string $phone,string $code,string $password): bool {
    if (!preg_match('/^[a-f0-9]{32}$/D',$code)||!valid_password($password)) return false;
    $pdo=db();$pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare("SELECT id FROM users WHERE phone=? AND role='customer' FOR UPDATE");$stmt->execute([$phone]);$id=$stmt->fetchColumn();
        if (!$id||account_access($pdo,(int)$id)['state']!=='active') {$pdo->rollBack();return false;}
        $stmt=$pdo->prepare('SELECT activation_hash FROM laundry_guest_customers WHERE user_id=? AND expires_at>UTC_TIMESTAMP() FOR UPDATE');$stmt->execute([$id]);$hash=$stmt->fetchColumn();
        if (!$hash||!hash_equals($hash,hash('sha256',$code))) {$pdo->rollBack();return false;}
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
        $pdo->prepare('DELETE FROM laundry_guest_customers WHERE user_id=?')->execute([$id]);
        $pdo->commit();return true;
    } catch (Throwable $ex) {if ($pdo->inTransaction()) $pdo->rollBack();throw $ex;}
}
function manager_customer_balance(int $customerId): string {
    $stmt=db()->prepare("SELECT COALESCE(SUM(o.total_amount),0) FROM laundry_orders o LEFT JOIN laundry_payments p ON p.order_id=o.id
        WHERE o.user_id=? AND o.status<>'cancelled' AND COALESCE(p.state,'unpaid')<>'paid'");
    $stmt->execute([$customerId]);return (string)$stmt->fetchColumn();
}
function manager_delivery_queue(bool $todayOnly=false): array {
    $stmt=db()->prepare("SELECT o.id,o.pickup_label,o.pickup_date,o.status,o.total_amount,u.name customer_name,u.phone customer_phone,m.expected_delivery
        FROM laundry_orders o JOIN users u ON u.id=o.user_id LEFT JOIN laundry_manager_orders m ON m.order_id=o.id
        WHERE (o.status='ready' OR (o.status IN ('collected','processing') AND m.expected_delivery IS NOT NULL))"
        .($todayOnly?" AND m.expected_delivery=?":"")."
        ORDER BY (m.expected_delivery IS NULL),m.expected_delivery,o.id LIMIT 100");
    $stmt->execute($todayOnly?[date('Y-m-d')]:[]);return $stmt->fetchAll();
}
