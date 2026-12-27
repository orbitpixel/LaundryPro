<?php
declare(strict_types=1);

// The route supplies only these allowlisted keys, never a raw SQL identifier.
function catalog_definitions(): array {
    return [
        'categories'=>['table'=>'laundry_categories','label'=>'Categories','singular'=>'Category'],
        'items'=>['table'=>'laundry_items','label'=>'Items','singular'=>'Item'],
        'services'=>['table'=>'laundry_services','label'=>'Services','singular'=>'Service'],
        'prices'=>['table'=>'laundry_prices','label'=>'Pricing','singular'=>'Price'],
    ];
}

function catalog_ready(): bool {
    $stmt = db()->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name IN
        ('laundry_categories','laundry_items','laundry_services','laundry_prices')");
    return (int)$stmt->fetchColumn() === 4;
}

function catalog_list(string $section): array {
    $sql = match ($section) {
        'categories', 'services' => 'SELECT * FROM ' . catalog_definitions()[$section]['table'] . ' ORDER BY name,id',
        'items' => 'SELECT i.*,c.name category_name,c.is_active category_active FROM laundry_items i
                    JOIN laundry_categories c ON c.id=i.category_id ORDER BY c.name,i.name,i.id',
        'prices' => 'SELECT p.*,i.name item_name,c.name category_name,s.name service_name,
                    i.is_active item_active,c.is_active category_active,s.is_active service_active
                    FROM laundry_prices p JOIN laundry_items i ON i.id=p.item_id
                    JOIN laundry_categories c ON c.id=i.category_id
                    JOIN laundry_services s ON s.id=p.service_id ORDER BY c.name,i.name,s.name,p.id',
        default => throw new InvalidArgumentException('Unknown catalogue section'),
    };
    return db()->query($sql)->fetchAll();
}

function catalog_get(string $section,int $id): ?array {
    $table = catalog_definitions()[$section]['table'];
    $stmt = db()->prepare("SELECT * FROM $table WHERE id=?");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function catalog_id(string $input): ?int {
    $id = filter_var($input,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    return $id === false ? null : $id;
}

function catalog_price_amount(string $input): ?string {
    // Exact string validation and normalization; no floating-point calculation.
    if (!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?$/D',$input)) return null;
    $parts = explode('.',$input,2);
    return $parts[0].'.'.str_pad($parts[1] ?? '',2,'0');
}

function catalog_values(string $section,?array $existing): array {
    $errors = [];
    $active = field('is_active');
    $values = ['is_active'=>$active === '1' ? 1 : 0];
    if ($active !== '1' && $active !== '0') $errors[] = 'Select a valid availability status.';
    if ($section !== 'prices') {
        $name = field('name');
        $values['name'] = $name;
        if ($name === '' || strlen($name) > 100) $errors[] = 'Enter a name of 1–100 bytes.';
    }
    if ($section === 'items') {
        $categoryId = catalog_id(field('category_id'));
        $values['category_id'] = $categoryId;
        if (!$categoryId || !catalog_get('categories',$categoryId)) $errors[] = 'Select an existing category.';
    }
    if ($section === 'prices') {
        // A price is a permanent item/service pair; only amount and status are editable.
        $itemId = $existing ? (int)$existing['item_id'] : catalog_id(field('item_id'));
        $serviceId = $existing ? (int)$existing['service_id'] : catalog_id(field('service_id'));
        $values['item_id'] = $itemId;
        $values['service_id'] = $serviceId;
        if (!$itemId || !catalog_get('items',$itemId)) $errors[] = 'Select an existing item.';
        if (!$serviceId || !catalog_get('services',$serviceId)) $errors[] = 'Select an existing service.';
        $amount = catalog_price_amount(field('amount'));
        $values['amount'] = $amount ?? field('amount');
        if ($amount === null) $errors[] = 'Enter a valid non-negative INR amount (up to 8 whole digits and 2 decimal places).';
    }
    return [$values,$errors];
}

function catalog_save(string $section,?int $id,array $values): void {
    $table = catalog_definitions()[$section]['table'];
    $fields = match ($section) {
        'categories','services'=>['name','is_active'],
        'items'=>['category_id','name','is_active'],
        'prices'=>$id === null ? ['item_id','service_id','amount','is_active'] : ['amount','is_active'],
        default=>throw new InvalidArgumentException('Unknown catalogue section'),
    };
    $params = array_map(fn($key)=>$values[$key],$fields);
    if ($id === null) {
        $stmt = db()->prepare("INSERT INTO $table (".implode(',',$fields).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')');
    } else {
        $stmt = db()->prepare("UPDATE $table SET ".implode(',',array_map(fn($key)=>"$key=?",$fields)).' WHERE id=?');
        $params[] = $id;
    }
    $stmt->execute($params);
}

function catalog_customer_prices(): array {
    return db()->query("SELECT p.id,p.amount,i.name item_name,c.name category_name,s.name service_name
        FROM laundry_prices p JOIN laundry_items i ON i.id=p.item_id
        JOIN laundry_categories c ON c.id=i.category_id
        JOIN laundry_services s ON s.id=p.service_id
        WHERE p.is_active=1 AND i.is_active=1 AND c.is_active=1 AND s.is_active=1
        ORDER BY c.name,i.name,s.name,p.id")->fetchAll();
}

function catalog_effective_active(string $section,array $row): bool {
    if (!(bool)$row['is_active']) return false;
    if ($section === 'items') return (bool)$row['category_active'];
    if ($section === 'prices') return (bool)$row['category_active'] && (bool)$row['item_active'] && (bool)$row['service_active'];
    return true;
}
