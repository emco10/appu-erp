<?php

/**
 * Record a single explicitly evaluated demand. Caller supplies a transaction and
 * holds the product lock shared by inventory posting.
 */
function app_record_demand_observation(PDO $pdo, array $input, int $actor): array
{
    if (!$pdo->inTransaction()) throw new LogicException('La demanda requiere una transacción.');
    $key = $input['request_key'] ?? '';
    $product = filter_var($input['product_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $warehouse = filter_var($input['warehouse_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $quantity = $input['requested_qty'] ?? '';
    $disposition = $input['disposition'] ?? '';
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $key)
        || $product === false || $warehouse === false || $actor < 1
        || !is_string($quantity) || !preg_match('/^\d{1,9}(?:\.\d{1,3})?$/D', $quantity)
        || (float)$quantity <= 0 || !in_array($disposition, ['WAIT','PARTIAL','LOST','SUBSTITUTE'], true)) {
        throw new InvalidArgumentException('Revisa el artículo, almacén, cantidad y disposición de la demanda.');
    }
    $channel = $input['channel'] ?? '';
    if (!is_string($channel) || !mb_check_encoding($channel, 'UTF-8') || mb_strlen($channel)>60) {
        throw new InvalidArgumentException('El canal no es válido.');
    }
    $channel = trim($channel);
    $referenceType = $input['reference_type'] ?? '';
    $referenceId = $input['reference_id'] ?? '';
    if (!is_string($referenceType) || !in_array($referenceType, ['', 'quotation', 'sales_order'], true)) {
        throw new InvalidArgumentException('El tipo de documento de origen no es v?lido.');
    }
    if ($referenceType === '') {
        if ($referenceId !== '') throw new InvalidArgumentException('Selecciona el tipo de documento de origen.');
        $referenceId = null;
    } else {
        if (!app_can('sales.view')) throw new DomainException('No tienes acceso al documento de ventas.', 403);
        $referenceId = filter_var($referenceId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($referenceId === false) throw new InvalidArgumentException('Indica un documento de origen v?lido.');
    }

    // Serialize retries for the same actor before testing the unique request key.
    $actorLock = $pdo->prepare('SELECT id FROM tbl_user WHERE id=? FOR UPDATE');
    $actorLock->execute([$actor]);
    if (!$actorLock->fetchColumn()) throw new InvalidArgumentException('El usuario no existe.');
    $existing = $pdo->prepare('SELECT * FROM tbl_demand_observation WHERE created_by=? AND request_key=? FOR UPDATE');
    $existing->execute([$actor,$key]);
    $record = $existing->fetch();
    if ($record) {
        if ((int)$record['product_id'] !== $product || (int)$record['warehouse_id'] !== $warehouse
            || (float)$record['requested_qty'] !== (float)$quantity || $record['disposition'] !== $disposition
            || $record['channel'] !== $channel || $record['reference_type'] !== $referenceType
            || ($record['reference_id'] === null ? null : (int)$record['reference_id']) !== $referenceId) {
            throw new DomainException('Esta solicitud ya fue registrada con otros datos.',409);
        }
        return $record;
    }
    $lock = $pdo->prepare('SELECT id FROM tbl_product WHERE id=? AND active_status=1 FOR UPDATE');
    $lock->execute([$product]);
    if (!$lock->fetchColumn()) throw new InvalidArgumentException('El artículo no existe o está inactivo.');
    if ($referenceType !== '') {
        $query = $referenceType === 'quotation'
            ? $pdo->prepare('SELECT 1 FROM tbl_quotation h JOIN tbl_quotation_detail l ON l.quotation_id=h.id WHERE h.id=? AND h.warehouse_id=? AND l.item_id=? AND h.status NOT IN (2,4)')
            : $pdo->prepare("SELECT 1 FROM tbl_sales_order h JOIN tbl_sales_order_detail l ON l.sales_order_id=h.id WHERE h.id=? AND h.warehouse_id=? AND l.item_id=? AND h.status NOT IN ('Anulada','Cancelada')");
        $query->execute([$referenceId,$warehouse,$product]);
        if (!$query->fetchColumn()) throw new InvalidArgumentException('El origen no contiene el art?culo en el almac?n seleccionado o est? anulado.');
    }
    $check = $pdo->prepare('SELECT id FROM tbl_warehouse WHERE id=? AND active_status=1');
    $check->execute([$warehouse]);
    if (!$check->fetchColumn()) throw new InvalidArgumentException('El almacén no existe o está inactivo.');
    $balance = $pdo->prepare('SELECT quantity-reserved_quantity FROM tbl_warehouse_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE');
    $balance->execute([$product,$warehouse]);
    $available = max(0.0, (float)($balance->fetchColumn() ?: 0));
    $shortage = max(0.0, (float)$quantity - $available);
    $insert = $pdo->prepare('INSERT INTO tbl_demand_observation
        (request_key,product_id,warehouse_id,requested_qty,available_qty,shortage_qty,disposition,channel,reference_type,reference_id,created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $insert->execute([$key,$product,$warehouse,$quantity,$available,$shortage,$disposition,$channel,$referenceType,$referenceId,$actor]);
    $existing->execute([$actor,$key]);
    return $existing->fetch();
}
