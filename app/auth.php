<?php
declare(strict_types=1);

function current_user(): ?array {
    static $loaded = false;
    static $user = null;
    if ($loaded) return $user;
    $loaded = true;
    if (!isset($_SESSION['user_id'])) restore_device();
    if (!isset($_SESSION['user_id'])) return null;
    $stmt = db()->prepare(account_select('u.id,u.name,u.phone,u.role').' WHERE u.id=?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;
    if (!$user||$user['account_state']!=='active'||(string)$user['session_version']!==(string)($_SESSION['auth_version']??'0')) {
        // A disabled, deleted, or modified account cannot use a stale session.
        revoke_device();
        $_SESSION=[];
        session_regenerate_id(true);
        $user=null;
    }
    return $user;
}
function sign_in(array $user, bool $remember): bool {
    $pdo=db();
    $pdo->beginTransaction();
    try {
        // Serialize remembered-device issuance with owner disable/phone changes.
        $stmt=$pdo->prepare('SELECT id,role,phone,password_hash FROM users WHERE id=? FOR UPDATE');
        $stmt->execute([$user['id']]);$current=$stmt->fetch();
        $access=$current?account_access($pdo,(int)$current['id']):null;
        if (!$current||$current['role']!==$user['role']||$access['state']!=='active'
            ||(string)$access['session_version']!==(string)($user['session_version']??'0')
            ||(isset($user['phone'])&&$user['phone']!==$current['phone'])
            ||(isset($user['password_hash'])&&$user['password_hash']!==$current['password_hash'])) {
            $pdo->rollBack();return false;
        }
        session_regenerate_id(true);
        $_SESSION = ['user_id'=>(int)$user['id'], 'last_seen'=>time(),'auth_version'=>(string)$access['session_version']];
        revoke_device();
        if ($remember && $user['role'] === 'customer') issue_device((int)$user['id']);
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION=[];
        throw $ex;
    }
}
function issue_device(int $userId): void {
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $stmt = db()->prepare('INSERT INTO remembered_devices(selector,validator_hash,user_id,expires_at) VALUES(?,?,?, UTC_TIMESTAMP() + INTERVAL 30 DAY)');
    $stmt->execute([$selector,hash('sha256',$validator),$userId]);
    setcookie('laundrypro_device', "$selector:$validator", cookie_options(time()+30*86400));
}
function device_parts(): ?array {
    $cookie = $_COOKIE['laundrypro_device'] ?? '';
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/D',$cookie,$m)) return null;
    return [$m[1],$m[2]];
}
function revoke_device(): void {
    $parts = device_parts();
    if ($parts) {
        $stmt = db()->prepare('DELETE FROM remembered_devices WHERE selector=? AND validator_hash=?');
        $stmt->execute([$parts[0],hash('sha256',$parts[1])]);
    }
    setcookie('laundrypro_device','',cookie_options(time()-3600));
    unset($_COOKIE['laundrypro_device']);
}
function restore_device(): void {
    $parts = device_parts();
    if (!$parts) return;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare('SELECT user_id FROM remembered_devices WHERE selector=?');
        $stmt->execute([$parts[0]]);$id=$stmt->fetchColumn();
        $row=null;$access=null;
        if ($id) {
            $stmt=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='customer' FOR UPDATE");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn()) {
                $access=account_access($pdo,(int)$id);
                $stmt=$pdo->prepare('SELECT user_id,validator_hash FROM remembered_devices WHERE selector=? AND user_id=? AND expires_at>UTC_TIMESTAMP() FOR UPDATE');
                $stmt->execute([$parts[0],$id]);$row=$stmt->fetch();
            }
        }
        if (!$row||$access['state']!=='active'||!hash_equals($row['validator_hash'],hash('sha256',$parts[1]))) {
            $pdo->commit();
            setcookie('laundrypro_device','',cookie_options(time()-3600));
            unset($_COOKIE['laundrypro_device']);
            return;
        }
        $validator = bin2hex(random_bytes(32));
        // Keep the original 30-day expiry; rotate the validator on restore.
        $stmt = $pdo->prepare('UPDATE remembered_devices SET validator_hash=? WHERE selector=?');
        $stmt->execute([hash('sha256',$validator),$parts[0]]);
        $stmt = $pdo->prepare('SELECT UNIX_TIMESTAMP(expires_at) FROM remembered_devices WHERE selector=?');
        $stmt->execute([$parts[0]]);
        $expiry = (int)$stmt->fetchColumn();
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION = ['user_id'=>(int)$row['user_id'],'last_seen'=>time(),'auth_version'=>(string)$access['session_version']];
        $newCookie = $parts[0].':'.$validator;
        setcookie('laundrypro_device',$newCookie,cookie_options($expiry));
        $_COOKIE['laundrypro_device'] = $newCookie;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
function sign_out(): void {
    revoke_device();
    $_SESSION = [];
    setcookie(session_name(),'',cookie_options(time()-3600));
    session_destroy();
}
function require_role(string $role): array {
    $user = current_user();
    if (!$user) {
        flash('Please sign in to continue.','info');
        redirect($role === 'owner' ? 'owner-login' : 'login');
    }
    if ($user['role'] !== $role) {
        http_response_code(403);
        exit('You do not have access to this page.');
    }
    return $user;
}
function login_keys(string $phone): array {
    return [hash('sha256',$phone),hash('sha256',$_SERVER['REMOTE_ADDR'] ?? 'unknown')];
}
function login_allowed(array $keys): bool {
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE phone_key=? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
    $stmt->execute([$keys[0]]);
    if ((int)$stmt->fetchColumn() >= 5) return false;
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_key=? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
    $stmt->execute([$keys[1]]);
    return (int)$stmt->fetchColumn() < 30;
}
function log_attempt(array $keys): void {
    $stmt = db()->prepare('INSERT INTO login_attempts(phone_key,ip_key) VALUES(?,?)');
    $stmt->execute($keys);
}
