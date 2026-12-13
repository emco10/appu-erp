<?php

require_once __DIR__ . '/../currency.php';
require_once __DIR__ . '/../document-flow-query.php';
require_once __DIR__ . '/../../modules/inventory/stock.php';

function app_reporting_kardex(PDO $pdo, array $filters, bool $export, bool $costAllowed): array
{
    $types = app_reporting_movement_types();
    $actorAllowed = app_can('reports.audit.view');
    if ($filters['user_id'] && !$actorAllowed) {
        throw new AppReportingPermissionException('No tienes permiso para filtrar por usuario.');
    }
    $documents = array_filter(app_document_flow_catalog(), static fn (array $source): bool => app_can($source['permission']));
    $documents['warehouse_transfer'] = ['route' => 'productos/transferencias'];
    $documents['inventory_document'] = [];
    $visibleTypes = array_keys($documents);
    $range = 'm.registration_date >= :date_from AND m.registration_date < DATE_ADD(:date_to, INTERVAL 1 DAY)';
    $scope = [$range];
    $params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to']];
    foreach (['warehouse_id', 'product_id'] as $key) {
        if ($filters[$key]) {
            $scope[] = "m.{$key} = :{$key}";
            $params[$key] = $filters[$key];
        }
    }
    if ($filters['q'] !== '') {
        $scope[] = "LOCATE(:q, CONCAT_WS(' ',p.code,p.name,p.brand)) > 0";
        $params['q'] = $filters['q'];
    }

    // The visible selection defines positions, but never the movements included in a balance.
    $visible = [];
    if ($filters['movement_type'] !== '') {
        $visible[] = 'b.type = :movement_type';
        $params['movement_type'] = (int) $filters['movement_type'];
    }
    if ($filters['user_id']) {
        $visible[] = 'b.user_id = :user_id';
        $params['user_id'] = $filters['user_id'];
    }
    if ($filters['document'] !== '') {
        $sources = [];
        foreach ($visibleTypes as $index => $type) {
            $key = 'source_' . $index;
            $sources[] = ':' . $key;
            $params[$key] = $type;
        }
        $visible[] = 'b.source_type IN (' . implode(',', $sources) . ') AND LOCATE(:document, b.doc_reference) > 0';
        $params['document'] = $filters['document'];
    }
    $cte = 'WITH dated AS (
        SELECT m.id,m.product_id,m.warehouse_id,m.type,m.quantity,m.inventory_value_delta,m.registration_date,
               m.source_type,m.source_id,m.document_line_id,m.user_id,m.doc_reference
        FROM tbl_warehouse_movement m JOIN tbl_product p ON p.id=m.product_id
        WHERE ' . implode(' AND ', $scope) . '
    ), positions AS (
        SELECT DISTINCT product_id,warehouse_id FROM dated
    ), history AS (
        SELECT p.product_id,p.warehouse_id,
               SUM(h.quantity) AS total_qty, SUM(h.inventory_value_delta) AS total_value,
               SUM(CASE WHEN h.registration_date < :opening_qty THEN h.quantity ELSE 0 END) AS opening_qty,
               SUM(CASE WHEN h.registration_date < :opening_value THEN h.inventory_value_delta ELSE 0 END) AS opening_value
        FROM positions p JOIN tbl_warehouse_movement h ON h.product_id=p.product_id AND h.warehouse_id=p.warehouse_id
        GROUP BY p.product_id,p.warehouse_id
    ), running AS (
        SELECT d.*, (s.quantity = h.total_qty) AS qty_reconciled, (s.inventory_value = h.total_value) AS value_reconciled,
               s.quantity-h.total_qty AS qty_gap,s.inventory_value-h.total_value AS value_gap,
               h.opening_qty,h.opening_value,
               SUM(d.quantity) OVER position_window AS period_qty,
               SUM(d.inventory_value_delta) OVER position_window AS period_value,
               h.opening_qty+SUM(d.quantity) OVER movement_window AS cumulative_qty,
               h.opening_value+SUM(d.inventory_value_delta) OVER movement_window AS cumulative_value
        FROM dated d JOIN history h ON h.product_id=d.product_id AND h.warehouse_id=d.warehouse_id
        LEFT JOIN tbl_warehouse_stock s ON s.product_id=d.product_id AND s.warehouse_id=d.warehouse_id
        WINDOW position_window AS (PARTITION BY d.product_id,d.warehouse_id),
               movement_window AS (PARTITION BY d.product_id,d.warehouse_id ORDER BY d.registration_date,d.id ROWS UNBOUNDED PRECEDING)
    ) ';
    $params['opening_qty'] = $params['opening_value'] = $filters['date_from'];
    $selection = ' FROM running b' . ($visible ? ' WHERE ' . implode(' AND ', $visible) : '');
    $summary = $pdo->prepare($cte . 'SELECT COUNT(*) AS total_rows,
        COUNT(DISTINCT b.product_id,b.warehouse_id) AS position_count,
        COUNT(IF(qty_reconciled = 1,1,NULL)) AS physical_rows,
        COUNT(IF(value_reconciled = 1 AND NOT(quantity<>0 AND inventory_value_delta=0),1,NULL)) AS valued_rows'
        . $selection);
    $summary->execute($params);
    $totals = $summary->fetch();
    $total = (int) $totals['total_rows'];

    $currency = $costAllowed ? app_currency_code((string) $pdo->query('SELECT currency FROM tbl_company_settings WHERE id=1')->fetchColumn()) : '';
    [$page, $size] = app_reporting_page($filters, $total, $export);
    $order = $filters['sort'] === 'newest' ? 'b.registration_date DESC,b.id DESC' : 'b.registration_date,b.id';
    $rowsQuery = $pdo->prepare($cte . 'SELECT b.id,b.product_id,b.type,b.registration_date,
        p.code AS product_code,w.name AS warehouse_name,p.unit_value AS unit,
        b.source_type,b.source_id,b.document_line_id,b.doc_reference,
        GREATEST(b.quantity,0) AS incoming,GREATEST(-b.quantity,0) AS outgoing,
        IF(b.qty_reconciled,b.opening_qty,NULL) AS opening_qty,
        IF(b.qty_reconciled,b.cumulative_qty,NULL) AS cumulative_qty,
        b.period_qty,IF(b.qty_reconciled,b.opening_qty+b.period_qty,NULL) AS closing_qty,b.qty_gap,
        CASE WHEN b.qty_reconciled IS NULL THEN \'Sin saldo en almacén\'
             WHEN b.qty_reconciled THEN \'Conciliado\' ELSE \'Diferencia con el historial\' END AS balance_status'
        . ($actorAllowed ? ', b.user_id' : '')
        . ($currency !== '' ? ',
            CASE WHEN b.quantity<>0 AND b.inventory_value_delta<>0
                 THEN ROUND(ABS(b.inventory_value_delta/b.quantity),6) END AS unit_cost,
            b.inventory_value_delta AS value_delta,
            IF(b.value_reconciled,b.opening_value,NULL) AS opening_value,
            IF(b.value_reconciled,b.cumulative_value,NULL) AS cumulative_value,
            b.period_value,IF(b.value_reconciled,b.opening_value+b.period_value,NULL) AS closing_value,b.value_gap' : '')
        . ' FROM running b JOIN tbl_product p ON p.id=b.product_id LEFT JOIN tbl_warehouse w ON w.id=b.warehouse_id'
        . ($visible ? ' WHERE ' . implode(' AND ', $visible) : '')
        . " ORDER BY {$order} LIMIT {$size} OFFSET " . (($page - 1) * $size));
    $rowsQuery->execute($params);
    $rows = $rowsQuery->fetchAll();
    foreach ($rows as &$row) {
        $row['movement'] = $types[$row['type']] ?? 'Otro movimiento';
        if (!$export) $row['id_path'] = '/views/productos/detalle-movimiento?record_id=' . (int) $row['id'];
        $type = $row['source_type'];
        if (isset($documents[$type]) && (int) $row['source_id'] > 0) {
            $row['reference'] = $row['doc_reference'] ?: 'Documento #' . $row['source_id'];
            $source = $documents[$type];
            if ($type === 'inventory_document') {
                // Entry and issue have separate forms. Use the ledger's signed movement for display only.
                $source = match ((int) $row['type']) {
                    STOCK_MOVEMENT_ENTRY => ['route' => 'productos/entrada-inventario'],
                    STOCK_MOVEMENT_ISSUE => ['route' => 'productos/salida-inventario'],
                    default => [],
                };
            }
            if (isset($source['route'])) {
                $row['reference_path'] = '/views/' . $source['route'] . '?'
                    . http_build_query([($source['parameter'] ?? 'record_id') => $row['source_id']]);
            }
        } else {
            $row['document_line_id'] = null;
        }
        unset($row['source_type'], $row['source_id'], $row['doc_reference']);
    }
    unset($row);

    $columns = [
        ['key' => 'registration_date', 'label' => 'Fecha de registro'],
        ['key' => 'id', 'label' => 'ID', 'numeric' => true],
        ['key' => 'product_code', 'label' => 'SKU'],
        ['key' => 'warehouse_name', 'label' => 'Almacén'],
        ['key' => 'unit', 'label' => 'Unidad'],
        ['key' => 'movement', 'label' => 'Movimiento'],
        ['key' => 'reference', 'label' => 'Documento'],
        ['key' => 'document_line_id', 'label' => 'Línea', 'numeric' => true],
        ['key' => 'incoming', 'label' => 'Entrada', 'numeric' => true],
        ['key' => 'outgoing', 'label' => 'Salida', 'numeric' => true],
        ['key' => 'opening_qty', 'label' => 'Saldo inicial', 'numeric' => true],
        ['key' => 'cumulative_qty', 'label' => 'Saldo acumulado', 'numeric' => true],
        ['key' => 'period_qty', 'label' => 'Variación del período', 'numeric' => true],
        ['key' => 'closing_qty', 'label' => 'Saldo al cierre', 'numeric' => true],
        ['key' => 'balance_status', 'label' => 'Conciliación física'],
        ['key' => 'qty_gap', 'label' => 'Diferencia actual', 'numeric' => true],
    ];
    if ($actorAllowed) {
        $columns[] = ['key' => 'user_id', 'label' => 'Usuario (ID)', 'numeric' => true];
    }
    if ($currency !== '') {
        foreach (['unit_cost' => 'Costo unitario', 'value_delta' => 'Variación de valor',
            'opening_value' => 'Valor inicial', 'cumulative_value' => 'Valor acumulado',
            'period_value' => 'Variación del período', 'closing_value' => 'Valor al cierre', 'value_gap' => 'Diferencia actual de valor'] as $key => $label) {
            $columns[] = ['key' => $key, 'label' => $label . ' (' . $currency . ')', 'numeric' => true];
        }
    }

    $charts = [];
    if (!$export && $total) {
        $query = $pdo->prepare($cte . 'SELECT b.type,COUNT(*) AS value' . $selection . ' GROUP BY b.type ORDER BY b.type');
        $query->execute($params);
        $series = [];
        foreach ($query->fetchAll() as $bucket) {
            $series[] = ['label' => $types[$bucket['type']] ?? 'Otro movimiento', 'value' => (int) $bucket['value'],
                'filter' => isset($types[$bucket['type']]) ? ['movement_type' => $bucket['type']] : []];
        }
        $charts[] = ['title' => 'Movimientos por tipo', 'unit' => 'movimientos', 'series' => $series];
        if (!$visible && (int) $totals['position_count'] === 1 && (int) $totals['physical_rows'] === $total) {
            $trend = $pdo->prepare($cte . ', daily AS (
                SELECT DATE(b.registration_date) AS label,b.cumulative_qty AS value,
                       ROW_NUMBER() OVER (PARTITION BY DATE(b.registration_date) ORDER BY b.registration_date DESC,b.id DESC) AS rank_in_day
                FROM running b
            ) SELECT label,value FROM daily WHERE rank_in_day=1 ORDER BY label');
            $trend->execute($params);
            $charts[] = [
                'kind' => 'line', 'title' => 'Saldo al cierre de cada día con movimiento',
                'unit' => $rows[0]['unit'], 'series' => $trend->fetchAll(),
            ];
        }
    }
    $physical = (int) $totals['physical_rows'];
    $valued = (int) $totals['valued_rows'];
    $kpis = [
        ['label' => 'Movimientos', 'value' => $total ?: null, 'unit' => 'movimientos', 'sample_size' => $total],
        ['label' => 'Saldos físicos conciliados', 'value' => $total ? $physical : null, 'unit' => 'movimientos',
            'sample_size' => $total, 'numerator' => $physical, 'denominator' => $total],
    ];
    if ($currency !== '') {
        $kpis[] = ['label' => 'Cobertura de valoración', 'value' => $total ? $valued : null, 'unit' => 'movimientos',
            'sample_size' => $total, 'numerator' => $valued, 'denominator' => $total];
    }
    $partial = $physical !== $total || ($costAllowed && ($currency === '' || $valued !== $total));
    return [
        'meta' => ['page' => $page, 'page_size' => $size, 'total_rows' => $total, 'currency' => $currency ?: null,
            'state' => !$total ? 'NO_DATA' : ($partial ? 'PARTIAL_COVERAGE' : 'READY')],
        'columns' => $columns, 'rows' => $rows, 'kpis' => $kpis, 'charts' => $charts,
        'warnings' => [
            'El saldo se muestra si el historial registrado concilia con la existencia vigente. Una diferencia de apertura se muestra como N/D.',
            'El cierre suma la apertura y la variación neta del período completo por SKU y almacén. Estas cifras se repiten por movimiento y no se suman entre filas.',
            'La diferencia actual resta al saldo vigente la suma de todo el historial, incluidos movimientos posteriores al período. Sin saldo registrado se muestra N/D.',
            'Los filtros de tipo, documento y usuario solo cambian qué filas se ven. Los saldos conservan todos los movimientos de la posición.',
            'La fecha es la de registro del movimiento. Un movimiento físico a valor cero no acredita su costo unitario.',
        ],
    ];
}
