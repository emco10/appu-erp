<?php

require_once __DIR__.'/validation.php';

function app_delivery_receipt_available(PDO $pdo): bool
{
    return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name IN ('tbl_delivery_receipt_confirmation','tbl_delivery_receipt_confirmation_line')")->fetchColumn()===2;
}

/** Decimal quantities are compared as integer thousandths to avoid float rounding. */
function app_delivery_receipt_millis(mixed $value): int
{
    if ((!is_string($value) && !is_int($value) && !is_float($value)) || !preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/D',(string)$value,$m)) {
        throw new InvalidArgumentException('La cantidad debe tener hasta nueve enteros y tres decimales.');
    }
    return ((int)$m[1])*1000+(int)str_pad($m[2]??'',3,'0');
}

function app_delivery_receipt_db_millis(mixed $value): int
{
    $value=(string)$value;
    if (preg_match('/^(\d{1,9}\.\d{3})0{1,3}$/D',$value,$m)) $value=$m[1];
    return app_delivery_receipt_millis($value);
}

function app_delivery_receipt_text(mixed $value, int $min=0): string
{
    if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen(trim($value))<$min || mb_strlen($value)>500 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value)) {
        throw new InvalidArgumentException('La observación o motivo tiene un formato inválido.');
    }
    return trim($value);
}

/** Lock in the same root-order then guide order used by delivery cancellation. */
function app_delivery_receipt_lock_guide(PDO $pdo, int $guideId): array
{
    if (!$pdo->inTransaction()) throw new LogicException('La recepción requiere una transacción.');
    $q=$pdo->prepare('SELECT source_type,source_id FROM tbl_remission_guide WHERE id=?');$q->execute([$guideId]);$before=$q->fetch();
    if (!$before || $before['source_type']!=='sales_order' || (int)$before['source_id']<1) {
        throw new DomainException('Solo se admite una guía vinculada directamente a una orden de venta.',422);
    }
    $q=$pdo->prepare('SELECT id,status FROM tbl_sales_order WHERE id=? FOR UPDATE');$q->execute([(int)$before['source_id']]);$order=$q->fetch();
    $q=$pdo->prepare('SELECT id,source_type,source_id,status,inventory_posted,issue_date,warehouse_id FROM tbl_remission_guide WHERE id=? FOR UPDATE');$q->execute([$guideId]);$guide=$q->fetch();
    if (!$order || !$guide || $guide['source_type']!=='sales_order' || (int)$guide['source_id']!==(int)$order['id']) throw new DomainException('La relación de la guía cambió; vuelve a consultar.',409);
    return [$order,$guide];
}

/** Manually declared receipt: does not move stock or assert independent proof. */
function app_delivery_receipt_create(PDO $pdo, array $input, int $actor): int
{
    $guideId=filter_var($input['guide_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    $date=$input['received_date']??null;$note=app_delivery_receipt_text($input['note']??'');
    if (!$guideId || !app_valid_date($date) || $date>date('Y-m-d')) throw new InvalidArgumentException('Indica una guía y fecha de recepción válida no futura.');
    $items=$input['lines']??null;
    if (is_string($items)) $items=json_decode($items,true);
    if (!is_array($items) || !array_is_list($items) || !$items || count($items)>100) throw new InvalidArgumentException('Indica entre una y cien líneas de recepción.');
    [$order,$guide]=app_delivery_receipt_lock_guide($pdo,(int)$guideId);
    if (!in_array($order['status'],['Confirmada','Atendida'],true) || $guide['status']!=='Entregada' || (int)$guide['inventory_posted']!==1) {
        throw new DomainException('La guía debe estar entregada, con salida física vigente y orden válida.',409);
    }
    if (!app_valid_date($guide['issue_date']) || $date<$guide['issue_date']) throw new InvalidArgumentException('La fecha de recepción no puede ser anterior a la emisión válida de la guía.');
    $find=$pdo->prepare("SELECT d.id,d.source_detail_id,d.product_id,d.quantity,l.item_id,
        (SELECT COUNT(*) FROM tbl_document_line_application a WHERE a.target_type='remission_guide' AND a.target_id=d.remission_guide_id
            AND a.target_line_id=d.id AND a.stage='FULFILLMENT' AND a.status='ACTIVE') AS app_count,
        (SELECT COALESCE(SUM(a.quantity),0) FROM tbl_document_line_application a WHERE a.target_type='remission_guide' AND a.target_id=d.remission_guide_id
            AND a.target_line_id=d.id AND a.source_type='sales_order' AND a.source_id=? AND a.source_line_id=d.source_detail_id
            AND a.stage='FULFILLMENT' AND a.status='ACTIVE') AS applied,
        (SELECT COALESCE(SUM(-m.quantity),0) FROM tbl_warehouse_movement m WHERE m.source_type='remission_guide' AND m.source_id=d.remission_guide_id
            AND m.document_line_id=d.id AND m.product_id=d.product_id AND m.warehouse_id=? AND m.type IN (3,5)) AS moved
        FROM tbl_remission_guide_detail d JOIN tbl_sales_order_detail l ON l.id=d.source_detail_id AND l.sales_order_id=?
        WHERE d.id=? AND d.remission_guide_id=? FOR UPDATE");
    $existing=$pdo->prepare("SELECT r.received_qty FROM tbl_delivery_receipt_confirmation_line r
        JOIN tbl_delivery_receipt_confirmation h ON h.id=r.confirmation_id AND h.status='ACTIVE'
        WHERE r.guide_line_id=? FOR UPDATE");
    $prepared=[];$seen=[];
    foreach ($items as $item) {
        if (!is_array($item)) throw new InvalidArgumentException('Línea de recepción inválida.');
        $lineId=filter_var($item['guide_line_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        $qty=app_delivery_receipt_millis($item['quantity']??null);
        if (!$lineId || $qty<=0 || isset($seen[$lineId])) throw new InvalidArgumentException('Cada línea debe ser única y tener cantidad positiva.');
        $seen[$lineId]=true;$find->execute([(int)$order['id'],(int)$guide['warehouse_id'],(int)$order['id'],(int)$lineId,(int)$guideId]);$line=$find->fetch();
        if (!$line || (int)$line['item_id']!==(int)$line['product_id'] || (int)$line['app_count']!==1
            || app_delivery_receipt_db_millis($line['quantity'])!==app_delivery_receipt_db_millis($line['applied'])
            || app_delivery_receipt_db_millis($line['quantity'])!==app_delivery_receipt_db_millis($line['moved'])) {
            throw new DomainException('La línea no tiene salida física y aplicación concordantes.',409);
        }
        $existing->execute([(int)$lineId]);$received=0;
        foreach ($existing->fetchAll(PDO::FETCH_COLUMN) as $oldQty) $received+=app_delivery_receipt_db_millis($oldQty);
        if ($qty+$received>app_delivery_receipt_db_millis($line['quantity'])) throw new DomainException('La cantidad supera el saldo de la guía.',409);
        $prepared[]=[(int)$lineId,(int)$line['source_detail_id'],sprintf('%d.%03d',intdiv($qty,1000),$qty%1000)];
    }
    $pdo->prepare('INSERT INTO tbl_delivery_receipt_confirmation(guide_id,sales_order_id,received_date,note,created_by) VALUES(?,?,?,?,?)')
        ->execute([$guideId,$order['id'],$date,$note,$actor]);$id=(int)$pdo->lastInsertId();
    $insert=$pdo->prepare('INSERT INTO tbl_delivery_receipt_confirmation_line(confirmation_id,guide_line_id,order_line_id,received_qty) VALUES(?,?,?,?)');
    foreach ($prepared as [$guideLine,$orderLine,$qty]) $insert->execute([$id,$guideLine,$orderLine,$qty]);
    return $id;
}

function app_delivery_receipt_cancel(PDO $pdo, int $id, int $actor, string $reason): void
{
    $reason=app_delivery_receipt_text($reason,5);
    $q=$pdo->prepare('SELECT guide_id FROM tbl_delivery_receipt_confirmation WHERE id=?');$q->execute([$id]);$guideId=$q->fetchColumn();
    if (!$guideId) throw new DomainException('No existe la confirmación de recepción.',404);
    app_delivery_receipt_lock_guide($pdo,(int)$guideId);
    $q=$pdo->prepare('SELECT status FROM tbl_delivery_receipt_confirmation WHERE id=? FOR UPDATE');$q->execute([$id]);
    if ($q->fetchColumn()!=='ACTIVE') throw new DomainException('La confirmación ya no está activa.',409);
    $q=$pdo->prepare("UPDATE tbl_delivery_receipt_confirmation SET status='CANCELLED',cancelled_by=?,cancelled_at=NOW(),cancellation_reason=? WHERE id=? AND status='ACTIVE'");
    $q->execute([$actor,$reason,$id]);
    if ($q->rowCount()!==1) throw new DomainException('La confirmación cambió; vuelve a consultar.',409);
}
