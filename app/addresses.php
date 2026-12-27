<?php
declare(strict_types=1);

function address_list(int $userId): array {
    $stmt = db()->prepare('SELECT * FROM addresses WHERE user_id=? ORDER BY id DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}
function address_get(int $id, int $userId): ?array {
    $stmt = db()->prepare('SELECT * FROM addresses WHERE id=? AND user_id=?');
    $stmt->execute([$id,$userId]);
    return $stmt->fetch() ?: null;
}
function address_values(): array {
    $limits = ['label'=>40,'address_line'=>200,'locality'=>100,'city'=>80,'state'=>80,'postal_code'=>6,'landmark'=>120];
    $values = [];
    $errors = [];
    foreach ($limits as $key=>$max) {
        $values[$key] = field($key);
        if (($key !== 'landmark' && $values[$key] === '') || strlen($values[$key]) > $max) {
            $errors[] = str_replace('_',' ',ucfirst($key)) . " must be " . ($key === 'landmark' ? 'at most' : 'between 1 and') . " $max bytes.";
        }
    }
    if (!preg_match('/^[1-9][0-9]{5}$/D',$values['postal_code'])) $errors[] = 'Enter a valid six-digit Indian PIN code.';
    return [$values,$errors];
}
function address_save(int $userId, ?int $id, array $values): void {
    $fields = array_values($values);
    if ($id === null) {
        $stmt = db()->prepare('INSERT INTO addresses(label,address_line,locality,city,state,postal_code,landmark,user_id) VALUES(?,?,?,?,?,?,?,?)');
        $stmt->execute([...$fields,$userId]);
    } else {
        $stmt = db()->prepare('UPDATE addresses SET label=?,address_line=?,locality=?,city=?,state=?,postal_code=?,landmark=? WHERE id=? AND user_id=?');
        $stmt->execute([...$fields,$id,$userId]);
    }
}
function address_delete(int $id,int $userId): bool {
    $stmt = db()->prepare('DELETE FROM addresses WHERE id=? AND user_id=?');
    $stmt->execute([$id,$userId]);
    return $stmt->rowCount() === 1;
}
