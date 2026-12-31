<?php
declare(strict_types=1);

function booking_migration_view(array $user): void {
    http_response_code(503);
    page_header('Booking setup',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5"><section class="surface">
        <h1 class="h3">Booking setup required</h1>
        <p class="text-secondary mb-0"><?=$user['role']==='owner'?'Import database/migrations/003_bookings.sql after the Phase 2 migration, then reload this page.':'Pickup bookings are being prepared. Please check again later.'?></p>
    </section></main><?php page_footer();
}

function booking_form(array $user,array $addresses,array $rates,array $values,array $errors): void {
    page_header('Book pickup',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <h1 class="page-title">Book laundry pickup</h1><p class="text-secondary mb-4">Select your garments, services and preferred pickup window.</p>
        <?php errors_view($errors); ?>
        <?php if (!$addresses): ?><section class="surface mb-3"><h2 class="h5 fw-bold">Add a pickup address</h2><p class="text-secondary">Save a collection address before requesting a pickup.</p><a class="btn btn-primary" href="<?=e(url('address-edit'))?>">Add address</a></section><?php endif; ?>
        <?php if (!$rates): ?><section class="surface"><h2 class="h5 fw-bold">No laundry rates available yet</h2><p class="text-secondary mb-0">Please check again after the laundry owner publishes rates.</p></section><?php endif; ?>
        <?php if ($addresses && $rates):
            $token = booking_issue_quote($rates);
            [$minDate,$maxDate] = booking_date_bounds();
            $groups=[]; $initialPaise=0; $initialQty=0;
            foreach ($rates as $rate) {
                $groups[$rate['category_name']][]=$rate;
                $qty=(int)($values['quantities'][(int)$rate['id']]??0);
                $initialPaise+=booking_paise($rate['amount'])*$qty; $initialQty+=$qty;
            }
        ?>
        <form method="post" action="<?=e(url('book-pickup'))?>" data-booking-form>
            <?=csrf_input()?><input type="hidden" name="booking_token" value="<?=e($token)?>">
            <div class="row g-3 align-items-start">
                <div class="col-lg-7">
                    <?php foreach ($groups as $category=>$entries): ?>
                        <section class="surface mb-3">
                            <h2 class="h5 fw-bold mb-3"><?=e($category)?></h2>
                            <?php foreach ($entries as $rate): $id=(int)$rate['id'];$qty=(int)($values['quantities'][$id]??0); ?>
                                <div class="booking-rate" data-booking-row data-paise="<?=e(booking_paise($rate['amount']))?>">
                                    <div class="booking-rate-info">
                                        <h3 class="fs-6 fw-bold mb-1"><?=e($rate['item_name'])?></h3>
                                        <p class="text-secondary small mb-1"><?=e($rate['service_name'])?></p>
                                        <span class="fw-semibold">₹<?=e($rate['amount'])?> <small class="fw-normal text-secondary">/ item</small></span>
                                    </div>
                                    <div class="booking-quantity">
                                        <label class="visually-hidden" for="qty-<?=$id?>">Quantity of <?=e($rate['item_name'].' — '.$rate['service_name'])?></label>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" aria-label="<?=e('Decrease '.$rate['item_name'].' '.$rate['service_name'])?>" data-step="-1" hidden>−</button>
                                        <input class="form-control booking-qty" id="qty-<?=$id?>" name="quantity[<?=$id?>]" type="number" inputmode="numeric" min="0" max="99" step="1" value="<?=e($qty)?>" data-booking-quantity>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" aria-label="<?=e('Increase '.$rate['item_name'].' '.$rate['service_name'])?>" data-step="1" hidden>+</button>
                                        <span class="visually-hidden" data-booking-line-total>₹<?=e(booking_decimal(booking_paise($rate['amount'])*$qty))?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                </div>
                <div class="col-lg-5">
                    <section class="surface booking-summary">
                        <h2 class="h5 fw-bold mb-3">Pickup details</h2>
                        <div class="mb-3"><label class="form-label" for="address_id">Pickup address</label>
                            <select class="form-select" name="address_id" id="address_id" required>
                                <option value="">Choose an address</option>
                                <?php foreach ($addresses as $a): ?><option value="<?=e($a['id'])?>" <?=(int)($values['address_id']??0)===(int)$a['id']?'selected':''?>><?=e($a['label'].' — '.$a['address_line'].', '.$a['locality'].', '.$a['city'].' '.$a['postal_code'])?></option><?php endforeach; ?>
                            </select><a class="small d-inline-block mt-2" href="<?=e(url('addresses'))?>">Manage saved addresses</a>
                        </div>
                        <div class="mb-3"><label class="form-label" for="pickup_date">Pickup date</label><input class="form-control" id="pickup_date" name="pickup_date" type="date" min="<?=e($minDate)?>" max="<?=e($maxDate)?>" value="<?=e($values['pickup_date']??$minDate)?>" required><small class="text-secondary">Tomorrow through the next 30 days.</small></div>
                        <div class="mb-3"><label class="form-label" for="pickup_slot">Preferred time</label><select class="form-select" id="pickup_slot" name="pickup_slot" required><option value="">Select time window</option><?php foreach (booking_slots() as $key=>$label): ?><option value="<?=e($key)?>" <?=($values['pickup_slot']??'')===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></div>
                        <div class="mb-3"><label class="form-label" for="notes">Pickup instructions (optional)</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="500" placeholder="Any instructions for pickup?"><?=e($values['notes']??'')?></textarea></div>
                        <div class="booking-total border-top pt-3 mt-4" aria-live="polite" aria-atomic="true">
                            <div class="d-flex justify-content-between gap-2"><span class="text-secondary">Total garments</span><strong data-booking-count><?=$initialQty?></strong></div>
                            <div class="d-flex justify-content-between align-items-center gap-2 mt-2"><span class="fw-semibold">Estimated total</span><strong class="fs-3" data-booking-total>₹<?=e(booking_decimal($initialPaise))?></strong></div>
                        </div>
                        <noscript><p class="small text-secondary">Your final total will be calculated from the selected quantities on submission.</p></noscript>
                        <p class="small text-secondary mt-2">The owner will confirm the requested pickup. You can select a payment method after submitting your request.</p>
                        <p class="small text-danger d-none" data-booking-error role="alert"></p>
                        <input type="hidden" name="form_end" value="1">
                        <button class="btn btn-primary w-100" type="submit" data-booking-submit>Request pickup</button>
                    </section>
                </div>
            </div>
        </form><?php endif; ?>
    </main><?php page_footer();
}

function booking_status_label(string $status): string {
    return ['placed'=>'Pickup requested','confirmed'=>'Pickup confirmed','collected'=>'Clothes collected','processing'=>'Laundry in progress','ready'=>'Ready for delivery','delivered'=>'Delivered','cancelled'=>'Cancelled'][$status] ?? ucfirst($status);
}
function booking_list_view(array $user,array $orders,int $page,int $pages,string $filter='',string $statusFilter=''): void {
    $owner = $user['role']==='owner';
    $title = $owner ? (manager_pickups_ready()?'Orders':'Pickup requests') : 'My orders';
    page_header($title,$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4"><div><h1 class="page-title"><?=e($title)?></h1><p class="text-secondary mb-0"><?=$owner?'Manage pickup requests and verify payments.':'View your pickup requests and order history.'?></p></div>
        <?php if (manager_pickups_ready()): ?><div class="d-flex gap-2 flex-wrap"><a class="btn btn-outline-secondary" href="<?=e(url('pickup-requests'))?>"><?=$owner?'Pickup queue':'My pickup requests'?></a><a class="btn btn-primary" href="<?=e(url($owner?'manager-order':'book-pickup'))?>"><?=$owner?'+ Create pickup':'+ Book pickup'?></a></div>
        <?php elseif (!$owner): ?><a class="btn btn-primary" href="<?=e(url('book-pickup'))?>">+ Book pickup</a><?php endif; ?></div>
        <?php if ($owner&&manager_pickups_ready()): ?><nav class="payment-filters mb-3" aria-label="Filter by order status"><?php foreach ([''=>'All orders','active'=>'Active orders','delivered'=>'Delivered'] as $value=>$label): ?><a class="btn btn-sm <?=$statusFilter===$value?'btn-primary':'btn-outline-secondary'?>" href="<?=e(url('orders',array_filter(['order_status'=>$value,'payment'=>$filter],fn($v)=>$v!=='')))?>"><?=e($label)?></a><?php endforeach; ?></nav><?php endif; ?>
        <?php if ($owner && operations_ready()): ?><nav class="payment-filters mb-3" aria-label="Filter by payment status">
        <?php foreach ([''=>'All payments','unpaid'=>'Unpaid','pending'=>'Awaiting verification','paid'=>'Paid'] as $value=>$label): ?>
            <a class="btn <?=$filter===$value?'btn-primary':'btn-outline-secondary'?> btn-sm" href="<?=e(url('orders',array_filter(['payment'=>$value,'order_status'=>$statusFilter],fn($v)=>$v!=='')))?>" <?=$filter===$value?'aria-current="page"':''?>><?=e($label)?></a>
        <?php endforeach; ?></nav><?php endif; ?>
        <?php if (!$orders): ?><section class="surface text-center empty-state"><h2 class="h5"><?=$owner?($filter!==''?'No matching payments':'No pickup requests yet'):'You have no orders yet'?></h2><p class="text-secondary mb-0"><?=$owner?($filter!==''?'Try another payment filter.':'New customer bookings will appear here.'):'Book a laundry pickup when you are ready.'?></p></section><?php endif; ?>
        <?php if ($owner && $orders): ?>
        <section class="surface owner-requests-table"><div class="table-responsive"><table class="table owner-data-table align-middle mb-0">
        <thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Pickup date / time</th><th scope="col">Location</th><th scope="col">Garments</th><th scope="col">Amount</th><th scope="col">Status</th><?php if (operations_ready()): ?><th scope="col">Payment</th><?php endif; ?><th scope="col">Action</th></tr></thead>
        <tbody><?php foreach ($orders as $order): ?><tr>
            <th scope="row"><a class="owner-order-link" href="<?=e(url('order-detail',['id'=>$order['id']]))?>"><?=e(booking_reference((int)$order['id']))?></a></th>
            <td><?=e($order['customer_name'])?></td><td><?=e($order['pickup_date'])?><small class="d-block text-secondary"><?=e(booking_slots()[$order['pickup_slot']]??$order['pickup_slot'])?></small></td>
            <td><?=e($order['pickup_label'])?></td><td><?=e($order['total_quantity'])?></td><td class="text-nowrap fw-semibold">₹<?=e($order['total_amount'])?></td>
            <td><span class="catalog-status catalog-active"><?=e(booking_status_label($order['status']))?></span></td><?php if ($order['payment_state']!==null): ?><td><?php order_status_badge($order['payment_state']); ?><small class="d-block text-secondary"><?=e(payment_method_label($order['payment_method']))?></small></td><?php endif; ?><td><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('order-detail',['id'=>$order['id']]))?>">View order</a></td>
        </tr><?php endforeach; ?></tbody></table></div></section>
        <?php elseif (!$owner): ?>
        <div class="row g-3">
        <?php foreach ($orders as $order): ?>
            <div class="col-md-6"><article class="surface h-100"><div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                <h2 class="h5 fw-bold mb-0"><?=e(booking_reference((int)$order['id']))?></h2><span class="catalog-status catalog-active"><?=e(booking_status_label($order['status']))?></span></div>
                <?php if ($owner): ?><p class="fw-semibold mb-1 mt-3"><?=e($order['customer_name'])?></p><?php endif; ?>
                <p class="text-secondary mb-1 mt-2"><?=e($order['pickup_date'])?> · <?=e(booking_slots()[$order['pickup_slot']]??$order['pickup_slot'])?></p>
                <p class="text-secondary mb-2"><?=e($order['pickup_label'])?> · <?=e($order['total_quantity'])?> garments</p>
                <?php if ($order['payment_state']!==null): ?><div class="mb-3"><?php order_status_badge($order['payment_state']); ?></div><?php endif; ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2"><strong class="fs-5">₹<?=e($order['total_amount'])?></strong><a class="btn btn-outline-secondary" href="<?=e(url('order-detail',['id'=>$order['id']]))?>">View order</a></div>
            </article></div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($pages>1): ?><nav class="d-flex gap-3 align-items-center mt-4" aria-label="Order pages">
        <?php if ($page>1): ?><a class="btn btn-outline-secondary" href="<?=e(url('orders',['page'=>$page-1]+array_filter(['payment'=>$filter,'order_status'=>$statusFilter],fn($v)=>$v!=='')))?>">Previous</a><?php endif; ?>
        <span>Page <?=$page?> of <?=$pages?></span>
        <?php if ($page<$pages): ?><a class="btn btn-outline-secondary" href="<?=e(url('orders',['page'=>$page+1]+array_filter(['payment'=>$filter,'order_status'=>$statusFilter],fn($v)=>$v!=='')))?>">Next</a><?php endif; ?></nav><?php endif; ?>
    </main><?php page_footer();
}

function booking_detail_view(array $user,array $record): void {
    $order=$record['order'];$lines=$record['lines'];$owner=$user['role']==='owner';
    $reference=booking_reference((int)$order['id']);
    $ready=operations_ready();
    $meta=manager_order_meta((int)$order['id']);$lineNotes=$meta?manager_line_notes((int)$order['id']):[];
    $payment=$ready?order_payment((int)$order['id']):null;
    $events=$ready?order_events((int)$order['id']):[];
    page_header($reference,$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <a class="back-link" href="<?=e(url('orders'))?>">← <?=$owner?(manager_pickups_ready()?'Orders':'Pickup requests'):'My orders'?></a>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-3"><h1 class="page-title mb-0"><?=e($reference)?></h1><span class="catalog-status catalog-active"><?=e(booking_status_label($order['status']))?></span></div>
        <div class="row g-3">
            <div class="col-lg-7"><section class="surface mb-3"><h2 class="h5 fw-bold mb-3">Laundry items</h2>
            <div class="table-responsive"><table class="table align-middle catalog-table mb-0"><thead><tr><th scope="col">Garment / service</th><th scope="col">Qty</th><th scope="col">Rate</th><th scope="col" class="text-end">Amount</th></tr></thead>
            <tbody><?php foreach($lines as $line): ?><tr><th scope="row" class="fw-semibold"><?=e($line['item_name'])?><small class="d-block fw-normal text-secondary"><?=e($line['category_name'].' · '.$line['service_name'])?></small><?php if (isset($lineNotes[$line['id']])): ?><small class="d-block fw-normal text-secondary text-break"><?=e($lineNotes[$line['id']])?></small><?php endif; ?></th><td><?=e($line['quantity'])?></td><td class="text-nowrap">₹<?=e($line['unit_price'])?></td><td class="text-end text-nowrap fw-semibold">₹<?=e($line['line_total'])?></td></tr><?php endforeach; ?></tbody>
            </table></div><div class="d-flex align-items-center justify-content-between gap-2 mt-3 pt-3 border-top"><span><?=e($order['total_quantity'])?> garments · Total</span><strong class="fs-3">₹<?=e($order['total_amount'])?></strong></div></section>
                <?php if ($ready): order_timeline($order,$events,$owner,$payment); if ($owner) order_audit_view($events); endif; ?>
            </div>
            <div class="col-lg-5"><section class="surface"><h2 class="h5 fw-bold">Pickup details</h2>
                <?php if ($owner): ?><p class="mb-2"><strong><?=e($order['customer_name'])?></strong><br><?=e($order['customer_phone'])?></p><?php endif; ?>
                <p class="mb-1"><strong><?=e($order['pickup_date'])?></strong> · <?=e(booking_slots()[$order['pickup_slot']]??$order['pickup_slot'])?></p>
                <?php if ($meta&&$meta['source']==='walkin'): ?><p class="mt-3 mb-3"><strong>Walk-in order</strong><br>Clothes dropped off at the laundry shop.</p>
                <?php else: ?><address class="mt-3 mb-3"><strong><?=e($order['pickup_label'])?></strong><br><?=e($order['pickup_address_line'])?><br><?=e($order['pickup_locality'])?>, <?=e($order['pickup_city'])?><br><?=e($order['pickup_state'])?> – <?=e($order['pickup_postal_code'])?><?php if ($order['pickup_landmark']!==''): ?><br>Landmark: <?=e($order['pickup_landmark'])?><?php endif; ?></address><?php endif; ?>
                <?php if ($meta): ?><p class="mb-2"><strong>Order source</strong><br><?=e(match($meta['source']){'walkin'=>'Walk-in','request'=>'Customer request, manager collected',default=>'Manager pickup'})?></p><?php if ($meta['expected_delivery']): ?><p><strong>Expected delivery / collection</strong><br><?=e($meta['expected_delivery'])?></p><?php endif; ?>
                <?php if ($owner): $share='Order '.$reference.' from '.app_brand_name().' — '.$order['total_quantity'].' garments, total ₹'.$order['total_amount'].'. Status: '.booking_status_label($order['status']).($meta['expected_delivery']?' · Expected: '.$meta['expected_delivery']:''); ?><a href="<?=e('https://wa.me/'.ltrim($order['customer_phone'],'+').'?text='.rawurlencode($share))?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm mb-3">Share summary via WhatsApp</a><?php endif; ?><?php endif; ?>
                <?php if ($order['notes']!==''): ?><p class="mb-3"><strong>Pickup instructions</strong><br><?=e($order['notes'])?></p><?php endif; ?>
                <?php if ($order['status']==='placed'): ?><p class="small text-secondary mb-0">Pickup is requested, not yet confirmed.</p><?php endif; ?>
            </section>
            <?php if ($ready): ?><div class="mt-3"><?php order_payment_panel($user,$order,$payment); ?></div>
            <?php else: ?><div class="alert alert-info mt-3"><?=$owner?'Import database/migrations/004_order_management.sql to manage orders and payments.':'Payments and tracking are being prepared.'?></div><?php endif; ?>
            <?php billing_order_panel($user,$order,$payment,$ready); ?>
            </div>
        </div>
    </main><?php page_footer();
}
