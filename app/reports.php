<?php
declare(strict_types=1);

/** Operational reporting over existing order snapshots and verified payments. */
const REPORT_MAX_DAYS=366;

function report_parse_date(mixed $value,DateTimeZone $tz): ?DateTimeImmutable {
    if (!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)) return null;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,$tz);
    return $date&&$date->format('Y-m-d')===$value?$date:null;
}
function report_utc(DateTimeImmutable $value): string {
    return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}
/**
 * Calendar dates are inclusive in the business timezone. SQL uses an exclusive
 * UTC upper boundary to include the full last date, including DST transitions.
 */
function report_range(array $input,?DateTimeImmutable $today=null): array {
    $tz=new DateTimeZone(date_default_timezone_get());
    $today=($today??new DateTimeImmutable('today',$tz))->setTimezone($tz)->setTime(0,0);
    $preset=$input['preset']??((isset($input['from'])||isset($input['to']))?'custom':'30d');
    if (!is_string($preset)||!in_array($preset,['today','7d','30d','month','custom'],true)) throw new DomainException('Choose a valid report period.');
    $end=$today;
    $start=match($preset) {
        'today'=>$today,
        '7d'=>$today->modify('-6 days'),
        '30d'=>$today->modify('-29 days'),
        'month'=>$today->modify('first day of this month'),
        'custom'=>report_parse_date($input['from']??null,$tz)
    };
    if ($preset==='custom') $end=report_parse_date($input['to']??null,$tz);
    if (!$start||!$end||$start>$end||$start->format('Y-m-d')<'2000-01-01'||$end>$today)
        throw new DomainException('Choose valid dates from past or present, with the start on or before the end.');
    $days=(int)$start->diff($end)->days+1;
    if ($days>REPORT_MAX_DAYS) throw new DomainException('Choose a period of 366 days or fewer.');
    $exclusive=$end->modify('+1 day');
    return [
        'preset'=>$preset,'start'=>$start,'end'=>$end,'exclusive'=>$exclusive,'days'=>$days,
        'from'=>$start->format('Y-m-d'),'to'=>$end->format('Y-m-d'),
        'start_utc'=>report_utc($start),'end_utc'=>report_utc($exclusive),'timezone'=>$tz->getName(),
        'label'=>$start->format('j M Y').' – '.$end->format('j M Y')
    ];
}
function report_range_params(array $range): array {
    // Freeze the exact displayed dates, including when an export is opened on a later day.
    return ['preset'=>'custom','from'=>$range['from'],'to'=>$range['to']];
}
function report_period_buckets(array $range): array {
    $cursor=$range['start'];$exclusive=$range['exclusive'];$result=[];
    $kind=$range['days']<=31?'daily':($range['days']<=92?'weekly':'monthly');
    while ($cursor<$exclusive) {
        $next=match($kind) {
            'daily'=>$cursor->modify('+1 day'),
            'weekly'=>$cursor->modify('+7 days'),
            'monthly'=>$cursor->modify('first day of next month')
        };
        if ($next>$exclusive) $next=$exclusive;
        $last=$next->modify('-1 day');
        $label=match($kind) {
            'daily'=>$cursor->format('j M'),
            'weekly'=>$cursor->format('j M').'–'.$last->format('j M'),
            'monthly'=>$cursor->format('M Y')
        };
        $result[]=['n'=>count($result),'label'=>$label,'from'=>$cursor->format('Y-m-d'),'to'=>$last->format('Y-m-d'),
            'start_utc'=>report_utc($cursor),'end_utc'=>report_utc($next),'orders'=>0,'collections'=>'0.00'];
        $cursor=$next;
    }
    return ['kind'=>$kind,'buckets'=>$result];
}
function report_all(PDO $pdo,string $sql,array $params=[]): array {
    $stmt=$pdo->prepare($sql);$stmt->execute($params);return $stmt->fetchAll();
}
function report_one(PDO $pdo,string $sql,array $params=[]): array {
    $stmt=$pdo->prepare($sql);$stmt->execute($params);return $stmt->fetch()?:[];
}
function report_date_params(array $range): array {
    return [$range['start_utc'],$range['end_utc']];
}
function report_decimal(mixed $value): string {
    // MySQL returns DECIMAL as strings; preserve exact aggregate amounts,
    // including totals larger than a single order's DECIMAL(14,2).
    $str=(string)$value;
    if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,2})0*)?$/D',$str,$m)) throw new LogicException('Invalid report amount.');
    return (ltrim($m[1],'0')?:'0').'.'.str_pad($m[2]??'',2,'0');
}
function report_money(mixed $value): string {
    [$whole,$fraction]=explode('.',report_decimal($value),2);
    return '₹'.preg_replace('/\B(?=(\d{3})+(?!\d))/',',',$whole).'.'.$fraction;
}
function report_local_timestamp(?string $utc): string {
    if ($utc===null||$utc==='') return '';
    return (new DateTimeImmutable($utc,new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
}
function report_status_rows(array $rows): array {
    $counts=array_fill_keys([...order_progression(),'cancelled'],0);
    foreach ($rows as $row) $counts[(string)$row['status']]=(int)$row['total'];
    return $counts;
}
function report_bucket_data(PDO $pdo,array $range): array {
    $series=report_period_buckets($range);
    $orderColumns=[];$paymentColumns=[];$params=[];
    // Conditional aggregates scan each date-filtered source once. Aliases use
    // internal numeric bucket indices; all timestamp boundaries are bound.
    foreach ($series['buckets'] as $bucket) {
        $alias='b'.(int)$bucket['n'];
        $orderColumns[]="COALESCE(SUM(CASE WHEN created_at>=? AND created_at<? THEN 1 ELSE 0 END),0) $alias";
        $paymentColumns[]="COALESCE(SUM(CASE WHEN verified_at>=? AND verified_at<? THEN amount ELSE 0 END),0.00) $alias";
        array_push($params,$bucket['start_utc'],$bucket['end_utc']);
    }
    $params=array_merge($params,report_date_params($range));
    $orders=report_one($pdo,'SELECT '.implode(',',$orderColumns).' FROM laundry_orders WHERE created_at>=? AND created_at<?',$params);
    $collections=report_one($pdo,"SELECT ".implode(',',$paymentColumns)." FROM laundry_payments WHERE state='paid' AND verified_at>=? AND verified_at<?",$params);
    foreach ($series['buckets'] as $index=>$bucket) {
        $alias='b'.(int)$bucket['n'];
        $series['buckets'][$index]['orders']=(int)$orders[$alias];
        $series['buckets'][$index]['collections']=report_decimal($collections[$alias]);
    }
    return $series;
}
function report_item_query(bool $limit): string {
    return "SELECT l.category_name,l.item_name,l.service_name,SUM(l.quantity) garments,COUNT(DISTINCT o.id) orders,
        SUM(l.line_total) booked_value
        FROM laundry_orders o JOIN laundry_order_items l ON l.order_id=o.id
        WHERE o.created_at>=? AND o.created_at<? AND o.status<>'cancelled'
        GROUP BY l.category_name,l.item_name,l.service_name
        ORDER BY garments DESC,l.category_name,l.item_name,l.service_name".($limit?' LIMIT 10':'');
}
function report_service_query(bool $limit): string {
    return "SELECT l.service_name,SUM(l.quantity) garments,COUNT(DISTINCT o.id) orders,SUM(l.line_total) booked_value
        FROM laundry_orders o JOIN laundry_order_items l ON l.order_id=o.id
        WHERE o.created_at>=? AND o.created_at<? AND o.status<>'cancelled'
        GROUP BY l.service_name ORDER BY garments DESC,l.service_name".($limit?' LIMIT 10':'');
}
/** Each dashboard page uses one read snapshot. No analytics data is written. */
function report_data(array $range): array {
    $pdo=db();
    $params=report_date_params($range);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    try {
        $orders=report_one($pdo,"SELECT COUNT(*) orders,
            COALESCE(SUM(CASE WHEN o.status<>'cancelled' THEN o.total_amount ELSE 0 END),0.00) booked_value,
            COALESCE(SUM(CASE WHEN o.status<>'cancelled' THEN o.total_quantity ELSE 0 END),0) garments,
            COALESCE(ROUND(AVG(CASE WHEN o.status<>'cancelled' THEN o.total_amount END),2),0.00) avg_value,
            COALESCE(SUM(CASE WHEN o.status='cancelled' THEN 1 ELSE 0 END),0) cancelled,
            COALESCE(SUM(CASE WHEN o.status='delivered' THEN 1 ELSE 0 END),0) delivered,
            COUNT(DISTINCT CASE WHEN o.status<>'cancelled' THEN o.user_id END) ordering_customers,
            COALESCE(SUM(CASE WHEN o.status<>'cancelled' AND o.total_amount>0 AND COALESCE(p.state,'unpaid')<>'paid' THEN o.total_amount ELSE 0 END),0.00) outstanding,
            COALESCE(SUM(CASE WHEN o.status<>'cancelled' AND o.total_amount>0 AND COALESCE(p.state,'unpaid')='unpaid' THEN o.total_amount ELSE 0 END),0.00) unpaid_value,
            COALESCE(SUM(CASE WHEN o.status<>'cancelled' AND p.state='pending' THEN o.total_amount ELSE 0 END),0.00) pending_value,
            COALESCE(SUM(CASE WHEN o.status<>'cancelled' AND p.state='pending' THEN 1 ELSE 0 END),0) pending_count
            FROM laundry_orders o LEFT JOIN laundry_payments p ON p.order_id=o.id
            WHERE o.created_at>=? AND o.created_at<?",$params);
        $payments=report_all($pdo,"SELECT method,COUNT(*) payment_count,COALESCE(SUM(amount),0.00) received
            FROM laundry_payments WHERE state='paid' AND verified_at>=? AND verified_at<? GROUP BY method ORDER BY method",$params);
        // Use SQL DECIMAL aggregation instead of adding large totals as PHP floats.
        $received=report_one($pdo,"SELECT COUNT(*) payment_count,COALESCE(SUM(amount),0.00) received FROM laundry_payments
            WHERE state='paid' AND verified_at>=? AND verified_at<?",$params);
        $newCustomers=report_one($pdo,"SELECT COUNT(*) total FROM users WHERE role='customer' AND created_at>=? AND created_at<?",$params);
        $repeat=report_one($pdo,"SELECT COUNT(*) total FROM (SELECT user_id FROM laundry_orders
            WHERE created_at>=? AND created_at<? AND status<>'cancelled' GROUP BY user_id HAVING COUNT(*)>1) repeated",$params);
        $status=report_status_rows(report_all($pdo,'SELECT status,COUNT(*) total FROM laundry_orders WHERE created_at>=? AND created_at<? GROUP BY status',$params));
        $services=report_all($pdo,report_service_query(true),$params);
        $items=report_all($pdo,report_item_query(true),$params);
        $series=report_bucket_data($pdo,$range);
        $pdo->commit();
        return ['orders'=>$orders,'received'=>$received,'payments'=>$payments,'new_customers'=>(int)$newCustomers['total'],
            'repeat_customers'=>(int)$repeat['total'],'status'=>$status,'services'=>$services,'items'=>$items,'series'=>$series];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
function report_export_types(): array {
    return ['orders'=>'Orders','payments'=>'Verified payments','services'=>'Service summary','items'=>'Item and service breakdown','trend'=>'Order and collection trend'];
}
/** Prevent spreadsheet formulas in user-controlled catalogue text. */
function report_csv_cell(mixed $value): string {
    $str=(string)($value??'');
    if (preg_match('/^[\p{Z}\x00-\x20]*[=+\-@＝＋－＠]/u',$str)||preg_match('/^[\x00-\x1f\x7f]/',$str)) return "'".$str;
    return $str;
}
function report_csv_row($handle,array $values): void {
    fputcsv($handle,array_map('report_csv_cell',$values),',','"','');
}
function report_export_query(string $type): array {
    return match($type) {
        'orders'=>[
            ['Order reference','Booked at (local)','Preferred pickup date','Pickup window','Current order status','Garments','Order total INR','Current payment status','Payment method','Verified at (local)','Timezone'],
            "SELECT o.id,o.created_at,o.pickup_date,o.pickup_slot,o.status,o.total_quantity,o.total_amount,p.method,p.verified_at,
                CASE WHEN o.status='cancelled' THEN 'cancelled' WHEN o.total_amount=0 THEN 'free' ELSE COALESCE(p.state,'unpaid') END payment_state
                FROM laundry_orders o LEFT JOIN laundry_payments p ON p.order_id=o.id
                WHERE o.created_at>=? AND o.created_at<? ORDER BY o.created_at,o.id"
        ],
        'payments'=>[
            ['Order reference','Method','Verified at (local)','Verified received INR','Timezone'],
            "SELECT order_id,method,verified_at,amount FROM laundry_payments WHERE state='paid' AND verified_at>=? AND verified_at<? ORDER BY verified_at,order_id"
        ],
        'services'=>[['Service (booked name)','Garments','Orders','Booked value INR'],report_service_query(false)],
        'items'=>[['Category (booked name)','Garment (booked name)','Service (booked name)','Garments','Orders','Booked value INR'],report_item_query(false)],
        default=>throw new InvalidArgumentException('Unknown report export.')
    };
}
function report_export_values(string $type,array $row): array {
    return match($type) {
        'orders'=>[booking_reference((int)$row['id']),report_local_timestamp($row['created_at']),$row['pickup_date'],
            booking_slots()[$row['pickup_slot']]??$row['pickup_slot'],booking_status_label($row['status']),
            $row['total_quantity'],report_decimal($row['total_amount']),payment_status_label($row['payment_state']),
            payment_method_label($row['method']),report_local_timestamp($row['verified_at']),date_default_timezone_get()],
        'payments'=>[booking_reference((int)$row['order_id']),payment_method_label($row['method']),report_local_timestamp($row['verified_at']),report_decimal($row['amount']),date_default_timezone_get()],
        'services'=>[$row['service_name'],$row['garments'],$row['orders'],report_decimal($row['booked_value'])],
        'items'=>[$row['category_name'],$row['item_name'],$row['service_name'],$row['garments'],$row['orders'],report_decimal($row['booked_value'])],
        default=>throw new InvalidArgumentException('Unknown report export.')
    };
}
function report_export_headers(string $type,array $range) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="laundrypro-'.$type.'-'.$range['from'].'-to-'.$range['to'].'.csv"');
    header('Cache-Control: no-store, private');
    $handle=fopen('php://output','wb');
    if (!$handle) throw new RuntimeException('Unable to open export.');
    // UTF-8 BOM for Excel and rupee/Indian-language catalogue labels.
    fwrite($handle,"\xEF\xBB\xBF");
    return $handle;
}
function report_export(string $type,array $range): never {
    $pdo=db();
    if ($type==='trend') {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->beginTransaction();
        try { $series=report_bucket_data($pdo,$range);$pdo->commit(); }
        catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack();throw $ex; }
        $handle=report_export_headers($type,$range);
        report_csv_row($handle,['Period start (local date)','Period end (local date)','Pickup requests','Verified received INR']);
        foreach ($series['buckets'] as $bucket) report_csv_row($handle,[$bucket['from'],$bucket['to'],$bucket['orders'],$bucket['collections']]);
        fclose($handle);exit;
    }
    [$head,$sql]=report_export_query($type);
    // Stream result sets rather than holding every exported booking in memory.
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
    $stmt=$pdo->prepare($sql);$stmt->execute(report_date_params($range));
    $handle=report_export_headers($type,$range);
    report_csv_row($handle,$head);
    try {
        while ($row=$stmt->fetch()) report_csv_row($handle,report_export_values($type,$row));
    } finally {
        $stmt->closeCursor();fclose($handle);$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true);
    }
    exit;
}
