<?php
declare(strict_types=1);

// This token is only a reminder preference, never a login or authorization token.
function pwa_device_key(bool $create): ?string {
    $token=$_COOKIE['laundrypro_pwa_device']??null;
    if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) {
        if (!$create) return null;
        $token=bin2hex(random_bytes(32));
        setcookie('laundrypro_pwa_device',$token,cookie_options(time()+365*86400));
        $_COOKIE['laundrypro_pwa_device']=$token;
    }
    return hash('sha256',$token);
}

function pwa_install_ready(): bool {
    return (bool)db()->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='laundry_pwa_devices'")->fetchColumn();
}

function pwa_install_response(?array $user,bool $post): never {
    header('Content-Type: application/json; charset=utf-8');
    $action=field('action');
    if (!$post) { http_response_code(405); header('Allow: POST'); exit('{}'); }
    if ($user && $user['role']!=='customer') { http_response_code(403); exit('{}'); }
    if (!in_array($action,['status','add','not_now','installed','available'],true)) { http_response_code(400); exit('{}'); }
    if ($user && in_array($action,['add','not_now'],true)) { http_response_code(409); exit('{}'); }
    $state=['ready'=>false,'active_session'=>(bool)$user,'installed'=>false,'dismissed_until'=>0];
    try {
        if (pwa_install_ready()) {
            $state['ready']=true;
            // The guest status request establishes the cookie before any button can be used.
            $key=pwa_device_key(!$user||$action==='installed');
            if ($key!==null) {
                $pdo=db();
                $id=$user?(int)$user['id']:null;
                if (in_array($action,['add','not_now'],true)) {
                    $stmt=$pdo->prepare("INSERT INTO laundry_pwa_devices(device_key,user_id,last_action,dismissed_until) VALUES(?,?,?,UTC_TIMESTAMP()+INTERVAL 24 HOUR) ON DUPLICATE KEY UPDATE user_id=COALESCE(VALUES(user_id),user_id),last_action=VALUES(last_action),dismissed_until=VALUES(dismissed_until)");
                    $stmt->execute([$key,$id,$action]);
                } elseif ($action==='installed') {
                    // Only an appinstalled event or standalone launch is reported as installed.
                    $stmt=$pdo->prepare("INSERT INTO laundry_pwa_devices(device_key,user_id,installed_at) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE user_id=COALESCE(VALUES(user_id),user_id),installed_at=COALESCE(installed_at,VALUES(installed_at))");
                    $stmt->execute([$key,$id]);
                } elseif ($action==='available'&&!$user) {
                    // A new native eligibility event can indicate removal/reinstallation.
                    $stmt=$pdo->prepare('UPDATE laundry_pwa_devices SET installed_at=NULL WHERE device_key=?');
                    $stmt->execute([$key]);
                }
                if ($id!==null) {
                    $stmt=$pdo->prepare('UPDATE laundry_pwa_devices SET user_id=? WHERE device_key=? AND (user_id IS NULL OR user_id<>?)');
                    $stmt->execute([$id,$key,$id]);
                }
                $stmt=$pdo->prepare('SELECT installed_at,UNIX_TIMESTAMP(dismissed_until) AS until_epoch FROM laundry_pwa_devices WHERE device_key=?');
                $stmt->execute([$key]);
                if ($row=$stmt->fetch()) {
                    $state['installed']=$row['installed_at']!==null;
                    $state['dismissed_until']=(int)$row['until_epoch'];
                }
            }
        }
    } catch (PDOException $ex) {
        // Reminder tracking must not break login or installation during a schema upgrade.
        error_log('PWA reminder state unavailable: '.$ex->getMessage());
        $state['ready']=false;
    }
    echo json_encode($state,JSON_THROW_ON_ERROR);
    exit;
}
