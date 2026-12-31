<?php
declare(strict_types=1);

function owner_dashboard(array $user,int $customers,int $addresses): void {
    $catalogReady=catalog_ready();
    $bookingReady=booking_ready();
    $counts=['categories'=>0,'items'=>0,'services'=>0,'prices'=>0];
    if ($catalogReady) {
        $counts['categories']=(int)db()->query('SELECT COUNT(*) FROM laundry_categories WHERE is_active=1')->fetchColumn();
        $counts['items']=(int)db()->query('SELECT COUNT(*) FROM laundry_items i JOIN laundry_categories c ON c.id=i.category_id WHERE i.is_active=1 AND c.is_active=1')->fetchColumn();
        $counts['services']=(int)db()->query('SELECT COUNT(*) FROM laundry_services WHERE is_active=1')->fetchColumn();
        $counts['prices']=(int)db()->query('SELECT COUNT(*) FROM laundry_prices p JOIN laundry_items i ON i.id=p.item_id JOIN laundry_categories c ON c.id=i.category_id JOIN laundry_services s ON s.id=p.service_id WHERE p.is_active=1 AND i.is_active=1 AND c.is_active=1 AND s.is_active=1')->fetchColumn();
    }
    $states=[];$recent=[];
    if ($bookingReady) {
        foreach (db()->query('SELECT status,COUNT(*) AS total FROM laundry_orders GROUP BY status')->fetchAll() as $row) {
            $states[$row['status']]=(int)$row['total'];
        }
        [$orders]=booking_orders($user,1);
        $recent=array_slice($orders,0,5);
    }
    $payments=$bookingReady&&operations_ready()?payment_overview():null;
    $phase8=manager_pickups_ready();
    $pending=($states['placed']??0)+pickup_pending_count();
    $total=array_sum($states);
    page_header('Owner dashboard',$user);
    ?><main id="main" class="container app-width owner-dashboard py-4 py-lg-5">
        <div class="owner-page-heading">
            <div><h1 class="page-title mb-2">Dashboard</h1><p class="text-secondary mb-0">Good to see you, <?=e($user['name'])?>. Here is your laundry business overview.</p></div>
            <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="<?=e(url('reports'))?>"><?=layout_icon('reports')?> View reports</a><?php if ($phase8): ?><a class="btn btn-primary" href="<?=e(url('manager-order'))?>"><?=layout_icon('book')?> Create pickup</a><?php else: ?><a class="btn btn-primary" href="<?=e(url('catalog-edit',['section'=>'prices']))?>"><?=layout_icon('prices')?> Add a price</a><?php endif; ?></div>
        </div>
        <div class="owner-overview-grid mt-4">
            <section class="owner-pickup-card">
                <div class="owner-pickup-top"><span class="owner-pickup-icon"><?=layout_icon('clipboard')?></span><span class="owner-pickup-label">Pickup requests</span></div>
                <div class="owner-pickup-value"><?=$bookingReady?number_format($pending):'—'?></div>
                <p><?=$bookingReady?'Awaiting confirmation':'Booking setup required'?></p>
                <a class="owner-pickup-action" href="<?=e(url($phase8?'pickup-requests':'orders'))?>">View requests <span aria-hidden="true">↗</span></a>
            </section>
            <section class="surface owner-stat"><span class="owner-stat-icon"><?=layout_icon('people')?></span><h2><?=$phase8?'Customers':'Registered customers'?></h2><p class="owner-stat-value"><?=number_format($customers)?></p><a class="owner-text-link" href="<?=e(url('customers'))?>">Manage customers <?=layout_icon('arrow')?></a></section>
            <section class="surface owner-stat"><span class="owner-stat-icon"><?=layout_icon('address')?></span><h2>Saved pickup addresses</h2><p class="owner-stat-value"><?=number_format($addresses)?></p><small>Collection locations</small></section>
            <section class="surface owner-stat"><span class="owner-stat-icon"><?=layout_icon('prices')?></span><h2>Published rates</h2><p class="owner-stat-value"><?=$catalogReady?number_format($counts['prices']):'—'?></p><a class="owner-text-link" href="<?=e(url('catalog',['section'=>'prices']))?>">Manage pricing <?=layout_icon('arrow')?></a></section>
        </div>
        <?php if ($payments): ?><section class="surface mt-4">
            <div class="owner-card-heading"><div><h2>Payment overview</h2><p>Receipts independently verified by the owner</p></div><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('payment-settings'))?>">Payment settings</a></div>
            <div class="payment-overview-grid">
                <a href="<?=e(url('orders',['payment'=>'paid']))?>" class="payment-overview-item"><span class="text-secondary">Total received</span><strong>₹<?=e($payments['received'])?></strong></a>
                <a href="<?=e(url('orders'))?>" class="payment-overview-item"><span class="text-secondary">Outstanding (incl. verification)</span><strong>₹<?=e($payments['outstanding'])?></strong></a>
                <a href="<?=e(url('orders',['payment'=>'pending']))?>" class="payment-overview-item"><span class="text-secondary">UPI references to verify</span><strong><?=number_format((int)$payments['pending_count'])?></strong></a>
            </div>
        </section><?php elseif ($bookingReady): ?><div class="alert alert-info mt-4">Import <code>database/migrations/004_order_management.sql</code> to enable payment and order management.</div><?php endif; ?>
        <div class="owner-content-grid mt-4">
            <section class="surface owner-recent">
                <div class="owner-card-heading"><div><h2><?=$phase8?'Recent orders':'Recent pickup requests'?></h2><p><?=$phase8?'Latest priced orders':'Latest customer bookings'?></p></div><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('orders'))?>">All requests</a></div>
                <?php if (!$recent): ?><div class="owner-empty"><span class="owner-empty-icon"><?=layout_icon('orders')?></span><h3><?=$bookingReady?'No pickup requests yet':'Booking setup required'?></h3><p><?=$bookingReady?'New bookings will appear here when customers request a pickup.':'Import the Phase 3 database migration to enable bookings.'?></p></div><?php else: ?>
                <div class="table-responsive"><table class="table owner-data-table align-middle mb-0"><thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Pickup</th><th scope="col">Total</th><th scope="col">Status</th></tr></thead>
                <tbody><?php foreach ($recent as $order): ?>
                    <tr><th scope="row"><a class="owner-order-link" href="<?=e(url('order-detail',['id'=>$order['id']]))?>"><?=e(booking_reference((int)$order['id']))?></a></th><td><?=e($order['customer_name'])?></td><td><?=e($order['pickup_date'])?><small class="d-block text-secondary"><?=e(booking_slots()[$order['pickup_slot']]??$order['pickup_slot'])?></small></td><td class="text-nowrap fw-semibold">₹<?=e($order['total_amount'])?></td><td><span class="catalog-status catalog-active"><?=e(booking_status_label($order['status']))?></span></td></tr>
                <?php endforeach; ?></tbody></table></div><?php endif; ?>
            </section>
            <section class="surface owner-catalog-summary">
                <div class="owner-card-heading"><div><h2>Catalogue overview</h2><p>Currently active entries</p></div></div>
                <?php if (!$catalogReady): ?><p class="text-secondary">Import the Phase 2 migration to enable the catalogue.</p>
                <?php else: foreach (catalog_definitions() as $key=>$definition): ?>
                    <a class="owner-catalog-row" href="<?=e(url('catalog',['section'=>$key]))?>"><span class="owner-catalog-icon"><?=layout_icon($key)?></span><span class="owner-catalog-label"><?=e($definition['label'])?></span><strong><?=number_format($counts[$key])?></strong><span aria-hidden="true">↗</span></a>
                <?php endforeach; endif; ?>
                <a class="btn btn-outline-secondary w-100 mt-3" href="<?=e(url('catalog'))?>">Manage catalogue</a>
            </section>
        </div>
        <section class="surface owner-status-card mt-4">
            <div class="owner-card-heading"><div><h2>Pickup activity</h2><p>Order status distribution</p></div><span class="owner-total-count"><?=$bookingReady?number_format($total).' total requests':'Not configured'?></span></div>
            <?php if (!$bookingReady || $total===0): ?><p class="text-secondary mb-0">There is no order activity to display yet.</p>
            <?php else: ?><div class="owner-status-grid">
                <?php foreach ($states as $state=>$count): ?><div class="owner-status-item"><div><span><?=e(booking_status_label($state))?></span><strong><?=number_format($count)?></strong></div><progress value="<?=$count?>" max="<?=$total?>"><?=number_format($count)?> of <?=number_format($total)?></progress></div><?php endforeach; ?>
            </div><?php endif; ?>
        </section>
    </main><?php page_footer();
}
