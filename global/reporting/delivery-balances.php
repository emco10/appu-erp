<?php

/** R21 reuses R03's reconciliation; references below are evidence to inspect, not a second quantity calculation. */
function app_reporting_delivery_balances(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('sales.view') || !app_can('logistics.view')) {
        throw new AppReportingPermissionException('Se requieren permisos de ventas y logística.');
    }
    $result = app_reporting_sales_orders($pdo, $filters, $export);
    $result['columns'][] = ['key'=>'applications', 'label'=>'Aplicaciones de salida registradas'];
    $result['warnings'][] = 'Las referencias muestran aplicaciones activas y revertidas, no prueban por sí solas la recepción del cliente. La salida y el saldo se concilian con la misma regla del seguimiento de órdenes.';
    $result['warnings'][] = 'Se muestran hasta 20 aplicaciones por línea; la ruta de trazabilidad permite investigar relaciones adicionales. Las relaciones históricas ausentes no pueden reconstruirse automáticamente.';
    if (!$result['rows']) return $result;

    $lineIds = array_values(array_unique(array_map(static fn (array $row): int => (int)$row['line_id'], $result['rows'])));
    $references = [];
    // Bounded batches avoid a large IN list on CSV exports. The window caps returned rows per order line.
    foreach (array_chunk($lineIds, 500) as $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $sql = "WITH related AS (
            SELECT a.source_line_id AS order_line_id,a.id,a.target_type,a.target_id,a.quantity,a.status,a.created_at
            FROM tbl_document_line_application a
            JOIN tbl_sales_order_detail ol ON ol.id=a.source_line_id AND ol.sales_order_id=a.source_id
            WHERE a.source_type='sales_order' AND a.stage='FULFILLMENT' AND a.source_line_id IN ({$marks})
            UNION
            SELECT bill.source_line_id,a.id,a.target_type,a.target_id,a.quantity,a.status,a.created_at
            FROM tbl_document_line_application bill
            JOIN tbl_sales_order_detail ol ON ol.id=bill.source_line_id AND ol.sales_order_id=bill.source_id
            JOIN tbl_invoice i ON i.id=bill.target_id AND i.sales_order_id=bill.source_id AND i.document_subtype='RESERVE'
            JOIN tbl_invoice_detail il ON il.id=bill.target_line_id AND il.invoice_id=i.id AND il.item_id=ol.item_id
            JOIN tbl_document_line_application a ON a.source_type='invoice' AND a.source_id=i.id
                AND a.source_line_id=bill.target_line_id AND a.stage='FULFILLMENT'
            WHERE bill.source_type='sales_order' AND bill.target_type='invoice' AND bill.stage='BILLING'
                AND bill.status='ACTIVE' AND bill.source_line_id IN ({$marks})
        ), ranked AS (
            SELECT related.*,COUNT(*) OVER (PARTITION BY order_line_id) AS reference_count,
                ROW_NUMBER() OVER (PARTITION BY order_line_id ORDER BY created_at,id) AS rn
            FROM related
        )
        SELECT r.*,g.number AS guide_number,i.series AS invoice_series,i.number AS invoice_number,
            b.series AS receipt_series,b.number AS receipt_number
        FROM ranked r
        LEFT JOIN tbl_remission_guide g ON r.target_type='remission_guide' AND g.id=r.target_id
        LEFT JOIN tbl_invoice i ON r.target_type='invoice' AND i.id=r.target_id
        LEFT JOIN tbl_receipt b ON r.target_type='receipt' AND b.id=r.target_id
        WHERE r.rn<=20 ORDER BY r.order_line_id,r.rn";
        $statement=$pdo->prepare($sql);
        $statement->execute(array_merge($ids,$ids));
        foreach ($statement->fetchAll() as $item) {
            $name = match ($item['target_type']) {
                'remission_guide' => $item['guide_number'] ? 'Guía '.$item['guide_number'] : 'Guía no encontrada #'.$item['target_id'],
                'invoice' => $item['invoice_number'] ? 'Factura '.$item['invoice_series'].'-'.$item['invoice_number'] : 'Factura no encontrada #'.$item['target_id'],
                'receipt' => $item['receipt_number'] ? 'Boleta '.$item['receipt_series'].'-'.$item['receipt_number'] : 'Boleta no encontrada #'.$item['target_id'],
                default => 'Documento no reconocido #'.$item['target_id'],
            };
            $status = match ($item['status']) { 'ACTIVE'=>'activa', 'REVERSED'=>'revertida', default=>'estado desconocido' };
            $references[(int)$item['order_line_id']]['items'][] = $name.' ('.$status.', '.$item['quantity'].')';
            $references[(int)$item['order_line_id']]['count'] = (int)$item['reference_count'];
        }
    }
    foreach ($result['rows'] as &$row) {
        $refs=$references[(int)$row['line_id']] ?? ['items'=>[], 'count'=>0];
        $row['applications']=$refs['items'] ? implode('; ', $refs['items']) : 'Sin aplicaciones registradas';
        if ($refs['count']>count($refs['items'])) $row['applications'].='; +'.($refs['count']-count($refs['items'])).' adicionales';
    }
    unset($row);
    return $result;
}
