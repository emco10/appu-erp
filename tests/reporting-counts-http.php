<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/inventory-count.php';
require_once __DIR__.'/../modules/inventory/stock.php';
require_once __DIR__.'/qa-http-client.php';
if (!str_ends_with(DB,'_qa')) throw new RuntimeException('Use una base _qa.');
if (!app_inventory_count_available($pdo)) {
    echo "SKIP apply the inventory count migration in QA for R10 HTTP coverage\n";
    return;
}
$http=new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765',DB);
$key='QA-R10-'.bin2hex(random_bytes(4));
$warehouse=null;
$products=$counts=[];

function count_check(bool $result, string $message): void
{
    if (!$result) throw new RuntimeException($message);
}

try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)')->execute([$key,$key]);
    $warehouse=(int)$pdo->lastInsertId();
    $product=$pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status,tracking_type)
        VALUES(?,'QA','QA R10','',0,10,'UND',1,?)");
    $pdo->beginTransaction();
    foreach (['LOT','NONE','NONE'] as $index=>$track) {
        $product->execute([$key.'-'.$index,$track]);
        $products[]=(int)$pdo->lastInsertId();
        warehouse_apply_stock_delta($pdo,$products[$index],10.0,STOCK_MOVEMENT_ENTRY,$user,'QA count',null,null,null,null,$warehouse,40);
    }
    warehouse_apply_lot_delta($pdo,$products[0],$warehouse,$key.'-A',null,6);
    warehouse_apply_lot_delta($pdo,$products[0],$warehouse,$key.'-B',null,4);
    $pdo->commit();

    $url='/modules/inventory/counts.php';
    $post=['action'=>'create','warehouse_id'=>$warehouse,'tolerance_qty'=>'0.250','request_key'=>$key.'-create'];
    [$status,$created]=$http->request($url,$post);
    count_check($status===200,'No se genero el corte: '.json_encode($created));
    $counts[]=$created['count_id'];
    [$status,$repeat]=$http->request($url,$post);
    count_check($status===200 && $repeat['count_id']===$created['count_id'],'El reintento duplico el conteo.');
    [$status,$current]=$http->request($url.'?id='.$created['count_id']);
    count_check($status===200 && count($current['lines'])===4,'No existen cuatro posiciones.');
    [$lotA,$lotB,$item,$pending]=$current['lines'];
    count_check($lotA['lot_number']===$key.'-A' && (float)$lotA['snapshot_qty']===6.0
        && $lotB['lot_number']===$key.'-B' && (float)$lotB['snapshot_qty']===4.0,'El corte de lotes duplico las existencias.');
    $record=static fn (array $line,string $qty): array=>[
        'action'=>'record','count_id'=>$created['count_id'],'line_id'=>$line['id'],'version'=>0,'counted_qty'=>$qty,
    ];
    [$status]=$http->request($url,$record($lotA,'6.001'));
    count_check($status===200,'No se guardo la primera captura.');
    [$status]=$http->request($url,$record($lotA,'7.000'));
    count_check($status===409,'Una revision antigua sobreescribio la captura.');
    [$status]=$http->request($url,$record($lotB,'4'));
    count_check($status===200,'No se guardo el segundo lote.');
    [$status]=$http->request($url,$record($item,'8'));
    count_check($status===200,'No se guardo la discrepancia.');

    $pdo->beginTransaction();
    warehouse_apply_stock_delta($pdo,$products[1],1.0,STOCK_MOVEMENT_ENTRY,$user,'QA after capture',null,null,null,null,$warehouse,4);
    warehouse_apply_stock_delta($pdo,$products[2],1.0,STOCK_MOVEMENT_ENTRY,$user,'QA before capture',null,null,null,null,$warehouse,4);
    $pdo->commit();
    [$status]=$http->request($url,$record($pending,'11'));
    count_check($status===409,'Se acepto un conteo afectado por un movimiento intermedio.');
    foreach (['review','close'] as $action) {
        [$status]=$http->request($url,['action'=>$action,'count_id'=>$created['count_id']]);
        count_check($status===200,'Fallo la transicion '.$action);
    }
    [$status]=$http->request($url,array_replace($record($lotA,'7'),['version'=>1]));
    count_check($status===409,'Un conteo cerrado acepto otra captura.');

    [$status,$extra]=$http->request($url,['action'=>'create','warehouse_id'=>$warehouse,'product_id'=>$products[2],'request_key'=>$key.'-cancelled']);
    count_check($status===200,'No se pudo abrir un conteo separado.');
    $counts[]=$extra['count_id'];
    [$status]=$http->request($url,['action'=>'cancel','count_id'=>$extra['count_id']]);
    count_check($status===200,'No se pudo cancelar el conteo.');
    $report='/modules/reportes/consulta.php?report=R10&warehouse_id='.$warehouse;
    [$status,$metrics]=$http->request($report);
    count_check($status===200 && $metrics['meta']['total_rows']===4 && $metrics['kpis'][0]['numerator']===2
        && $metrics['kpis'][0]['denominator']===3 && (float)$metrics['kpis'][0]['value']===66.67
        && (float)$metrics['kpis'][1]['value']===75.0,'El reporte mezcla cancelados o denominadores.');
    count_check(count($metrics['charts'])===2 && (float)$metrics['kpis'][3]['value']===8.004,
        'El ajuste posterior altero la diferencia valorizada del corte.');
    count_check($metrics['meta']['state']==='PARTIAL_COVERAGE' && end($metrics['kpis'])['value']===1,'Falta informar la línea de conteo pendiente.');
    [$status,$cancelled]=$http->request($report.'&count_id='.$extra['count_id']);
    count_check($status===200 && $cancelled['meta']['state']==='NO_DATA' && $cancelled['kpis'][0]['value']===null
        && $cancelled['kpis'][0]['denominator']===0,'Una sesión anulada generó exactitud o se confundió con conteo incompleto.');
    $today=(new DateTimeImmutable('today',new DateTimeZone('America/Lima')))->format('Y-m-d');
    [$sourceStatus,$source]=$http->request('/modules/reportes/consulta.php?report=R10&date_from='.$today.'&date_to='.$today);
    [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-I01&date_from='.$today.'&date_to='.$today);
    count_check($sourceStatus===200 && $seriesStatus===200 && count($series['rows'])===1
        && $series['rows'][0]['numerator']===$source['kpis'][0]['numerator']
        && $series['rows'][0]['denominator']===$source['kpis'][0]['denominator']
        && $series['rows'][0]['value']===$source['kpis'][0]['value'], 'La serie de exactitud no concilia con R10.');
    [$status, , $csv] = $http->request($report.'&format=csv');
    count_check($status===200 && str_contains($csv,$key.'-0'),'Fallo el CSV de conteos.');
    $event=$pdo->prepare('SELECT COUNT(*) FROM tbl_inventory_count_capture WHERE line_id=?');
    $event->execute([$lotA['id']]);
    count_check((int)$event->fetchColumn()===1,'El conflicto genero otra captura.');
    $state=$pdo->prepare('SELECT quantity FROM tbl_warehouse_stock WHERE warehouse_id=? AND product_id=?');
    $state->execute([$warehouse,$products[1]]);
    count_check((float)$state->fetchColumn()===11.0,'El conteo modifico los saldos.');
    echo "PASS physical count cut, lots, retry, movement conflict, audit, cancellation, metrics and CSV\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach ($counts as $id) {
        $pdo->prepare('DELETE e FROM tbl_inventory_count_capture e JOIN tbl_inventory_count_line l ON l.id=e.line_id WHERE l.count_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_inventory_count_line WHERE count_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_inventory_count WHERE id=?')->execute([$id]);
    }
    $pdo->prepare('DELETE FROM tbl_document_request WHERE operation=? AND request_key IN (?,?)')->execute(['inventory_count_create',$key.'-create',$key.'-cancelled']);
    foreach ($products as $id) {
        foreach (['tbl_product_lot','tbl_warehouse_movement','tbl_warehouse_stock'] as $table)
            $pdo->prepare("DELETE FROM {$table} WHERE product_id=?")->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$id]);
    }
    if ($warehouse) $pdo->prepare('DELETE FROM tbl_warehouse WHERE id=?')->execute([$warehouse]);
}
