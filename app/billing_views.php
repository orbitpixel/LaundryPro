<?php
declare(strict_types=1);

function billing_migration_view(array $user): void {
    http_response_code(503);
    page_header('Billing setup',$user);
    ?><main id="main" class="container app-width py-4"><section class="surface">
        <h1 class="h3">Billing setup required</h1>
        <p class="text-secondary mb-0"><?=$user['role']==='owner'?'Import database/migrations/005_billing.sql after Phase 4.':'Invoices and receipts are being prepared. Your existing order remains saved.'?></p>
    </section></main><?php page_footer();
}
function billing_settings_view(array $user,array $values,array $errors): void {
    page_header('Business details',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <h1 class="page-title">Business details</h1>
        <p class="text-secondary mb-4">These contact details appear on newly issued invoices and receipts.</p>
        <section class="surface form-surface">
            <?php errors_view($errors); ?>
            <form method="post" action="<?=e(url('billing-settings'))?>">
                <?=csrf_input()?>
                <div class="mb-3"><label class="form-label" for="business_name">Business / trading name</label><input class="form-control" name="business_name" id="business_name" maxlength="100" required autocomplete="organization" value="<?=e($values['business_name']??'')?>"><small class="form-text text-secondary">This name is used in the customer app, owner portal and new billing documents.</small></div>
                <div class="mb-3"><label class="form-label" for="business_address">Business address</label><textarea class="form-control" name="business_address" id="business_address" rows="4" maxlength="500" required autocomplete="street-address"><?=e($values['business_address']??'')?></textarea></div>
                <div class="mb-3"><label class="form-label" for="business_phone">Business phone</label><input class="form-control" name="business_phone" id="business_phone" type="tel" maxlength="30" required autocomplete="tel" value="<?=e($values['business_phone']??'')?>"></div>
                <div class="mb-3"><label class="form-label" for="business_email">Business email (optional)</label><input class="form-control" name="business_email" id="business_email" type="email" maxlength="160" autocomplete="email" value="<?=e($values['business_email']??'')?>"></div>
                <div class="alert alert-info small">Once saved, invoices are issued on pickup confirmation and receipts are issued on full payment verification. Existing documents retain their original details. For older orders, open the order and choose Issue available documents.</div>
                <p class="text-secondary small">These are service invoices and payment acknowledgements, not GST tax invoices. No separate tax calculation is applied.</p>
                <button class="btn btn-primary" type="submit">Save business details</button>
            </form>
        </section>
        <section class="surface form-surface mt-3">
            <h2 class="h5 mb-2">Invoice numbering</h2>
            <p class="text-secondary small">Set the prefix for invoices issued from now on. Existing invoice numbers, order references and receipt numbers stay unchanged.</p>
            <?php if (!billing_invoice_prefix_ready()): ?><p class="text-secondary mb-0">Import <code>database/migrations/008_invoice_prefix.sql</code> to customize the invoice prefix. Current prefix: <strong><?=e(BILLING_DEFAULT_INVOICE_PREFIX)?></strong>.</p>
            <?php else: $prefix=billing_invoice_prefix(); ?>
                <form method="post" action="<?=e(url('invoice-prefix-settings'))?>"><?=csrf_input()?>
                    <div class="mb-3"><label class="form-label" for="invoice_prefix">Invoice prefix</label><input class="form-control" id="invoice_prefix" name="invoice_prefix" maxlength="<?=BILLING_MAX_INVOICE_PREFIX+1?>" required autocomplete="off" value="<?=e($prefix)?>" aria-describedby="invoice-prefix-help"><small class="text-secondary" id="invoice-prefix-help">Up to 24 letters, digits and hyphens, e.g. RL or RL-2026. Letters are converted to uppercase.</small></div>
                    <p class="mb-3">Example format: <strong data-invoice-prefix-example><?=e(billing_number('invoice',1,$prefix))?></strong></p>
                    <button class="btn btn-primary" type="submit">Save invoice prefix</button>
                    <small class="d-block text-secondary mt-2">The numeric part follows the existing order ID and does not restart when the prefix changes.</small>
                </form>
            <?php endif; ?>
        </section>
    </main><?php page_footer();
}
function billing_doc_url(int $id,string $type): string {
    return url('billing-document',['id'=>$id,'type'=>$type]);
}
function billing_order_panel(array $user,array $order,?array $payment,bool $operationsReady): void {
    $owner=$user['role']==='owner';$id=(int)$order['id'];
    if (!$operationsReady||!billing_ready()) {
        if ($owner) { ?><section class="surface mt-3"><h2 class="h5 fw-bold">Invoices &amp; receipts</h2><p class="small text-secondary mb-0">Import <code>database/migrations/005_billing.sql</code> to enable billing documents.</p></section><?php }
        return;
    }
    $invoice=billing_invoice($id);$receipt=billing_receipt($id);
    $eligible=billing_invoice_eligible($order['status']);
    $paid=($payment['state']??'')==='paid';
    $free=booking_paise((string)$order['total_amount'])===0;
    ?><section class="surface mt-3 billing-order-panel"><h2 class="h5 fw-bold mb-3">Invoices &amp; receipts</h2>
        <?php if ($invoice): ?>
            <a class="billing-document-link" href="<?=e(billing_doc_url($id,'invoice'))?>"><span class="billing-doc-icon"><?=layout_icon('invoice')?></span><span><strong><?=e($invoice['invoice_number'])?></strong><small><?=$invoice['voided_at']?'Voided invoice':'Service invoice'?></small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        <?php elseif ($order['status']==='cancelled'): ?><p class="small text-secondary">No invoice was issued before cancellation.</p>
        <?php elseif (!$eligible): ?><p class="small text-secondary">The invoice becomes available after pickup confirmation.</p>
        <?php else: ?><p class="small text-secondary">Invoice not yet issued.</p><?php endif; ?>
        <?php if ($receipt): ?>
            <a class="billing-document-link" href="<?=e(billing_doc_url($id,'receipt'))?>"><span class="billing-doc-icon"><?=layout_icon('payment')?></span><span><strong><?=e($receipt['receipt_number'])?></strong><small>Verified payment receipt</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        <?php elseif ($free||$order['status']==='cancelled'): ?><p class="small text-secondary mb-0">No payment receipt is required.</p>
        <?php elseif ($paid): ?><p class="small text-secondary">Payment verified; receipt not yet issued.</p>
        <?php else: ?><p class="small text-secondary mb-0">A receipt is issued only after full payment verification.</p><?php endif; ?>
        <?php if ($owner&&$eligible&&(!$invoice||($paid&&!$receipt))): ?>
            <?php if (!$invoice&&!billing_settings()): ?><a class="btn btn-outline-secondary w-100 mt-3" href="<?=e(url('billing-settings'))?>">Set business details</a>
            <?php else: ?><form method="post" action="<?=e(url('billing-issue'))?>" class="mt-3">
                <?=csrf_input()?><input type="hidden" name="id" value="<?=$id?>">
                <button class="btn btn-primary w-100" type="submit">Issue available documents</button>
            </form><?php endif; ?>
        <?php endif; ?>
    </section><?php
}

function billing_list_view(array $user,array $rows,int $page,int $pages,string $filter): void {
    page_header('Invoices & receipts',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <div class="owner-page-heading mb-4"><div><h1 class="page-title">Invoices &amp; receipts</h1><p class="text-secondary mb-0">Service invoices and independently verified payment receipts.</p></div><a class="btn btn-primary" href="<?=e(url('billing-settings'))?>">Business details</a></div>
        <?php if (!billing_settings()): ?><div class="alert alert-info">Save business details to enable automatic document issuance.</div><?php endif; ?>
        <nav class="payment-filters mb-3" aria-label="Filter billing documents">
        <?php foreach (['all'=>'All orders','issued'=>'Issued invoices','receipts'=>'Payment receipts','void'=>'Voided invoices','missing'=>'Needs issuance'] as $key=>$label): ?>
            <a class="btn <?=$filter===$key?'btn-primary':'btn-outline-secondary'?> btn-sm" href="<?=e(url('billing-documents',['filter'=>$key]))?>" <?=$filter===$key?'aria-current="page"':''?>><?=e($label)?></a>
        <?php endforeach; ?></nav>
        <section class="surface">
            <?php if (!$rows): ?><p class="text-secondary mb-0">No matching orders or documents.</p>
            <?php else: ?><div class="table-responsive"><table class="table owner-data-table align-middle mb-0">
            <thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Order total</th><th scope="col">Status</th><th scope="col">Invoice</th><th scope="col">Receipt</th><th scope="col">Action</th></tr></thead><tbody>
            <?php foreach ($rows as $row): $id=(int)$row['id']; ?><tr>
                <th scope="row"><a href="<?=e(url('order-detail',['id'=>$id]))?>"><?=e(booking_reference($id))?></a></th>
                <td><?=e($row['customer_name'])?></td><td class="text-nowrap">₹<?=e($row['total_amount'])?></td>
                <td><?=e(booking_status_label($row['status']))?></td>
                <td><?php if ($row['invoice_number']): ?><a href="<?=e(billing_doc_url($id,'invoice'))?>"><?=e($row['invoice_number'])?></a><?php if ($row['voided_at']): ?><small class="d-block text-danger fw-semibold">Voided</small><?php endif; ?>
                <?php else: ?><span class="text-secondary">Not issued</span><?php endif; ?></td>
                <td><?php if ($row['receipt_number']): ?><a href="<?=e(billing_doc_url($id,'receipt'))?>"><?=e($row['receipt_number'])?></a>
                <?php else: ?><span class="text-secondary"><?=booking_paise((string)$row['total_amount'])===0||$row['status']==='cancelled'?'Not required':($row['payment_state']==='paid'?'Needs issuance':'Not verified')?></span><?php endif; ?></td>
                <td><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('order-detail',['id'=>$id]))?>">View order</a></td>
            </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
        <?php if ($pages>1): ?><nav class="d-flex gap-3 align-items-center mt-4" aria-label="Billing pages">
            <?php if ($page>1): ?><a class="btn btn-outline-secondary" href="<?=e(url('billing-documents',['filter'=>$filter,'page'=>$page-1]))?>">Previous</a><?php endif; ?>
            <span>Page <?=$page?> of <?=$pages?></span>
            <?php if ($page<$pages): ?><a class="btn btn-outline-secondary" href="<?=e(url('billing-documents',['filter'=>$filter,'page'=>$page+1]))?>">Next</a><?php endif; ?>
        </nav><?php endif; ?>
    </main><?php page_footer();
}
function billing_preview(array $user,array $record): void {
    $invoice=$record['invoice'];$snapshot=$record['snapshot'];$receipt=$record['receipt'];
    $isReceipt=$record['type']==='receipt';$doc=$isReceipt?$receipt:$invoice;
    $number=$isReceipt?$receipt['receipt_number']:$invoice['invoice_number'];$id=(int)$invoice['order_id'];
    $void=$invoice['voided_at']!==null;
    page_header($number,$user);
    ?><main id="main" class="container app-width billing-document-page py-4 py-lg-5">
        <div class="billing-actions">
            <a href="<?=e(url('order-detail',['id'=>$id]))?>">← Order details</a>
            <button class="btn btn-primary" type="button" data-billing-print hidden><i class="bi bi-printer" aria-hidden="true"></i> Print / save as PDF</button>
            <noscript><p class="small text-secondary">Use your browser's Print command to print or save this document as a PDF.</p></noscript>
        </div>
        <article class="billing-paper" aria-label="<?=$isReceipt?'Payment receipt':'Service invoice'?>">
            <header class="billing-header">
                <div class="billing-seller"><h1><?=e($invoice['business_name'])?></h1>
                    <p class="billing-address"><?=e($invoice['business_address'])?></p>
                    <p><?=e($invoice['business_phone'])?><?php if ($invoice['business_email']!==''): ?><span class="d-block"><?=e($invoice['business_email'])?></span><?php endif; ?></p>
                </div>
                <div class="billing-meta">
                    <h2><?=$isReceipt?'Payment receipt':'Service invoice'?></h2>
                    <strong class="billing-number"><?=e($number)?></strong>
                    <p><span>Issued on</span> <?=e(order_timestamp($doc['issued_at']))?></p>
                    <?php if ($isReceipt): ?><span class="billing-stamp">Payment verified</span><?php elseif ($void): ?><span class="billing-stamp billing-void-stamp">VOID</span><?php endif; ?>
                </div>
            </header>
            <?php if ($void): ?><div class="billing-void-notice" role="note"><strong>VOID — order cancelled</strong><p><?=e(order_timestamp($invoice['voided_at']))?> · <?=e($invoice['void_reason'])?></p><p class="mb-0">This invoice is retained for the record and is not payable.</p></div><?php endif; ?>
            <section class="billing-parties">
                <div><h3>Customer</h3><strong><?=e($snapshot['customer_name'])?></strong><p><?=e($snapshot['customer_phone'])?></p>
                    <h3><?=$snapshot['pickup_window']==='Shop drop-off'?'Collection type':'Pickup address'?></h3><p class="billing-pickup-address"><?php foreach (billing_pickup_address_lines($snapshot) as $part): ?><span class="d-block"><?=e($part)?></span><?php endforeach; ?></p></div>
                <div><h3>Order information</h3><dl class="billing-data">
                    <div><dt>Order</dt><dd><?=e($snapshot['order_reference'])?></dd></div>
                    <div><dt>Requested on</dt><dd><?=e(order_timestamp($snapshot['ordered_at']))?></dd></div>
                    <div><dt>Pickup</dt><dd><?=e($snapshot['pickup_date'].' · '.$snapshot['pickup_window'])?></dd></div>
                    <?php if ($isReceipt): ?><div><dt>Invoice</dt><dd><?=e($invoice['invoice_number'])?></dd></div><?php endif; ?>
                </dl></div>
            </section>
            <?php if ($isReceipt): ?>
                <section class="billing-receipt-details">
                    <h3>Payment details</h3><dl class="billing-data">
                        <div><dt>Method</dt><dd><?=e(payment_method_label($receipt['method']))?></dd></div>
                        <?php if ($receipt['utr']!==null): ?><div><dt>UPI reference (RRN)</dt><dd><?=e($receipt['utr'])?></dd></div><?php endif; ?>
                        <div><dt>Verified on</dt><dd><?=e(order_timestamp($receipt['verified_at']))?></dd></div>
                        <div><dt>Status</dt><dd>Received and verified by laundry owner</dd></div>
                    </dl>
                </section>
                <div class="billing-total-block"><div><span>Amount received</span><strong>₹<?=e($receipt['amount'])?></strong></div><p class="mb-0">Full payment against <?=e($invoice['invoice_number'])?>.</p></div>
                <p class="billing-note">Payment acknowledgement based on the owner's verification. Keep this receipt for your records.</p>
            <?php else: ?>
                <div class="billing-table-scroll"><table class="billing-table">
                    <thead><tr><th scope="col">Laundry item / service</th><th scope="col" class="billing-qty">Qty</th><th scope="col" class="billing-money">Rate (₹)</th><th scope="col" class="billing-money">Amount (₹)</th></tr></thead>
                    <tbody><?php foreach ($snapshot['lines'] as $line): ?><tr><th scope="row"><?=e($line['item'])?><small><?=e($line['category'].' · '.$line['service'])?></small></th><td class="billing-qty"><?=e($line['quantity'])?></td><td class="billing-money"><?=e($line['unit_price'])?></td><td class="billing-money"><?=e($line['line_total'])?></td></tr><?php endforeach; ?></tbody>
                </table></div>
                <div class="billing-total-block"><div><span>Order total</span><strong>₹<?=e($invoice['amount'])?></strong></div><p class="mb-0"><?=e($snapshot['quantity'])?> garments · INR</p></div>
                <p class="billing-note">Service invoice based on the booked item rates. No separate tax calculation is applied; this is not a GST tax invoice. For payment confirmation, use the issued payment receipt.</p>
            <?php endif; ?>
            <footer class="billing-footer"><span><?=e($invoice['business_name'])?></span><span><?=e($number)?></span></footer>
        </article>
        <?php if ($isReceipt): ?><div class="billing-actions billing-related"><a href="<?=e(billing_doc_url($id,'invoice'))?>">View service invoice</a></div>
        <?php elseif (!$void&&billing_receipt($id)): ?><div class="billing-actions billing-related"><a href="<?=e(billing_doc_url($id,'receipt'))?>">View verified payment receipt</a></div><?php endif; ?>
    </main><?php page_footer();
}
