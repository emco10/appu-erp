<?php

require_once __DIR__ . '/../currency.php';

function app_reporting_stock(PDO $pdo, array $filters, bool $export, bool $costAllowed): array
{
    $scope = ' FROM tbl_warehouse_stock stock
        JOIN tbl_product product ON product.id = stock.product_id
        JOIN tbl_warehouse warehouse ON warehouse.id = stock.warehouse_id';
    $conditions = [];
    $params = [];
    foreach (['warehouse_id' => 'stock.warehouse_id', 'product_id' => 'stock.product_id'] as $filter => $column) {
        if ($filters[$filter] > 0) {
            $conditions[] = $column . ' = ?';
            $params[] = $filters[$filter];
        }
    }
    if ($filters['q'] !== '') {
        $conditions[] = "LOCATE(?, CONCAT_WS(' ', product.code, product.name, product.brand)) > 0";
        $params[] = $filters['q'];
    }
    $position = match ($filters['position']) {
        'active' => 'product.active_status = 1',
        'out_of_stock' => 'stock.quantity = 0',
        'reserved' => 'stock.reserved_quantity > 0',
        default => null,
    };
    if ($position !== null) {
        $conditions[] = $position;
    }
    if ($conditions !== []) {
        $scope .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $summary = $pdo->prepare('SELECT COUNT(*) AS total_rows,
        COUNT(DISTINCT IF(product.active_status = 1, stock.product_id, NULL)) AS active_items,
        COUNT(CASE WHEN stock.quantity = 0 THEN 1 END) AS out_of_stock,
        COUNT(CASE WHEN stock.reserved_quantity > 0 THEN 1 END) AS with_reservation'
        . ($costAllowed ? ', SUM(stock.inventory_value) AS inventory_value' : '') . $scope);
    $summary->execute($params);
    $totals = $summary->fetch();
    $totalRows = (int) $totals['total_rows'];
    if ($export && $totalRows > APPU_REPORT_EXPORT_LIMIT) {
        throw new InvalidArgumentException('La descarga admite hasta 5000 filas. Reduce el universo con los filtros.');
    }

    $currency = null;
    $warnings = [
        'El universo solo incluye saldos registrados por artículo y almacén.',
        'Mínimos y cantidades por recibir requieren una política y un destino verificables para este corte.',
    ];
    $columns = [
        ['key' => 'product_code', 'label' => 'SKU'],
        ['key' => 'product_name', 'label' => 'Artículo'],
        ['key' => 'brand', 'label' => 'Marca'],
        ['key' => 'warehouse_name', 'label' => 'Almacén'],
        ['key' => 'unit', 'label' => 'Unidad'],
        ['key' => 'quantity', 'label' => 'Físico', 'numeric' => true],
        ['key' => 'reserved_quantity', 'label' => 'Reservado', 'numeric' => true],
        ['key' => 'available_quantity', 'label' => 'Disponible', 'numeric' => true],
    ];
    $valuationColumns = '';
    if ($costAllowed) {
        $currency = app_currency_code((string) $pdo->query('SELECT currency FROM tbl_company_settings WHERE id = 1')->fetchColumn());
        if ($currency !== '') {
            $valuationColumns = ', stock.average_unit_cost, stock.inventory_value';
            $columns[] = ['key' => 'average_unit_cost', 'label' => 'Costo promedio (' . $currency . ')', 'numeric' => true];
            $columns[] = ['key' => 'inventory_value', 'label' => 'Valor (' . $currency . ')', 'numeric' => true];
            $warnings[] = 'La valoración usa el saldo registrado en moneda base. Un valor cero puede requerir verificar el historial de costos.';
        } else {
            $currency = null;
            $warnings[] = 'La moneda base no está configurada. No se muestra valoración.';
        }
    }
    $kpis = [];
    foreach ([
        'active_items' => ['SKU activos', 'SKU', 'active'],
        'out_of_stock' => ['Posiciones sin stock', 'SKU–almacén', 'out_of_stock'],
        'with_reservation' => ['Posiciones con reserva', 'SKU–almacén', 'reserved'],
    ] as $key => [$label, $unit, $drilldown]) {
        $kpis[] = ['label' => $label, 'value' => $totalRows ? (int) $totals[$key] : null, 'unit' => $unit, 'sample_size' => $totalRows, 'position' => $drilldown];
    }
    if ($currency !== null) {
        $kpis[] = ['label' => 'Inventario valorizado', 'value' => $totals['inventory_value'], 'unit' => $currency, 'sample_size' => $totalRows];
    }

    $order = $filters['sort'] === 'available'
        ? 'available_quantity, product.code, stock.product_id, stock.warehouse_id'
        : 'product.code, stock.product_id, stock.warehouse_id';
    $size = $export ? APPU_REPORT_EXPORT_LIMIT : $filters['page_size'];
    $page = $export ? 1 : min($filters['page'], max(1, (int) ceil($totalRows / $size)));
    $query = $pdo->prepare(
        'SELECT stock.warehouse_id, stock.product_id, product.code AS product_code, product.name AS product_name,
        product.brand, warehouse.name AS warehouse_name, product.unit_value AS unit, stock.quantity,
        stock.reserved_quantity, stock.quantity - stock.reserved_quantity AS available_quantity'
        . $valuationColumns . $scope . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?'
    );
    foreach ($params as $index => $param) {
        $query->bindValue($index + 1, $param, is_int($param) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $query->bindValue(count($params) + 1, $size, PDO::PARAM_INT);
    $query->bindValue(count($params) + 2, ($page - 1) * $size, PDO::PARAM_INT);
    $query->execute();
    $rows = $query->fetchAll();

    $charts = [];
    if (!$export && $totalRows > 0) {
        $chart = $pdo->prepare('SELECT stock.warehouse_id, warehouse.name AS label, COUNT(*) AS value' . $scope
            . ' GROUP BY stock.warehouse_id, warehouse.name ORDER BY value DESC, stock.warehouse_id LIMIT 12');
        $chart->execute($params);
        $charts[] = ['title' => 'Posiciones por almacén (hasta 12)', 'unit' => 'SKU–almacén', 'series' => $chart->fetchAll()];
    }
    return [
        'meta' => [
            'page' => $page, 'page_size' => $size, 'total_rows' => $totalRows, 'currency' => $currency,
            'state' => $totalRows === 0 ? 'NO_DATA' : 'PARTIAL_COVERAGE',
        ],
        'columns' => $columns,
        'kpis' => $kpis,
        'charts' => $charts,
        'rows' => $rows,
        'warnings' => $warnings,
    ];
}
