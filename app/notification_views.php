<?php
declare(strict_types=1);

function notification_bell(array $user): void {
    $summary=notification_summary((int)$user['id']);
    ?><a class="lp-notice-bell" href="<?=e(url('notifications'))?>" aria-label="Notifications" title="Notifications"
        data-notice-bell data-notice-url="<?=e(url('notifications-summary'))?>" data-notice-latest="<?=e($summary['latest'])?>"
        data-notice-unread="<?=e($summary['unread'])?>" data-notice-session="<?=e(hash('sha256',csrf_token()))?>" <?=layout_route()==='notifications'?'aria-current="page"':''?>>
        <?=layout_icon('bell')?><span class="lp-notice-count" data-notice-count <?=$summary['unread']===0?'hidden':''?>><?=e($summary['unread']>99?'99+':$summary['unread'])?></span>
        <span class="visually-hidden" data-notice-label><?=e($summary['unread'])?> unread</span>
    </a><?php
}
function notifications_view(array $user,array $rows,int $page,int $pages,bool $unread,array $summary): void {
    page_header('Notifications',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div><h1 class="page-title mb-1">Notifications</h1><p class="text-secondary mb-0">Order and payment updates</p></div>
        <?php if ($summary['available']&&$summary['unread']>0): ?><form method="post" action="<?=e(url('notifications-read-all'))?>"><?=csrf_input()?>
            <input type="hidden" name="latest" value="<?=e($summary['latest'])?>">
            <button class="btn btn-outline-secondary btn-sm" type="submit">Mark all as read</button>
        </form><?php endif; ?>
    </div>
    <?php if (!$summary['available']): ?><div class="surface"><h2 class="h5">Notifications are not enabled yet</h2>
        <p class="mb-0"><?=$user['role']==='owner'?'Import database/migrations/006_notifications.sql into your existing database to enable notifications.':'Your order updates are available in Orders.'?></p></div>
    <?php else: ?>
    <div class="lp-notice-tabs mb-3">
        <a class="btn <?=$unread?'btn-outline-secondary':'btn-primary'?>" href="<?=e(url('notifications'))?>" <?=!$unread?'aria-current="page"':''?>>All</a>
        <a class="btn <?=$unread?'btn-primary':'btn-outline-secondary'?>" href="<?=e(url('notifications',['filter'=>'unread']))?>" <?=$unread?'aria-current="page"':''?>>Unread (<?=e($summary['unread'])?>)</a>
    </div>
    <div class="lp-notice-list surface">
        <?php if (!$rows): ?><div class="text-center py-4 px-2"><span class="lp-notice-empty-icon"><?=layout_icon('bell')?></span><h2 class="h5 mt-3"><?= $unread?'You are all caught up':'No notifications yet' ?></h2><p class="text-secondary mb-0">New order and payment updates will appear here.</p></div><?php endif; ?>
        <?php foreach ($rows as $row): $copy=notification_copy($row['kind']); if (!$copy) continue; ?>
        <article class="lp-notice-row<?=$row['read_at']===null?' is-unread':''?>" data-notice-id="<?=e($row['id'])?>">
            <span class="lp-notice-icon"><?=layout_icon($copy[2])?></span>
            <div class="lp-notice-content"><div class="d-flex gap-2 align-items-center flex-wrap"><h2 class="h6 mb-0"><?=e($copy[0])?></h2><?php if ($row['read_at']===null): ?><span class="lp-notice-dot" aria-label="Unread"></span><?php endif; ?></div>
            <p class="mb-1 text-secondary"><?=e($copy[1])?></p><small class="text-secondary"><?=e(booking_reference((int)$row['order_id']))?> · <?=e(order_timestamp($row['created_at']))?></small></div>
            <form method="post" action="<?=e(url('notifications-open'))?>" class="lp-notice-action"><?=csrf_input()?><input type="hidden" name="id" value="<?=e($row['id'])?>">
                <button class="btn btn-outline-secondary btn-sm" type="submit">View order</button></form>
        </article><?php endforeach; ?>
    </div>
    <?php if ($pages>1): ?><nav class="d-flex justify-content-between align-items-center gap-2 mt-3" aria-label="Notification pages">
        <?php if ($page>1): ?><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('notifications',['filter'=>$unread?'unread':'all','page'=>$page-1]))?>">Previous</a><?php else: ?><span></span><?php endif; ?>
        <span class="small">Page <?=e($page)?> of <?=e($pages)?></span>
        <?php if ($page<$pages): ?><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('notifications',['filter'=>$unread?'unread':'all','page'=>$page+1]))?>">Next</a><?php else: ?><span></span><?php endif; ?>
    </nav><?php endif; ?>
    <section class="surface lp-notice-preferences mt-3" data-notice-preferences hidden>
        <div><h2 class="h6 mb-1">Browser alerts</h2><p class="text-secondary small mb-2">Optional generic alerts while <?=e(app_brand_name())?> is open. Your order details stay inside the app.</p><p class="text-secondary small mb-0" data-notice-permission role="status"></p></div>
        <button class="btn btn-outline-secondary btn-sm" type="button" data-notice-enable>Enable browser alerts</button>
    </section>
    <?php endif; ?>
    </main><?php page_footer();
}
