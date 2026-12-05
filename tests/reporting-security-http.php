<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (!str_ends_with(DB,'_qa')) throw new RuntimeException('Use una base QA.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$key='QA-XSS-'.bin2hex(random_bytes(6));$payload='<img src=x onerror=alert(1)>';
$warehouse=$product=$observation=null;
function jsonBoundary(int $status,?array $body,array $headers,int $expected):void {
    $joined=implode("\n",$headers);
    if ($status!==$expected || !is_array($body)
        || !preg_match('/^Content-Type:\s*application\/json(?:;|\s|$)/im',$joined)
        || !preg_match('/^X-Content-Type-Options:\s*nosniff\s*$/im',$joined)) {
        throw new RuntimeException('Fallo el límite de contenido JSON o nosniff para HTTP '.$expected.'.');
    }
}
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)')->execute([$key,$key]);$warehouse=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA',?,'',4,1,'NIU',1)")->execute([$key,$payload]);$product=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,reserved_quantity) VALUES(?,?,0,0)')->execute([$warehouse,$product]);
    [$status,$body,,$headers]=$http->request('/modules/inventory/counts.php?mode=catalog&q='.rawurlencode($key));
    jsonBoundary($status,$body,$headers,200);
    if (($body['products'][0]['name']??null)!==$payload) throw new RuntimeException('El catálogo no preservó el texto como dato JSON.');
    [$status,$body,,$headers]=$http->request('/modules/reportes/consulta.php?report=R08&q='.rawurlencode($key));
    jsonBoundary($status,$body,$headers,200);
    if (($body['rows'][0]['product_name']??null)!==$payload) throw new RuntimeException('El reporte no preservó el texto como dato JSON.');
    $input=['action'=>'create','request_key'=>$key,'product_id'=>$product,'warehouse_id'=>$warehouse,
        'requested_qty'=>'1','disposition'=>'LOST','channel'=>$payload];
    [$status,$body,,$headers]=$http->request('/modules/inventory/demand-observation.php',$input);
    jsonBoundary($status,$body,$headers,200);$observation=(int)($body['id']??0);
    if (!$observation) throw new RuntimeException('No se registró la evaluación QA.');
    [$status,$body,,$headers]=$http->request('/modules/reportes/consulta.php?report=R11&q='.rawurlencode($key));
    jsonBoundary($status,$body,$headers,200);
    if (($body['rows'][0]['channel']??null)!==$payload) throw new RuntimeException('El canal no se preservó como dato JSON.');
    $today=(new DateTimeImmutable('today',new DateTimeZone('America/Lima')))->format('Y-m-d');
    [$sourceStatus,$source]=$http->request('/modules/reportes/consulta.php?report=R11&date_from='.$today.'&date_to='.$today);
    [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-I02&date_from='.$today.'&date_to='.$today);
    if ($sourceStatus!==200 || $seriesStatus!==200 || $series['rows'][0]['numerator']!==$source['kpis'][2]['numerator']
        || $series['rows'][0]['denominator']!==$source['kpis'][2]['denominator'] || $series['rows'][0]['value']!==$source['kpis'][2]['value']) throw new RuntimeException('La serie de faltantes no concilia con R11.');
    [$status,$body,,$headers]=$http->request('/modules/inventory/demand-observation.php',
        ['action'=>'cancel','id'=>$observation,'reason'=>$payload]);
    jsonBoundary($status,$body,$headers,200);
    [$status,$body,,$headers]=$http->request('/modules/reportes/seguimiento-calidad.php',
        ['action'=>'review','rule'=>'stock_total','entity_id'=>$product,'scope_id'=>0,'version'=>0,'review_status'=>'IN_REVIEW','assigned_to'=>$user]);
    jsonBoundary($status,$body,$headers,200);
    echo "PASS reporting JSON boundaries, nosniff and hostile text preserved as data\n";
} finally {
    if ($product) {
        $pdo->prepare("DELETE FROM tbl_reporting_quality_event WHERE rule_code='stock_total' AND entity_id=?")->execute([$product]);
        $pdo->prepare("DELETE FROM tbl_reporting_quality_case WHERE rule_code='stock_total' AND entity_id=?")->execute([$product]);
    }
    if ($observation) {
        $pdo->prepare('DELETE FROM tbl_demand_observation_cancellation WHERE observation_id=?')->execute([$observation]);
        $pdo->prepare('DELETE FROM tbl_demand_observation WHERE id=?')->execute([$observation]);
    }
    if ($product) {
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
    }
    if ($warehouse) $pdo->prepare('DELETE FROM tbl_warehouse WHERE id=?')->execute([$warehouse]);
}
