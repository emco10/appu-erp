<?php

require_once __DIR__ . '/currency.php';

function app_inventory_count_available(PDO $pdo): bool
{
    return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name IN ('tbl_inventory_count','tbl_inventory_count_line','tbl_inventory_count_capture')")->fetchColumn() === 3;
}

function app_inventory_count_id(mixed $value, string $label): int
{
    $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    if ($id === false) throw new InvalidArgumentException('Indica un '.$label.' válido.');
    return $id;
}

function app_inventory_count_quantity(mixed $value, string $label): string
{
    if (!is_string($value) || !preg_match('/^\d{1,9}(?:[.]\d{1,3})?$/D',$value)) {
        throw new InvalidArgumentException($label.' debe ser un número no negativo con hasta tres decimales.');
    }
    return $value;
}

function app_inventory_count_note(mixed $value): string
{
    if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>500) {
        throw new InvalidArgumentException('La observación debe ser texto de hasta 500 caracteres.');
    }
    return trim($value);
}

function app_inventory_count_lock_product(PDO $pdo, int $id): array
{
    $query = $pdo->prepare('SELECT id,code,name,unit_value,tracking_type,active_status FROM tbl_product WHERE id=? FOR UPDATE');
    $query->execute([$id]);
    $product = $query->fetch();
    if (!$product) throw new InvalidArgumentException('El artículo ya no existe.');
    return $product;
}

function app_inventory_count_watermark(PDO $pdo, int $product, int $warehouse): int
{
    $query = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM tbl_warehouse_movement WHERE product_id=? AND warehouse_id=? AND quantity<>0');
    $query->execute([$product,$warehouse]);
    return (int)$query->fetchColumn();
}

function app_inventory_count_create(PDO $pdo, array $input, int $actor): int
{
    $warehouse = app_inventory_count_id($input['warehouse_id'] ?? null,'almacén');
    $product = ($input['product_id'] ?? '') === '' ? null : app_inventory_count_id($input['product_id'],'artículo');
    $tolerance = app_inventory_count_quantity($input['tolerance_qty'] ?? '0','La tolerancia');
    $notes = app_inventory_count_note($input['notes'] ?? '');
    $query = $pdo->prepare('SELECT id FROM tbl_warehouse WHERE id=? AND active_status=1');
    $query->execute([$warehouse]);
    if (!$query->fetchColumn()) throw new InvalidArgumentException('El almacén no está activo.');
    if ($product === null) {
        $query = $pdo->prepare('SELECT p.id FROM tbl_warehouse_stock s JOIN tbl_product p ON p.id=s.product_id
            WHERE s.warehouse_id=? AND p.active_status=1 ORDER BY p.id LIMIT 1001');
        $query->execute([$warehouse]);
        $products = $query->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $products = [$product];
    }
    if (!$products || count($products)>1000) {
        throw new InvalidArgumentException('No hay posiciones para el conteo o el almacén supera 1000 artículos. Selecciona un artículo.');
    }

    $stock = $pdo->prepare('SELECT quantity,average_unit_cost,inventory_value FROM tbl_warehouse_stock
        WHERE warehouse_id=? AND product_id=? FOR UPDATE');
    $lots = $pdo->prepare('SELECT id,lot_number,quantity FROM tbl_product_lot
        WHERE warehouse_id=? AND product_id=? AND quantity<>0 ORDER BY id FOR UPDATE');
    $lines = [];
    foreach ($products as $id) {
        $item = app_inventory_count_lock_product($pdo,(int)$id);
        if (!(int)$item['active_status']) throw new InvalidArgumentException('Un artículo del conteo está inactivo.');
        $stock->execute([$warehouse,$id]);
        $balance = $stock->fetch();
        $qty = $balance['quantity'] ?? '0.000';
        $cost = $balance && (float)$qty>0 && (float)$balance['inventory_value']>0 ? $balance['average_unit_cost'] : null;
        $watermark = app_inventory_count_watermark($pdo,(int)$id,$warehouse);
        $positions = [];
        if ($item['tracking_type'] === 'LOT') {
            $lots->execute([$warehouse,$id]);
            $positions = $lots->fetchAll();
            if (abs(array_sum(array_column($positions,'quantity'))-(float)$qty)>0.0005) {
                throw new InvalidArgumentException('Los lotes no concilian con la existencia de '.$item['code'].'.');
            }
        }
        foreach ($positions ?: [['id'=>0,'lot_number'=>'','quantity'=>$qty]] as $position) {
            $lines[] = [
                $id,$position['id'],$position['lot_number'],$item['code'],$item['name'],$item['unit_value'],
                $item['tracking_type'],$position['quantity'],$cost,$watermark,
            ];
        }
        if (count($lines)>2000) throw new InvalidArgumentException('El conteo supera el límite de 2000 líneas. Selecciona un artículo.');
    }
    $currency = app_currency_code((string)$pdo->query('SELECT currency FROM tbl_company_settings WHERE id=1')->fetchColumn());
    $pdo->prepare('INSERT INTO tbl_inventory_count(warehouse_id,cutoff_at,tolerance_qty,currency,notes,created_by)
        VALUES(?,NOW(6),?,?,?,?)')->execute([$warehouse,$tolerance,$currency ?: null,$notes,$actor]);
    $id = (int)$pdo->lastInsertId();
    $save = $pdo->prepare('INSERT INTO tbl_inventory_count_line(count_id,product_id,lot_id,lot_number,product_code,product_name,unit,
        tracking_type,snapshot_qty,snapshot_unit_cost,movement_watermark) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($lines as $line) {
        $save->execute([$id,...$line]);
    }
    return $id;
}

function app_inventory_count_lock(PDO $pdo, int $id): array
{
    $query=$pdo->prepare('SELECT id,warehouse_id,status FROM tbl_inventory_count WHERE id=? FOR UPDATE');
    $query->execute([$id]);
    $session = $query->fetch();
    if (!$session) throw new InvalidArgumentException('El conteo no existe.');
    return $session;
}

function app_inventory_count_record(PDO $pdo, array $input, int $actor): int
{
    $id = app_inventory_count_id($input['count_id'] ?? null,'conteo');
    $lineId = app_inventory_count_id($input['line_id'] ?? null,'ID de línea');
    $version = filter_var($input['version'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483646]]);
    $quantity = app_inventory_count_quantity($input['counted_qty'] ?? null,'La cantidad contada');
    $note = app_inventory_count_note($input['note'] ?? '');
    $session = app_inventory_count_lock($pdo,$id);
    if ($session['status'] !== 'IN_PROGRESS') throw new DomainException('El conteo ya no admite capturas.',409);
    $query = $pdo->prepare('SELECT id,product_id,movement_watermark,version FROM tbl_inventory_count_line WHERE id=? AND count_id=? FOR UPDATE');
    $query->execute([$lineId,$id]);
    $line = $query->fetch();
    if (!$line || $version === false) throw new InvalidArgumentException('Selecciona una línea y versión válidas.');
    if ((int)$line['version'] !== $version) throw new DomainException('La línea cambió. Actualiza antes de guardar.',409);

    app_inventory_count_lock_product($pdo,(int)$line['product_id']);
    if (app_inventory_count_watermark($pdo,(int)$line['product_id'],(int)$session['warehouse_id']) !== (int)$line['movement_watermark']) {
        throw new DomainException('Hubo movimientos físicos desde el corte. Abre un nuevo conteo para este artículo.',409);
    }
    $next = $version+1;
    $pdo->prepare('UPDATE tbl_inventory_count_line SET counted_qty=?,count_note=?,counted_by=?,counted_at=NOW(6),version=? WHERE id=?')
        ->execute([$quantity,$note,$actor,$next,$lineId]);
    $pdo->prepare('INSERT INTO tbl_inventory_count_capture(line_id,version,counted_qty,count_note,counted_by) VALUES(?,?,?,?,?)')
        ->execute([$lineId,$next,$quantity,$note,$actor]);
    return $id;
}

function app_inventory_count_finish(PDO $pdo, string $action, int $id, int $actor): int
{
    $session = app_inventory_count_lock($pdo,$id);
    $status = $session['status'];
    if ($action === 'review' && $status === 'IN_PROGRESS') {
        $hasCount = $pdo->prepare('SELECT id FROM tbl_inventory_count_line WHERE count_id=? AND counted_qty IS NOT NULL LIMIT 1');
        $hasCount->execute([$id]);
        if (!$hasCount->fetchColumn()) throw new InvalidArgumentException('Registra al menos una línea antes de revisar.');
        $pdo->prepare("UPDATE tbl_inventory_count SET status='REVIEWED',reviewed_by=?,reviewed_at=NOW() WHERE id=?")->execute([$actor,$id]);
    } elseif (($action === 'close' && $status === 'REVIEWED') || ($action === 'cancel' && in_array($status,['IN_PROGRESS','REVIEWED'],true))) {
        $next = $action === 'close' ? 'CLOSED' : 'CANCELLED';
        $pdo->prepare('UPDATE tbl_inventory_count SET status=?,finished_by=?,finished_at=NOW() WHERE id=?')->execute([$next,$actor,$id]);
    } else {
        throw new DomainException('El estado actual no permite esa acción.',409);
    }
    return $id;
}
