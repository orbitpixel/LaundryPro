<?php
declare(strict_types=1);

function report_export_url(string $type,array $range): string {
    return url('reports-export',['type'=>$type]+report_range_params($range));
}
function report_export_link(string $type,array $range,string $label='Export CSV'): void {
    ?><a class="btn btn-outline-secondary btn-sm" href="<?=e(report_export_url($type,$range))?>"><i class="bi bi-download" aria-hidden="true"></i> <?=e($label)?></a><?php
}
function report_metric(string $key,string $label,string $value,string $note,string $icon,bool $highlight=false): void {
    ?><section class="surface report-metric<?=$highlight?' report-metric-primary':''?>">
        <span class="report-metric-icon"><?=layout_icon($icon)?></span>
        <h2><?=e($label)?></h2><strong class="report-value" data-report-metric="<?=e($key)?>"><?=e($value)?></strong>
        <p><?=e($note)?></p>
    </section><?php
}
function reports_view(array $user,array $range,?array $data,array $errors=[]): void {
    page_header('Reports & analytics',$user);
    $today=(new DateTimeImmutable('today'))->format('Y-m-d');
    ?><main id="main" class="container app-width reports-page py-4 py-lg-5">
        <div class="owner-page-heading mb-4"><div><h1 class="page-title mb-2">Reports &amp; analytics</h1><p class="text-secondary mb-0">Bookings, collections and service demand from your existing records.</p></div>
            <?php if ($data!==null): report_export_link('orders',$range,'Export orders'); endif; ?>
        </div>
        <section class="surface report-filter mb-4" aria-label="Report date filters">
            <?php errors_view($errors); ?>
            <div class="report-filter-top"><div><h2 class="h6 fw-bold mb-1">Report period</h2><p class="small text-secondary mb-0"><?=e($range['label'])?> · <?=e($range['timezone'])?></p></div>
                <nav class="payment-filters mb-0" aria-label="Date presets">
                    <?php foreach (['today'=>'Today','7d'=>'Last 7 days','30d'=>'Last 30 days','month'=>'This month'] as $key=>$label): ?>
                    <a class="btn <?=$range['preset']===$key&&$data!==null?'btn-primary':'btn-outline-secondary'?> btn-sm" href="<?=e(url('reports',['preset'=>$key]))?>" <?=$range['preset']===$key&&$data!==null?'aria-current="page"':''?>><?=e($label)?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <form class="report-date-form" method="get" action="<?=e(url())?>">
                <input type="hidden" name="r" value="reports"><input type="hidden" name="preset" value="custom">
                <div><label class="form-label" for="report-from">From</label><input class="form-control" type="date" id="report-from" name="from" min="2000-01-01" max="<?=e($today)?>" value="<?=e($range['from'])?>" required></div>
                <div><label class="form-label" for="report-to">To (inclusive)</label><input class="form-control" type="date" id="report-to" name="to" min="2000-01-01" max="<?=e($today)?>" value="<?=e($range['to'])?>" required></div>
                <button class="btn btn-primary" type="submit">Apply dates</button>
            </form>
            <p class="small text-secondary mt-2 mb-0">Select up to 366 days. Booking metrics use request dates; collections use payment verification dates.</p>
        </section>
        <?php if ($data!==null): $o=$data['orders'];$received=$data['received']; ?>
        <section class="report-metrics-grid mb-4" aria-label="Period overview">
            <?php report_metric('received','Verified collections',report_money($received['received']),number_format((int)$received['payment_count']).' payments verified in this period','payment',true); ?>
            <?php report_metric('booked','Booked order value',report_money($o['booked_value']),'Value of non-cancelled requests booked in this period','prices'); ?>
            <?php report_metric('outstanding','Outstanding on booked orders',report_money($o['outstanding']),'Current unpaid and pending balances for this booking period','clock'); ?>
            <?php report_metric('orders','Pickup requests',number_format((int)$o['orders']),number_format((int)$o['cancelled']).' cancelled · '.number_format((int)$o['delivered']).' delivered','orders'); ?>
        </section>
        <section class="surface mb-4 report-trend">
            <div class="owner-card-heading"><div><h2>Booking &amp; collection trends</h2><p><?=ucfirst(e($data['series']['kind']))?> periods · all pickup requests vs verified collections</p></div><?php report_export_link('trend',$range); ?></div>
            <div class="report-chart-grid" data-report-charts hidden>
                <section class="report-chart-card"><h3>Pickup requests</h3><canvas class="report-canvas" data-report-chart="orders" role="img" aria-label="Pickup requests per period. Exact values are in the trend data table."></canvas></section>
                <section class="report-chart-card"><h3>Verified collections (INR)</h3><canvas class="report-canvas" data-report-chart="collections" role="img" aria-label="Verified collections per period in rupees. Exact values are in the trend data table."></canvas></section>
            </div>
            <details class="report-trend-details" data-report-trend-details open><summary class="fw-semibold">View trend data (<?=count($data['series']['buckets'])?> periods)</summary>
                <div class="table-responsive mt-3"><table class="table owner-data-table report-trend-table mb-0" aria-label="Trend values">
                    <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Pickup requests</th><th scope="col" class="text-end">Verified collections</th></tr></thead>
                    <tbody><?php foreach ($data['series']['buckets'] as $bucket): ?><tr data-report-point data-label="<?=e($bucket['label'])?>" data-orders="<?=$bucket['orders']?>" data-collections="<?=e($bucket['collections'])?>">
                        <th scope="row"><?=e($bucket['from']=== $bucket['to']?$bucket['from']:$bucket['from'].' – '.$bucket['to'])?></th><td class="text-end"><?=number_format($bucket['orders'])?></td><td class="text-end"><?=e(report_money($bucket['collections']))?></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            </details>
        </section>
        <div class="report-two-grid mb-4">
            <section class="surface">
                <div class="owner-card-heading"><div><h2>Verified payments by method</h2><p>Independently verified within the selected dates</p></div><?php report_export_link('payments',$range); ?></div>
                <?php $methods=['cash'=>['payment_count'=>0,'received'=>'0.00'],'upi'=>['payment_count'=>0,'received'=>'0.00']];foreach ($data['payments'] as $row) $methods[$row['method']]=$row;
                $max=report_decimal($received['received']);if ($max==='0.00') $max='1.00'; ?>
                <?php foreach ($methods as $method=>$row): ?><div class="report-breakdown">
                    <div class="report-breakdown-top"><span class="fw-semibold"><?=e(payment_method_label($method))?></span><strong data-report-method="<?=e($method)?>"><?=e(report_money($row['received']))?></strong></div>
                    <progress class="report-progress<?=$method==='upi'?' report-progress-accent':''?>" value="<?=e(report_decimal($row['received']))?>" max="<?=e((string)$max)?>" aria-label="<?=e(payment_method_label($method).' share of verified collections')?>"></progress>
                    <small class="text-secondary"><?=number_format((int)$row['payment_count'])?> verified payments</small>
                </div><?php endforeach; ?>
                <div class="report-balance">
                    <h3>Outstanding balances</h3><p class="small text-secondary mb-2">Current balances on orders booked in the selected period.</p>
                    <div><span>Unpaid / no method selected</span><strong data-report-metric="unpaid"><?=e(report_money($o['unpaid_value']))?></strong></div>
                    <div><span>Awaiting UPI verification</span><strong data-report-metric="pending"><?=e(report_money($o['pending_value']))?></strong></div>
                    <div><span>UPI references awaiting verification</span><strong data-report-metric="pending-count"><?=number_format((int)$o['pending_count'])?></strong></div>
                </div>
            </section>
            <section class="surface">
                <div class="owner-card-heading"><div><h2>Current order status</h2><p>Status now, for requests booked during the period</p></div></div>
                <?php foreach ($data['status'] as $state=>$count): ?><div class="report-breakdown report-status-row">
                    <div class="report-breakdown-top"><span><?=e(booking_status_label($state))?></span><strong data-report-status="<?=e($state)?>"><?=number_format($count)?></strong></div>
                    <progress class="report-progress<?=$state==='cancelled'?' report-progress-cancelled':''?>" value="<?=$count?>" max="<?=max(1,(int)$o['orders'])?>" aria-label="<?=e(booking_status_label($state).' share of pickup requests')?>"></progress>
                </div><?php endforeach; ?>
            </section>
        </div>
        <section class="surface mb-4">
            <div class="owner-card-heading"><div><h2>Customers &amp; activity</h2><p>Based on registered customers and non-cancelled bookings</p></div></div>
            <div class="report-customer-grid">
                <?php foreach ([
                    ['new-customers','New registrations',number_format($data['new_customers']),'Accounts created in period'],
                    ['ordering-customers','Ordering customers',number_format((int)$o['ordering_customers']),'Unique customers with a valid booking'],
                    ['repeat-customers','Repeat in period',number_format($data['repeat_customers']),'Customers with 2+ valid bookings'],
                    ['garments','Garments booked',number_format((int)$o['garments']),'Excludes cancelled bookings'],
                    ['avg-value','Average order value',report_money($o['avg_value']),'Excludes cancelled bookings']
                ] as [$key,$label,$value,$note]): ?><div class="report-customer-stat"><h3><?=e($label)?></h3><strong data-report-metric="<?=e($key)?>"><?=e($value)?></strong><small><?=e($note)?></small></div><?php endforeach; ?>
            </div>
        </section>
        <div class="report-two-grid mb-4">
            <section class="surface">
                <div class="owner-card-heading"><div><h2>Top laundry services</h2><p>Top 10 by garments; saved booking names</p></div><?php report_export_link('services',$range); ?></div>
                <?php if (!$data['services']): ?><p class="text-secondary mb-0">No non-cancelled service bookings in this period.</p><?php else: ?>
                    <div class="table-responsive"><table class="table owner-data-table mb-0"><thead><tr><th scope="col">Service</th><th scope="col" class="text-end">Garments</th><th scope="col" class="text-end">Bookings</th><th scope="col" class="text-end">Booked value</th></tr></thead><tbody>
                        <?php foreach ($data['services'] as $row): ?><tr><th scope="row"><?=e($row['service_name'])?></th><td class="text-end"><?=number_format((int)$row['garments'])?></td><td class="text-end"><?=number_format((int)$row['orders'])?></td><td class="text-end text-nowrap"><?=e(report_money($row['booked_value']))?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section>
            <section class="surface">
                <div class="owner-card-heading"><div><h2>Top garment &amp; service combinations</h2><p>Top 10 by garments; saved booking names</p></div><?php report_export_link('items',$range); ?></div>
                <?php if (!$data['items']): ?><p class="text-secondary mb-0">No non-cancelled garment bookings in this period.</p><?php else: ?>
                    <div class="table-responsive"><table class="table owner-data-table mb-0"><thead><tr><th scope="col">Garment / service</th><th scope="col" class="text-end">Garments</th><th scope="col" class="text-end">Booked value</th></tr></thead><tbody>
                        <?php foreach ($data['items'] as $row): ?><tr><th scope="row"><?=e($row['item_name'])?><small class="d-block fw-normal text-secondary"><?=e($row['category_name'].' · '.$row['service_name'])?></small></th><td class="text-end"><?=number_format((int)$row['garments'])?></td><td class="text-end text-nowrap"><?=e(report_money($row['booked_value']))?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section>
        </div>
        <p class="small text-secondary">Booked values include pending pickups and exclude cancelled orders. Collections are actual owner-verified payments, not invoice totals. Refunds, expenses, profit and GST reporting are not recorded by this module.</p>
        <?php endif; ?>
    </main><?php page_footer();
}
