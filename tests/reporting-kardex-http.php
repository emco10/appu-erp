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
$http = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765', DB);
$key = 'QA-KDX-' . bin2hex(random_bytes(4));
$products = [];
$warehouse = null;

function kardex_check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)')->execute([$key,$key]);
    $warehouse = (int)$pdo->lastInsertId();
    $user = (int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $product = $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','QA Kardex','',0,0,'UND',1)");
    foreach (['balanced', 'legacy', 'volume', 'missing', 'opening', 'empty'] as $suffix) {
        $product->execute([$key . '-' . $suffix]);
        $products[$suffix] = (int)$pdo->lastInsertId();
    }
    $movement = $pdo->prepare("INSERT INTO tbl_warehouse_movement(type, product_id, warehouse_id, quantity,
        inventory_value_delta, observation, doc_reference, source_type, source_id, document_line_id, user_id, registration_date)
        VALUES(?,?,?,?,?,'QA Kardex',?,'inventory_document',12,5,?,?)");
    foreach ([
        [1,20,80,'OPEN','2026-01-01 09:00:00'],
        [1,5,20,'ENTRY','2026-01-15 09:00:00'],
        [9,-7,-28,'ISSUE','2026-01-15 09:00:00'],
        [8,0,10,'ADJUST','2026-01-16 09:00:00'],
        [5,7,28,'REVERSAL','2026-01-18 09:00:00'],
        [4,1,0,'RETURN','2026-01-20 09:00:00'],
    ] as [$type,$quantity,$value,$reference,$date]) {
        $movement->execute([$type,$products['balanced'],$warehouse,$quantity,$value,$key.'-'.$reference,$user,$date]);
    }
    $movement->execute([1,$products['legacy'],$warehouse,3,12,$key.'-LEGACY',$user,'2026-01-15 09:00:00']);
    $stock = $pdo->prepare('INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,inventory_value,average_unit_cost) VALUES(?,?,?,?,?)');
    $stock->execute([$warehouse,$products['balanced'],26,110,4.230769]);
    $stock->execute([$warehouse,$products['legacy'],13,52,4]);
    $stock->execute([$warehouse,$products['volume'],10000,10000,1]);
    $movement->execute([1,$products['missing'],$warehouse,1,4,$key.'-MISSING',$user,'2026-01-16 10:00:00']);
    $stock->execute([$warehouse,$products['opening'],5,20,4]);
    $stock->execute([$warehouse,$products['empty'],0,0,0]);
    $batchRow = "(1, ?, ?, 1, 1, 'QA volume', ?, '2026-01-21 09:00:00')";
    $batch = $pdo->prepare('INSERT INTO tbl_warehouse_movement (type,product_id,warehouse_id,quantity,inventory_value_delta,observation,user_id,registration_date) VALUES '
        . implode(',', array_fill(0, 500, $batchRow)));
    for ($index=0; $index<20; ++$index) {
        $batch->execute(array_merge(...array_fill(0,500,[$products['volume'],$warehouse,$user])));
    }
    $pdo->commit();

    $root = '/modules/reportes/consulta.php?report=R09&date_from=2026-01-10&date_to=2026-01-17&product_id=';
    [$status,$all] = $http->request($root.$products['balanced']);
    kardex_check($status === 200 && $all['meta']['total_rows'] === 3 && $all['meta']['state'] === 'READY',
        'El corte inicial del Kardex falló.');
    kardex_check($all['charts'][1]['kind'] === 'line' && (float)$all['charts'][1]['series'][0]['value'] === 18.0,
        'La serie no usa el cierre real del día.');
    [$before,$issue,$adjust] = $all['rows'];
    kardex_check((float)$before['opening_qty'] === 20.0 && (float)$before['opening_value'] === 80.0
        && (float)$before['cumulative_qty'] === 25.0 && (float)$issue['cumulative_qty'] === 18.0
        && $before['registration_date'] === $issue['registration_date'] && $before['id'] < $issue['id'],
        'La apertura o el orden del mismo segundo es incorrecto.');
    kardex_check((float)$adjust['cumulative_value'] === 82.0 && (float)$adjust['cumulative_qty'] === 18.0
        && $adjust['unit_cost'] === null && (float)$issue['unit_cost'] === 4.0,
        'El ajuste o costo histórico no concilia.');
    [$status,$filtered] = $http->request($root.$products['balanced'].'&movement_type=9&document='.rawurlencode($key.'-ISSUE').'&user_id='.$user);
    kardex_check($status === 200 && $filtered['meta']['total_rows'] === 1 && $filtered['rows'][0]['id'] === $issue['id']
        && (float)$filtered['rows'][0]['cumulative_qty'] === 18.0, 'Los filtros cambiaron indebidamente el saldo.');
    $filteredRow=$filtered['rows'][0];
    kardex_check((float)$filteredRow['period_qty']===-2.0 && (float)$filteredRow['closing_qty']===18.0
        && (float)$filteredRow['period_value']===2.0 && (float)$filteredRow['closing_value']===82.0
        && (float)$filteredRow['qty_gap']===0.0 && $filteredRow['balance_status']==='Conciliado',
        'El cierre filtrado no conserva la entrada, salida y ajuste del período.');
    [$status,$single]=$http->request($root.$products['balanced'].'&page_size=1&sort=newest&page=3');
    kardex_check($status===200 && (float)$single['rows'][0]['closing_qty']===18.0
        && (float)$single['rows'][0]['cumulative_qty']===25.0,'R09 confundió el acumulado de la página con el cierre.');
    [$status, , $csv] = $http->request($root.$products['balanced'].'&movement_type=9&format=csv');
    kardex_check($status === 200 && str_contains($csv,$key.'-ISSUE') && !str_contains($csv,$key.'-ENTRY') && str_contains($csv,'Saldo al cierre'), 'El CSV no respeta el filtro.');
    $later = str_replace('2026-01-17','2026-01-20',$root).$products['balanced'];
    [$status,$laterRows] = $http->request($later);
    kardex_check($status === 200 && $laterRows['meta']['state'] === 'PARTIAL_COVERAGE'
        && (float)$laterRows['rows'][3]['cumulative_qty'] === 25.0 && (float)$laterRows['rows'][4]['cumulative_value'] === 110.0
        && $laterRows['rows'][4]['unit_cost'] === null, 'La reversión sumada o la devolución sin costo no se explican.');
    [$status,$legacy] = $http->request($root.$products['legacy']);
    kardex_check($status === 200 && $legacy['meta']['state'] === 'PARTIAL_COVERAGE'
        && $legacy['rows'][0]['opening_qty'] === null && $legacy['rows'][0]['cumulative_qty'] === null
        && $legacy['rows'][0]['cumulative_value'] === null && (float)$legacy['rows'][0]['incoming'] === 3.0,
        'Se publicó una apertura histórica que no concilia.');
    kardex_check((float)$legacy['rows'][0]['qty_gap']===10.0 && (float)$legacy['rows'][0]['value_gap']===40.0
        && $legacy['rows'][0]['closing_qty']===null && $legacy['rows'][0]['closing_value']===null,
        'Se ocultó la diferencia o se inventó un saldo de cierre.');
    [$status,$missing]=$http->request($root.$products['missing']);
    kardex_check($status===200 && $missing['rows'][0]['qty_gap']===null && $missing['rows'][0]['closing_qty']===null
        && $missing['rows'][0]['balance_status']==='Sin saldo en almacén','R09 convirtió un saldo ausente en cero.');
    $quality='/modules/reportes/consulta.php?report=R31&rule=stock_ledger&page_size=100&sort=highest';
    [$status,$reconciliation]=$http->request($quality);
    $exceptions=array_column(array_filter($reconciliation['rows']??[],static fn($r)=>(int)$r['scope_id']===$warehouse),null,'entity_id');
    kardex_check($status===200 && count($exceptions)===3
        && str_contains($exceptions[$products['legacy']]['detail']??'','10.000')
        && str_contains($exceptions[$products['opening']]['detail']??'','sin movimientos')
        && str_contains($exceptions[$products['missing']]['detail']??'','sin saldo')
        && str_contains($exceptions[$products['legacy']]['detail_path']??'','warehouse_id='.$warehouse)
        && $reconciliation['kpis'][2]['denominator']-$reconciliation['kpis'][2]['numerator']===$reconciliation['meta']['total_rows'],
        'R31 no conserva las tres excepciones, el enlace o el denominador por posición.');
    $large = str_replace('2026-01-17','2026-01-21',$root).$products['volume'].'&page_size=100';
    $start = microtime(true);
    [$status,$last] = $http->request($large.'&page=100');
    $elapsed = microtime(true) - $start;
    [$statusPrevious,$previous] = $http->request($large.'&page=99');
    kardex_check($status === 200 && $statusPrevious === 200 && $last['meta']['total_rows'] === 10000
        && count($last['rows']) === 100 && count($previous['rows']) === 100
        && $previous['rows'][99]['id'] < $last['rows'][0]['id']
        && (float)$last['rows'][99]['cumulative_qty'] === 10000.0, 'Volumen o paginación incorrectos.');
    [$status] = $http->request($large.'&format=csv');
    kardex_check($status === 422, 'Se exportó por encima del límite.');
    [$status] = $http->request('/modules/reportes/consulta.php?report=R09&date_from=2026-02-30');
    kardex_check($status === 422, 'Se aceptó una fecha imposible.');
    printf("PASS Kardex openings, adjustments, reversals, coverage, filters and 10000 rows (last page %.2fs)\n",$elapsed);
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($products as $id) {
        $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE product_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$id]);
    }
    if ($warehouse) {
        $pdo->prepare('DELETE FROM tbl_warehouse WHERE id=?')->execute([$warehouse]);
    }
}
