<?php
declare(strict_types=1);

function catalog_migration_view(array $user): void {
    http_response_code(503);
    page_header('Catalogue setup',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
    <section class="surface"><h1 class="h3">Catalogue setup required</h1>
    <p class="text-secondary mb-0"><?= $user['role'] === 'owner' ? 'Import database/migrations/002_catalog.sql into the existing database. Then reload this page.' : 'The price list is being prepared. Please check again later.' ?></p></section>
    </main><?php page_footer();
}

function catalog_tabs(string $section): void {
    ?><nav class="catalog-tabs d-flex flex-wrap gap-2 mb-4" aria-label="Catalogue sections">
    <?php foreach (catalog_definitions() as $key=>$definition): ?>
        <a class="btn <?=$key===$section?'btn-primary':'btn-outline-secondary'?>" <?=$key===$section?'aria-current="page"':''?> href="<?=e(url('catalog',['section'=>$key]))?>"><?=e($definition['label'])?></a>
    <?php endforeach; ?>
    </nav><?php
}

function catalog_owner_view(array $user,string $section,array $rows): void {
    $definition = catalog_definitions()[$section];
    page_header('Catalogue · '.$definition['label'],$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div><h1 class="page-title">Laundry catalogue</h1><p class="text-secondary mb-0">Manage the items, services and rates offered to customers.</p></div>
        <a class="btn btn-primary" href="<?=e(url('catalog-edit',['section'=>$section]))?>">+ Add <?=e(strtolower($definition['singular']))?></a>
    </div>
    <?php catalog_tabs($section); ?>
    <section class="surface">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-3"><h2 class="h5 fw-bold mb-0"><?=e($definition['label'])?></h2><span class="text-secondary small"><?=count($rows)?> records</span></div>
        <?php if (!$rows): ?>
            <div class="empty-state text-center"><h3 class="h5">No <?=e(strtolower($definition['label']))?> yet</h3><p class="text-secondary"><?=$section==='prices'?'Create a rate for an existing item and service.': 'Create your first catalogue entry.'?></p></div>
        <?php else: ?>
        <div class="table-responsive"><table class="table align-middle catalog-table mb-0">
            <thead><tr><th scope="col"><?=$section==='prices'?'Garment':'Name'?></th>
            <?php if ($section==='items'): ?><th scope="col">Category</th><?php endif; ?>
            <?php if ($section==='prices'): ?><th scope="col">Service</th><th scope="col">Rate / item</th><?php endif; ?>
            <th scope="col">Availability</th><th scope="col">Action</th></tr></thead>
            <tbody><?php foreach ($rows as $row):
                $visible = catalog_effective_active($section,$row); ?>
                <tr><th scope="row" class="fw-semibold"><?=e($section==='prices'?$row['item_name']:$row['name'])?>
                <?php if ($section==='prices'): ?><small class="d-block fw-normal text-secondary"><?=e($row['category_name'])?></small><?php endif; ?></th>
                <?php if ($section==='items'): ?><td><?=e($row['category_name'])?></td><?php endif; ?>
                <?php if ($section==='prices'): ?><td><?=e($row['service_name'])?></td><td class="text-nowrap fw-semibold">₹<?=e($row['amount'])?></td><?php endif; ?>
                <td><span class="catalog-status <?=$visible?'catalog-active':'catalog-inactive'?>"><?=$visible?'Active':((bool)$row['is_active']?'Parent inactive':'Inactive')?></span></td>
                <td><a class="btn btn-outline-secondary btn-sm" href="<?=e(url('catalog-edit',['section'=>$section,'id'=>$row['id']]))?>" aria-label="<?=e('Edit '.($section==='prices'?$row['item_name'].' / '.$row['service_name']:$row['name']))?>">Edit</a></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <p class="small text-secondary mb-0 mt-3">Inactive entries are retained and hidden from the customer price list. Turning off a category, item or service also hides its associated rates.</p>
    </section>
    </main><?php page_footer();
}

function catalog_option_label(array $row,string $section): string {
    $label = $section==='items' ? $row['category_name'].' / '.$row['name'] : $row['name'];
    return $label . (catalog_effective_active($section,$row) ? '' : ' (inactive)');
}
function catalog_options(string $section,?int $selected): void {
    ?><option value="">Select <?=e(strtolower(catalog_definitions()[$section]['singular']))?></option>
    <?php foreach (catalog_list($section) as $entry): ?>
        <option value="<?=e($entry['id'])?>" <?=(int)$entry['id']===$selected?'selected':''?>><?=e(catalog_option_label($entry,$section))?></option>
    <?php endforeach;
}

function catalog_form(array $user,string $section,?int $id,array $values,array $errors): void {
    $definition = catalog_definitions()[$section];
    $title = ($id===null?'Add ':'Edit ').strtolower($definition['singular']);
    page_header(ucfirst($title),$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
        <a class="back-link" href="<?=e(url('catalog',['section'=>$section]))?>">← <?=e($definition['label'])?></a>
        <h1 class="page-title mt-3"><?=e(ucfirst($title))?></h1>
        <section class="surface form-surface mt-4"><?php errors_view($errors); ?>
        <form method="post" action="<?=e(url('catalog-edit',['section'=>$section]+($id===null?[]:['id'=>$id])))?>"><?=csrf_input()?>
            <?php if ($section==='items'): ?>
                <div class="mb-3"><label class="form-label" for="category_id">Category</label><select class="form-select" id="category_id" name="category_id" required><?php catalog_options('categories',isset($values['category_id'])?(int)$values['category_id']:null); ?></select></div>
            <?php endif; ?>
            <?php if ($section!=='prices'): ?>
                <div class="mb-3"><label class="form-label" for="name">Name</label><input class="form-control" name="name" id="name" maxlength="100" required value="<?=e($values['name']??'')?>"></div>
            <?php else: ?>
                <?php if ($id===null): ?>
                    <div class="mb-3"><label class="form-label" for="item_id">Garment</label><select class="form-select" name="item_id" id="item_id" required><?php catalog_options('items',isset($values['item_id'])?(int)$values['item_id']:null); ?></select></div>
                    <div class="mb-3"><label class="form-label" for="service_id">Service</label><select class="form-select" name="service_id" id="service_id" required><?php catalog_options('services',isset($values['service_id'])?(int)$values['service_id']:null); ?></select></div>
                <?php else: $item = catalog_get('items',(int)$values['item_id']); $service = catalog_get('services',(int)$values['service_id']); ?>
                    <p class="mb-3"><strong><?=e($item['name']??'')?> — <?=e($service['name']??'')?></strong></p>
                <?php endif; ?>
                <div class="mb-3"><label class="form-label" for="amount">Price per item (INR)</label><div class="input-group"><span class="input-group-text">₹</span><input class="form-control" name="amount" id="amount" inputmode="decimal" maxlength="11" required value="<?=e($values['amount']??'')?>" placeholder="0.00"></div></div>
            <?php endif; ?>
            <div class="mb-3"><label class="form-label" for="is_active">Availability</label><select class="form-select" id="is_active" name="is_active" required>
                <option value="1" <?=(int)($values['is_active']??1)===1?'selected':''?>>Active</option>
                <option value="0" <?=(int)($values['is_active']??1)===0?'selected':''?>>Inactive</option>
            </select></div>
            <div class="d-flex flex-wrap gap-2 mt-4"><button class="btn btn-primary" type="submit">Save <?=e(strtolower($definition['singular']))?></button><a class="btn btn-outline-secondary" href="<?=e(url('catalog',['section'=>$section]))?>">Cancel</a></div>
        </form>
        </section>
    </main><?php page_footer();
}

function catalog_customer_view(array $user,array $rows): void {
    page_header('Laundry price list',$user);
    ?><main id="main" class="container app-width py-4 py-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><h1 class="page-title">Laundry price list</h1><p class="text-secondary mb-0">Current rates per item, set by your laundry owner.</p></div><?php if ($rows): ?><a class="btn btn-primary" href="<?=e(url('book-pickup'))?>">Book pickup</a><?php endif; ?></div>
    <?php if (!$rows): ?><section class="surface empty-state text-center"><h2 class="h5">No rates available yet</h2><p class="text-secondary mb-0">Please check again once the owner has published prices.</p></section><?php else:
    $grouped=[]; foreach ($rows as $row) $grouped[$row['category_name']][]=$row;
    foreach ($grouped as $category=>$rates): ?>
        <section class="surface mb-3"><h2 class="h5 fw-bold mb-3"><?=e($category)?></h2>
            <div class="table-responsive"><table class="table align-middle catalog-table mb-0">
                <thead><tr><th scope="col">Item</th><th scope="col">Service</th><th scope="col" class="text-end">Rate / item</th></tr></thead>
                <tbody><?php foreach ($rates as $row): ?><tr><th scope="row" class="fw-semibold"><?=e($row['item_name'])?></th><td><?=e($row['service_name'])?></td><td class="text-end fw-semibold text-nowrap">₹<?=e($row['amount'])?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </section><?php endforeach; endif; ?>
    </main><?php page_footer();
}
