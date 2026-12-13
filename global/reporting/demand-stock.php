<?php

/** R35 v0.1: demand observations are aggregated before joining current stock. */
function app_reporting_demand_stock(PDO $pdo, array $filters, bool $export): array
{
    $columns=[];
    foreach (['product_code'=>'SKU','product_name'=>'Artículo','brand'=>'Marca','warehouse'=>'Almacén','channel'=>'Canal',
        'unit'=>'Unidad','observations'=>'Demandas observadas','requested'=>'Cantidad observada','shortage'=>'Faltante observado',
        'stock'=>'Físico actual','reserved'=>'Reserva actual','available'=>'Disponible actual compartido',
        'pending_orders'=>'Pendiente de órdenes actuales compartido','uncertain_order_lines'=>'Líneas de orden sin saldo verificable',
        'sales'=>'Unidades facturadas conciliadas (bruto)','unverified_sales_lines'=>'Líneas facturadas sin conciliación',
        'returns'=>'Devoluciones físicas conciliadas','unverified_returns'=>'Devoluciones sin conciliación',
        'open_purchases'=>'OC pendientes del SKU, sin destino','uncertain_purchase_lines'=>'Líneas de OC sin saldo verificable','coverage'=>'Cobertura',
        'demand_view'=>'Detalle de demanda','orders_view'=>'Detalle de órdenes','movements_view'=>'Movimientos de inventario','purchases_view'=>'Detalle de compras','sales_view'=>'Detalle de comprobantes'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['observations','requested','shortage','stock','reserved','available','pending_orders','uncertain_order_lines','sales','unverified_sales_lines','returns','unverified_returns','open_purchases','uncertain_purchase_lines','coverage'],true)];
    }
    $warnings=[
        'Solo incluye demanda evaluada y registrada expresamente; no representa toda la demanda ni infiere una venta perdida a partir de stock cero.',
        'La demanda pertenece al período filtrado. El stock y las reservas son actuales y no prueban disponibilidad histórica.',
        'El saldo SKU–almacén se comparte entre canales y se repite en sus filas; no debe sumarse entre canales.',
        'El pendiente de órdenes es actual para órdenes vigentes emitidas hasta hoy, usa las reglas de R03 y se comparte entre canales; no lo sumes entre ellos.',
        'Si alguna línea de orden de la posición no tiene evidencia suficiente, el pendiente se muestra N/D. Los canales de órdenes y demanda no se equiparan.',
        'Líneas antiguas sin artículo o almacén identificable no se pueden asignar a una posición; los faltantes históricos de vínculos pueden no detectarse.',
        'Las OC no tienen destino de almacén verificable: su pendiente es del SKU completo, se repite por almacén y canal y no se suma entre filas.',
        'Solo se consideran OC aprobadas o vigentes con fecha válida hasta hoy; las líneas sin SKU y las órdenes con fechas o relaciones históricas ausentes pueden quedar fuera.',
        'Las unidades facturadas son brutas y solo de comprobantes conciliados por R01: no descuentan notas de crédito ni acreditan salida física o recepción.',
        'El estado fiscal registrado no acredita el ambiente SUNAT ni reemplaza el cotejo de XML y CDR. Las líneas de documentos sin conciliación se cuentan por separado.',
        'El almacén es el registrado en el comprobante, no necesariamente el de salida. Las líneas sin SKU o con documentos no conciliados se indican como cobertura parcial.',
        'El volumen de facturas se comparte entre canales porque el canal libre de la observación no es equivalente al canal del comprobante.',
        'Las devoluciones físicas se agrupan por SKU y almacén de la nota, en su fecha de emisión; se concilian con movimientos de inventario por nota y artículo, no por línea o lote.',
        'Solo motivos de devolución física con base ERP conciliada y movimientos compatibles se muestran como conciliados; notas financieras no son devoluciones. Si hay evidencia incompatible, el total de la posición es N/D. Las líneas sin SKU identificable no se pueden asignar.',
        'Una devolución puede corresponder a una venta anterior o llegar a otro almacén. No debe restarse automáticamente del volumen facturado del período ni sumarse entre canales.',
        'El Kardex enlazado filtra por fecha de registro del movimiento; las notas y comprobantes se filtran por fecha de emisión, por lo que sus períodos no necesariamente coinciden.',
        'Cobertura y cuadrantes requieren una política y fuentes verificables; no se calculan todavía.',
    ];
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'kpis'=>[],'charts'=>[],'warnings'=>$warnings];
    $available=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('tbl_demand_observation','tbl_demand_observation_cancellation')")->fetchColumn();
    if ($available!==2) { $result['warnings'][]='La captura de demanda y anulaciones no está instalada íntegramente.';return $result; }
    [$scope,$params]=app_reporting_demand_scope($filters,true);
    $stockScope='1=1';$stockParams=[];
    if ($filters['warehouse_id']) { $stockScope.=' AND s.warehouse_id=?';$stockParams[]=$filters['warehouse_id']; }
    if ($filters['q']!=='') { $stockScope.=" AND LOCATE(?,CONCAT_WS(' ',p.code,p.name,p.brand))>0";$stockParams[]=$filters['q']; }
    $orderFilters=app_reporting_filters([],app_reporting_catalog()['R03']);
    $orderFilters['date_scope']='all_open';$orderFilters['warehouse_id']=$filters['warehouse_id'];
    $orderScope=app_reporting_sales_orders($pdo,$orderFilters,false,true);
    $ordersAvailable=isset($orderScope['sql'],$orderScope['params']);
    if (!$ordersAvailable) $warnings[]='El motor documental de órdenes no está disponible; el pendiente de órdenes queda N/D.';
    $orderPrefix=$ordersAvailable?trim($orderScope['sql']):"WITH selected_lines AS (SELECT NULL AS item_id,NULL AS warehouse_id,NULL AS status,NULL AS evidence,NULL AS item_quantity,NULL AS observed_qty WHERE 1=0)";
    $salesFilters=app_reporting_filters(['date_from'=>$filters['date_from'],'date_to'=>$filters['date_to']],app_reporting_catalog()['R01']);
    $salesScope=app_reporting_sales_net($pdo,$salesFilters,false,true);
    $salesAvailable=isset($salesScope['sql'],$salesScope['params']);
    if ($salesAvailable) {
        $salesPrefix=', '.preg_replace('/^WITH\s+/i','',trim($salesScope['sql']));
        $salesParams=$salesScope['params'];
        $salesDataset="SELECT l.item_id AS product_id,NULLIF(h.warehouse_id,0) AS warehouse_id,l.item_quantity AS quantity,c.classification
            FROM classified c JOIN tbl_invoice h ON c.doc_type='invoice' AND h.id=c.id JOIN tbl_invoice_detail l ON l.invoice_id=h.id
            WHERE c.classification NOT IN ('Anulado o cancelado','Anticipo excluido')
            UNION ALL SELECT l.item_id,NULLIF(h.warehouse_id,0),l.item_quantity,c.classification
            FROM classified c JOIN tbl_receipt h ON c.doc_type='receipt' AND h.id=c.id JOIN tbl_receipt_detail l ON l.receipt_id=h.id
            WHERE c.classification<>'Anulado o cancelado'";
    } else {
        $salesPrefix='';$salesParams=[];
        $salesDataset="SELECT NULL AS product_id,NULL AS warehouse_id,NULL AS quantity,NULL AS classification WHERE 1=0";
        $warnings[]='La fuente fiscal de R01 no está disponible; el volumen facturado permanece N/D.';
    }
    $purchasesAvailable=app_can('purchases.view');$purchaseParams=[];
    if ($purchasesAvailable) {
        $purchaseFilters=app_reporting_filters([],app_reporting_catalog()['R16']);$purchaseFilters['date_scope']='all_open';
        $purchaseScope=app_reporting_purchase_orders($pdo,$purchaseFilters,false,true);
        $purchasePrefix=', '.preg_replace('/^WITH\s+/i','',trim($purchaseScope['sql']));$purchaseParams=$purchaseScope['params'];
    } else {
        $purchasePrefix=", filtered AS (SELECT NULL AS item_id,NULL AS ordered,NULL AS observed_received,NULL AS evidence WHERE 1=0)";
        $warnings[]='El pendiente de compras requiere permiso de consulta de compras y permanece N/D.';
    }
    $params=[...($ordersAvailable?$orderScope['params']:[]),...$salesParams,...$purchaseParams,...$params,...$stockParams,...$stockParams,...$stockParams,...$stockParams,...($filters['warehouse_id']?[]:($filters['q']!==''?[$filters['q']]:[]))];
    $orderOnlyScope=str_replace('s.warehouse_id','op.warehouse_id',$stockScope);
    $purchaseOnlyScope=$filters['warehouse_id']?'1=0':'1=1';
    if (!$filters['warehouse_id'] && $filters['q']!=='') $purchaseOnlyScope.=" AND LOCATE(?,CONCAT_WS(' ',p.code,p.name,p.brand))>0";
    $salesOnlyScope=str_replace('s.warehouse_id','sp.warehouse_id',$stockScope);
    $returnsOnlyScope=str_replace('s.warehouse_id','rp.warehouse_id',$stockScope);
    $returnsDataset=$salesAvailable?"SELECT c.id,c.classification,n.warehouse_id,l.item_id AS product_id,
            COUNT(*) AS line_count,SUM(l.item_quantity) AS quantity,
            SUM(l.item_quantity IS NULL OR l.item_quantity<=0) AS bad_lines
        FROM classified c JOIN tbl_credit_note n ON c.doc_type='credit_note' AND n.id=c.id
        JOIN tbl_credit_note_detail l ON l.credit_note_id=n.id
        WHERE n.reason IN ('DEVOLUCION_TOTAL','DEVOLUCION_ITEM') AND n.status IN (1,3)
        GROUP BY c.id,c.classification,n.warehouse_id,l.item_id":"SELECT NULL AS id,NULL AS classification,NULL AS warehouse_id,NULL AS product_id,NULL AS line_count,NULL AS quantity,NULL AS bad_lines WHERE 1=0";
    $cte=$orderPrefix.$salesPrefix.$purchasePrefix.", sales_lines AS ({$salesDataset}), sales_positions AS (
        SELECT product_id,warehouse_id,
            SUM(CASE WHEN classification='Base ERP conciliada' AND quantity>0 THEN quantity ELSE 0 END) AS sales_qty,
            SUM(classification='Base ERP conciliada' AND quantity>0) AS valid_sales_lines,
            SUM(classification<>'Base ERP conciliada' OR quantity IS NULL OR quantity<=0) AS unverified_sales_lines
        FROM sales_lines WHERE product_id>0 GROUP BY product_id,warehouse_id),
        return_lines AS ({$returnsDataset}), return_movements AS (
            SELECT m.source_id,m.product_id,COUNT(*) AS movement_count,SUM(m.quantity) AS quantity,
                MIN(m.warehouse_id) AS warehouse_min,MAX(m.warehouse_id) AS warehouse_max,
                SUM(m.type<>4 OR m.quantity<=0) AS bad_movements
            FROM tbl_warehouse_movement m JOIN (SELECT DISTINCT id FROM return_lines) notes ON notes.id=m.source_id
            WHERE m.source_type='credit_note' GROUP BY m.source_id,m.product_id),
        orphan_return_movements AS (SELECT m.source_id,COUNT(*) AS movement_count
            FROM tbl_warehouse_movement m JOIN (SELECT DISTINCT id FROM return_lines) notes ON notes.id=m.source_id
            WHERE m.source_type='credit_note' AND NOT EXISTS (SELECT 1 FROM return_lines r WHERE r.id=m.source_id AND r.product_id=m.product_id)
            GROUP BY m.source_id),
        return_positions AS (SELECT r.product_id,NULLIF(r.warehouse_id,0) AS warehouse_id,
            SUM(CASE WHEN r.classification='Base ERP conciliada' AND r.line_count=1 AND r.bad_lines=0
                AND m.movement_count=1 AND m.bad_movements=0 AND m.warehouse_min=r.warehouse_id AND m.warehouse_max=r.warehouse_id
                AND COALESCE(o.movement_count,0)=0 AND ABS(m.quantity-r.quantity)<0.000001 THEN r.quantity ELSE 0 END) AS returns_qty,
            SUM(CASE WHEN r.classification='Base ERP conciliada' AND r.line_count=1 AND r.bad_lines=0
                AND m.movement_count=1 AND m.bad_movements=0 AND m.warehouse_min=r.warehouse_id AND m.warehouse_max=r.warehouse_id
                AND COALESCE(o.movement_count,0)=0 AND ABS(m.quantity-r.quantity)<0.000001 THEN 0 ELSE 1 END) AS unverified_returns
            FROM return_lines r LEFT JOIN return_movements m ON m.source_id=r.id AND m.product_id=r.product_id
            LEFT JOIN orphan_return_movements o ON o.source_id=r.id
            WHERE r.product_id>0 GROUP BY r.product_id,NULLIF(r.warehouse_id,0)),
        purchase_positions AS (SELECT item_id AS product_id,
        SUM(CASE WHEN evidence='Sin inconsistencias detectadas' THEN GREATEST(ordered-observed_received,0) ELSE 0 END) AS pending_purchases,
        SUM(evidence<>'Sin inconsistencias detectadas') AS uncertain_purchase_lines
        FROM filtered WHERE item_id>0 AND (evidence<>'Sin inconsistencias detectadas' OR ordered>observed_received+0.000001)
        GROUP BY item_id),
        order_positions AS (SELECT item_id AS product_id,warehouse_id,
        SUM(CASE WHEN evidence='Sin inconsistencias detectadas' THEN GREATEST(item_quantity-observed_qty,0) ELSE 0 END) AS pending_orders,
        SUM(evidence<>'Sin inconsistencias detectadas') AS uncertain_order_lines
        FROM selected_lines WHERE status IN ('Pendiente','Confirmada','Atendida') AND item_id>0 AND warehouse_id>0
          AND (evidence<>'Sin inconsistencias detectadas' OR item_quantity>observed_qty+0.000001)
        GROUP BY item_id,warehouse_id),
        demand AS (SELECT d.product_id,d.warehouse_id,COALESCE(NULLIF(TRIM(d.channel),''),'') AS channel_key,
        COUNT(*) AS observations,SUM(d.requested_qty) AS requested,SUM(d.shortage_qty) AS shortage,
        SUM(d.shortage_qty>0) AS shortage_events {$scope}
        GROUP BY d.product_id,d.warehouse_id,COALESCE(NULLIF(TRIM(d.channel),''),'')),
        positions AS (SELECT d.product_id,d.warehouse_id,d.channel_key,d.observations,d.requested,d.shortage,d.shortage_events FROM demand d
        UNION ALL SELECT s.product_id,s.warehouse_id,'' AS channel_key,0 AS observations,NULL AS requested,NULL AS shortage,0 AS shortage_events
        FROM tbl_warehouse_stock s JOIN tbl_product p ON p.id=s.product_id WHERE {$stockScope}
          AND NOT EXISTS (SELECT 1 FROM demand d WHERE d.product_id=s.product_id AND d.warehouse_id=s.warehouse_id)
        UNION ALL SELECT op.product_id,op.warehouse_id,'' AS channel_key,0 AS observations,NULL AS requested,NULL AS shortage,0 AS shortage_events
        FROM order_positions op JOIN tbl_product p ON p.id=op.product_id WHERE {$orderOnlyScope}
          AND NOT EXISTS (SELECT 1 FROM demand d WHERE d.product_id=op.product_id AND d.warehouse_id=op.warehouse_id)
          AND NOT EXISTS (SELECT 1 FROM tbl_warehouse_stock s WHERE s.product_id=op.product_id AND s.warehouse_id=op.warehouse_id)
        UNION ALL SELECT sp.product_id,sp.warehouse_id,'' AS channel_key,0 AS observations,NULL AS requested,NULL AS shortage,0 AS shortage_events
        FROM sales_positions sp JOIN tbl_product p ON p.id=sp.product_id WHERE {$salesOnlyScope}
          AND NOT EXISTS (SELECT 1 FROM demand d WHERE d.product_id=sp.product_id AND d.warehouse_id <=> sp.warehouse_id)
          AND NOT EXISTS (SELECT 1 FROM tbl_warehouse_stock s WHERE s.product_id=sp.product_id AND s.warehouse_id <=> sp.warehouse_id)
          AND NOT EXISTS (SELECT 1 FROM order_positions op WHERE op.product_id=sp.product_id AND op.warehouse_id <=> sp.warehouse_id)
        UNION ALL SELECT rp.product_id,rp.warehouse_id,'' AS channel_key,0 AS observations,NULL AS requested,NULL AS shortage,0 AS shortage_events
        FROM return_positions rp JOIN tbl_product p ON p.id=rp.product_id WHERE {$returnsOnlyScope}
          AND NOT EXISTS (SELECT 1 FROM demand d WHERE d.product_id=rp.product_id AND d.warehouse_id <=> rp.warehouse_id)
          AND NOT EXISTS (SELECT 1 FROM tbl_warehouse_stock s WHERE s.product_id=rp.product_id AND s.warehouse_id <=> rp.warehouse_id)
          AND NOT EXISTS (SELECT 1 FROM order_positions op WHERE op.product_id=rp.product_id AND op.warehouse_id <=> rp.warehouse_id)
          AND NOT EXISTS (SELECT 1 FROM sales_positions sp WHERE sp.product_id=rp.product_id AND sp.warehouse_id <=> rp.warehouse_id)
        UNION ALL SELECT pp.product_id,NULL AS warehouse_id,'' AS channel_key,0 AS observations,NULL AS requested,NULL AS shortage,0 AS shortage_events
        FROM purchase_positions pp JOIN tbl_product p ON p.id=pp.product_id WHERE {$purchaseOnlyScope}
          AND NOT EXISTS (SELECT 1 FROM demand d WHERE d.product_id=pp.product_id)
          AND NOT EXISTS (SELECT 1 FROM tbl_warehouse_stock s WHERE s.product_id=pp.product_id)
          AND NOT EXISTS (SELECT 1 FROM order_positions op WHERE op.product_id=pp.product_id)
          AND NOT EXISTS (SELECT 1 FROM sales_positions sp WHERE sp.product_id=pp.product_id)
          AND NOT EXISTS (SELECT 1 FROM return_positions rp WHERE rp.product_id=pp.product_id)),
        result AS (SELECT positions.*,p.code AS product_code,p.name AS product_name,p.brand,p.unit_value AS unit,
            CASE WHEN positions.warehouse_id IS NULL THEN 'Sin almacén de destino' WHEN w.id IS NULL THEN 'Almacén no reconocido' ELSE w.name END AS warehouse,w.id AS warehouse_exists,
            s.quantity AS stock,s.reserved_quantity AS reserved,s.quantity-s.reserved_quantity AS available,
            COALESCE(op.pending_orders,0) AS order_pending_raw,COALESCE(op.uncertain_order_lines,0) AS uncertain_order_lines,
            COALESCE(pp.pending_purchases,0) AS purchase_pending_raw,COALESCE(pp.uncertain_purchase_lines,0) AS uncertain_purchase_lines,
            sp.sales_qty AS sales_raw,sp.valid_sales_lines,sp.unverified_sales_lines,
            rp.returns_qty,rp.unverified_returns
        FROM positions JOIN tbl_product p ON p.id=positions.product_id LEFT JOIN tbl_warehouse w ON w.id=positions.warehouse_id
        LEFT JOIN tbl_warehouse_stock s ON s.product_id=positions.product_id AND s.warehouse_id=positions.warehouse_id
        LEFT JOIN order_positions op ON op.product_id=positions.product_id AND op.warehouse_id=positions.warehouse_id
        LEFT JOIN purchase_positions pp ON pp.product_id=positions.product_id
        LEFT JOIN sales_positions sp ON sp.product_id=positions.product_id AND sp.warehouse_id <=> positions.warehouse_id
        LEFT JOIN return_positions rp ON rp.product_id=positions.product_id AND rp.warehouse_id <=> positions.warehouse_id) ";
    $q=$pdo->prepare($cte.'SELECT COUNT(*) AS total,COUNT(DISTINCT product_id,COALESCE(warehouse_id,0)) AS positions,
        COALESCE(SUM(observations),0) AS observations,COALESCE(SUM(shortage_events),0) AS shortage_events FROM result');
    $q->execute($params);$stats=$q->fetch(PDO::FETCH_ASSOC);$total=(int)$stats['total'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='shortage'?'shortage DESC,product_id,warehouse_id,channel_key':'product_code,product_id,warehouse_id,channel_key';
    $q=$pdo->prepare($cte."SELECT * FROM result ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['channel']=$row['channel_key']!==''?$row['channel_key']:'Sin canal registrado';
        $row['coverage']=null;
        $row['sales']=$salesAvailable && (int)($row['valid_sales_lines']??0)>0?$row['sales_raw']:null;
        $row['returns']=$salesAvailable && $row['unverified_returns']!==null && !(int)$row['unverified_returns']?$row['returns_qty']:null;
        if (!$salesAvailable || $row['valid_sales_lines']===null) $row['unverified_sales_lines']=null;
        $row['sales_view']=$salesAvailable?'Ver comprobantes del SKU':'Fuente fiscal no disponible';
        $row['open_purchases']=$purchasesAvailable && !(int)$row['uncertain_purchase_lines']?$row['purchase_pending_raw']:null;
        if (!$purchasesAvailable) $row['uncertain_purchase_lines']=null;
        $row['purchases_view']=$purchasesAvailable?'Ver órdenes de compra del SKU':'Sin permiso de compras';
        $row['pending_orders']=$ordersAvailable && $row['warehouse_id']!==null && !(int)$row['uncertain_order_lines']?$row['order_pending_raw']:null;
        if (!$ordersAvailable || $row['warehouse_id']===null) $row['uncertain_order_lines']=null;
        $row['orders_view']=$row['warehouse_id']===null?'Sin almacén asignado':($ordersAvailable?'Ver órdenes del SKU y almacén':'Fuente no disponible');
        $row['movements_view']=$row['warehouse_id']===null?'Sin almacén asignado':($row['warehouse_exists']===null?'Almacén no reconocido':'Ver Kardex del SKU y almacén');
        $row['demand_view']=(int)$row['observations']?'Ver demanda del SKU y almacén':'Sin observaciones';
        if (!$export) {
            $row['product_code_path']='/views/productos/registro-producto?'.http_build_query(['record_id'=>(int)$row['product_id']]);
            if ((int)$row['observations']) $row['demand_view_path']='/views/reportes/analisis?'.http_build_query([
                'report'=>'R11','linked'=>'1','date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],
                'product_id'=>(int)$row['product_id'],'warehouse_id'=>(int)$row['warehouse_id']]);
            if ($ordersAvailable && $row['warehouse_id']!==null) $row['orders_view_path']='/views/reportes/analisis?'.http_build_query([
                'report'=>'R03','linked'=>'1','date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],
                'date_scope'=>'all_open','product_id'=>(int)$row['product_id'],'warehouse_id'=>(int)$row['warehouse_id']]);
            if ($row['warehouse_id']!==null && $row['warehouse_exists']!==null) $row['movements_view_path']='/views/reportes/analisis?'.http_build_query([
                'report'=>'R09','linked'=>'1','date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],
                'product_id'=>(int)$row['product_id'],'warehouse_id'=>(int)$row['warehouse_id']]);
            if ($purchasesAvailable) $row['purchases_view_path']='/views/reportes/analisis?'.http_build_query([
                'report'=>'R16','linked'=>'1','date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],
                'date_scope'=>'all_open','product_id'=>(int)$row['product_id']]);
            if ($salesAvailable && ($row['warehouse_id']===null || $row['warehouse_exists']!==null)) {
                $salesLink=['report'=>'R01','linked'=>'1','date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],'product_id'=>(int)$row['product_id']];
                if ($row['warehouse_id']!==null) $salesLink['warehouse_id']=(int)$row['warehouse_id'];
                $row['sales_view_path']='/views/reportes/analisis?'.http_build_query($salesLink);
            } elseif ($salesAvailable) $row['sales_view']='Almacén no reconocido';
        }
        unset($row['channel_key'],$row['shortage_events'],$row['order_pending_raw'],$row['purchase_pending_raw'],$row['sales_raw'],$row['returns_qty'],$row['valid_sales_lines'],$row['warehouse_exists']);
    }
    unset($row);
    $result['rows']=$rows;
    $result['warnings']=$warnings;
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,
        'state'=>$total?'PARTIAL_COVERAGE':($ordersAvailable && $salesAvailable?'NO_DATA':'NOT_COMPUTABLE')];
    $observations=(int)$stats['observations'];$shortageEvents=(int)$stats['shortage_events'];
    $result['kpis']=[['label'=>'Posiciones o SKU sin destino','value'=>$total?(int)$stats['positions']:null,'unit'=>'posiciones','sample_size'=>$total],
        ['label'=>'Demandas observadas','value'=>$observations?:null,'unit'=>'eventos','sample_size'=>$observations],
        ['label'=>'Demandas con faltante','value'=>$observations?$shortageEvents:null,'unit'=>'eventos','sample_size'=>$observations]];
    if (!$export && $observations) {
        $q=$pdo->prepare($cte."SELECT CASE WHEN channel_key='' THEN 'Sin canal registrado' ELSE channel_key END AS label,
            SUM(shortage_events) AS value FROM demand GROUP BY channel_key HAVING SUM(shortage_events)>0 ORDER BY value DESC,channel_key LIMIT 10");
        $q->execute($params);$series=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($series) $result['charts'][]=['title'=>'Observaciones con faltante por canal','unit'=>'eventos','series'=>$series];
    }
    return $result;
}
