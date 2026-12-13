<?php

require_once __DIR__.'/../delivery-receipt.php';

/**
 * Both reports supply orders_scope and check the physical exit against R03.
 * Collapse declarations per guide line before rolling up to the order line.
 * An unassignable declaration invalidates the order instead of disappearing.
 */
function app_reporting_declarations_sql(bool $available): string
{
    if (!$available) return ", receipt_lines AS (
        SELECT NULL AS line_id,NULL AS qty,NULL AS first_date,NULL AS last_date,0 AS bad WHERE 1=0
    )";
    return ", receipt_guides AS (
        SELECT h.sales_order_id,ol.id AS line_id,r.guide_line_id,
            SUM(r.received_qty) AS qty,MIN(h.received_date) AS first_date,MAX(h.received_date) AS last_date,
            CASE WHEN SUM(r.received_qty)<=MAX(d.quantity) AND MIN(CASE
                WHEN o.status IN ('Confirmada','Atendida') AND g.status='Entregada' AND g.inventory_posted=1
                    AND g.warehouse_id=o.warehouse_id AND g.source_type='sales_order' AND g.source_id=o.id
                    AND g.issue_date>='1000-01-01' AND h.received_date BETWEEN g.issue_date AND CURDATE()
                    AND d.source_detail_id=ol.id AND d.product_id=ol.item_id AND r.received_qty>0
                    AND (SELECT COUNT(*)=1 AND MAX(a.source_type='sales_order' AND a.source_id=o.id
                            AND a.source_line_id=ol.id AND a.quantity=d.quantity)=1
                        FROM tbl_document_line_application a WHERE a.target_type='remission_guide'
                            AND a.target_id=g.id AND a.target_line_id=d.id AND a.stage='FULFILLMENT' AND a.status='ACTIVE')
                THEN 1 ELSE 0 END)=1 THEN 0 ELSE 1 END AS bad
        FROM orders_scope o JOIN tbl_delivery_receipt_confirmation h ON h.sales_order_id=o.id AND h.status='ACTIVE'
        LEFT JOIN tbl_delivery_receipt_confirmation_line r ON r.confirmation_id=h.id
        LEFT JOIN tbl_sales_order_detail ol ON ol.id=r.order_line_id AND ol.sales_order_id=o.id
        LEFT JOIN tbl_remission_guide g ON g.id=h.guide_id
        LEFT JOIN tbl_remission_guide_detail d ON d.id=r.guide_line_id AND d.remission_guide_id=g.id
        GROUP BY h.sales_order_id,ol.id,r.guide_line_id
    ), receipt_lines AS (
        SELECT l.id AS line_id,SUM(r.qty) AS qty,MIN(r.first_date) AS first_date,MAX(r.last_date) AS last_date,MAX(r.bad) AS bad
        FROM receipt_guides r JOIN tbl_sales_order_detail l ON l.sales_order_id=r.sales_order_id
            AND (l.id=r.line_id OR r.line_id IS NULL)
        GROUP BY l.id
    )";
}

/** R21 only at order-line grain. Never repeat totals across application rows. */
function app_reporting_declaration_detail(PDO $pdo, array &$result): void
{
    $result['columns'][]=['key'=>'declared_qty','label'=>'Cantidad declarada recibida','numeric'=>true];
    $result['columns'][]=['key'=>'last_declared','label'=>'Última recepción declarada'];
    $result['columns'][]=['key'=>'declaration','label'=>'Recepción declarada'];
    $result['warnings'][]='Solo se incluyen declaraciones manuales activas de guías directas conciliadas. No acreditan recepción del cliente ni modifican el saldo físico.';
    $available=app_delivery_receipt_available($pdo);
    $lines=[];
    if ($available) {
        foreach (array_chunk(array_unique(array_column($result['rows'],'order_id')),500) as $orders) {
            $marks=implode(',',array_fill(0,count($orders),'?'));
            $q=$pdo->prepare("WITH orders_scope AS (SELECT id,status,warehouse_id FROM tbl_sales_order WHERE id IN ({$marks}))"
                .app_reporting_declarations_sql(true)." SELECT * FROM receipt_lines");
            $q->execute($orders);
            foreach ($q as $line) $lines[$line['line_id']]=$line;
        }
    }
    foreach ($result['rows'] as &$row) {
        $r=$lines[$row['line_id']]??null;
        $row['declared_qty']=$row['last_declared']=null;
        if ($row['status']==='Anulada') $row['declaration']='Orden anulada';
        elseif (!$available) $row['declaration']='Fuente no disponible';
        elseif (!$r) $row['declaration']='Sin declaración activa';
        elseif ($r['bad'] || $row['delivered']===null || $r['qty']>$row['delivered']) $row['declaration']='Declaración inconsistente';
        else {
            $row['declared_qty']=$r['qty'];
            $row['last_declared']=$r['last_date'];
            $row['declaration']=$r['qty']==$row['item_quantity']?'Declaración completa':'Declaración parcial';
        }
    }
    unset($row);
}
