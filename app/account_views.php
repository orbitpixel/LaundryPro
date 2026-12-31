<?php
declare(strict_types=1);

function accounts_migration_view(array $user): void {
    http_response_code(503);
    page_header('Customer management',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5"><section class="surface">
        <h1 class="page-title">Customer management setup</h1>
        <p class="mb-0">Import <code>database/migrations/007_customer_management.sql</code> into your existing database. All existing accounts remain active.</p>
    </section></main><?php page_footer();
}
function owner_profile_view(array $user,string $name,array $errors): void {
    page_header('My profile',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <h1 class="page-title">My profile</h1><p class="text-secondary">Update your owner account name.</p>
        <section class="surface form-surface mt-4"><?php errors_view($errors); ?>
            <form method="post" action="<?=e(url('owner-profile'))?>"><?=csrf_input()?>
                <div class="mb-3"><label class="form-label" for="name">Profile name</label>
                    <input class="form-control" id="name" name="name" maxlength="100" required autocomplete="name" value="<?=e($name)?>"></div>
                <div class="mb-4"><label class="form-label" for="owner-phone">Sign-in mobile number</label>
                    <input class="form-control" id="owner-phone" value="<?=e($user['phone'])?>" readonly>
                </div>
                <button class="btn btn-primary" type="submit">Save profile</button>
            </form>
        </section>
        <section class="surface form-surface mt-3"><h2 class="h5">Business details</h2><p class="text-secondary">To update your displayed business name, shop address or billing contact details, use Business details.</p><a class="btn btn-outline-secondary" href="<?=e(url('billing-settings'))?>">Edit business details</a></section>
    </main><?php page_footer();
}
function account_state_badge(string $state): void {
    ?><span class="catalog-status <?=$state==='active'?'catalog-active':'catalog-inactive'?>"><?=e(ucfirst($state))?></span><?php
}
function customers_view(array $user,array $rows,string $query,string $state,int $page,int $pages,int $total): void {
    page_header('Customers',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div><h1 class="page-title mb-1">Customers</h1><p class="text-secondary mb-0">Manage customer accounts and pickup addresses.</p></div>
            <a class="btn btn-primary" href="<?=e(url('customer-create'))?>">+ Add customer</a>
        </div>
        <section class="surface mt-4">
            <form action="<?=e(url())?>" method="get" class="row g-3 align-items-end mb-4">
                <input type="hidden" name="r" value="customers">
                <div class="col-md-6"><label class="form-label" for="customer-search">Search customers</label><input class="form-control" id="customer-search" name="q" maxlength="100" value="<?=e($query)?>" placeholder="Name or mobile number"></div>
                <div class="col-md-3"><label class="form-label" for="customer-state">Account status</label><select class="form-select" name="status" id="customer-state"><?php foreach (['all'=>'All statuses','active'=>'Active','disabled'=>'Disabled','archived'=>'Archived'] as $key=>$label): ?><option value="<?=e($key)?>" <?=$state===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></div>
                <div class="col-md-3 d-flex gap-2 flex-wrap"><button class="btn btn-primary" type="submit">Search</button><a href="<?=e(url('customers'))?>" class="btn btn-outline-secondary">Reset</a></div>
            </form>
            <div class="owner-card-heading"><h2 class="h5 mb-0">Customer list</h2><span class="owner-total-count"><?=e($total)?> customers</span></div>
            <?php if (!$rows): ?><p class="text-secondary mb-0">No customers match your search.</p>
            <?php else: ?><div class="table-responsive"><table class="table owner-data-table align-middle mb-0"><thead><tr>
                <th scope="col">Customer</th><th scope="col">Mobile</th><th scope="col">Status</th><th scope="col">Addresses</th><th scope="col">Orders</th><th scope="col">Manage</th>
            </tr></thead><tbody><?php foreach ($rows as $row): ?><tr data-customer-id="<?=e($row['id'])?>">
                <th scope="row" class="text-break"><?=e($row['name'])?></th><td class="text-nowrap"><?=e($row['phone'])?></td><td><?php account_state_badge($row['account_state']); ?></td><td><?=e($row['address_count'])?></td><td><?=e($row['order_count'])?></td>
                <td><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('customer-edit',['id'=>$row['id']]))?>">Manage</a></td>
            </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
        <?php if ($pages>1): ?><nav class="d-flex align-items-center gap-3 mt-4" aria-label="Customer pages">
            <?php if ($page>1): ?><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('customers',['q'=>$query,'status'=>$state,'page'=>$page-1]))?>">Previous</a><?php endif; ?><span class="small">Page <?=e($page)?> of <?=e($pages)?></span>
            <?php if ($page<$pages): ?><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('customers',['q'=>$query,'status'=>$state,'page'=>$page+1]))?>">Next</a><?php endif; ?>
        </nav><?php endif; ?>
    </main><?php page_footer();
}
function customer_create_view(array $user,array $values,array $errors): void {
    page_header('Add customer',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <a class="back-link" href="<?=e(url('customers'))?>">← Customers</a>
        <h1 class="page-title mt-3">Add customer</h1>
        <p class="text-secondary">Create a registered account for a new customer.</p>
        <section class="surface form-surface mt-4"><?php errors_view($errors); ?>
            <form method="post" action="<?=e(url('customer-create'))?>"><?=csrf_input()?>
                <div class="mb-3"><label class="form-label" for="name">Full name</label><input class="form-control" id="name" name="name" maxlength="100" autocomplete="section-customer name" required value="<?=e($values['name']??'')?>"></div>
                <div class="mb-3"><label class="form-label" for="phone">Mobile number</label><input class="form-control" id="phone" name="phone" type="tel" inputmode="tel" maxlength="20" autocomplete="section-customer tel" required value="<?=e($values['phone']??'')?>"><small class="text-secondary">Indian mobile number used to sign in (+91).</small></div>
                <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" id="password" name="password" type="password" minlength="6" maxlength="72" autocomplete="new-password" required><small class="text-secondary">At least 6 characters (ASCII); maximum 72 bytes.</small></div>
                <div class="mb-3"><label class="form-label" for="confirm_password">Confirm password</label><input class="form-control" id="confirm_password" name="confirm_password" type="password" minlength="6" maxlength="72" autocomplete="new-password" required></div>
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="confirm-create" name="confirm" value="1" required><label class="form-check-label" for="confirm-create">I verified the customer's mobile number and have permission to create their account.</label></div>
                <p class="text-secondary small">Share the password privately with the customer. You can add their pickup addresses after creating the account.</p>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit">Create customer</button><a class="btn btn-outline-secondary" href="<?=e(url('customers'))?>">Cancel</a></div>
            </form>
        </section>
    </main><?php page_footer();
}
function customer_manage_view(array $user,array $customer,array $values,array $errors,array $addresses,int $orders): void {
    $id=(int)$customer['id'];$state=$customer['account_state'];$hasHistory=$orders>0||pickup_request_history($id);
    page_header('Manage customer',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <a class="back-link" href="<?=e(url('customers'))?>">← Customers</a>
        <div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mt-3 mb-4">
            <div><h1 class="page-title mb-1"><?=e($customer['name'])?></h1><p class="text-secondary mb-0">Customer #<?=e($id)?> · <?=e($orders)?> orders</p></div>
            <?php account_state_badge($state); ?>
        </div>
        <?php if (manager_pickups_ready()): ?><section class="surface mb-3 d-flex justify-content-between align-items-center"><span>Outstanding balance (including unverified payments)</span><strong>₹<?=e(manager_customer_balance($id))?></strong></section><?php endif; ?>
        <div class="row g-3">
            <div class="col-lg-7"><section class="surface h-100"><h2 class="h5 mb-3">Customer information</h2><?php errors_view($errors); ?>
                <form method="post" action="<?=e(url('customer-edit',['id'=>$id]))?>"><?=csrf_input()?>
                    <div class="mb-3"><label class="form-label" for="name">Full name</label><input class="form-control" id="name" name="name" maxlength="100" required value="<?=e($values['name'])?>"></div>
                    <div class="mb-3"><label class="form-label" for="phone">Mobile number</label><input type="tel" class="form-control" id="phone" name="phone" maxlength="20" required value="<?=e($values['phone'])?>"><small class="text-secondary">Changing the mobile number signs the customer out on all devices. Confirm the correct number with the customer.</small></div>
                    <button class="btn btn-primary" type="submit">Save customer</button>
                </form>
            </section></div>
            <div class="col-lg-5"><section class="surface h-100"><h2 class="h5 mb-3">Account access</h2>
                <?php if (manager_guest($id)&&$state==='active'): ?><div class="alert alert-info"><strong>App access not activated</strong><p class="small mb-2">After verifying this customer's identity and mobile number in person, issue a private one-time activation code. The customer can set their password and view their existing orders.</p><form method="post" action="<?=e(url('guest-invite'))?>"><?=csrf_input()?><input type="hidden" name="id" value="<?=$id?>"><label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> I verified the customer's identity and mobile number.</label><button class="btn btn-outline-secondary btn-sm" type="submit">Generate activation code</button></form></div><?php endif; ?>
                <?php if ($state==='active'&&!manager_guest($id)): ?>
                    <details class="mb-3 border rounded p-3">
                        <summary class="fw-semibold">Reset password</summary>
                        <form class="mt-3" method="post" action="<?=e(url('customer-password-reset',['id'=>$id]))?>">
                            <?=csrf_input()?>
                            <p class="text-secondary small">Set a new password only after verifying the customer's identity. This signs the customer out on all devices. Share the new password privately.</p>
                            <div class="mb-3"><label class="form-label" for="new-password">New password</label><input class="form-control" id="new-password" name="password" type="password" minlength="6" maxlength="72" autocomplete="new-password" required><small class="text-secondary">At least 6 characters (ASCII); maximum 72 bytes.</small></div>
                            <div class="mb-3"><label class="form-label" for="confirm-password">Confirm new password</label><input class="form-control" id="confirm-password" name="confirm_password" type="password" minlength="6" maxlength="72" autocomplete="new-password" required></div>
                            <div class="form-check mb-3"><input class="form-check-input" id="confirm-password-reset" name="confirm" value="1" type="checkbox" required><label class="form-check-label small" for="confirm-password-reset">I verified this customer's identity.</label></div>
                            <button class="btn btn-primary" type="submit">Reset password</button>
                        </form>
                    </details>
                <?php endif; ?>
                <p class="text-secondary small">Disabled or archived customers cannot sign in or continue using existing sessions. Existing orders and billing are not deleted.</p>
                <form method="post" action="<?=e(url('customer-state',['id'=>$id]))?>"><?=csrf_input()?>
                    <input type="hidden" name="action" value="<?=$state==='active'?'disable':($state==='disabled'?'enable':'restore')?>">
                    <button class="btn <?=$state==='active'?'btn-outline-danger':'btn-primary'?>" type="submit"><?=$state==='active'?'Disable account':($state==='disabled'?'Enable account':'Restore account')?></button>
                </form>
                <?php if ($state!=='archived'): ?><hr><h3 class="h6"><?=$hasHistory?'Archive customer':'Delete customer'?></h3>
                    <p class="text-secondary small"><?=$hasHistory?'This customer has order history. Archiving blocks access and preserves the records.':'Permanently remove this customer, saved addresses and remembered devices. This cannot be undone.'?></p>
                    <form method="post" action="<?=e(url('customer-state',['id'=>$id]))?>"><?=csrf_input()?><input type="hidden" name="action" value="delete">
                        <div class="form-check mb-3"><input class="form-check-input" id="confirm-delete" name="confirm" value="1" type="checkbox" required><label class="form-check-label small" for="confirm-delete">I confirm this action.</label></div>
                        <button class="btn btn-outline-danger" type="submit"><?=$hasHistory?'Archive customer':'Delete customer'?></button>
                    </form><?php endif; ?>
            </section></div>
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4 mb-3"><div><h2 class="h5 mb-1">Saved pickup addresses (<?=e(count($addresses))?>)</h2><p class="text-secondary small mb-0">Changes apply to future bookings, not historical order addresses.</p></div><a class="btn btn-primary" href="<?=e(url('customer-address-edit',['id'=>$id]))?>">Add address</a></div>
        <?php if (!$addresses): ?><section class="surface"><p class="text-secondary mb-0">No saved addresses.</p></section><?php else: ?><div class="row g-3"><?php foreach ($addresses as $a): ?><div class="col-md-6"><article class="surface h-100 d-flex flex-column">
            <h3 class="h6 fw-bold text-break"><?=e($a['label'])?></h3><address class="text-break mb-3"><?=e($a['address_line'])?><br><?=e($a['locality'])?>, <?=e($a['city'])?><br><?=e($a['state'])?> – <?=e($a['postal_code'])?><?php if ($a['landmark']!==''): ?><br>Landmark: <?=e($a['landmark'])?><?php endif; ?></address>
            <div class="d-flex flex-wrap gap-2 mt-auto"><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('customer-address-edit',['id'=>$id,'address_id'=>$a['id']]))?>">Edit address</a><form method="post" action="<?=e(url('customer-address-delete',['id'=>$id]))?>" data-confirm-delete><?=csrf_input()?><input type="hidden" name="address_id" value="<?=e($a['id'])?>"><button class="btn btn-outline-danger btn-sm" type="submit">Delete address</button></form></div>
        </article></div><?php endforeach; ?></div><?php endif; ?>
    </main><?php page_footer();
}
