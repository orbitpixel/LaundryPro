<?php
declare(strict_types=1);

const CUSTOMER_PAGE_SIZE=20;

function accounts_ready(): bool {
    static $ready=null;
    if ($ready===null) {
        $ready=(bool)db()->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='laundry_customer_access'")->fetchColumn();
    }
    return $ready;
}
function account_access(PDO $pdo,int $id): array {
    if (!accounts_ready()) return ['state'=>'active','session_version'=>'0'];
    $stmt=$pdo->prepare('SELECT state,session_version FROM laundry_customer_access WHERE user_id=?');
    $stmt->execute([$id]);
    return $stmt->fetch()?:['state'=>'active','session_version'=>'0'];
}
function account_select(string $columns): string {
    // Columns are fixed by internal callers, never composed from user input.
    return accounts_ready()
        ? "SELECT $columns,COALESCE(a.state,'active') account_state,COALESCE(a.session_version,0) session_version FROM users u LEFT JOIN laundry_customer_access a ON a.user_id=u.id"
        : "SELECT $columns,'active' account_state,0 session_version FROM users u";
}
function account_name_valid(string $value): bool {
    return $value!==''&&strlen($value)<=100&&preg_match('//u',$value)===1&&!preg_match('/[\x00-\x1f\x7f]/',$value);
}
function account_values(): array {
    $values=['name'=>field('name'),'phone'=>field('phone')];$errors=[];
    if (!account_name_valid($values['name'])) $errors[]='Enter a valid full name (up to 100 bytes).';
    $phone=normalized_phone($values['phone']);
    if (!$phone) $errors[]='Enter a valid Indian mobile number.';
    else $values['phone']=$phone;
    return [$values,$errors];
}
function owner_profile_save(int $id,string $name): void {
    if (!account_name_valid($name)) throw new DomainException('Enter a valid profile name.');
    db()->prepare("UPDATE users SET name=? WHERE id=? AND role='owner'")->execute([$name,$id]);
}
/** Create a new registered customer without changing the operator's sign-in session. */
function customer_create(array $values,string $password): int {
    if (!accounts_ready()) throw new DomainException('Complete customer management setup first.');
    $name=$values['name']??'';$rawPhone=$values['phone']??'';
    $phone=is_string($rawPhone)?normalized_phone($rawPhone):null;
    if (!is_string($name)||!account_name_valid($name)||$phone===null) {
        throw new DomainException('Enter a valid customer name and Indian mobile number.');
    }
    if (!valid_password($password)) throw new DomainException('Choose a password of 6–72 bytes.');
    $pdo=db();
    try {
        // The role is deliberately fixed; a submitted role cannot create an owner
        // or grant privileged access. The unique phone index prevents duplicates,
        // including existing guest, disabled and archived accounts.
        $stmt=$pdo->prepare("INSERT INTO users(name,phone,password_hash,role) VALUES(?,?,?,'customer')");
        $stmt->execute([$name,$phone,password_hash($password,PASSWORD_DEFAULT)]);
        return (int)$pdo->lastInsertId();
    } catch (PDOException $ex) {
        if ($ex->getCode()==='23000'&&(int)($ex->errorInfo[1]??0)===1062) {
            throw new DomainException('This mobile number is already registered. Manage the existing account instead; guest customers should use account activation.');
        }
        throw $ex;
    }
}
function customer_get(int $id): ?array {
    $stmt=db()->prepare(account_select('u.id,u.name,u.phone,u.created_at')." WHERE u.id=? AND u.role='customer'");
    $stmt->execute([$id]);return $stmt->fetch()?:null;
}
function customer_order_count(int $id,?PDO $pdo=null): int {
    if (!booking_ready()) return 0;
    $stmt=($pdo??db())->prepare('SELECT COUNT(*) FROM laundry_orders WHERE user_id=?');
    $stmt->execute([$id]);return (int)$stmt->fetchColumn();
}
function customer_list(string $query,string $state,int $page): array {
    $pdo=db();$where=["u.role='customer'"];$params=[];
    if ($query!=='') {
        // Treat %, _ and the escape character as literal search text.
        $term='%'.str_replace(['!','%','_'],['!!','!%','!_'],$query).'%';
        $where[]="(u.name LIKE ? ESCAPE '!' OR u.phone LIKE ? ESCAPE '!')";
        array_push($params,$term,$term);
    }
    if ($state!=='all') { $where[]="COALESCE(a.state,'active')=?";$params[]=$state; }
    $from=" FROM users u LEFT JOIN laundry_customer_access a ON a.user_id=u.id WHERE ".implode(' AND ',$where);
    $stmt=$pdo->prepare('SELECT COUNT(*)'.$from);$stmt->execute($params);
    $total=(int)$stmt->fetchColumn();$pages=max(1,(int)ceil($total/CUSTOMER_PAGE_SIZE));$page=min(max(1,$page),$pages);
    $offset=($page-1)*CUSTOMER_PAGE_SIZE;
    $orders=booking_ready()?'(SELECT COUNT(*) FROM laundry_orders o WHERE o.user_id=u.id)':'0';
    $stmt=$pdo->prepare("SELECT u.id,u.name,u.phone,u.created_at,COALESCE(a.state,'active') account_state,
        (SELECT COUNT(*) FROM addresses d WHERE d.user_id=u.id) address_count,$orders order_count".$from." ORDER BY u.id DESC LIMIT ".CUSTOMER_PAGE_SIZE." OFFSET $offset");
    $stmt->execute($params);return [$stmt->fetchAll(),$page,$pages,$total];
}
function customer_lock(PDO $pdo,int $id): array {
    $stmt=$pdo->prepare("SELECT id,name,phone,role FROM users WHERE id=? AND role='customer' FOR UPDATE");
    $stmt->execute([$id]);$row=$stmt->fetch();
    if (!$row) throw new OutOfBoundsException('Customer not found.');
    return $row+account_access($pdo,$id);
}
function account_revoke_devices(PDO $pdo,int $id): void {
    $pdo->prepare('DELETE FROM remembered_devices WHERE user_id=?')->execute([$id]);
}
function customer_state_write(PDO $pdo,int $id,string $state): void {
    if (!in_array($state,['active','disabled','archived'],true)) throw new LogicException('Unsupported customer state.');
    $pdo->prepare('INSERT INTO laundry_customer_access(user_id,state,session_version) VALUES(?,?,1)
        ON DUPLICATE KEY UPDATE state=VALUES(state),session_version=session_version+1')->execute([$id,$state]);
    account_revoke_devices($pdo,$id);
    if (manager_guest($id)) $pdo->prepare('UPDATE laundry_guest_customers SET activation_hash=NULL,expires_at=NULL WHERE user_id=?')->execute([$id]);
}
function customer_update(int $id,array $values): void {
    $pdo=db();$pdo->beginTransaction();
    try {
        $customer=customer_lock($pdo,$id);
        $pdo->prepare("UPDATE users SET name=?,phone=? WHERE id=? AND role='customer'")->execute([$values['name'],$values['phone'],$id]);
        // Changing a sign-in identifier must revoke old sessions and remembered devices.
        if ($values['phone']!==$customer['phone']) {
            customer_state_write($pdo,$id,$customer['state']);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex instanceof PDOException&&$ex->getCode()==='23000') throw new DomainException('This mobile number is already registered.');
        throw $ex;
    }
}
/** Replace a registered customer's password and invalidate all earlier sign-ins atomically. */
function customer_reset_password(int $id,string $password,string $confirmation): void {
    if (!accounts_ready()) throw new DomainException('Complete customer management setup first.');
    if (!valid_password($password)) throw new DomainException('Choose a password of 6–72 bytes.');
    if ($password!==$confirmation) throw new DomainException('Passwords do not match.');
    $hash=password_hash($password,PASSWORD_DEFAULT);
    $pdo=db();$pdo->beginTransaction();
    try {
        $customer=customer_lock($pdo,$id);
        if ($customer['state']!=='active') throw new DomainException('Only active customers can have their password reset.');
        if (manager_guest($id)) throw new DomainException('Activate this customer account before resetting its password.');
        $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='customer'")->execute([$hash,$id]);
        // Keep the account active, advance its session version and revoke remembered devices.
        customer_state_write($pdo,$id,$customer['state']);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
function customer_change_state(int $id,string $action): string {
    $pdo=db();$pdo->beginTransaction();
    try {
        $customer=customer_lock($pdo,$id);
        $state=$customer['state'];
        switch ($action) {
            case 'disable':
                if ($state!=='active') throw new DomainException('Only active customers can be disabled.');
                customer_state_write($pdo,$id,'disabled');$message='Customer disabled.';break;
            case 'enable':
                if ($state!=='disabled') throw new DomainException('Only disabled customers can be enabled.');
                customer_state_write($pdo,$id,'active');$message='Customer enabled.';break;
            case 'restore':
                if ($state!=='archived') throw new DomainException('Only archived customers can be restored.');
                customer_state_write($pdo,$id,'active');$message='Customer restored and enabled.';break;
            case 'delete':
                // Locking the user serializes against new bookings and the FK prevents
                // deletion of an account with history even if another request races.
                if (!booking_ready()) throw new DomainException('Complete the booking database setup before deleting customers.');
                if (customer_order_count($id,$pdo)>0||pickup_request_history($id,$pdo)) {
                    if ($state==='archived') throw new DomainException('This customer is already archived.');
                    customer_state_write($pdo,$id,'archived');
                    $message='Customer archived. Existing orders and billing records are retained.';
                } else {
                    $pdo->prepare("DELETE FROM users WHERE id=? AND role='customer'")->execute([$id]);
                    $message='Customer deleted.';
                }
                break;
            default: throw new DomainException('Unknown customer action.');
        }
        $pdo->commit();return $message;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex instanceof PDOException&&$ex->getCode()==='23000') throw new DomainException('Customer has linked records and cannot be deleted. Disable the account instead.');
        throw $ex;
    }
}
function customer_address_change(int $customerId,?int $addressId,?array $values): void {
    $pdo=db();$pdo->beginTransaction();
    try {
        customer_lock($pdo,$customerId);
        if ($addressId!==null) {
            $stmt=$pdo->prepare('SELECT id FROM addresses WHERE id=? AND user_id=? FOR UPDATE');
            $stmt->execute([$addressId,$customerId]);
            if (!$stmt->fetchColumn()) throw new OutOfBoundsException('Address not found.');
        }
        if ($values===null) {
            if ($addressId===null||!address_delete($addressId,$customerId)) throw new OutOfBoundsException('Address not found.');
        } else address_save($customerId,$addressId,$values);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
/** Verify a customer is still active with the same session version inside an order transaction. */
function customer_require_active_locked(PDO $pdo,int $id): void {
    if (!accounts_ready()) return;
    try { $customer=customer_lock($pdo,$id); }
    catch (OutOfBoundsException $ex) { throw new DomainException('This customer account is no longer available.'); }
    if ($customer['state']!=='active'||(string)$customer['session_version']!==(string)($_SESSION['auth_version']??'0')) {
        throw new DomainException('Your account access has changed. Please sign in again.');
    }
}
