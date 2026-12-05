<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../global/connection.php';
require_once __DIR__ . '/qa-http-client.php';

if (!str_ends_with(DB, '_qa')) {
    throw new RuntimeException('Use una base _qa.');
}
$client = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765', DB);
$key = 'QA-BI-' . bin2hex(random_bytes(4));
$warehouses = [];
$products = [];

function reportingAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $empty = '/modules/reportes/consulta.php?report=R08&q=' . $key;
    [$status, $response] = $client->request($empty);
    reportingAssert($status === 200 && $response['meta']['state'] === 'NO_DATA' && $response['kpis'][0]['value'] === null,
        'Un universo vacío no quedó diferenciado de cero.');
    [$status] = $client->request('/modules/reportes/consulta.php?report=R08&sort=unknown');
    reportingAssert($status === 422, 'Se aceptó un orden no registrado.');
    [$status] = $client->request('/modules/reportes/consulta.php?report=R08&warehouse_id[]=42');
    reportingAssert($status === 422, 'Se aceptó un filtro no escalar.');
    [$status] = $client->request('/modules/reportes/consulta.php?report=R08&page_size=1000');
    reportingAssert($status === 422, 'Se excedió el límite de la página.');
    [$status, , $html] = $client->request('/views/reportes/analisis?report=R08');
    reportingAssert($status === 200 && str_contains($html, 'id="appu-report"') && str_contains($html, 'id="m_r08_stock_report"'),
        'La ficha no se integró al layout y al menú.');

    $createWarehouse = $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)');
    foreach (['A', 'B'] as $suffix) {
        $createWarehouse->execute([$key . '-' . $suffix, $key . '-' . $suffix]);
        $warehouses[] = (int) $pdo->lastInsertId();
    }
    $createProduct = $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,?,'QA disponibilidad','',0,0,'UND',1)");
    foreach (['1', '2'] as $suffix) {
        $createProduct->execute([$key . '-' . $suffix, '=QA']);
        $products[] = (int) $pdo->lastInsertId();
    }
    $stock = $pdo->prepare('INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,reserved_quantity,inventory_value,average_unit_cost)
        VALUES(?,?,?,?,?,?)');
    $stock->execute([$warehouses[0], $products[0], 8, 3, 32, 4]);
    $stock->execute([$warehouses[1], $products[0], 5, 0, 20, 4]);
    $stock->execute([$warehouses[0], $products[1], 0, 0, 0, 0]);

    [$status, $first] = $client->request($empty . '&page_size=1');
    [$secondStatus, $second] = $client->request($empty . '&page_size=1&page=2');
    reportingAssert($status === 200 && $secondStatus === 200 && $first['meta']['total_rows'] === 3
        && $first['rows'][0]['product_id'] === $second['rows'][0]['product_id']
        && $first['rows'][0]['warehouse_id'] !== $second['rows'][0]['warehouse_id']
        && $first['kpis'] === $second['kpis'], 'Paginación o deduplicación incorrecta.');
    reportingAssert($first['kpis'][0]['value'] === 2 && $first['kpis'][2]['value'] === 1
        && (float)$first['kpis'][3]['value'] === 52.0 && (float)$first['rows'][0]['available_quantity'] === 5.0,
        'El KPI o la disponibilidad no concilian con el stock de prueba.');
    [$status, $filtered] = $client->request($empty . '&warehouse_id=' . $warehouses[0] . '&position=reserved');
    reportingAssert($status === 200 && $filtered['meta']['total_rows'] === 1 && $filtered['charts'][0]['series'][0]['warehouse_id'] === $warehouses[0],
        'El detalle y el gráfico no respetan el filtro de reserva y almacén.');

    [$status, , $csv] = $client->request($empty . '&warehouse_id=' . $warehouses[0] . '&position=reserved&format=csv');
    reportingAssert($status === 200 && str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, "'=QA")
        && str_contains($csv, 'Filas;1') && str_contains($csv, $key . '-1') && !str_contains($csv, $key . '-2'),
        'La exportación no reproduce los filtros o interpreta etiquetas como fórmulas.');
    echo "PASS HTTP reporting empty state, validated filters, stable pagination, scoped stock and safe CSV\n";
} finally {
    foreach ($products as $id) {
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$id]);
    }
    foreach ($warehouses as $id) {
        $pdo->prepare('DELETE FROM tbl_warehouse WHERE id=?')->execute([$id]);
    }
}
