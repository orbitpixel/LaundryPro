<?php
declare(strict_types=1);

const APP_DEFAULT_NAME='LaundryPro';

/** The trading name is intentionally public; no other billing fields are exposed. */
function app_brand_name(): string {
    static $name=null;
    if ($name!==null) return $name;
    $name=APP_DEFAULT_NAME;
    try {
        if (billing_ready()) {
            $saved=db()->query('SELECT business_name FROM laundry_billing_settings WHERE id=1')->fetchColumn();
            if (is_string($saved)&&trim($saved)!=='') $name=trim($saved);
        }
    } catch (PDOException $ex) {
        // Preserve the setup/login page even before database configuration is complete.
        error_log('LaundryPro branding: '.$ex->getCode());
    }
    return $name;
}

function app_brand_initial(string $name): string {
    return preg_match('/[\p{L}\p{N}]\p{M}*/u',$name,$match)===1?strtoupper($match[0]):'L';
}

function app_manifest(string $name): array {
    // Keep the app ID, scope and start URL stable when a business is renamed.
    return [
        'id'=>'./',
        'name'=>$name,
        'short_name'=>$name,
        'description'=>'Book laundry pickups and track your orders.',
        'start_url'=>'./index.php',
        'scope'=>'./',
        'display'=>'standalone',
        'background_color'=>'#f3f6f3',
        'theme_color'=>'#10483f',
        'icons'=>[
            ['src'=>'assets/icons/app-192.png','sizes'=>'192x192','type'=>'image/png','purpose'=>'any'],
            ['src'=>'assets/icons/app-512.png','sizes'=>'512x512','type'=>'image/png','purpose'=>'any maskable']
        ]
    ];
}

function app_manifest_response(): never {
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET') {
        http_response_code(405);
        header('Allow: GET');
        exit('Method not allowed.');
    }
    header('Content-Type: application/manifest+json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(app_manifest(app_brand_name()),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
