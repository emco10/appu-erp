<?php

require_once __DIR__ . '/../currency.php';

function app_reporting_stock(PDO $pdo, array $filters, bool $export, bool $costAllowed, bool $valuationMode = false): array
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
        'unvalued' => $valuationMode && $costAllowed ? 'stock.quantity > 0 AND stock.inventory_value <= 0' : null,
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
        . ($costAllowed ? ', SUM(stock.inventory_value) AS inventory_value' : '')
        . ($valuationMode && $costAllowed ? ', SUM(stock.quantity > 0 AND stock.inventory_value <= 0) AS unvalued' : '') . $scope);
    $summary->execute($params);
    $totals = $summary->fetch();
    $totalRows = (int) $totals['total_rows'];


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
    if ($valuationMode) {
        $valuationColumns.=', (SELECT MAX(m.registration_date) FROM tbl_warehouse_movement m
            WHERE m.product_id=stock.product_id AND m.warehouse_id=stock.warehouse_id
              AND m.registration_date>=DATE(\'1000-01-01\') AND m.registration_date<=NOW()) AS last_movement';
        $columns[]=['key'=>'last_movement','label'=>'Último movimiento registrado'];
        $columns[]=['key'=>'idle_days','label'=>'Días sin movimiento','numeric'=>true];
        $warnings[]='Los días sin movimiento cuentan desde el último registro de la posición, incluidos ajustes y reversos. Sin capas de entrada y consumo no se puede datar el stock remanente.';
        $columns[] = ['key'=>'age_days','label'=>'Antigüedad física (días)','numeric'=>true];
        $warnings[] = 'La antigüedad física no se calcula: el costo promedio no identifica una capa de recepción para cada unidad. Los tramos de edad quedan N/D hasta contar con trazabilidad suficiente.';
        $warnings[] = 'El valor es el saldo actual registrado; una posición positiva con valor no positivo requiere revisión, sin presumir por sí sola un error. No es una valoración histórica ni un conteo físico.';
    } else {
        $columns[] = ['key'=>'reservation_status','label'=>'Control de reserva'];
        $warnings[] = 'La reserva se contrasta con el físico del almacén. La disponibilidad conserva el signo si se excede el saldo.';
    }
    $columns[] = ['key'=>'kardex','label'=>'Movimientos'];
    $warnings[] = 'El enlace al Kardex abre los últimos 30 días por fecha de registro. Amplía el período para consultar movimientos anteriores.';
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
    if ($valuationMode && $costAllowed) {
        $kpis[]=['label'=>'Stock positivo con valor no positivo','value'=>$totalRows?(int)$totals['unvalued']:null,
            'unit'=>'SKU–almacén','sample_size'=>$totalRows,'position'=>'unvalued'];
    }

    $order = $filters['sort'] === 'available'
        ? 'available_quantity, product.code, stock.product_id, stock.warehouse_id'
        : 'product.code, stock.product_id, stock.warehouse_id';
    [$page, $size] = app_reporting_page($filters, $totalRows, $export);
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
    foreach ($rows as &$row) {
        if ($valuationMode) {
            $row['age_days']=null;
            $row['idle_days']=$row['last_movement']===null?null:(new DateTimeImmutable(substr($row['last_movement'],0,10)))->diff(new DateTimeImmutable('today'))->days;
        } else {
            $row['reservation_status']=match (true) {
                $row['quantity']<0 || $row['reserved_quantity']<0 => 'Saldo negativo',
                $row['reserved_quantity']>$row['quantity'] => 'Reserva superior al físico',
                $row['reserved_quantity']==0 => 'Sin reserva',
                $row['available_quantity']==0 => 'Reserva total',
                default => 'Reserva parcial',
            };
        }
        $canLink=(int)$row['product_id']>0 && (int)$row['warehouse_id']>0;
        $row['kardex']=$canLink?'Ver Kardex':'Sin referencia válida';
        if (!$export && $canLink) $row['kardex_path']='/views/reportes/analisis?'.http_build_query([
            'report'=>'R09','linked'=>'1','date_from'=>app_reporting_default_date('-29 days'),
            'date_to'=>app_reporting_default_date('today'),'product_id'=>(int)$row['product_id'],
            'warehouse_id'=>(int)$row['warehouse_id']]);
    }
    unset($row);

    $charts = [];
    if (!$export && $totalRows > 0) {
        $chart = $pdo->prepare('SELECT stock.warehouse_id, warehouse.name AS label, COUNT(*) AS value' . $scope
            . ' GROUP BY stock.warehouse_id, warehouse.name ORDER BY value DESC, stock.warehouse_id LIMIT 12');
        $chart->execute($params);
        $series = $chart->fetchAll();
        foreach ($series as &$point) {
            $point['filter'] = ['warehouse_id' => $point['warehouse_id']];
        }
        unset($point);
        $charts[] = ['title' => 'Posiciones por almacén (hasta 12)', 'unit' => 'SKU–almacén', 'series' => $series];
        if ($valuationMode && $currency !== null) {
            $chart=$pdo->prepare('SELECT stock.warehouse_id,warehouse.name AS label,SUM(stock.inventory_value) AS value'.$scope
                .' GROUP BY stock.warehouse_id,warehouse.name ORDER BY value DESC,stock.warehouse_id LIMIT 12');
            $chart->execute($params);$series=$chart->fetchAll();
            if (array_filter($series,static fn($point)=>(float)$point['value']<0)) {
                $warnings[]='El gráfico de valor por almacén no se muestra porque contiene valores negativos; revisa el detalle y los saldos.';
            } else {
                foreach ($series as &$point) $point['filter']=['warehouse_id'=>$point['warehouse_id']];
                unset($point);
                $charts[]=['title'=>'Valor registrado por almacén (hasta 12)','unit'=>$currency,'series'=>$series];
            }
        }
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
