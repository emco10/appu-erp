<?php

require_once __DIR__.'/delivery-declarations.php';

/** R21 reuses R03's reconciliation; references below are evidence to inspect, not a second quantity calculation. */
function app_reporting_delivery_balances(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('sales.view') || !app_can('logistics.view')) {
        throw new AppReportingPermissionException('Se requieren permisos de ventas y logística.');
    }
    $result = app_reporting_sales_orders($pdo, $filters, $export);
    $result['columns'][] = ['key'=>'applications', 'label'=>'Aplicaciones de salida registradas'];
    $result['warnings'][] = 'Las referencias muestran aplicaciones activas y revertidas, no prueban por sí solas la recepción del cliente. La salida y el saldo se concilian con la misma regla del seguimiento de órdenes.';
    if (($filters['breakdown'] ?? '')==='delay' && !$export && $result['meta']['total_rows']) {
        app_reporting_delivery_delay_chart($pdo,$filters,$result);
    }
    if (!empty($filters['product_id'])) {
        $result['warnings'][]='Con filtro de artículo, los estados y KPI de órdenes conservan la clasificación de la orden completa; el detalle y las cantidades se limitan al artículo seleccionado.';
        if (!$export && $result['meta']['total_rows']) {
            if (($filters['breakdown'] ?? '')==='channel') app_reporting_delivery_channel_charts($pdo,$filters,$result);
            elseif (($filters['breakdown'] ?? '')!=='delay') app_reporting_delivery_customer_charts($pdo,$filters,$result);
        }
    } else {
        if (($filters['breakdown'] ?? '')!=='delay') $result['warnings'][]='Para comparar cantidades por cliente o canal, indica un artículo; no se suman cantidades de SKU diferentes.';
    }
    if (($filters['grain'] ?? '') === 'application') {
        return app_reporting_delivery_applications($pdo, $filters, $export, $result);
    }
    app_reporting_declaration_detail($pdo,$result);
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

/** Counts orders, not lines, and uses the current mutable commitment rather than historical OTIF. */
function app_reporting_delivery_delay_chart(PDO $pdo, array $filters, array &$result): void
{
    $scope=app_reporting_sales_orders($pdo,$filters,false,true);
    if (!isset($scope['sql'],$scope['params'])) return;
    $query=$pdo->prepare($scope['sql']."SELECT
        SUM(overdue=1 AND DATEDIFF(CURDATE(),delivery_date) BETWEEN 1 AND 7) AS days_1_7,
        SUM(overdue=1 AND DATEDIFF(CURDATE(),delivery_date) BETWEEN 8 AND 30) AS days_8_30,
        SUM(overdue=1 AND DATEDIFF(CURDATE(),delivery_date)>=31) AS days_31_plus
        FROM selected_orders");
    $query->execute($scope['params']);$counts=$query->fetch();
    $series=[];
    foreach ([['1_7','1 a 7 días','days_1_7'],['8_30','8 a 30 días','days_8_30'],['31_plus','31 días o más','days_31_plus']] as [$value,$label,$key]) {
        $series[]=['label'=>$label,'value'=>(int)$counts[$key],'filter'=>['delay_bucket'=>$value]];
    }
    $result['charts']=[['title'=>'Órdenes vencidas por días de atraso actual','unit'=>'órdenes','series'=>$series]];
    $result['warnings'][]='Atraso actual: órdenes confirmadas con saldo verificable y fecha de compromiso actual anterior a hoy en Lima. El compromiso puede cambiar; este gráfico no mide OTIF ni acredita recepción.';
}

/** The same SKU is required to avoid adding incomparable quantities. */
function app_reporting_delivery_customer_charts(PDO $pdo, array $filters, array &$result): void
{
    $scope=app_reporting_sales_orders($pdo,$filters,false,true);
    if (!isset($scope['sql'],$scope['params'])) return;
    $query=$pdo->prepare($scope['sql']."SELECT customer_id,MAX(customer_name) AS customer_name,
        SUM(item_quantity) AS requested,SUM(observed_qty) AS shipped,COUNT(*) AS line_count
        FROM selected_lines WHERE evidence='Sin inconsistencias detectadas' AND status<>'Anulada' AND customer_id>0
        GROUP BY customer_id ORDER BY requested DESC,customer_id LIMIT 10");
    $query->execute($scope['params']);$customers=$query->fetchAll();
    if (!$customers) {
        $result['warnings'][]='No hay líneas conciliadas con cliente identificado para comparar cantidades.';
        return;
    }
    $requested=[];$shipped=[];$maximum=1;
    foreach ($customers as $customer) {
        $maximum=max($maximum,(float)$customer['requested'],(float)$customer['shipped']);
        $label=(trim((string)$customer['customer_name']) ?: 'Cliente').' (#'.$customer['customer_id'].')';
        $filter=['customer_id'=>(int)$customer['customer_id']];
        $requested[]=['label'=>$label,'value'=>(float)$customer['requested'],'filter'=>$filter];
        $shipped[]=['label'=>$label,'value'=>(float)$customer['shipped'],'filter'=>$filter];
    }
    $result['charts']=[
        ['title'=>'Solicitado por cliente: artículo seleccionado','unit'=>'cantidad del artículo','maximum'=>$maximum,'series'=>$requested],
        ['title'=>'Salida física verificada por cliente: artículo seleccionado','unit'=>'cantidad del artículo','maximum'=>$maximum,'series'=>$shipped],
    ];
    $result['warnings'][]='Comparación de hasta 10 clientes con líneas conciliadas; excluye órdenes anuladas, clientes no identificados y líneas sin evidencia suficiente. El gráfico no acredita recepción por el cliente.';
}

/** Use only the channel recorded on the order; missing values form their own group. */
function app_reporting_delivery_channel_charts(PDO $pdo, array $filters, array &$result): void
{
    $scope=app_reporting_sales_orders($pdo,$filters,false,true);
    if (!isset($scope['sql'],$scope['params'])) return;
    $query=$pdo->prepare($scope['sql']."SELECT COALESCE(NULLIF(TRIM(cv.field_value),''),'') AS channel,
        SUM(l.item_quantity) AS requested,SUM(l.observed_qty) AS shipped
        FROM selected_lines l
        LEFT JOIN tbl_custom_field_definition cd ON cd.entity='sales_order' AND cd.field_key='canal_venta'
        LEFT JOIN tbl_custom_field_value cv ON cv.field_definition_id=cd.id AND cv.entity='sales_order' AND cv.record_id=l.order_id
        WHERE l.evidence='Sin inconsistencias detectadas' AND l.status<>'Anulada'
        GROUP BY COALESCE(NULLIF(TRIM(cv.field_value),''),'') ORDER BY requested DESC,channel LIMIT 10");
    $query->execute($scope['params']);$channels=$query->fetchAll();
    if (!$channels) {
        $result['warnings'][]='No hay líneas conciliadas para comparar cantidades por canal.';
        return;
    }
    $requested=[];$shipped=[];$maximum=1;$unfilterable=false;
    foreach ($channels as $channel) {
        $code=(string)$channel['channel'];
        $maximum=max($maximum,(float)$channel['requested'],(float)$channel['shipped']);
        $point=['label'=>$code===''?'Sin asignar':'Canal: '.$code];
        if ($code==='' || (mb_strlen($code)<=100 && !preg_match('/[[:cntrl:]]/',$code))) {
            $point['filter']=['channel_presence'=>$code===''?'unassigned':'assigned','channel'=>$code];
        } else $unfilterable=true;
        $requested[]=array_merge($point,['value'=>(float)$channel['requested']]);
        $shipped[]=array_merge($point,['value'=>(float)$channel['shipped']]);
    }
    $result['charts']=[
        ['title'=>'Solicitado por canal: artículo seleccionado','unit'=>'cantidad del artículo','maximum'=>$maximum,'series'=>$requested],
        ['title'=>'Salida física verificada por canal: artículo seleccionado','unit'=>'cantidad del artículo','maximum'=>$maximum,'series'=>$shipped],
    ];
    $result['warnings'][]='Comparación de hasta 10 canales registrados actualmente en la orden, incluido Sin asignar; el valor puede haber cambiado. Excluye órdenes anuladas y líneas sin evidencia suficiente. No acredita recepción por el cliente.';
    if ($unfilterable) $result['warnings'][]='Algún código de canal histórico no admite navegación directa por su longitud o caracteres; consulta esas órdenes desde la tabla.';
}

/** One row per line and recorded application; an unlinked line remains visible once. */
function app_reporting_delivery_applications(PDO $pdo, array $filters, bool $export, array $result): array
{
    $result['columns'][]=['key'=>'application_document','label'=>'Documento de aplicación'];
    $result['columns'][]=['key'=>'application_status','label'=>'Estado de aplicación'];
    $result['columns'][]=['key'=>'application_quantity','label'=>'Cantidad aplicada','numeric'=>true];
    $result['columns'][]=['key'=>'application_date','label'=>'Registro de aplicación'];
    $result['warnings'][]='El solicitado, la salida y el saldo se repiten en cada aplicación de una misma línea; no los sumes entre filas. La cantidad aplicada es una referencia registrada y puede carecer de movimiento físico concordante.';
    if (!$result['meta']['total_rows']) return $result;
    $scope=app_reporting_sales_orders($pdo,$filters,false,true);
    if (!isset($scope['sql'],$scope['params'])) return $result;
    $cte=$scope['sql'].', related AS (
        SELECT l.line_id AS order_line_id,a.id,a.target_type,a.target_id,a.quantity,a.status,a.created_at
        FROM selected_lines l JOIN tbl_document_line_application a ON a.source_type=\'sales_order\'
            AND a.source_id=l.order_id AND a.source_line_id=l.line_id AND a.stage=\'FULFILLMENT\'
        UNION
        SELECT l.line_id,a.id,a.target_type,a.target_id,a.quantity,a.status,a.created_at
        FROM selected_lines l JOIN tbl_document_line_application bill ON bill.source_type=\'sales_order\'
            AND bill.source_id=l.order_id AND bill.source_line_id=l.line_id AND bill.target_type=\'invoice\'
            AND bill.stage=\'BILLING\' AND bill.status=\'ACTIVE\'
        JOIN tbl_invoice i ON i.id=bill.target_id AND i.sales_order_id=l.order_id AND i.document_subtype=\'RESERVE\'
        JOIN tbl_invoice_detail il ON il.id=bill.target_line_id AND il.invoice_id=i.id AND il.item_id=l.item_id
        JOIN tbl_document_line_application a ON a.source_type=\'invoice\' AND a.source_id=i.id
            AND a.source_line_id=il.id AND a.stage=\'FULFILLMENT\'
    ) ';
    $count=$pdo->prepare($cte.'SELECT COUNT(*) FROM selected_lines l LEFT JOIN related r ON r.order_line_id=l.line_id');
    $count->execute($scope['params']);$total=(int)$count->fetchColumn();
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $sort=$filters['sort']==='oldest'?'l.issue_date,l.order_id,l.line_id,r.created_at,r.id':'l.issue_date DESC,l.order_id DESC,l.line_id,r.created_at,r.id';
    $inventory=app_can('inventory.view');
    $stock=$inventory?',s.quantity-s.reserved_quantity AS available':'';
    $stockJoin=$inventory?' LEFT JOIN tbl_warehouse_stock s ON s.warehouse_id=l.warehouse_id AND s.product_id=l.item_id':'';
    $query=$pdo->prepare($cte."SELECT l.*,w.name AS warehouse{$stock},r.target_type,r.target_id,r.quantity AS application_quantity,
        r.status AS raw_application_status,r.created_at AS application_date,g.number AS guide_number,
        i.series AS invoice_series,i.number AS invoice_number,b.series AS receipt_series,b.number AS receipt_number
        FROM selected_lines l LEFT JOIN related r ON r.order_line_id=l.line_id
        LEFT JOIN tbl_warehouse w ON w.id=l.warehouse_id{$stockJoin}
        LEFT JOIN tbl_remission_guide g ON r.target_type='remission_guide' AND g.id=r.target_id
        LEFT JOIN tbl_invoice i ON r.target_type='invoice' AND i.id=r.target_id
        LEFT JOIN tbl_receipt b ON r.target_type='receipt' AND b.id=r.target_id
        ORDER BY {$sort} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $query->execute($scope['params']);$rows=$query->fetchAll();
    foreach ($rows as &$row) {
        $row=app_reporting_sales_order_row($row);
        $row['application_document']=match ($row['target_type']) {
            null=>'Sin aplicación registrada',
            'remission_guide'=>$row['guide_number'] ? 'Guía '.$row['guide_number'] : 'Guía no encontrada #'.$row['target_id'],
            'invoice'=>$row['invoice_number'] ? 'Factura '.$row['invoice_series'].'-'.$row['invoice_number'] : 'Factura no encontrada #'.$row['target_id'],
            'receipt'=>$row['receipt_number'] ? 'Boleta '.$row['receipt_series'].'-'.$row['receipt_number'] : 'Boleta no encontrada #'.$row['target_id'],
            default=>'Documento no reconocido #'.$row['target_id'],
        };
        $row['application_status']=match ($row['raw_application_status']) {
            null=>null,'ACTIVE'=>'Activa','REVERSED'=>'Revertida',default=>'Estado desconocido',
        };
        $targetExists=match ($row['target_type']) {
            'remission_guide'=>(bool)$row['guide_number'], 'invoice'=>(bool)$row['invoice_number'],
            'receipt'=>(bool)$row['receipt_number'], default=>false,
        };
        if ($targetExists) {
            $row['application_document_path']='/views/trazabilidad/flujo?'.http_build_query([
                'type'=>$row['target_type'],'id'=>$row['target_id'],
            ]);
        }
        unset($row['raw_application_status']);
    }
    unset($row);
    $result['rows']=$rows;
    $result['meta']['page']=$page;$result['meta']['page_size']=$size;$result['meta']['total_rows']=$total;
    return $result;
}
