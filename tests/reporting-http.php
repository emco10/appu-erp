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
    reportingAssert($status === 200 && str_contains($html, 'id="appu-report"') && str_contains($html, 'id="m_r08_stock_report"')
        && str_contains($html, 'id="m_inventory_analytics_items"'),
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
    reportingAssert($first['rows'][0]['reservation_status']==='Reserva parcial'
        && $second['rows'][0]['reservation_status']==='Sin reserva'
        && str_contains($first['rows'][0]['kardex_path'],'warehouse_id='.$warehouses[0]),'R08 perdió la reserva o el enlace por almacén.');
    $changeReserve=$pdo->prepare('UPDATE tbl_warehouse_stock SET reserved_quantity=? WHERE warehouse_id=? AND product_id=?');
    foreach ([8=>'Reserva total',9=>'Reserva superior al físico'] as $qty=>$expected) {
        $changeReserve->execute([$qty,$warehouses[0],$products[0]]);
        [$status,$held]=$client->request($empty.'&position=reserved');
        reportingAssert($status===200 && $held['meta']['total_rows']===1 && $held['rows'][0]['reservation_status']===$expected
            && (float)$held['rows'][0]['available_quantity']===8.0-$qty,'R08 ocultó una reserva total o excesiva.');
    }
    $changeReserve->execute([3,$warehouses[0],$products[0]]);
    $pdo->prepare('UPDATE tbl_warehouse_stock SET quantity=1 WHERE warehouse_id=? AND product_id=?')->execute([$warehouses[0],$products[1]]);
    $valuationUrl='/modules/reportes/consulta.php?report=R13&q='.$key;
    [$valuationStatus,$valuation]=$client->request($valuationUrl);
    reportingAssert($valuationStatus===200 && $valuation['meta']['total_rows']===3
        && (float)$valuation['kpis'][3]['value']===52.0 && $valuation['kpis'][4]['value']===1
        && count(array_filter($valuation['rows'],static fn($row)=>array_key_exists('age_days',$row) && $row['age_days']===null))===3
        && abs(array_sum(array_column($valuation['charts'][1]['series'],'value'))-52.0)<0.001,
        'R13 no concilia valor actual con R08, antigüedad N/D o posiciones para revisar.');
    $valuationRow=$valuation['rows'][0];$path=$valuationRow['kardex_path']??'';
    parse_str((string)parse_url($path,PHP_URL_QUERY),$linkFilters);
    reportingAssert(($linkFilters['report']??'')==='R09' && ($linkFilters['linked']??'')==='1'
        && (int)($linkFilters['product_id']??0)===(int)$valuationRow['product_id']
        && (int)($linkFilters['warehouse_id']??0)===(int)$valuationRow['warehouse_id']
        && isset($linkFilters['date_from'],$linkFilters['date_to']), 'R13 no enlaza el Kardex de la posición.');
    unset($linkFilters['linked']);
    [$kardexStatus,$kardex]=$client->request('/modules/reportes/consulta.php?'.http_build_query($linkFilters));
    reportingAssert($kardexStatus===200 && ($kardex['meta']['report_code']??'')==='R09', 'El alcance enlazado de R13 no abre Kardex.');
    [$unvaluedStatus,$unvalued]=$client->request($valuationUrl.'&position=unvalued');
    [$valuationCsvStatus,,$valuationCsv]=$client->request($valuationUrl.'&position=unvalued&format=csv');
    reportingAssert($unvaluedStatus===200 && $unvalued['meta']['total_rows']===1
        && (int)$unvalued['rows'][0]['product_id']===$products[1] && $valuationCsvStatus===200
        && str_contains($valuationCsv,$key.'-2') && !str_contains($valuationCsv,$key.'-1')
        && str_contains($valuationCsv,'Antigüedad física'),
        'R13 no reproduce filtro y estado de antigüedad en detalle y CSV.');
    $pdo->prepare('UPDATE tbl_warehouse_stock SET inventory_value=-1 WHERE warehouse_id=? AND product_id=?')->execute([$warehouses[0],$products[1]]);
    [$negativeStatus,$negative]=$client->request($valuationUrl.'&position=unvalued');
    reportingAssert($negativeStatus===200 && count($negative['charts'])===1
        && str_contains(implode(' ',$negative['warnings']),'valores negativos'),
        'R13 debe advertir el valor negativo y evitar un gráfico engañoso.');
    $pdo->prepare('UPDATE tbl_warehouse_stock SET inventory_value=0 WHERE warehouse_id=? AND product_id=?')->execute([$warehouses[0],$products[1]]);
    $pdo->prepare('UPDATE tbl_warehouse_stock SET quantity=0 WHERE warehouse_id=? AND product_id=?')->execute([$warehouses[0],$products[1]]);
    [$status, $filtered] = $client->request($empty . '&warehouse_id=' . $warehouses[0] . '&position=reserved');
    reportingAssert($status === 200 && $filtered['meta']['total_rows'] === 1 && $filtered['charts'][0]['series'][0]['warehouse_id'] === $warehouses[0],
        'El detalle y el gráfico no respetan el filtro de reserva y almacén.');

    [$status, , $csv] = $client->request($empty . '&warehouse_id=' . $warehouses[0] . '&position=reserved&format=csv');
    reportingAssert($status === 200 && str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, "'=QA")
        && str_contains($csv, 'Filas;1') && str_contains($csv, $key . '-1') && !str_contains($csv, $key . '-2'),
        'La exportación no reproduce los filtros o interpreta etiquetas como fórmulas.');
    [$xlsxStatus, , $xlsx, $xlsxHeaders] = $client->request($empty . '&warehouse_id=' . $warehouses[0] . '&position=reserved&format=xlsx');
    $xlsxPath = tempnam(sys_get_temp_dir(), 'appu-qa-xlsx-');
    try {
        reportingAssert($xlsxStatus === 200 && str_contains(implode("\n", $xlsxHeaders), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            && file_put_contents($xlsxPath, $xlsx) === strlen($xlsx), 'La exportación XLSX no devolvió un paquete completo.');
        $archive = new ZipArchive();
        reportingAssert($archive->open($xlsxPath) === true, 'La descarga XLSX no es un ZIP válido.');
        $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
        $archive->close();
        $validSheet = is_string($sheet) && str_contains($sheet, $key) && str_contains($sheet, 'Filas')
            && !str_contains($sheet, '<f>');
        reportingAssert($validSheet, 'El XLSX no concilió filtros/metadatos o contiene fórmulas (clave='
            . (is_string($sheet) && str_contains($sheet, $key) ? 'sí' : 'no')
            . ', filas=' . (is_string($sheet) && str_contains($sheet, 'Filas') ? 'sí' : 'no')
            . ', fórmula=' . (is_string($sheet) && str_contains($sheet, '<f>') ? 'sí' : 'no') . ').');
    } finally {
        if (is_file($xlsxPath) && !unlink($xlsxPath)) throw new RuntimeException('No se pudo limpiar el XLSX temporal de QA.');
    }
    [$pdfStatus, , $pdf, $pdfHeaders] = $client->request($empty . '&warehouse_id=' . $warehouses[0] . '&position=reserved&format=pdf');
    reportingAssert($pdfStatus === 200 && str_starts_with($pdf, '%PDF-') && str_contains($pdf, '%%EOF')
        && str_contains(implode("\n", $pdfHeaders), 'application/pdf'),
        'La exportación PDF no es un documento válido: HTTP ' . $pdfStatus . ', EOF=' . (str_contains($pdf, '%%EOF') ? 'sí' : 'no')
        . ', Content-Type=' . (str_contains(implode("\n", $pdfHeaders), 'application/pdf') ? 'sí' : 'no')
        . ', cola=' . bin2hex(substr($pdf, -20)));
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
