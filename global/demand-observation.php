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
            || $record['channel'] !== $channel) {
            throw new DomainException('Esta solicitud ya fue registrada con otros datos.',409);
        }
        return $record;
    }
    $lock = $pdo->prepare('SELECT id FROM tbl_product WHERE id=? AND active_status=1 FOR UPDATE');
    $lock->execute([$product]);
    if (!$lock->fetchColumn()) throw new InvalidArgumentException('El artículo no existe o está inactivo.');
    $check = $pdo->prepare('SELECT id FROM tbl_warehouse WHERE id=? AND active_status=1');
    $check->execute([$warehouse]);
    if (!$check->fetchColumn()) throw new InvalidArgumentException('El almacén no existe o está inactivo.');
    $balance = $pdo->prepare('SELECT quantity-reserved_quantity FROM tbl_warehouse_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE');
    $balance->execute([$product,$warehouse]);
    $available = max(0.0, (float)($balance->fetchColumn() ?: 0));
    $shortage = max(0.0, (float)$quantity - $available);
    $insert = $pdo->prepare('INSERT INTO tbl_demand_observation
        (request_key,product_id,warehouse_id,requested_qty,available_qty,shortage_qty,disposition,channel,created_by)
        VALUES (?,?,?,?,?,?,?,?,?)');
    $insert->execute([$key,$product,$warehouse,$quantity,$available,$shortage,$disposition,$channel,$actor]);
    $existing->execute([$actor,$key]);
    return $existing->fetch();
}
