<?php
declare(strict_types=1);

/** Role-specific chrome; the business routes and permissions remain unchanged. */
function layout_route(): string {
    return is_string($_GET['r'] ?? null) ? $_GET['r'] : 'home';
}
function layout_icon(string $name): string {
    // Bootstrap Icons are used only for navigation and functional controls.
    $icons=['home'=>'grid-1x2','orders'=>'bag-check','categories'=>'collection','items'=>'tag','services'=>'water',
        'prices'=>'currency-rupee','address'=>'geo-alt','book'=>'plus-circle','account'=>'person-circle',
        'logout'=>'box-arrow-right','menu'=>'list','close'=>'x-lg','arrow'=>'arrow-up-right','calendar'=>'calendar3',
        'payment'=>'credit-card','reports'=>'bar-chart-line','invoice'=>'receipt','business'=>'building','people'=>'people','check'=>'check2-circle','clipboard'=>'clipboard-check','clock'=>'clock-history','bell'=>'bell','install'=>'download'];
    return '<i class="bi bi-'.e($icons[$name]??'circle').'" aria-hidden="true"></i>';
}
function layout_brand(): void {
    $name=app_brand_name();
    ?><a class="brand" href="<?=e(url())?>" title="<?=e($name)?>" aria-label="<?=e($name)?>"><span class="brand-mark" aria-hidden="true"><?=e(app_brand_initial($name))?></span><span class="brand-word"><?php if ($name===APP_DEFAULT_NAME): ?>Laundry<b>Pro</b><?php else: ?><?=e($name)?><?php endif; ?></span></a><?php
}
function layout_logout(string $class='btn btn-outline-secondary btn-sm'): void {
    ?><form action="<?=e(url('logout'))?>" method="post" class="m-0"><?=csrf_input()?><button class="<?=e($class)?>" type="submit"><?=layout_icon('logout')?> <span>Sign out</span></button></form><?php
}
function owner_nav_link(string $label,string $icon,string $route,array $params,bool $active): void {
    ?><a class="owner-nav-link<?=$active?' is-active':''?>" href="<?=e(url($route,$params))?>" <?=$active?'aria-current="page"':''?>><?=layout_icon($icon)?><span><?=e($label)?></span></a><?php
}
function owner_sidebar(array $user,string $route): void {
    $section=is_string($_GET['section']??null)?$_GET['section']:'categories';
    $catalog=in_array($route,['catalog','catalog-edit'],true);
    ?><aside class="owner-sidebar" id="owner-sidebar" aria-label="Owner navigation">
        <div class="owner-sidebar-brand"><?php layout_brand(); ?><button type="button" class="owner-menu-close" data-owner-close aria-label="Close navigation" hidden><?=layout_icon('close')?></button></div>
        <div class="owner-sidebar-navigation">
            <nav aria-label="Operations">
                <p class="owner-nav-label">Operations</p>
                <?php owner_nav_link('Dashboard','home','admin',[],$route==='admin'); ?>
                <?php owner_nav_link('Reports & analytics','reports','reports',[],$route==='reports'); ?>
                <?php owner_nav_link('Notifications','bell','notifications',[],$route==='notifications'); ?>
                <?php if (manager_pickups_ready()): ?>
                    <?php owner_nav_link('Create pickup','book','manager-order',[],$route==='manager-order'&&($_GET['mode']??'pickup')!=='walkin'); ?>
                    <?php owner_nav_link('Walk-in order','items','manager-order',['mode'=>'walkin'],$route==='manager-order'&&($_GET['mode']??'')==='walkin'); ?>
                    <?php owner_nav_link('Pickup requests','calendar','pickup-requests',[],$route==='pickup-requests'); ?>
                    <?php owner_nav_link('Delivery queue','check','delivery-queue',[],$route==='delivery-queue'); ?>
                <?php endif; ?>
                <?php owner_nav_link(manager_pickups_ready()?'Orders':'Pickup requests','orders','orders',[],in_array($route,['orders','order-detail'],true)); ?>
                <?php owner_nav_link('Customers','people','customers',[],in_array($route,['customers','customer-create','customer-edit','customer-address-edit'],true)); ?>
                <?php owner_nav_link('My profile','account','owner-profile',[],$route==='owner-profile'); ?>
                <?php owner_nav_link('Payment settings','payment','payment-settings',[],$route==='payment-settings'); ?>
                <?php owner_nav_link('Invoices & receipts','invoice','billing-documents',[],in_array($route,['billing-documents','billing-document'],true)); ?>
                <?php owner_nav_link('Business details','business','billing-settings',[],$route==='billing-settings'); ?>
            </nav>
            <nav aria-label="Catalogue management">
                <p class="owner-nav-label">Catalogue</p>
                <?php foreach (catalog_definitions() as $key=>$definition) owner_nav_link($definition['label'],$key,'catalog',['section'=>$key],$catalog&&$section===$key); ?>
            </nav>
        </div>
        <div class="owner-sidebar-account"><span class="owner-avatar" aria-hidden="true"><?=layout_icon('account')?></span><div class="owner-account-text"><strong><?=e($user['name'])?></strong><small>Laundry owner</small></div></div>
    </aside><button type="button" class="owner-overlay" data-owner-close aria-label="Close navigation" hidden></button><?php
}
function customer_navigation(string $route): void {
    $links=[
        ['Home','home','dashboard',['dashboard']],
        ['Prices','prices','price-list',['price-list']],
        ['Book','book','book-pickup',['book-pickup']],
        ['Orders','orders','orders',['orders','order-detail','billing-document','pickup-requests']],
        ['Addresses','address','addresses',['addresses','address-edit']],
    ];
    ?><nav class="customer-nav" aria-label="Customer navigation">
        <?php foreach ($links as [$label,$icon,$target,$routes]): $active=in_array($route,$routes,true); ?>
            <a class="customer-nav-link<?=$active?' is-active':''?><?=$target==='book-pickup'?' customer-nav-book':''?>" href="<?=e(url($target))?>" <?=$active?'aria-current="page"':''?>><span class="customer-nav-icon"><?=layout_icon($icon)?></span><span><?=e($label)?></span></a>
        <?php endforeach; ?>
    </nav><?php
}
function page_header(string $title,?array $user=null,bool $guest=false): void {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $route=layout_route();
    $owner = $user && $user['role']==='owner';
    $ownerLogin = !$user && $route==='owner-login';
    $customer = $user && $user['role']==='customer';
    $layout=$owner?'owner-app':($ownerLogin?'owner-auth':'customer-app');
    $GLOBALS['lp_layout']=['type'=>$layout,'customer'=>(bool)$customer,'route'=>$route];
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?=e($title)?> · <?=e(app_brand_name())?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" crossorigin="anonymous">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&amp;display=swap">
<link rel="stylesheet" href="<?=e(asset('app.css'))?>">
<link rel="stylesheet" href="<?=e(asset('operations.css'))?>">
<link rel="stylesheet" href="<?=e(asset('billing.css'))?>">
<link rel="stylesheet" href="<?=e(asset('notifications.css'))?>?v=2">
<?php if (!$owner&&!$ownerLogin): ?>
<link rel="manifest" href="<?=e(url('manifest'))?>">
<meta name="theme-color" content="#10483f">
<link rel="apple-touch-icon" href="<?=e(asset('icons/app-192.png'))?>">
<script defer src="<?=e(asset('pwa.js'))?>?v=3"></script>
<?php endif; ?>
<?php if ($user): ?><script defer src="<?=e(asset('notifications.js'))?>"></script><?php endif; ?>
<?php if ($owner&&$route==='reports'): ?><link rel="stylesheet" href="<?=e(asset('reports.css'))?>"><?php endif; ?>
<?php if ($owner || $ownerLogin): ?>
<link rel="stylesheet" href="<?=e(asset('admin.css'))?>">
<?php else: ?><link rel="stylesheet" href="<?=e(asset('customer.css'))?>"><?php endif; ?>
<script defer src="<?=e(asset('app.js'))?>"></script>
<script defer src="<?=e(asset('booking.js'))?>"></script>
<?php if ($owner&&$route==='manager-order'): ?><script defer src="<?=e(asset('manager-pickup.js'))?>"></script><?php endif; ?>
<?php if ($route==='billing-document'): ?><script defer src="<?=e(asset('billing.js'))?>"></script><?php endif; ?>
<?php if ($owner): ?><script defer src="<?=e(asset('admin.js'))?>"></script><?php endif; ?>
<?php if ($owner&&$route==='reports'): ?><script defer src="<?=e(asset('reports.js'))?>"></script><?php endif; ?>
</head>
<body class="<?=e($layout)?>" data-app-name="<?=e(app_brand_name())?>"<?php if (!$owner&&!$ownerLogin): ?> data-pwa-worker="<?=e($GLOBALS['config']['base_path'])?>/sw.js" data-pwa-state-url="<?=e(url('pwa-install-state'))?>" data-pwa-csrf="<?=e(csrf_token())?>" data-pwa-customer="<?=$customer?'1':'0'?>"<?php endif; ?>>
<a class="visually-hidden-focusable skip" href="#main">Skip to content</a>
<?php if ($owner): ?>
<div class="owner-shell">
    <?php owner_sidebar($user,$route); ?>
    <div class="owner-workspace" id="owner-workspace">
        <header class="owner-topbar"><div class="owner-topbar-left">
            <button class="owner-menu-toggle" type="button" data-owner-toggle aria-label="Open navigation" aria-controls="owner-sidebar" aria-expanded="false" hidden><?=layout_icon('menu')?></button>
            <span class="owner-topbar-title">Owner workspace</span>
        </div><div class="owner-topbar-right"><span class="owner-topbar-date"><?=layout_icon('calendar')?> <?=e(date('D, j M Y'))?></span><?php notification_bell($user); layout_logout('btn owner-signout btn-sm'); ?></div></header>
<?php else: ?>
<div class="<?=$ownerLogin?'owner-auth-shell':'customer-shell'.($customer?' has-customer-nav':'')?>">
    <header class="site-header"><div class="container app-width d-flex align-items-center justify-content-between gap-2 py-3">
        <?php layout_brand(); ?>
        <?php if ($customer): ?><div class="lp-customer-header-actions"><?php notification_bell($user); layout_logout('btn btn-outline-secondary btn-sm customer-signout'); ?></div><?php
        elseif ($guest): ?><a class="nav-owner" href="<?=e(url('owner-login'))?>">Owner portal</a>
        <?php else: ?><a class="nav-owner" href="<?=e(url('login'))?>">Customer portal</a><?php endif; ?>
    </div></header>
<?php endif; ?>
<?php if ($flash): ?><div class="container app-width mt-3"><div class="alert alert-<?=e($flash[0])?>" role="status"><?=e($flash[1])?></div></div><?php endif; ?>
<?php
}
function page_footer(): void {
    $layout=$GLOBALS['lp_layout']??['type'=>'customer-app','customer'=>false,'route'=>'home'];
    ?><footer class="container app-width py-4 small text-secondary app-footer"><span class="app-footer-name"><?=e(app_brand_name())?> &copy; <?=date('Y')?></span><span class="app-developer-credit">Application developed by <a href="https://papermuglab.com/" target="_blank" rel="noopener noreferrer">Paper Mug Lab</a></span></footer>
    <?php if ($layout['customer']) customer_navigation($layout['route']); ?>
    </div><?php if ($layout['type']==='owner-app'): ?></div><?php endif; ?>
    </body></html><?php
}
