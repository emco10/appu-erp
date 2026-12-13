<?php

require_once __DIR__ . '/../sales-commitment-history.php';

function app_reporting_sales_order_row(array $row): array
{
    $row['order']=$row['number'];
    $row['order_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'sales_order','id'=>$row['order_id']]);
    $row['original_commitment']=$row['original_commitment']??null;
    $row['reserved']=null;
    $row['delay_days']=(int)$row['overdue']===1
        ? (new DateTimeImmutable($row['delivery_date']))->diff(new DateTimeImmutable('today',new DateTimeZone('America/Lima')))->days : null;
    $row['delivered']=$row['pending']=null;
    if ($row['evidence']==='Sin inconsistencias detectadas') {
        $row['delivered']=$row['observed_qty'];
        $row['pending']=max(0,(float)$row['item_quantity']-(float)$row['observed_qty']);
    }
    unset($row['observed_qty'],$row['overdue']);
    return $row;
}

function app_reporting_sales_orders(PDO $pdo, array $filters, bool $export, bool $scopeOnly = false): array
{
    $columns = [];
    foreach (['order'=>'Orden','issue_date'=>'Emisión','customer_name'=>'Cliente','status'=>'Estado comercial',
        'delivery_status'=>'Estado logístico','fulfillment_state'=>'Cumplimiento verificado',
        'delivery_date'=>'Compromiso actual','delay_days'=>'Días de atraso actual','original_commitment'=>'Compromiso original',
        'warehouse'=>'Almacén','item_code'=>'SKU','item_name'=>'Artículo','item_quantity'=>'Solicitado',
        'reserved'=>'Reserva de la línea','delivered'=>'Salida física verificada','pending'=>'Pendiente verificable',
        'evidence'=>'Evidencia'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['item_quantity','reserved','delivered','pending','delay_days'],true)];
    }
    $inventory = app_can('inventory.view');
    if ($inventory) $columns[]=['key'=>'available','label'=>'Disponible actual en almacén (compartido)','numeric'=>true];
    $warnings=[
        'La fecha actual de compromiso puede haber cambiado. El compromiso original solo se muestra con captura inicial y último evento concordante; cambios externos intermedios pueden ser indetectables.',
        'El vencimiento usa el compromiso actual, órdenes confirmadas con saldo verificable y la fecha de hoy en Lima; no es OTIF histórico.',
        'La reserva individual no es identificable en el saldo agregado por artículo y almacén. La disponibilidad, si está autorizada, se comparte entre órdenes.',
        'La salida verificada usa aplicaciones activas y movimientos físicos concordantes. No prueba recepción por el cliente ni cumplimiento OTIF.',
        'Las reservas requieren una cadena completa por línea. Documentos sin aplicaciones o datos incoherentes dejan pendiente N/D. Los vínculos históricos totalmente ausentes no siempre son detectables.',
    ];
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[],'warnings'=>$warnings];
    if (!app_document_engine_available($pdo)) {
        $result['warnings'][]='El detalle requiere la migración del motor documental y sus movimientos por línea.';
        return $result;
    }
    $hasCommitment=app_sales_commitment_available($pdo);
    $commitmentSelect=$hasCommitment?"CASE WHEN ci.id IS NOT NULL AND ci.id=(SELECT MIN(ce.id) FROM tbl_sales_order_commitment_event ce WHERE ce.sales_order_id=o.id)
        AND cl.promised_date=o.delivery_date THEN ci.promised_date ELSE NULL END":"NULL";
    $commitmentJoin=$hasCommitment?" LEFT JOIN tbl_sales_order_commitment_event ci ON ci.sales_order_id=o.id AND ci.initial_marker=1 AND ci.event_type='INITIAL'
        LEFT JOIN tbl_sales_order_commitment_event cl ON cl.id=(SELECT MAX(ce.id) FROM tbl_sales_order_commitment_event ce WHERE ce.sales_order_id=o.id)":"";
    $allOpen=($filters['date_scope']??'')==='all_open';
    if ($allOpen) {
        $where="o.issue_date>=DATE('1000-01-01') AND o.issue_date<=CURDATE() AND o.status IN ('Pendiente','Confirmada','Atendida')";
        $params=[];
        $result['warnings'][]='Alcance: todas las órdenes vigentes emitidas hasta hoy; las fechas del formulario no restringen este universo.';
    } else {
        $where='o.issue_date>=? AND o.issue_date<DATE_ADD(?,INTERVAL 1 DAY)';
        $params=[$filters['date_from'],$filters['date_to']];
    }
    if ($filters['q']!=='') { $where.=" AND LOCATE(?,CONCAT_WS(' ',o.number,o.customer_name,o.ruc,o.reference))>0"; $params[]=$filters['q']; }
    if ($filters['warehouse_id']) { $where.=' AND o.warehouse_id=?'; $params[]=$filters['warehouse_id']; }
    if ($filters['order_id']) { $where.=' AND o.id=?'; $params[]=$filters['order_id']; }
    if (!empty($filters['customer_id'])) { $where.=' AND o.customer_id=?'; $params[]=$filters['customer_id']; }
    $channelValue="SELECT 1 FROM tbl_custom_field_value cv JOIN tbl_custom_field_definition cd ON cd.id=cv.field_definition_id
        WHERE cd.entity='sales_order' AND cd.field_key='canal_venta' AND cv.entity='sales_order' AND cv.record_id=o.id";
    if (($filters['channel_presence'] ?? '')==='assigned') $where.=" AND EXISTS ({$channelValue} AND TRIM(cv.field_value)<>'')";
    if (($filters['channel_presence'] ?? '')==='unassigned') $where.=" AND NOT EXISTS ({$channelValue} AND TRIM(cv.field_value)<>'')";
    if (($filters['channel'] ?? '')!=='') { $where.=" AND EXISTS ({$channelValue} AND TRIM(cv.field_value)=?)"; $params[]=$filters['channel']; }
    $cte="WITH orders_scope AS (SELECT o.* FROM tbl_sales_order o WHERE {$where}),
        targets AS (
            SELECT 'remission_guide' AS kind,g.id AS doc_id,d.id AS line_id,g.source_id AS order_id,
                CONVERT(g.status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS target_status,g.inventory_posted,d.product_id,d.quantity AS target_qty
            FROM tbl_remission_guide g JOIN orders_scope o ON g.source_type='sales_order' AND g.source_id=o.id
                JOIN tbl_remission_guide_detail d ON d.remission_guide_id=g.id
            UNION ALL
            SELECT 'invoice',i.id,d.id,i.sales_order_id,CONVERT(CAST(i.status AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci,1,d.item_id,d.item_quantity
            FROM tbl_invoice i JOIN orders_scope o ON i.sales_order_id=o.id
                JOIN tbl_invoice_detail d ON d.invoice_id=i.id
            WHERE i.document_subtype='STANDARD' AND i.inventory_origin='DOCUMENT'
            UNION ALL
            SELECT 'receipt',r.id,d.id,r.sales_order_id,CONVERT(CAST(r.status AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci,1,d.item_id,d.item_quantity
            FROM tbl_receipt r JOIN orders_scope o ON r.sales_order_id=o.id
                JOIN tbl_receipt_detail d ON d.receipt_id=r.id
        ),
        movements AS (SELECT m.source_type,m.source_id,m.document_line_id,m.product_id,m.warehouse_id,
            SUM(CASE WHEN m.type IN (3,5) THEN -m.quantity ELSE 0 END) AS net_out
            FROM tbl_warehouse_movement m JOIN (SELECT DISTINCT kind,doc_id,line_id FROM targets) t
                ON t.kind=m.source_type AND t.doc_id=m.source_id AND t.line_id=m.document_line_id
            GROUP BY m.source_type,m.source_id,m.document_line_id,m.product_id,m.warehouse_id),
        target_applied AS (SELECT a.target_type,a.target_id,a.target_line_id,SUM(a.quantity) AS qty,
                SUM(CASE WHEN a.source_type<>'sales_order' OR a.source_id<>t.order_id THEN 1 ELSE 0 END) AS wrong_origin
            FROM tbl_document_line_application a JOIN targets t
                ON t.kind=a.target_type AND t.doc_id=a.target_id AND t.line_id=a.target_line_id
            WHERE a.stage='FULFILLMENT' AND a.status='ACTIVE'
            GROUP BY a.target_type,a.target_id,a.target_line_id),
        missing AS (SELECT t.order_id,COUNT(*) AS n FROM targets t
            WHERE ((t.kind='remission_guide' AND t.target_status<>'Anulada')
                OR (t.kind IN ('invoice','receipt') AND t.target_status IN ('1','3')))
            AND NOT EXISTS (SELECT 1 FROM tbl_document_line_application a
                JOIN tbl_sales_order_detail l ON l.id=a.source_line_id AND l.sales_order_id=t.order_id AND l.item_id=t.product_id
                WHERE a.source_type='sales_order' AND a.source_id=t.order_id AND a.target_type=t.kind
                    AND a.target_id=t.doc_id AND a.target_line_id=t.line_id AND a.stage='FULFILLMENT' AND a.status='ACTIVE')
            GROUP BY t.order_id),
        app_summary AS (SELECT a.source_id,a.source_line_id,COUNT(*) AS n,SUM(a.quantity) AS qty,
            SUM(CASE WHEN a.quantity<=0 OR t.line_id IS NULL OR t.order_id<>o.id OR t.product_id<>l.item_id
                OR l.item_id<=0 OR t.target_qty<=0 OR a.quantity>t.target_qty+0.000001
                OR x.qty IS NULL OR ABS(x.qty-t.target_qty)>0.000001 OR x.wrong_origin>0 OR t.inventory_posted<>1
                OR (t.kind='remission_guide' AND t.target_status NOT IN ('Registrada','En transito','Entregada'))
                OR (t.kind IN ('invoice','receipt') AND t.target_status NOT IN ('1','3'))
                OR m.net_out IS NULL OR ABS(m.net_out-t.target_qty)>0.000001 THEN 1 ELSE 0 END) AS bad
            FROM tbl_document_line_application a JOIN orders_scope o ON o.id=a.source_id
                JOIN tbl_sales_order_detail l ON l.id=a.source_line_id AND l.sales_order_id=o.id
                LEFT JOIN targets t ON t.kind=a.target_type AND t.doc_id=a.target_id AND t.line_id=a.target_line_id
                LEFT JOIN movements m ON m.source_type=t.kind AND m.source_id=t.doc_id AND m.document_line_id=t.line_id
                    AND m.product_id=t.product_id AND m.warehouse_id=o.warehouse_id
                LEFT JOIN target_applied x ON x.target_type=t.kind AND x.target_id=t.doc_id AND x.target_line_id=t.line_id
            WHERE a.source_type='sales_order' AND a.stage='FULFILLMENT' AND a.status='ACTIVE'
            GROUP BY a.source_id,a.source_line_id),
        reserve_lines AS (SELECT i.sales_order_id AS order_id,i.id AS invoice_id,d.id AS invoice_line_id,
            d.item_id,d.item_quantity AS invoice_qty,MIN(a.source_line_id) AS order_line_id,
            COUNT(a.id) AS applications,COALESCE(SUM(a.quantity),0) AS billed_qty,
            SUM(CASE WHEN a.id IS NOT NULL AND (a.source_id<>i.sales_order_id OR a.source_type<>'sales_order'
                OR ol.id IS NULL OR ol.item_id<>d.item_id OR a.quantity<=0) THEN 1 ELSE 0 END) AS bad
            FROM tbl_invoice i JOIN orders_scope o ON o.id=i.sales_order_id
                JOIN tbl_invoice_detail d ON d.invoice_id=i.id
                LEFT JOIN tbl_document_line_application a ON a.target_type='invoice' AND a.target_id=i.id
                    AND a.target_line_id=d.id AND a.stage='BILLING' AND a.status='ACTIVE'
                LEFT JOIN tbl_sales_order_detail ol ON ol.id=a.source_line_id AND ol.sales_order_id=i.sales_order_id
            WHERE i.document_subtype='RESERVE' AND i.status IN (1,3)
            GROUP BY i.sales_order_id,i.id,d.id,d.item_id,d.item_quantity),
        reserve_guide_apps AS (SELECT a.target_id,a.target_line_id,COUNT(*) AS applications,
            SUM(a.quantity) AS applied_qty,MIN(a.source_id) AS source_id,MIN(a.source_line_id) AS source_line_id,
            SUM(CASE WHEN a.source_type<>'invoice' OR a.quantity<=0 THEN 1 ELSE 0 END) AS bad
            FROM tbl_document_line_application a JOIN tbl_remission_guide g ON g.id=a.target_id
                JOIN tbl_invoice i ON g.source_type='invoice' AND i.id=g.source_id AND i.document_subtype='RESERVE'
                JOIN orders_scope o ON o.id=i.sales_order_id
            WHERE a.target_type='remission_guide' AND a.stage='FULFILLMENT' AND a.status='ACTIVE'
            GROUP BY a.target_id,a.target_line_id),
        reserve_guide_lines AS (SELECT i.sales_order_id AS order_id,i.id AS invoice_id,d.source_detail_id AS invoice_line_id,
            r.order_line_id,d.quantity AS guide_qty,
            CASE WHEN g.status NOT IN ('Registrada','En transito','Entregada') OR g.inventory_posted<>1
                OR g.warehouse_id<>o.warehouse_id OR d.quantity<=0 OR r.invoice_line_id IS NULL
                OR r.item_id<>d.product_id OR ga.applications<>1 OR ga.bad<>0 OR ga.source_id<>i.id
                OR ga.source_line_id<>d.source_detail_id OR ABS(ga.applied_qty-d.quantity)>0.000001
                OR ga.applications IS NULL OR COALESCE((SELECT SUM(-m.quantity) FROM tbl_warehouse_movement m
                    WHERE m.source_type='remission_guide' AND m.source_id=g.id AND m.document_line_id=d.id
                      AND m.product_id=d.product_id AND m.warehouse_id=o.warehouse_id AND m.type IN (3,5)),0)<>d.quantity
                THEN 1 ELSE 0 END AS bad
            FROM tbl_invoice i JOIN orders_scope o ON o.id=i.sales_order_id
                JOIN tbl_remission_guide g ON g.source_type='invoice' AND g.source_id=i.id AND g.status<>'Anulada'
                JOIN tbl_remission_guide_detail d ON d.remission_guide_id=g.id
                LEFT JOIN reserve_lines r ON r.invoice_id=i.id AND r.invoice_line_id=d.source_detail_id
                LEFT JOIN reserve_guide_apps ga ON ga.target_id=g.id AND ga.target_line_id=d.id
            WHERE i.document_subtype='RESERVE' AND i.status IN (1,3)),
        reserve_summary AS (SELECT order_id,order_line_id,SUM(guide_qty) AS qty,SUM(bad) AS bad
            FROM reserve_guide_lines GROUP BY order_id,order_line_id),
        reserve_problems AS (SELECT o.id AS order_id FROM orders_scope o WHERE
            EXISTS (SELECT 1 FROM tbl_invoice i WHERE i.sales_order_id=o.id AND i.document_subtype='RESERVE'
                AND (i.status IS NULL OR i.status NOT IN (1,2,3,4)))
            OR EXISTS (SELECT 1 FROM tbl_invoice i JOIN tbl_document_line_application orphan
                ON orphan.source_type='invoice' AND orphan.source_id=i.id AND orphan.stage='FULFILLMENT' AND orphan.status='ACTIVE'
                LEFT JOIN tbl_remission_guide g ON orphan.target_type='remission_guide' AND g.id=orphan.target_id AND g.source_type='invoice' AND g.source_id=i.id
                LEFT JOIN tbl_remission_guide_detail d ON d.id=orphan.target_line_id AND d.remission_guide_id=g.id
                WHERE i.sales_order_id=o.id AND i.document_subtype='RESERVE' AND i.status IN (1,3)
                    AND (g.id IS NULL OR d.id IS NULL OR g.status='Anulada'))
            OR (SELECT COUNT(*) FROM tbl_invoice i WHERE i.sales_order_id=o.id AND i.document_subtype='RESERVE' AND i.status IN (1,3))>1
            OR EXISTS (SELECT 1 FROM tbl_invoice i WHERE i.sales_order_id=o.id AND i.document_subtype='RESERVE' AND i.status IN (1,3)
                AND NOT EXISTS (SELECT 1 FROM tbl_invoice_detail d WHERE d.invoice_id=i.id))
            OR EXISTS (SELECT 1 FROM reserve_lines r WHERE r.order_id=o.id AND (r.applications<>1 OR r.bad<>0
                OR r.invoice_qty<=0 OR ABS(r.billed_qty-r.invoice_qty)>0.000001))
            OR EXISTS (SELECT 1 FROM tbl_sales_order_detail l WHERE l.sales_order_id=o.id
                AND EXISTS (SELECT 1 FROM tbl_invoice i WHERE i.sales_order_id=o.id AND i.document_subtype='RESERVE' AND i.status IN (1,3))
                AND ABS(COALESCE((SELECT SUM(r.billed_qty) FROM reserve_lines r WHERE r.order_id=o.id AND r.order_line_id=l.id),0)-l.item_quantity)>0.000001)
            OR EXISTS (SELECT 1 FROM reserve_guide_lines rg WHERE rg.order_id=o.id AND rg.bad<>0)
            OR EXISTS (SELECT 1 FROM reserve_lines r WHERE r.order_id=o.id AND COALESCE((SELECT SUM(rg.guide_qty)
                FROM reserve_guide_lines rg WHERE rg.invoice_id=r.invoice_id AND rg.invoice_line_id=r.invoice_line_id),0)>r.invoice_qty+0.000001)
            OR EXISTS (SELECT 1 FROM tbl_invoice i JOIN tbl_remission_guide g ON g.source_type='invoice' AND g.source_id=i.id
                WHERE i.sales_order_id=o.id AND i.document_subtype='RESERVE' AND i.status IN (1,3) AND g.status<>'Anulada'
                AND NOT EXISTS (SELECT 1 FROM tbl_remission_guide_detail d WHERE d.remission_guide_id=g.id))),
        order_lines AS (SELECT o.id AS order_id,o.number,o.issue_date,o.customer_id,o.customer_name,o.status,o.delivery_status,o.delivery_date,o.warehouse_id,
            {$commitmentSelect} AS original_commitment,
            l.id AS line_id,l.item_id,l.item_code,l.item_name,l.item_quantity,
            COALESCE(a.qty,0)+COALESCE(rs.qty,0) AS observed_qty,
            CASE WHEN o.status NOT IN ('Pendiente','Confirmada','Atendida','Anulada') OR o.status IS NULL THEN 'Estado de orden desconocido'
                WHEN o.status='Anulada' THEN 'Orden anulada'
                WHEN l.item_id IS NULL OR l.item_id<=0 OR l.item_quantity<=0 THEN 'Línea inválida'
                WHEN EXISTS (SELECT 1 FROM tbl_document_line_application orphan
                    LEFT JOIN tbl_sales_order_detail origin ON origin.id=orphan.source_line_id AND origin.sales_order_id=o.id
                    WHERE orphan.source_type='sales_order' AND orphan.source_id=o.id AND orphan.stage='FULFILLMENT'
                        AND orphan.status='ACTIVE' AND origin.id IS NULL) THEN 'Aplicación sin línea de origen'
                WHEN COALESCE(a.bad,0)>0 OR COALESCE(a.qty,0)+COALESCE(rs.qty,0)>l.item_quantity+0.000001 THEN 'Aplicación o movimiento inconsistente'
                WHEN o.status='Pendiente' AND (COALESCE(a.n,0)>0 OR COALESCE(rs.qty,0)>0) THEN 'Orden pendiente con salida activa'
                WHEN rp.order_id IS NOT NULL THEN 'Factura de reserva requiere trazabilidad adicional'
                WHEN EXISTS (SELECT 1 FROM tbl_remission_guide g WHERE g.source_type='sales_order' AND g.source_id=o.id
                    AND g.status<>'Anulada' AND NOT EXISTS (SELECT 1 FROM tbl_remission_guide_detail d WHERE d.remission_guide_id=g.id))
                    OR EXISTS (SELECT 1 FROM tbl_invoice i WHERE i.sales_order_id=o.id AND i.status IN (1,3)
                    AND i.document_subtype='STANDARD' AND i.inventory_origin='DOCUMENT'
                    AND NOT EXISTS (SELECT 1 FROM tbl_invoice_detail d WHERE d.invoice_id=i.id))
                    OR EXISTS (SELECT 1 FROM tbl_receipt r WHERE r.sales_order_id=o.id AND r.status IN (1,3)
                    AND NOT EXISTS (SELECT 1 FROM tbl_receipt_detail d WHERE d.receipt_id=r.id)) THEN 'Documento sin líneas'
                WHEN COALESCE(missing.n,0)>0 THEN 'Documento sin aplicación por línea'
                WHEN o.status='Atendida' AND COALESCE(a.n,0)=0 AND NOT EXISTS
                    (SELECT 1 FROM reserve_lines r WHERE r.order_id=o.id AND r.order_line_id=l.id) THEN 'Orden atendida sin salida trazable'
                ELSE 'Sin inconsistencias detectadas' END AS evidence
            FROM orders_scope o JOIN tbl_sales_order_detail l ON l.sales_order_id=o.id {$commitmentJoin}
                LEFT JOIN app_summary a ON a.source_id=o.id AND a.source_line_id=l.id
                LEFT JOIN reserve_summary rs ON rs.order_id=o.id AND rs.order_line_id=l.id
                LEFT JOIN reserve_problems rp ON rp.order_id=o.id
                LEFT JOIN missing ON missing.order_id=o.id),
        order_summary AS (SELECT order_id,MAX(status) AS status,MAX(delivery_date) AS delivery_date,MAX(issue_date) AS issue_date,
            SUM(evidence<>'Sin inconsistencias detectadas') AS exceptions,
            SUM(observed_qty>0.000001) AS started,SUM(observed_qty+0.000001<item_quantity) AS remaining
            FROM order_lines GROUP BY order_id),
        order_classified AS (SELECT s.*,CASE WHEN status='Anulada' THEN 'Anulada'
            WHEN exceptions>0 THEN 'Sin evidencia suficiente'
            WHEN remaining=0 THEN 'Completa' WHEN started>0 THEN 'Parcial' ELSE 'Sin salida' END AS fulfillment_state
            FROM order_summary s),
        order_states AS (SELECT c.*,CASE WHEN status='Confirmada' AND fulfillment_state IN ('Sin salida','Parcial')
            AND delivery_date>='1000-01-01' AND delivery_date<CURDATE() THEN 1 ELSE 0 END AS overdue FROM order_classified c)";
    $stateScope=match ($filters['fulfillment']) {
        'open'=>"status IN ('Pendiente','Confirmada') AND fulfillment_state IN ('Sin salida','Parcial')",
        'unstarted'=>"fulfillment_state='Sin salida'", 'partial'=>"fulfillment_state='Parcial'", 'complete'=>"fulfillment_state='Completa'",
        'overdue'=>'overdue=1', 'uncertain'=>"fulfillment_state='Sin evidencia suficiente'",
        'cancelled'=>"fulfillment_state='Anulada'", default=>'1=1',
    };
    $delayScope=match ($filters['delay_bucket'] ?? '') {
        '1_7'=>'overdue=1 AND DATEDIFF(CURDATE(),delivery_date) BETWEEN 1 AND 7',
        '8_30'=>'overdue=1 AND DATEDIFF(CURDATE(),delivery_date) BETWEEN 8 AND 30',
        '31_plus'=>'overdue=1 AND DATEDIFF(CURDATE(),delivery_date)>=31',
        default=>'1=1',
    };
    $stateScope.=' AND '.$delayScope;
    $productCondition='1=1';
    if (!empty($filters['product_id'])) {
        // Filtering happens after order classification, not before it.
        $productCondition='l.item_id=?';
        $stateScope.=' AND EXISTS (SELECT 1 FROM order_lines lp WHERE lp.order_id=order_states.order_id AND lp.item_id=?)';
        $params[]=(int)$filters['product_id'];
        $params[]=(int)$filters['product_id'];
    }
    $cte.=" ,selected_orders AS (SELECT * FROM order_states WHERE {$stateScope}),
        selected_lines AS (SELECT l.*,s.fulfillment_state,s.overdue FROM order_lines l JOIN selected_orders s ON s.order_id=l.order_id WHERE {$productCondition}) ";
    if ($scopeOnly) return ['sql'=>$cte,'params'=>$params];
    $statement=$pdo->prepare($cte."/* R03_SUMMARY */ SELECT line_stats.total,line_stats.exceptions,
        order_stats.orders,order_stats.open_orders,order_stats.partial_orders,order_stats.complete_orders,order_stats.overdue_orders
        FROM (SELECT COUNT(*) AS total,SUM(evidence<>'Sin inconsistencias detectadas') AS exceptions FROM selected_lines) line_stats
        CROSS JOIN (SELECT COUNT(*) AS orders,
            SUM(status IN ('Pendiente','Confirmada') AND fulfillment_state IN ('Sin salida','Parcial')) AS open_orders,
            SUM(fulfillment_state='Parcial') AS partial_orders,SUM(fulfillment_state='Completa') AS complete_orders,
            SUM(overdue=1) AS overdue_orders FROM selected_orders) order_stats");
    $statement->execute($params); $stats=$statement->fetch();
    $total=(int)$stats['total'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $sort=$filters['sort']==='oldest'?'l.issue_date,l.order_id,l.line_id':'l.issue_date DESC,l.order_id DESC,l.line_id';
    $stock=$inventory?', s.quantity-s.reserved_quantity AS available':'';
    $stockJoin=$inventory?' LEFT JOIN tbl_warehouse_stock s ON s.warehouse_id=l.warehouse_id AND s.product_id=l.item_id':'';
    $statement=$pdo->prepare($cte."SELECT l.*,w.name AS warehouse{$stock} FROM selected_lines l
        LEFT JOIN tbl_warehouse w ON w.id=l.warehouse_id{$stockJoin}
        ORDER BY {$sort} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $statement->execute($params); $rows=$statement->fetchAll();
    $rows=array_map('app_reporting_sales_order_row',$rows);
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'];
    $result['rows']=$rows;
    $result['kpis']=[
        ['label'=>'Órdenes con líneas','value'=>$total?(int)$stats['orders']:null,'unit'=>'documentos','sample_size'=>$total],
        ['label'=>'Líneas consultadas','value'=>$total?:null,'unit'=>'líneas','sample_size'=>$total],
        ['label'=>'Líneas sin saldo verificable','value'=>$total?(int)$stats['exceptions']:null,'unit'=>'líneas','sample_size'=>$total],
        ['label'=>'Órdenes abiertas verificables','value'=>$total?(int)$stats['open_orders']:null,'unit'=>'órdenes','sample_size'=>(int)$stats['orders'],'filter'=>['fulfillment'=>'open']],
        ['label'=>'Órdenes parcialmente atendidas','value'=>$total?(int)$stats['partial_orders']:null,'unit'=>'órdenes','sample_size'=>(int)$stats['orders'],'filter'=>['fulfillment'=>'partial']],
        ['label'=>'Órdenes completas verificables','value'=>$total?(int)$stats['complete_orders']:null,'unit'=>'órdenes','sample_size'=>(int)$stats['orders'],'filter'=>['fulfillment'=>'complete']],
        ['label'=>'Vencidas según compromiso actual','value'=>$total?(int)$stats['overdue_orders']:null,'unit'=>'órdenes','sample_size'=>(int)$stats['orders'],'filter'=>['fulfillment'=>'overdue']],
    ];
    if (!$export && $total) {
        $statement=$pdo->prepare($cte."SELECT DATE_SUB(issue_date,INTERVAL WEEKDAY(issue_date) DAY) AS week_start,
            fulfillment_state,COUNT(*) AS qty FROM selected_orders GROUP BY week_start,fulfillment_state ORDER BY week_start,fulfillment_state");
        $statement->execute($params);$weeks=[];$states=[];
        $stateFilters=['Sin salida'=>'unstarted','Parcial'=>'partial','Completa'=>'complete',
            'Sin evidencia suficiente'=>'uncertain','Anulada'=>'cancelled'];
        foreach ($statement->fetchAll() as $point) {
            $states[$point['fulfillment_state']]=($states[$point['fulfillment_state']]??0)+(int)$point['qty'];
            $start=max($point['week_start'],$filters['date_from']);
            $end=min((new DateTimeImmutable($point['week_start']))->modify('+6 days')->format('Y-m-d'),$filters['date_to']);
            $weeks[$point['week_start']]['label']=$start.' a '.$end;
            $weeks[$point['week_start']]['segments'][]=['label'=>$point['fulfillment_state'],'value'=>(int)$point['qty'],
                'filter'=>['date_from'=>$start,'date_to'=>$end,'fulfillment'=>$stateFilters[$point['fulfillment_state']]]];
        }
        ksort($states,SORT_STRING);
        $stateSeries=[];
        foreach ($states as $label=>$value) $stateSeries[]=['label'=>$label,'value'=>$value];
        if ($stateSeries) $result['charts'][]=['title'=>'Cumplimiento verificado por orden','unit'=>'órdenes','series'=>$stateSeries];
        if ($weeks) $result['charts'][]=['title'=>'Cumplimiento por semana de emisión','kind'=>'stacked',
            'unit'=>'órdenes','series'=>array_values($weeks)];
    }
    return $result;
}
