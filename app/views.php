<?php
declare(strict_types=1);

require_once __DIR__ . '/layout.php';

function errors_view(array $errors): void {
    if (!$errors) return;
    ?><div class="alert alert-danger" role="alert"><strong>Please check the following:</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?=e($error)?></li><?php endforeach; ?></ul></div><?php
}
function customer_install_view(): void {
    ?>
    <section class="surface lp-pwa-install mt-3" data-install-card hidden>
        <div><h2 class="h6 fw-bold mb-1"><?=e(app_brand_name())?> on your device</h2><p class="text-secondary mb-0">Open the app from your home screen.</p></div>
        <button class="btn btn-outline-secondary btn-sm" type="button" data-install-button><?=layout_icon('install')?> Install app</button>
        <p class="small text-secondary mb-0" role="status" data-install-help hidden></p>
    </section>
    <dialog class="lp-install-dialog" data-install-dialog aria-labelledby="install-dialog-title" aria-describedby="install-dialog-copy install-dialog-instructions">
        <img class="lp-install-icon" src="<?=e(asset('icons/app-192.png'))?>" alt="" width="56" height="56">
        <h2 id="install-dialog-title">Add <?=e(app_brand_name())?> to your home screen</h2>
        <p id="install-dialog-copy">Book pickups and track your orders directly from your home screen.</p>
        <p id="install-dialog-instructions" class="lp-install-instructions" data-install-instructions hidden></p>
        <div class="lp-install-actions">
            <button class="btn btn-primary w-100" type="button" data-install-confirm>Add to Home Screen</button>
            <button class="btn btn-outline-secondary w-100" type="button" data-install-dismiss>Not now</button>
        </div>
    </dialog>
    <?php
}
function auth_view(string $route,array $errors,array $values): void {
    $register = $route === 'register';
    $owner = $route === 'owner-login';
    $title = $register ? 'Create your account' : ($owner ? 'Owner sign in' : 'Welcome back');
    page_header($title,null,!$owner);
    ?>
<main id="main" class="container app-width auth-layout py-4 py-lg-5">
<div class="row g-4 g-lg-5 align-items-stretch">
<?php if ($owner): ?><section class="col-lg-6"><div class="auth-hero h-100">
<div class="hero-bubble" aria-hidden="true">✦</div>
<p class="hero-kicker"><?=e(app_brand_name())?> for business</p>
<h2 class="hero-title">A cleaner way to run your laundry.</h2>
<p class="hero-copy">Manage your service catalogue and customer pickup requests from one secure workspace.</p>
</div></section><?php endif; ?>
<section class="col-lg-6"><div class="surface auth-panel h-100">
<p class="section-tag"><?=$owner?'Owner portal':'Customer portal'?></p>
<h1 class="h3 fw-bold mb-2"><?=e($title)?></h1>
<p class="text-secondary mb-4"><?=$register?'Register with your mobile number and password.':'Enter your mobile number and password to continue.'?></p>
<?php errors_view($errors); ?>
<form method="post" action="<?=e(url($route))?>">
<?=csrf_input()?>
<?php if ($register): ?><div class="mb-3"><label for="name" class="form-label">Full name</label><input id="name" class="form-control" required name="name" maxlength="100" autocomplete="name" value="<?=e($values['name']??'')?>"></div><?php endif; ?>
<div class="mb-3"><label for="phone" class="form-label">Mobile number</label><input class="form-control" id="phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="20" placeholder="98765 43210" required value="<?=e($values['phone']??'')?>"><small class="text-secondary">Indian mobile number (+91)</small></div>
<div class="mb-3"><label for="password" class="form-label">Password</label><input class="form-control" id="password" type="password" name="password" autocomplete="<?=$register?'new-password':'current-password'?>" maxlength="72" <?=$register?'minlength="6"':''?> required><?php if ($register): ?><small class="text-secondary">At least 6 characters (ASCII); maximum 72 bytes.</small><?php endif; ?></div>
<?php if ($register): ?><div class="mb-3"><label for="confirm_password" class="form-label">Confirm password</label><input class="form-control" id="confirm_password" type="password" name="confirm_password" required autocomplete="new-password" minlength="6" maxlength="72"></div><?php endif; ?>
<?php if (!$owner): ?><div class="form-check mb-4"><input class="form-check-input" id="remember" name="remember" type="checkbox" value="1" <?=!$errors || field('remember')==='1'?'checked':''?>><label class="form-check-label" for="remember">Keep me signed in on this device for 30 days</label></div><?php endif; ?>
<button class="btn btn-primary w-100" type="submit"><?=$register?'Create account':'Sign in'?></button>
</form>
<?php if (!$owner&&manager_pickups_ready()): ?><p class="small mt-3">Already a laundry customer without app access? <a href="<?=e(url('activate-customer'))?>">Activate your account</a>.</p><?php endif; ?>
<p class="mt-4 mb-0 text-center"><?php if ($owner): ?><a href="<?=e(url('login'))?>">Customer sign in</a><?php elseif ($register): ?>Already registered? <a href="<?=e(url('login'))?>">Sign in</a><?php else: ?>New to <?=e(app_brand_name())?>? <a href="<?=e(url('register'))?>">Create account</a><?php endif; ?></p>
</div></section>
</div>
<?php if ($route==='login') customer_install_view(); ?>
</main>
<?php page_footer();
}
function customer_dashboard(array $user,array $addresses): void {
    page_header('Customer overview',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
    <h1 class="page-title">Hello, <?=e($user['name'])?>.</h1>
    <p class="text-secondary">Laundry day, made easier.</p>
    <section class="customer-book-card mt-4">
        <span class="customer-book-icon"><?=layout_icon('book')?></span>
        <h2 class="h3 fw-bold mt-3">Book your laundry</h2>
        <p class="mb-3"><?=manager_pickups_ready()?'Choose your pickup address and time. We will count your clothes at collection.':'Choose clothes, quantities and a pickup time.'?></p>
        <a class="btn customer-hero-button w-100" href="<?=e(url('book-pickup'))?>">Book pickup <?=layout_icon('arrow')?></a>
    </section>
    <?php customer_install_view(); ?>
    <div class="customer-quick-links mt-3">
        <a class="surface customer-quick-link" href="<?=e(url('price-list'))?>"><span><?=layout_icon('prices')?></span><strong>View prices</strong></a>
        <a class="surface customer-quick-link" href="<?=e(url('orders'))?>"><span><?=layout_icon('orders')?></span><strong>My orders</strong></a>
    </div>
    <section class="surface customer-home-address mt-3">
        <div class="d-flex align-items-center gap-3"><span class="customer-feature-icon"><?=layout_icon('address')?></span><div class="flex-grow-1 min-w-0"><h2 class="h6 fw-bold mb-1"><?=count($addresses)?> saved <?=count($addresses)===1?'address':'addresses'?></h2><p class="text-secondary small mb-0">Manage your pickup locations.</p></div></div>
        <a class="btn btn-outline-secondary w-100 mt-3" href="<?=e(url('addresses'))?>">Manage addresses</a>
    </section>
    <section class="surface mt-3"><div class="d-flex align-items-center gap-3"><span class="customer-feature-icon"><?=layout_icon('account')?></span><div class="min-w-0"><h2 class="h6 fw-bold mb-1"><?=e($user['name'])?></h2><p class="text-secondary small mb-0"><?=e($user['phone'])?></p></div></div></section>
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
function address_form(array $user,?int $id,array $values,array $errors,?array $customer=null): void {
    $title = $id===null?'Add pickup address':'Edit pickup address';
    $back=$customer?url('customer-edit',['id'=>$customer['id']]):url('addresses');
    $action=$customer?url('customer-address-edit',['id'=>$customer['id']]+($id===null?[]:['address_id'=>$id])):url('address-edit',$id===null?[]:['id'=>$id]);
    page_header($title,$user);
    ?><main id="main" class="container app-width py-4 py-lg-5"><a class="back-link" href="<?=e($back)?>">← <?=$customer?'Manage customer':'Saved addresses'?></a><h1 class="page-title mt-3"><?=e($title)?></h1><?php if ($customer): ?><p class="text-secondary"><?=e($customer['name'])?> · <?=e($customer['phone'])?></p><?php endif; ?>
<div class="surface form-surface mt-4"><?php errors_view($errors); ?>
<form method="post" action="<?=e($action)?>"><?=csrf_input()?>
<div class="row g-3">
<?php foreach (['label'=>['Address name','Home or Work',40,'off'], 'address_line'=>['Flat / house / street','Flat number, building and street',200,'address-line1'], 'locality'=>['Locality','Area or neighbourhood',100,'address-line2'], 'city'=>['City','Pune',80,'address-level2'], 'state'=>['State','Maharashtra',80,'address-level1'], 'postal_code'=>['PIN code','411001',6,'postal-code'], 'landmark'=>['Landmark (optional)','Nearby landmark',120,'off']] as $key=>$f): ?>
<div class="<?=$key==='city'||$key==='state'||$key==='postal_code'?'col-sm-6':'col-12'?>"><label for="<?=e($key)?>" class="form-label"><?=e($f[0])?></label><input class="form-control" id="<?=e($key)?>" name="<?=e($key)?>" maxlength="<?=$f[2]?>" autocomplete="<?=e($f[3])?>" placeholder="<?=e($f[1])?>" value="<?=e($values[$key]??'')?>" <?=$key==='landmark'?'':'required'?> <?=$key==='postal_code'?'inputmode="numeric" pattern="[1-9][0-9]{5}"':''?>></div>
<?php endforeach; ?></div>
<div class="d-flex gap-2 mt-4 flex-wrap"><button class="btn btn-primary" type="submit">Save address</button><a class="btn btn-outline-secondary" href="<?=e($back)?>">Cancel</a></div></form></div></main><?php page_footer();
}
require_once __DIR__ . '/owner_dashboard.php';
