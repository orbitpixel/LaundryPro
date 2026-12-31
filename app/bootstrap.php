<?php
declare(strict_types=1);

$config = require dirname(__DIR__) . '/config.example.php';
$local = dirname(__DIR__) . '/config.local.php';
if (is_file($local)) {
    $config = array_replace($config, require $local);
}
foreach (['db_host','db_port','db_name','db_user','db_password','base_path','timezone'] as $key) {
    $value = getenv('LP_' . strtoupper($key));
    if ($value !== false) $config[$key] = $value;
}
$secure = getenv('LP_SECURE_COOKIES');
if ($secure !== false) $config['secure_cookies'] = filter_var($secure, FILTER_VALIDATE_BOOLEAN);
$config['base_path'] = rtrim((string)$config['base_path'], '/');
date_default_timezone_set((string)$config['timezone']);

function db(): PDO {
    global $config;
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . $config['db_host'] . ';port=' . (int)$config['db_port']
            . ';dbname=' . $config['db_name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function url(string $route = '', array $params = []): string {
    global $config;
    return $config['base_path'] . '/index.php' . ($route === '' ? '' : '?' . http_build_query(['r'=>$route] + $params));
}
function asset(string $path): string {
    global $config;
    return $config['base_path'] . '/assets/' . $path;
}
function redirect(string $route, array $params = []): never {
    header('Location: ' . url($route, $params), true, 303);
    exit;
}
function field(string $name): string {
    $value = $_POST[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}
function password_field(string $name): string {
    $value = $_POST[$name] ?? '';
    return is_string($value) ? $value : '';
}
function normalized_phone(string $value): ?string {
    $phone = preg_replace('/[\s()-]/', '', $value);
    if (preg_match('/^(?:\+91|91|0)?([6-9][0-9]{9})$/D', $phone, $m)) return '+91' . $m[1];
    return null;
}
function valid_password(string $password): bool {
    // Password hashing must never silently truncate a supplied password.
    return strlen($password) >= 6 && strlen($password) <= 72 && !str_contains($password, "\0");
}
// Privileged owner credentials retain their existing stronger minimum.
function valid_owner_password(string $password): bool {
    return strlen($password) >= 10 && valid_password($password);
}
function flash(string $message, string $type = 'success'): void {
    $_SESSION['flash'] = [$type, $message];
}
function csrf_token(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_input(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function require_csrf(): void {
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('Your session has expired. Return to the app and try again.');
    }
}
function cookie_options(int $expires = 0): array {
    global $config;
    return ['expires'=>$expires,'path'=>$config['base_path'] . '/', 'secure'=>(bool)$config['secure_cookies'],
        'httponly'=>true,'samesite'=>'Lax'];
}
function start_web_session(): void {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('laundrypro_session');
    ini_set('session.gc_maxlifetime', '28800');
    $options = cookie_options();
    unset($options['expires']);
    $options['lifetime'] = 0;
    session_set_cookie_params($options);
    session_start();
    if (isset($_SESSION['last_seen']) && time() - (int)$_SESSION['last_seen'] > 8*3600) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; script-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
}
