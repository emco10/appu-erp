<?php
/**
 * Physical receipts for the outer `line` alias.
 * Start each aggregate at the referenced document or detail index. Joining receipts first
 * can scan their whole active history for every line. Exclude overlap between both paths.
 */
function app_purchase_receipt_received_sql(string $type): string
{
    if ($type === 'ORDER') {
        $directKey = 'order_detail_id';
        $inherited = '
            SELECT STRAIGHT_JOIN SUM(detail.quantity)
            FROM tbl_purchase doc
            JOIN tbl_purchase_detail origin ON origin.purchase_id=doc.id AND origin.item_id=line.item_id
            JOIN tbl_goods_receipt_detail detail ON detail.purchase_detail_id=origin.id
            JOIN tbl_goods_receipt receipt ON receipt.id=detail.goods_receipt_id
            WHERE doc.purchase_order_id=line.order_id AND receipt.status=\'Registrado\'
              AND (detail.order_detail_id IS NULL OR detail.order_detail_id<>line.id)';
    } else {
        $directKey = 'purchase_detail_id';
        $inherited = '
            SELECT STRAIGHT_JOIN SUM(detail.quantity)
            FROM tbl_purchase doc
            JOIN tbl_order_detail origin ON origin.order_id=doc.purchase_order_id AND origin.item_id=line.item_id
            JOIN tbl_goods_receipt_detail detail ON detail.order_detail_id=origin.id
            JOIN tbl_goods_receipt receipt ON receipt.id=detail.goods_receipt_id
            WHERE doc.id=line.purchase_id AND receipt.status=\'Registrado\'
              AND (detail.purchase_detail_id IS NULL OR detail.purchase_detail_id<>line.id)';
    }
    return "(COALESCE((
            SELECT STRAIGHT_JOIN SUM(detail.quantity)
            FROM tbl_goods_receipt_detail detail
            JOIN tbl_goods_receipt receipt ON receipt.id=detail.goods_receipt_id
            WHERE detail.{$directKey}=line.id AND receipt.status='Registrado'
        ),0) + COALESCE(({$inherited}),0))";
}

/** Cantidad física recibida por línea, conservando las entradas de la OC al facturarla. */
function app_purchase_receipt_lines(PDO $pdo, string $type, int $id, bool $lock = false): array
{
    $isOrder = $type === 'ORDER';
    $table = $isOrder ? 'tbl_order_detail' : 'tbl_purchase_detail';
    $parent = $isOrder ? 'order_id' : 'purchase_id';
    $received = app_purchase_receipt_received_sql($type);
    $statement = $pdo->prepare("SELECT line.id,line.item_id AS product_id,line.item_code,line.item_description,line.item_unit_value AS unit_of_measure,line.item_unit_price,line.item_discounted_total,line.item_quantity AS ordered_quantity,line.project_code,line.cost_center_code,line.lot_number,line.serial_number,line.expiration_date,{$received} AS received_quantity FROM {$table} line WHERE line.{$parent}=? ORDER BY line.id" . ($lock ? ' FOR UPDATE' : ''));
    $statement->execute([$id]);
    $lines = $statement->fetchAll();
    foreach ($lines as &$line) $line['pending_quantity'] = max(0, (int)$line['ordered_quantity'] - (int)$line['received_quantity']);
    unset($line);
    return $lines;
}

function app_purchase_receipt_eligible(PDO $pdo): array
{
    $orderReceived = app_purchase_receipt_received_sql('ORDER');
    $purchaseReceived = app_purchase_receipt_received_sql('PURCHASE');
    $orders = $pdo->query("SELECT 'ORDER' base_type,doc.id,doc.number,doc.issue_date,doc.delivery_date,doc.currency,doc.status,
            'Orden de compra' base_label,provider.code provider_code,provider.business_name provider_name,
            SUM(GREATEST(TRUNCATE(line.item_quantity,0)-TRUNCATE({$orderReceived},0),0)) pending_quantity
        FROM tbl_order doc
        JOIN tbl_provider provider ON provider.id=doc.provider_id
        JOIN tbl_order_detail line ON line.order_id=doc.id
        WHERE doc.type=1 AND doc.status IN ('Aprobado','Convertida','Parcial','Atendido')
          AND NOT EXISTS (
              SELECT 1 FROM tbl_purchase linked
              WHERE linked.purchase_order_id=doc.id AND linked.status NOT IN ('Anulado','Anulada','Cancelada')
          )
        GROUP BY doc.id,doc.number,doc.issue_date,doc.delivery_date,doc.currency,doc.status,provider.code,provider.business_name
        HAVING pending_quantity>0")->fetchAll();
    $purchases = $pdo->query("SELECT 'PURCHASE' base_type,doc.id,doc.number,doc.issue_date,doc.delivery_date,doc.currency,doc.status,
            IF(doc.document_subtype='RESERVE','Factura de reserva','Factura de proveedor') base_label,
            provider.code provider_code,provider.business_name provider_name,
            SUM(GREATEST(TRUNCATE(line.item_quantity,0)-TRUNCATE({$purchaseReceived},0),0)) pending_quantity
        FROM tbl_purchase doc
        JOIN tbl_provider provider ON provider.id=doc.provider_id
        JOIN tbl_purchase_detail line ON line.purchase_id=doc.id
        WHERE doc.status IN ('Aprobado','Parcial','Atendido')
        GROUP BY doc.id,doc.number,doc.issue_date,doc.delivery_date,doc.currency,doc.status,doc.document_subtype,provider.code,provider.business_name
        HAVING pending_quantity>0")->fetchAll();

    $rows = array_merge($orders, $purchases);
    foreach ($rows as &$row) $row['pending_quantity'] = (int)$row['pending_quantity'];
    unset($row);
    usort($rows, static fn ($a, $b) => strcmp($b['issue_date'].$b['id'], $a['issue_date'].$a['id']));
    return $rows;
}

function app_sync_purchase_receipt_status(PDO $pdo, int $purchaseId): string
{
    $statement=$pdo->prepare('SELECT status FROM tbl_purchase WHERE id=? FOR UPDATE');
    $statement->execute([$purchaseId]); $row=$statement->fetch();
    if(!$row) throw new RuntimeException('Compra inexistente.');
    if(in_array($row['status'],['Anulado','Anulada','Cancelada'],true)) return (string)$row['status'];
    $ordered=0;$received=0;
    foreach(app_purchase_receipt_lines($pdo,'PURCHASE',$purchaseId,true) as $line){$ordered+=(float)$line['ordered_quantity'];$received+=(float)$line['received_quantity'];}
    $status=$received<=0.000001?'Aprobado':($received+0.000001>=$ordered?'Atendido':'Parcial');
    $pdo->prepare('UPDATE tbl_purchase SET status=?,last_update=NOW() WHERE id=?')->execute([$status,$purchaseId]);
    return $status;
}

function app_sync_purchase_order_receipt_status(PDO $pdo, int $orderId): string
{
    $statement=$pdo->prepare('SELECT status FROM tbl_order WHERE id=? AND type=1 FOR UPDATE');$statement->execute([$orderId]);$status=$statement->fetchColumn();
    if($status===false)throw new RuntimeException('Orden de compra inexistente.');
    if(in_array($status,['Anulado','Anulada','Cancelada','Pendiente','Rechazado'],true))return (string)$status;
    $ordered=0;$received=0;foreach(app_purchase_receipt_lines($pdo,'ORDER',$orderId,true) as $line){$ordered+=(float)$line['ordered_quantity'];$received+=(float)$line['received_quantity'];}
    $linked=$pdo->prepare("SELECT COUNT(*) FROM tbl_purchase WHERE purchase_order_id=? AND status NOT IN ('Anulado','Anulada','Cancelada')");$linked->execute([$orderId]);
    $next=$received<=0?((int)$linked->fetchColumn()>0?'Convertida':'Aprobado'):($received+0.000001>=$ordered?'Atendido':'Parcial');
    $pdo->prepare('UPDATE tbl_order SET status=?,last_update=NOW() WHERE id=?')->execute([$next,$orderId]);
    return $next;
}
