<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
db()->exec('DELETE FROM remembered_devices WHERE expires_at < UTC_TIMESTAMP()');
db()->exec('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
echo "Expired device sessions and login attempts removed.\n";
