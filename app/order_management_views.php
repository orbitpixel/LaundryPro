<?php
declare(strict_types=1);

function operations_migration_view(array $user): void {
    http_response_code(503);
    page_header('Order management setup',$user);
    ?><main id="main" class="container app-width py-4"><section class="surface">
        <h1 class="h3">Payment and tracking setup required</h1>
        <p class="mb-0 text-secondary"><?=$user['role']==='owner'?'Import database/migrations/004_order_management.sql into the existing database after Phase 3.':'The laundry is setting up payments and tracking. Your existing booking remains saved.'?></p>
    </section></main><?php page_footer();
}
function payment_settings_view(array $user,array $values,array $errors): void {
    page_header('Payment settings',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <h1 class="page-title">Payment settings</h1><p class="text-secondary mb-4">Configure the UPI account customers will pay. Cash is always available.</p>
        <section class="surface form-surface">
            <?php errors_view($errors); ?>
            <form method="post" action="<?=e(url('payment-settings'))?>">
                <?=csrf_input()?>
                <div class="mb-3"><label class="form-label" for="upi_id">UPI ID</label>
                    <input class="form-control" id="upi_id" name="upi_id" maxlength="100" autocomplete="off" autocapitalize="none" spellcheck="false" value="<?=e($values['upi_id'])?>">
                    <small class="text-secondary">Enter your verified receiving UPI ID from your bank or payment app.</small></div>
                <div class="mb-3"><label class="form-label" for="payee_name">Payee / business name</label>
                    <input class="form-control" id="payee_name" name="payee_name" maxlength="80" value="<?=e($values['payee_name'])?>">
                    <small class="text-secondary">Use a short name that customers can recognize.</small></div>
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" id="upi_enabled" name="upi_enabled" value="1" <?=(int)$values['upi_enabled']?'checked':''?>><label class="form-check-label" for="upi_enabled">Enable UPI QR for new payment selections</label></div>
                <div class="alert alert-warning small">Check the UPI ID carefully in your payment app. Changes affect new selections only; previously selected UPI orders retain their original payee details. Keep access to that receiving account until those orders are resolved.</div>
                <p class="small text-secondary">QR payments are not connected to a bank or gateway. Verify funds in your bank or payment app before marking an order paid.</p>
                <button class="btn btn-primary" type="submit">Save payment settings</button>
            </form>
        </section>
    </main><?php page_footer();
}
function order_status_badge(string $state): void {
    $styles=['paid'=>'payment-paid','free'=>'payment-paid','pending'=>'payment-pending','cancelled'=>'payment-neutral','unpaid'=>'payment-neutral'];
    ?><span class="payment-badge <?=e($styles[$state]??'payment-neutral')?>"><?=e(payment_status_label($state))?></span><?php
}
function order_action_fields(int $id,string $action): void {
    echo csrf_input(); ?><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="action" value="<?=e($action)?>"><?php
}
function order_timeline(array $order,array $events,bool $owner,?array $payment): void {
    $progress=manager_order_meta((int)$order['id'])?['collected','processing','ready','delivered']:order_progression();$status=$order['status'];$index=array_search($status,$progress,true);
    $dates=['placed'=>$order['created_at']];$cancel=null;
    foreach ($events as $event) if ($event['event_type']==='status') {
        $dates[$event['new_state']]=$event['created_at'];
        if ($event['new_state']==='cancelled') $cancel=$event;
    }
    // For cancelled orders, only display steps actually reached.
    $last=$index===false?0:$index;
    if ($status==='cancelled') foreach ($progress as $i=>$step) if (isset($dates[$step])) $last=$i;
    ?><section class="surface mb-3"><h2 class="h5 fw-bold mb-3">Order tracking</h2>
        <ol class="order-timeline">
        <?php foreach ($progress as $i=>$step): if ($status==='cancelled'&&$i>$last) break;
            $done=$i<=$last; $current=$status===$step; ?>
            <li class="<?=$done?'timeline-complete':'timeline-waiting'?><?=$current?' timeline-current':''?>" <?=$current?'aria-current="step"':''?>>
                <span class="timeline-dot" aria-hidden="true"><?=$done?layout_icon('check'):'<span></span>'?></span>
                <div><strong><?=e(booking_status_label($step))?></strong>
                    <?php if (isset($dates[$step])): ?><small><?=e(order_timestamp($dates[$step]))?></small>
                    <?php elseif ($current): ?><small>Current status</small><?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
        <?php if ($status==='cancelled'): ?><li class="timeline-cancelled" aria-current="step"><span class="timeline-dot" aria-hidden="true"><?=layout_icon('close')?></span><div><strong>Cancelled</strong><?php if ($cancel): ?><small><?=e(order_timestamp($cancel['created_at']))?></small><small><?=e($cancel['note'])?></small><?php endif; ?></div></li><?php endif; ?>
        </ol>
        <?php if ($owner): $nexts=order_next_states($status); $next=array_values(array_diff($nexts,['cancelled']))[0]??null; ?>
            <?php if ($next==='delivered'&&!in_array(order_payment_status($order,$payment),['paid','free'],true)): ?><p class="small text-secondary mt-3 mb-0">Verify full payment to unlock delivery.</p>
            <?php elseif ($next): ?><form class="mt-3" method="post" action="<?=e(url('order-action'))?>">
                <?php order_action_fields((int)$order['id'],'status'); ?>
                <input type="hidden" name="current" value="<?=e($status)?>"><input type="hidden" name="next" value="<?=e($next)?>">
                <button class="btn btn-primary w-100" type="submit"><?=e(match($next){'confirmed'=>'Confirm pickup','collected'=>'Mark collected','processing'=>'Start processing','ready'=>'Mark ready for delivery','delivered'=>'Mark delivered',default=>booking_status_label($next)})?></button>
            </form><?php endif; ?>
            <?php if (in_array('cancelled',$nexts,true)&&!in_array($payment['state']??'unpaid',['pending','paid'],true)): ?><details class="order-cancel-box mt-3"><summary class="text-danger fw-semibold">Cancel pickup</summary>
                <form class="mt-3" method="post" action="<?=e(url('order-action'))?>">
                    <?php order_action_fields((int)$order['id'],'status'); ?><input type="hidden" name="current" value="<?=e($status)?>"><input type="hidden" name="next" value="cancelled">
                    <label class="form-label" for="cancellation-reason">Reason for cancellation</label><textarea class="form-control mb-3" name="reason" id="cancellation-reason" required maxlength="240" rows="2"></textarea>
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" id="cancel-confirm" value="1" required><label class="form-check-label small" for="cancel-confirm">I checked my bank and confirmed no payment was received or is awaiting verification. If a QR was issued, I contacted the customer.</label></div>
                    <button class="btn btn-outline-danger w-100" type="submit">Cancel this pickup</button>
                </form></details><?php endif; ?>
        <?php endif; ?>
    </section><?php
}
function order_payment_panel(array $user,array $order,?array $payment): void {
    $owner=$user['role']==='owner';$id=(int)$order['id'];$assisted=$owner&&manager_order_meta($id);$state=order_payment_status($order,$payment);$amount=$order['total_amount'];
    ?><section class="surface mb-3 order-payment-panel">
        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3"><h2 class="h5 fw-bold mb-0">Payment</h2><?php order_status_badge($state); ?></div>
        <div class="payment-amount"><span class="text-secondary">Order total</span><strong>₹<?=e($amount)?></strong></div>
        <?php if ($state==='free'||$state==='cancelled'): ?>
            <p class="text-secondary small mb-0 mt-3"><?=$state==='free'?'This order has no charge.':'This order is cancelled. Do not send any payment.'?></p>
        <?php elseif (!$payment): ?>
            <?php if ($owner&&!$assisted): ?><p class="text-secondary mb-0 mt-3">The customer has not selected a payment method.</p>
            <?php else: $settings=payment_settings(); ?>
                <form method="post" action="<?=e(url('order-action'))?>" class="mt-3">
                    <?php order_action_fields($id,'select'); ?><fieldset><legend class="h6 fw-bold">Choose payment method</legend>
                    <label class="payment-option"><input class="form-check-input" type="radio" name="method" value="cash" required checked><span><strong>Cash</strong><small>Pay the laundry owner in person.</small></span><?=layout_icon('prices')?></label>
                    <?php if ((int)$settings['upi_enabled']): ?><label class="payment-option"><input class="form-check-input" type="radio" name="method" value="upi" required><span><strong>UPI QR</strong><small>Pay after your pickup is confirmed.</small></span><i class="bi bi-qr-code" aria-hidden="true"></i></label><?php endif; ?>
                    </fieldset><p class="small text-secondary">Confirm your preferred method. Contact the owner if you need to change it later.</p>
                    <button class="btn btn-primary w-100" type="submit">Select payment method</button>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <dl class="payment-details mt-3"><div><dt>Method</dt><dd><?=e(payment_method_label($payment['method']))?></dd></div>
                <?php if ($payment['method']==='upi'): ?><div><dt>Payee</dt><dd><?=e($payment['payee_name'])?></dd></div><div><dt>UPI ID</dt><dd><?=e($payment['upi_id'])?></dd></div><?php endif; ?>
                <?php if ($payment['utr']): ?><div><dt>UPI reference (RRN)</dt><dd><?=e($payment['utr'])?></dd></div><?php endif; ?>
                <?php if ($payment['verified_at']): ?><div><dt>Verified on</dt><dd><?=e(order_timestamp($payment['verified_at']))?></dd></div><?php endif; ?>
            </dl>
            <?php if ($state==='paid'): ?><div class="alert alert-success mb-0">The owner has verified receipt of the full payment.</div>
            <?php elseif (!order_payable($order['status'])): ?><p class="small text-secondary mb-0">Payment will be available once the owner confirms the pickup.</p>
            <?php elseif ($payment['method']==='cash'): ?>
                <?php if (!$owner): ?><p class="small text-secondary mb-0">Pay the exact order total to the laundry owner in person. The owner will mark it paid after receiving the cash.</p>
                <?php else: order_verify_form($order,$payment); endif; ?>
            <?php elseif ($state==='pending'): ?>
                <?php if (!$owner): ?><div class="alert alert-info mb-0">Your reference is submitted. Do not pay again. The owner must independently verify the full bank credit.</div>
                <?php else: ?>
                    <p class="small text-secondary">A payment reference was submitted. Check the exact recipient, amount, reference and successful credit in your bank or UPI app. A reference alone is not proof of payment.</p>
                    <?php order_verify_form($order,$payment); ?>
                    <details class="order-cancel-box mt-3"><summary class="fw-semibold">Reject incorrect reference</summary>
                        <form class="mt-3" method="post" action="<?=e(url('order-action'))?>">
                            <?php order_action_fields($id,'reject'); ?><input type="hidden" name="utr" value="<?=e($payment['utr'])?>">
                            <label class="form-label" for="reject-reason">Reason</label><textarea class="form-control mb-3" id="reject-reason" name="reason" required maxlength="240" rows="2"></textarea>
                            <button class="btn btn-outline-danger w-100" type="submit">Reject reference</button>
                        </form></details>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($payment['rejection_reason']): ?><div class="alert alert-warning"><strong>Reference not verified</strong><p class="mb-0 small"><?=e($payment['rejection_reason'])?></p></div><?php endif; ?>
                <?php if ($owner&&!$assisted): ?><p class="small text-secondary mb-0">Waiting for the customer to submit their transaction reference. Do not mark this payment received without checking the bank credit.</p>
                <?php else: $uri=payment_uri($payment['upi_id'],$payment['payee_name'],(string)$amount,$id); ?>
                    <div class="payment-qr-box"><img class="payment-qr" alt="UPI payment QR for ₹<?=e($amount)?>" width="260" height="260" src="data:image/svg+xml;base64,<?=e(base64_encode(lp_qr_svg($uri)))?>"><strong>₹<?=e($amount)?></strong><small>Scan using a UPI app on another device.</small></div>
                    <a class="btn btn-outline-secondary w-100 mb-3" href="<?=e($uri)?>"><i class="bi bi-phone" aria-hidden="true"></i> Open UPI app on this phone</a>
                    <p class="small text-secondary">Check the recipient and exact amount in your app before approving. If you've already paid, do not pay again; submit the correct reference below.</p>
                    <form method="post" action="<?=e(url('order-action'))?>">
                        <?php order_action_fields($id,'submit'); ?>
                        <label class="form-label" for="utr">12-digit UPI reference (RRN)</label><input class="form-control mb-2" name="utr" id="utr" type="text" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" autocomplete="off" required>
                        <small class="text-secondary d-block mb-3">Find the bank transaction reference in your payment app after a successful payment.</small>
                        <button class="btn btn-primary w-100" type="submit">Submit payment reference</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($owner&&$state==='unpaid'): ?><details class="order-cancel-box mt-3"><summary class="fw-semibold">Reset unpaid payment method</summary>
                <form class="mt-3" method="post" action="<?=e(url('order-action'))?>">
                    <?php order_action_fields($id,'reset'); ?><input type="hidden" name="method" value="<?=e($payment['method'])?>">
                    <label class="form-label" for="reset-reason">Reason for reset</label><textarea class="form-control mb-3" id="reset-reason" name="reason" required maxlength="240" rows="2"></textarea>
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" id="reset-confirm" value="1" required><label class="form-check-label small" for="reset-confirm">I checked that no cash or bank credit was received, contacted the customer, and asked them not to use an earlier QR.</label></div>
                    <button class="btn btn-outline-secondary w-100" type="submit">Reset payment method</button>
                </form></details><?php endif; ?>
        <?php endif; ?>
    </section><?php
}
function order_verify_form(array $order,array $payment): void {
    ?><form method="post" action="<?=e(url('order-action'))?>">
        <?php order_action_fields((int)$order['id'],'verify'); ?>
        <input type="hidden" name="method" value="<?=e($payment['method'])?>"><input type="hidden" name="utr" value="<?=e($payment['utr']??'')?>">
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" id="verify-confirm" value="1" required>
        <label class="form-check-label" for="verify-confirm">I have received and independently checked the full ₹<?=e($order['total_amount'])?> <?=$payment['method']==='cash'?'in cash':'in my receiving bank account with the matching reference'?>.</label></div>
        <button class="btn btn-primary w-100" type="submit"><?=$payment['method']==='cash'?'Mark cash received':'Verify UPI payment'?></button>
    </form><?php
}
function order_audit_view(array $events): void {
    if (!$events) return;
    ?><section class="surface mb-3"><h2 class="h5 fw-bold mb-3">Activity log</h2><ul class="order-audit-list">
        <?php foreach (array_reverse($events) as $event):
            $label=match($event['event_type']){
                'status'=>$event['old_state']===null?booking_status_label($event['new_state']):booking_status_label($event['old_state']).' → '.booking_status_label($event['new_state']),
                'payment_selected'=>payment_method_label($event['method']).' selected',
                'payment_reset'=>payment_method_label($event['method']).' selection reset',
                'invoice_issued'=>'Service invoice issued','receipt_issued'=>'Payment receipt issued','invoice_voided'=>'Service invoice voided',
                'upi_submitted'=>'UPI reference submitted','upi_rejected'=>'UPI reference rejected','payment_paid'=>'Payment verified',
                default=>'Order updated'
            }; ?>
            <li><strong><?=e($label)?></strong><small><?=e(order_timestamp($event['created_at']))?></small><?php if ($event['utr']): ?><small>Reference: <?=e($event['utr'])?></small><?php endif; ?><?php if ($event['note']): ?><small><?=e($event['note'])?></small><?php endif; ?></li>
        <?php endforeach; ?>
    </ul></section><?php
}
