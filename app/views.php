<?php
declare(strict_types=1);

function page_header(string $title, ?array $user = null, bool $guest = false): void {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($title)?> · LaundryPro</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
<link rel="stylesheet" href="<?=e(asset('app.css'))?>">
<script defer src="<?=e(asset('app.js'))?>"></script>
<script defer src="<?=e(asset('booking.js'))?>"></script>
</head>
<body>
<a class="visually-hidden-focusable skip" href="#main">Skip to content</a>
<header class="site-header">
<div class="container app-width d-flex align-items-center justify-content-between flex-wrap gap-3 py-3">
<a class="brand" href="<?=e(url())?>"><span class="brand-mark" aria-hidden="true">L</span>Laundry<span>Pro</span></a>
<?php if ($user): ?>
<nav class="d-flex align-items-center gap-3 flex-wrap" aria-label="Main navigation">
<a href="<?=e(url($user['role'] === 'owner' ? 'admin' : 'dashboard'))?>">Overview</a>
<?php if ($user['role'] === 'customer'): ?><a href="<?=e(url('addresses'))?>">Addresses</a><a href="<?=e(url('price-list'))?>">Price list</a><a href="<?=e(url('book-pickup'))?>">Book pickup</a><a href="<?=e(url('orders'))?>">My orders</a><?php else: ?><a href="<?=e(url('catalog'))?>">Catalogue</a><a href="<?=e(url('orders'))?>">Pickup requests</a><?php endif; ?>
<form action="<?=e(url('logout'))?>" method="post" class="m-0"><?=csrf_input()?><button class="btn btn-outline-secondary btn-sm" type="submit">Sign out</button></form>
</nav>
<?php elseif ($guest): ?>
<a class="nav-owner" href="<?=e(url('owner-login'))?>">Owner portal</a>
<?php endif; ?>
</div>
</header>
<?php if ($flash): ?><div class="container app-width mt-3"><div class="alert alert-<?=e($flash[0])?>" role="status"><?=e($flash[1])?></div></div><?php endif; ?>
<?php
}
function page_footer(): void {
    ?><footer class="container app-width py-4 small text-secondary">LaundryPro &copy; <?=date('Y')?></footer></body></html><?php
}
function errors_view(array $errors): void {
    if (!$errors) return;
    ?><div class="alert alert-danger" role="alert"><strong>Please check the following:</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?=e($error)?></li><?php endforeach; ?></ul></div><?php
}
function auth_view(string $route,array $errors,array $values): void {
    $register = $route === 'register';
    $owner = $route === 'owner-login';
    $title = $register ? 'Create your account' : ($owner ? 'Owner sign in' : 'Welcome back');
    page_header($title,null,!$owner);
    ?>
<main id="main" class="container app-width auth-layout py-4 py-lg-5">
<div class="row g-4 g-lg-5 align-items-stretch">
<section class="col-lg-6"><div class="auth-hero h-100">
<div class="hero-bubble" aria-hidden="true">✦</div>
<p class="hero-kicker">Laundry, made simple.</p>
<h1 class="hero-title">Fresh clothes.<br>More time for you.</h1>
<p class="hero-copy">Your everyday laundry, organised in one place.</p>
<div class="hero-steps">
<div><b>01</b><span>Save your pickup address</span></div>
<div><b>02</b><span>Manage your account from any device</span></div>
</div>
</div></section>
<section class="col-lg-6"><div class="surface auth-panel h-100">
<p class="section-tag"><?=$owner?'Owner portal':'Customer portal'?></p>
<h2 class="h3 fw-bold mb-2"><?=e($title)?></h2>
<p class="text-secondary mb-4"><?=$register?'Register with your mobile number and password.':'Enter your mobile number and password to continue.'?></p>
<?php errors_view($errors); ?>
<form method="post" action="<?=e(url($route))?>">
<?=csrf_input()?>
<?php if ($register): ?><div class="mb-3"><label for="name" class="form-label">Full name</label><input id="name" class="form-control" required name="name" maxlength="100" autocomplete="name" value="<?=e($values['name']??'')?>"></div><?php endif; ?>
<div class="mb-3"><label for="phone" class="form-label">Mobile number</label><input class="form-control" id="phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="20" placeholder="98765 43210" required value="<?=e($values['phone']??'')?>"><small class="text-secondary">Indian mobile number (+91)</small></div>
<div class="mb-3"><label for="password" class="form-label">Password</label><input class="form-control" id="password" type="password" name="password" autocomplete="<?=$register?'new-password':'current-password'?>" maxlength="72" <?=$register?'minlength="10"':''?> required><?php if ($register): ?><small class="text-secondary">At least 10 characters; maximum 72 bytes.</small><?php endif; ?></div>
<?php if ($register): ?><div class="mb-3"><label for="confirm_password" class="form-label">Confirm password</label><input class="form-control" id="confirm_password" type="password" name="confirm_password" required autocomplete="new-password" maxlength="72"></div><?php endif; ?>
<?php if (!$owner): ?><div class="form-check mb-4"><input class="form-check-input" id="remember" name="remember" type="checkbox" value="1" <?=!$errors || field('remember')==='1'?'checked':''?>><label class="form-check-label" for="remember">Keep me signed in on this device for 30 days</label></div><?php endif; ?>
<button class="btn btn-primary w-100" type="submit"><?=$register?'Create account':'Sign in'?></button>
</form>
<p class="mt-4 mb-0 text-center"><?php if ($owner): ?><a href="<?=e(url('login'))?>">Customer sign in</a><?php elseif ($register): ?>Already registered? <a href="<?=e(url('login'))?>">Sign in</a><?php else: ?>New to LaundryPro? <a href="<?=e(url('register'))?>">Create account</a><?php endif; ?></p>
</div></section>
</div></main>
<?php page_footer();
}
function customer_dashboard(array $user,array $addresses): void {
    page_header('Customer overview',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
<p class="section-tag">Your account</p><h1 class="page-title">Hello, <?=e($user['name'])?>.</h1>
<p class="text-secondary">Manage your account and prepare for your first laundry pickup.</p>
<div class="row g-3 mt-3">
<div class="col-md-7"><section class="surface dashboard-card h-100"><p class="section-tag">Pickup address</p><h2 class="h4 fw-bold"><?=count($addresses)?> saved <?=count($addresses)===1?'address':'addresses'?></h2><p class="text-secondary">Keep your home or work address ready for collection.</p><a class="btn btn-primary" href="<?=e(url('addresses'))?>">Manage addresses</a></section></div>
<div class="col-md-5"><section class="surface dashboard-card h-100"><p class="section-tag">Profile</p><h2 class="h4 fw-bold"><?=e($user['name'])?></h2><p class="text-secondary mb-0"><?=e($user['phone'])?></p></section></div>
</div>
<section class="surface mt-3"><h2 class="h5 fw-bold">Laundry pickup</h2><p class="text-secondary">Select clothes, quantities and a pickup window.</p><div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="<?=e(url('book-pickup'))?>">Book pickup</a><a class="btn btn-outline-secondary" href="<?=e(url('price-list'))?>">View prices</a><a class="btn btn-outline-secondary" href="<?=e(url('orders'))?>">My orders</a></div></section>
</main><?php page_footer();
}
function addresses_view(array $user,array $addresses): void {
    page_header('Saved addresses',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
<div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4"><div><h1 class="page-title">Saved addresses</h1><p class="text-secondary mb-0">Choose where your laundry can be collected.</p></div><a class="btn btn-primary" href="<?=e(url('address-edit'))?>">+ Add address</a></div>
<?php if (!$addresses): ?><section class="surface text-center empty-state"><div class="empty-symbol" aria-hidden="true">⌂</div><h2 class="h4 fw-bold">No addresses yet</h2><p class="text-secondary">Add a pickup address to get started.</p><a class="btn btn-primary" href="<?=e(url('address-edit'))?>">Add your first address</a></section><?php endif; ?>
<div class="row g-3">
<?php foreach ($addresses as $a): ?><div class="col-md-6"><article class="surface h-100 d-flex flex-column">
<h2 class="h5 fw-bold"><?=e($a['label'])?></h2><address class="mb-3"><?=e($a['address_line'])?><br><?=e($a['locality'])?>, <?=e($a['city'])?><br><?=e($a['state'])?> – <?=e($a['postal_code'])?><?php if ($a['landmark']!==''): ?><br>Landmark: <?=e($a['landmark'])?><?php endif; ?></address>
<div class="d-flex gap-2 mt-auto align-items-center"><a class="btn btn-outline-secondary" href="<?=e(url('address-edit',['id'=>$a['id']]))?>">Edit</a><form method="post" action="<?=e(url('address-delete'))?>" class="m-0" data-confirm-delete><?=csrf_input()?><input type="hidden" name="id" value="<?=e($a['id'])?>"><button class="btn btn-outline-danger" type="submit">Delete</button></form></div>
</article></div><?php endforeach; ?>
</div></main><?php page_footer();
}
function address_form(array $user,?int $id,array $values,array $errors): void {
    $title = $id===null?'Add pickup address':'Edit pickup address';
    page_header($title,$user);
    ?><main id="main" class="container app-width py-4 py-lg-5"><a class="back-link" href="<?=e(url('addresses'))?>">← Saved addresses</a><h1 class="page-title mt-3"><?=e($title)?></h1>
<div class="surface form-surface mt-4"><?php errors_view($errors); ?>
<form method="post" action="<?=e(url('address-edit',$id===null?[]:['id'=>$id]))?>"><?=csrf_input()?>
<div class="row g-3">
<?php foreach (['label'=>['Address name','Home or Work',40,'off'], 'address_line'=>['Flat / house / street','Flat number, building and street',200,'address-line1'], 'locality'=>['Locality','Area or neighbourhood',100,'address-line2'], 'city'=>['City','Pune',80,'address-level2'], 'state'=>['State','Maharashtra',80,'address-level1'], 'postal_code'=>['PIN code','411001',6,'postal-code'], 'landmark'=>['Landmark (optional)','Nearby landmark',120,'off']] as $key=>$f): ?>
<div class="<?=$key==='city'||$key==='state'||$key==='postal_code'?'col-sm-6':'col-12'?>"><label for="<?=e($key)?>" class="form-label"><?=e($f[0])?></label><input class="form-control" id="<?=e($key)?>" name="<?=e($key)?>" maxlength="<?=$f[2]?>" autocomplete="<?=e($f[3])?>" placeholder="<?=e($f[1])?>" value="<?=e($values[$key]??'')?>" <?=$key==='landmark'?'':'required'?> <?=$key==='postal_code'?'inputmode="numeric" pattern="[1-9][0-9]{5}"':''?>></div>
<?php endforeach; ?></div>
<div class="d-flex gap-2 mt-4 flex-wrap"><button class="btn btn-primary" type="submit">Save address</button><a class="btn btn-outline-secondary" href="<?=e(url('addresses'))?>">Cancel</a></div></form></div></main><?php page_footer();
}
function owner_dashboard(array $user,int $customers,int $addresses): void {
    page_header('Owner dashboard',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
<p class="section-tag">Owner dashboard</p><h1 class="page-title">Good to see you, <?=e($user['name'])?>.</h1>
<p class="text-secondary">Your business overview.</p>
<div class="row g-3 mt-3">
<div class="col-sm-6"><section class="surface"><p class="text-secondary mb-1">Registered customers</p><h2 class="metric"><?=number_format($customers)?></h2></section></div>
<div class="col-sm-6"><section class="surface"><p class="text-secondary mb-1">Saved pickup addresses</p><h2 class="metric"><?=number_format($addresses)?></h2></section></div>
</div>
<section class="surface mt-3"><h2 class="h5 fw-bold">Pickup requests</h2><p class="text-secondary">View bookings, pickup details and order totals from customers.</p><a class="btn btn-primary" href="<?=e(url('orders'))?>">View pickup requests</a></section>
<section class="surface mt-3"><h2 class="h5 fw-bold">Laundry catalogue</h2><p class="text-secondary">Manage garments, categories, services and per-item prices.</p>
<div class="d-flex flex-wrap gap-2">
<?php foreach (catalog_definitions() as $key=>$definition): ?>
<a class="btn <?=$key==='prices'?'btn-primary':'btn-outline-secondary'?>" href="<?=e(url('catalog',['section'=>$key]))?>"><?=e($definition['label'])?></a>
<?php endforeach; ?>
</div></section>
</main><?php page_footer();
}
