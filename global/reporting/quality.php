<?php

require_once __DIR__ . '/quality-rules.php';
require_once __DIR__ . '/quality-tracking.php';
require_once __DIR__ . '/../currency.php';

function app_reporting_quality_movement_dataset(): string
{
    $sources = array_intersect_key(app_document_flow_visible_catalog(), array_flip([
        'invoice', 'receipt', 'credit_note', 'remission_guide', 'goods_receipt', 'landed_cost',
    ]));
    $sources['inventory_document'] = ['table' => 'tbl_inventory_document'];
    $sources['warehouse_transfer'] = ['table' => 'tbl_inventory_transfer'];
    $cases = [];
    $scope = [];
    foreach ($sources as $type => $entry) {
        $scope[] = "'{$type}'";
        $cases[] = "WHEN m.source_type='{$type}' AND NOT EXISTS (
            SELECT 1 FROM {$entry['table']} d WHERE d.id=m.source_id
        ) THEN 'La referencia registrada no resuelve a un documento.'";
    }
    $allowedTypes = implode(',', $scope);
    $cases = implode(' ', $cases);
    $requiredTypes = implode(',', [
        STOCK_MOVEMENT_SALE, STOCK_MOVEMENT_CUSTOMER_RETURN, STOCK_MOVEMENT_DOCUMENT_REVERSAL,
        STOCK_MOVEMENT_TRANSFER_OUT, STOCK_MOVEMENT_TRANSFER_IN, STOCK_MOVEMENT_COST_ADJUSTMENT, STOCK_MOVEMENT_ISSUE,
    ]);
    return "SELECT 'Movimiento' AS entity,m.id AS entity_id,m.warehouse_id AS scope_id,
        CASE WHEN m.source_type IS NULL OR m.source_type='' THEN 'El movimiento no tiene tipo documental.'
             {$cases} END AS detail
        FROM tbl_warehouse_movement m
        WHERE m.type IN ({$requiredTypes})
          AND ((m.source_type IS NULL OR m.source_type='') OR m.source_type IN ({$allowedTypes}))";
}

function app_reporting_quality_line_dataset(bool $overapplied): array
{
    $catalog = array_intersect_key(app_document_flow_visible_catalog(), array_flip([
        'quotation', 'sales_order', 'remission_guide', 'invoice', 'receipt', 'order', 'purchase', 'goods_receipt',
    ]));
    if (!$catalog) {
        return ['', '', []];
    }
    $types = app_document_flow_storage_types($catalog);
    $placeholders = implode(',', array_fill(0, count($types), '?'));
    $cte = app_reporting_flow_cte($catalog, [
        "f.source_type IN ({$placeholders})", "f.target_type IN ({$placeholders})",
    ], true);
    $excess = "'Cantidad superior al destino','Cantidad superior al origen','Cantidad acumulada superior al destino'";
    if ($overapplied) {
        // Prove overapplication only where both endpoints have the comparable quantity and scope.
        $scope = "'Verificada',{$excess}";
        $failure = "integrity IN ({$excess})";
    } else {
        $scope = "'Verificada',{$excess},'Documento ausente','Línea ausente o ajena','Etapa incompatible',
            'Aplicación inválida','Reversión sin fecha','Reversión anterior a la aplicación',
            'Aplicación activa con fecha de reversión','Aplicación activa sobre documento cerrado','Artículos incompatibles'";
        $failure = "integrity NOT IN ('Verificada',{$excess})";
    }
    return [
        $cte,
        "SELECT 'Aplicación documental' AS entity,id AS entity_id,NULL AS scope_id,
         CASE WHEN {$failure} THEN integrity END AS detail FROM verified WHERE integrity IN ({$scope})",
        [...$types,...$types],
    ];
}

function app_reporting_quality_dataset(string $rule): array
{
    if ($rule === 'line_integrity' || $rule === 'overapplied') {
        return app_reporting_quality_line_dataset($rule === 'overapplied');
    }
    $currentCurrency = app_currency_sql('n.currency');
    $invoiceCurrency = app_currency_sql('i.currency');
    $receiptCurrency = app_currency_sql('r.currency');
    $dataset = match ($rule) {
        'stock_total' => "SELECT 'Artículo' AS entity,p.id AS entity_id,NULL AS scope_id,
            CASE WHEN p.stock_quantity<>COALESCE(SUM(s.quantity),0)
                THEN 'El total del maestro difiere de la suma por almacenes.' END AS detail
            FROM tbl_product p LEFT JOIN tbl_warehouse_stock s ON s.product_id=p.id
            GROUP BY p.id,p.stock_quantity",
        'negative_stock' => "SELECT 'Existencia por almacén' AS entity,product_id AS entity_id,warehouse_id AS scope_id,
            CASE WHEN quantity<0 OR reserved_quantity<0 THEN 'Existe un saldo físico o reservado negativo.'
                 WHEN reserved_quantity>quantity THEN 'La reserva excede el saldo físico.' END AS detail
            FROM tbl_warehouse_stock",
        'stock_ledger' => "SELECT 'Existencia por almacén' AS entity,product_id AS entity_id,warehouse_id AS scope_id,
            CASE WHEN MAX(stock_qty) IS NULL THEN 'Hay movimientos sin saldo registrado en almacén.'
                 WHEN SUM(delta) IS NULL THEN 'Hay saldo físico sin movimientos registrados.'
                 WHEN MAX(stock_qty)<>SUM(delta) THEN CONCAT('Saldo vigente menos historial de movimientos: ',MAX(stock_qty)-SUM(delta)) END AS detail
            FROM (
                SELECT product_id,warehouse_id,quantity AS stock_qty,NULL AS delta FROM tbl_warehouse_stock
                UNION ALL
                SELECT product_id,warehouse_id,NULL,quantity FROM tbl_warehouse_movement
            ) positions GROUP BY product_id,warehouse_id
            HAVING SUM(delta) IS NOT NULL OR MAX(stock_qty)<>0",
        'movement_reference' => app_reporting_quality_movement_dataset(),
        'duplicate_code' => "SELECT 'Artículo' AS entity,id AS entity_id,NULL AS scope_id,
            CASE WHEN COUNT(*) OVER (PARTITION BY UPPER(TRIM(code)))>1
                 THEN 'Otro artículo tiene el mismo SKU normalizado.' END AS detail
            FROM tbl_product WHERE TRIM(code)<>''",
        'customer_required' => "SELECT 'Cliente' AS entity,client_id AS entity_id,NULL AS scope_id,
            CASE WHEN NOT(TRIM(ruc) REGEXP '^([0-9]{8}|[0-9]{11})$') OR TRIM(business_name)=''
                 THEN 'Falta un documento válido o el nombre del cliente.' END AS detail
            FROM tbl_customer WHERE NOT(ruc='' AND business_name='CONSUMIDOR FINAL')",
        'provider_required' => "SELECT 'Proveedor' AS entity,id AS entity_id,NULL AS scope_id,
            CASE WHEN TRIM(code)='' OR TRIM(business_name)=''
                 THEN 'Falta el código o la razón social del proveedor.' END AS detail FROM tbl_provider",
        'credit_currency' => "SELECT 'Nota de crédito' AS entity,n.id AS entity_id,NULL AS scope_id,
            CASE WHEN {$currentCurrency}<>COALESCE({$invoiceCurrency},{$receiptCurrency})
                   OR {$currentCurrency} NOT IN ('PEN','USD','EUR')
                 THEN 'La moneda no es compatible con el comprobante de origen.' END AS detail
            FROM tbl_credit_note n LEFT JOIN tbl_invoice i ON n.referenced_doc_type_id=1 AND n.referenced_doc_id=i.id
            LEFT JOIN tbl_receipt r ON n.referenced_doc_type_id=2 AND n.referenced_doc_id=r.id
            WHERE COALESCE(i.id,r.id) IS NOT NULL",
        'stock_reversal' => "SELECT IF(d.document_type='ENTRY','Entrada de inventario','Salida de inventario') AS entity,d.id AS entity_id,d.warehouse_id AS scope_id,
            CASE WHEN EXISTS (
                SELECT 1 FROM tbl_warehouse_movement m WHERE m.source_type='inventory_document' AND m.source_id=d.id
                GROUP BY m.product_id,m.warehouse_id
                HAVING SUM(m.quantity)<>0 OR SUM(m.inventory_value_delta)<>0
            ) THEN 'El documento anulado conserva un efecto neto en inventario.' END AS detail
            FROM tbl_inventory_document d WHERE d.status='Anulado'",
        'document_date' => "SELECT IF(document_type='ENTRY','Entrada de inventario','Salida de inventario') AS entity,id AS entity_id,warehouse_id AS scope_id,
            CASE WHEN YEAR(document_date)=0 OR MONTH(document_date)=0 OR DAYOFMONTH(document_date)=0
                      OR LAST_DAY(document_date) IS NULL OR DAYOFMONTH(document_date)>DAYOFMONTH(LAST_DAY(document_date))
                 THEN 'La fecha contable registrada no es una fecha de calendario válida.' END AS detail
            FROM tbl_inventory_document",
    };
    return ['', $dataset, []];
}

/** Count one rule using its own evaluated universe; shared with the executive dashboard. */
function app_reporting_quality_counts(PDO $pdo, string $cte, string $dataset, array $params): array
{
    if ($dataset==='') return ['universe'=>0,'exceptions'=>0];
    $query=$pdo->prepare($cte." SELECT COUNT(*) AS universe, COUNT(detail) AS exceptions FROM ({$dataset}) measurement");
    $query->execute($params);$stats=$query->fetch(PDO::FETCH_ASSOC);
    return ['universe'=>(int)$stats['universe'],'exceptions'=>(int)$stats['exceptions']];
}

function app_reporting_quality(PDO $pdo, array $filters, bool $export): array
{
    $rules = array_filter(app_reporting_quality_rules(), static fn (array $rule): bool => app_can($rule['permission']));
    if ($filters['rule'] !== '' && !isset($rules[$filters['rule']])) {
        throw new AppReportingPermissionException('No tienes permiso para revisar esta regla.');
    }
    $selected = $filters['rule'] ?: array_key_first($rules);
    $summary = $rows = $series = [];
    $page = 1;
    $size = $filters['page_size'];
    $checkedAt = $pdo->query('SELECT NOW()')->fetchColumn();
    $trackingAvailable = app_reporting_quality_tracking_available($pdo);
    $manage = $trackingAvailable && $selected !== null && app_can('reports.audit.manage');
    $fullScope = $trackingAvailable && $selected !== null && app_reporting_quality_full_scope($selected);

    foreach ($rules as $code => $rule) {
        [$cte, $dataset, $params] = app_reporting_quality_dataset($code);
        $stats=app_reporting_quality_counts($pdo,$cte,$dataset,$params);
        $universe=$stats['universe'];$exceptions=$stats['exceptions'];
        $summary[$code] = [
            'label' => $rule['label'], 'universe' => $universe, 'exceptions' => $exceptions,
            'conformity' => $universe === 0 ? null : round(100*($universe-$exceptions)/$universe, 2),
        ];
        if ($universe > 0) {
            $series[] = ['label' => $rule['label'], 'value' => $exceptions, 'filter' => ['rule' => $code]];
        }
        if ($code !== $selected || $exceptions === 0) {
            continue;
        }
        [$page, $size] = app_reporting_page($filters, $exceptions, $export);
        $direction = $filters['sort'] === 'highest' ? 'DESC' : 'ASC';
        $query = $pdo->prepare($cte . " SELECT entity,entity_id,scope_id,detail FROM ({$dataset}) measurement
            WHERE detail IS NOT NULL ORDER BY entity_id {$direction}, scope_id {$direction} LIMIT {$size} OFFSET " . (($page-1)*$size));
        $query->execute($params);
        $rows = $query->fetchAll();
        $cases = $trackingAvailable ? app_reporting_quality_cases($pdo, $code, $rows) : [];
        $states = app_reporting_quality_review_states();
        foreach ($rows as &$row) {
            if ($trackingAvailable) {
                $case = $cases[$row['entity_id'].':'.($row['scope_id'] ?? 0)] ?? null;
                $row['first_detected_at'] = $case['first_detected_at'] ?? null;
                $row['review_status'] = $case ? $states[$case['review_status']] : 'Sin registrar';
                $row['assigned_to'] = $case['assigned_to'] ?? null;
                if ($manage && !$export) {
                    $row['review_fields'] = ['status'=>$case['review_status'] ?? 'OPEN', 'version'=>$case['version'] ?? 0];
                }
            }
            if ($code==='stock_ledger' && !$export && $row['entity_id']>0 && $row['scope_id']>0) {
                $row['detail_path']='/views/reportes/analisis?'.http_build_query([
                    'report'=>'R09','linked'=>'1','product_id'=>(int)$row['entity_id'],'warehouse_id'=>(int)$row['scope_id'],
                    'date_from'=>app_reporting_default_date('-29 days'),'date_to'=>app_reporting_default_date('today')]);
            }
            $row['rule'] = $rule['label'];
            $row['severity'] = $rule['severity'];
            $row['detected_at'] = $checkedAt;
            $route = match ($row['entity']) {
                'Artículo', 'Existencia por almacén' => 'productos/registro-producto',
                'Cliente' => 'clientes/registro-cliente',
                'Proveedor' => 'proveedores/registro-proveedor',
                'Nota de crédito' => 'facturacion/registro-nota-credito',
                'Entrada de inventario' => 'productos/entrada-inventario',
                'Salida de inventario' => 'productos/salida-inventario',
                default => null,
            };
            if ($route !== null) {
                $row['entity_id_path'] = '/views/' . $route . '?record_id=' . (int)$row['entity_id'];
            }
        }
        unset($row);
    }

    $current = $summary[$selected] ?? ['label' => '', 'universe' => 0, 'exceptions' => 0, 'conformity' => null];
    $total = $current['exceptions'];
    $charts = !$export && $series ? [[
        'title' => 'Excepciones por regla y universo propio', 'unit' => 'registros', 'series' => $series,
    ]] : [];
    if (!$export && $fullScope) {
        $history = app_reporting_quality_trend($pdo, $selected);
        if ($history) {
            $charts[] = ['kind'=>'line', 'observations'=>true, 'title'=>'Excepciones en las observaciones diarias', 'unit'=>'registros','series'=>$history];
        }
    }
    $trackingColumns = $trackingAvailable ? [
        ['key'=>'first_detected_at','label'=>'Primera detección registrada'],
        ['key'=>'review_status','label'=>'Estado de revisión'],
        ['key'=>'assigned_to','label'=>'Responsable (ID)','numeric'=>true],
    ] : [];
    return [
        'tracking' => ['can_review'=>$manage && !$export,'can_capture'=>$manage && $fullScope && !$export && $current['universe'] > 0,
            'states'=>$manage && !$export ? app_reporting_quality_review_states() : []],
        'meta' => ['definition_version'=>app_reporting_quality_rule_version($selected ?? ''), 'page' => $page, 'page_size' => $size, 'total_rows' => $total, 'currency' => null,
            'state' => !$current['universe'] ? 'NOT_COMPUTABLE' : 'READY', 'selected_rule' => $selected, 'selected_rule_label' => $current['label'], 'tested_rows' => $current['universe']],
        'columns' => [
            ['key' => 'rule', 'label' => 'Regla'], ['key' => 'severity', 'label' => 'Severidad'],
            ['key' => 'entity', 'label' => 'Entidad'], ['key' => 'entity_id', 'label' => 'ID', 'numeric' => true],
            ['key' => 'scope_id', 'label' => 'Almacén (ID)', 'numeric' => true], ['key' => 'detail', 'label' => 'Descripción'],
            ['key' => 'detected_at', 'label' => 'Detectado en esta consulta'],
            ...$trackingColumns,
        ],
        'rows' => $rows, 'charts' => $charts, 'rule_summary' => array_values($summary),
        'kpis' => [
            ['label' => 'Registros evaluados', 'value' => $current['universe'], 'unit' => 'registros', 'sample_size' => $current['universe']],
            ['label' => 'Excepciones', 'value' => $current['universe'] ? $total : null, 'unit' => 'registros', 'sample_size' => $current['universe']],
            ['label' => 'Conformidad', 'value' => $current['conformity'], 'unit' => '%',
             'numerator' => $current['universe']-$total, 'denominator' => $current['universe'], 'sample_size' => $current['universe']],
        ],
        'warnings' => [
            'Regla en detalle: ' . $current['label'] . '. Cada regla conserva su propio universo.',
            ...($selected==='stock_ledger' ? ['Se evalúa una vez cada artículo y almacén con movimientos o saldo físico distinto de cero. Se compara el saldo actual con todo el historial firmado. El detalle abre los últimos 30 días del Kardex.'] : []),
            $trackingAvailable
                ? 'La revisión no corrige la excepción. La tendencia usa la primera observación guardada de cada día con alcance completo.'
                : 'El seguimiento requiere la migración de calidad. Esta consulta muestra el estado actual.',
            'Las notas de crédito sin origen resoluble, aplicaciones sin alcance suficiente y fuentes de inventario fuera del catálogo no integran los controles que no pueden verificarlas.',
        ],
    ];
}
