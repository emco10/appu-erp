<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$key='qa_cycle_'.bin2hex(random_bytes(8));$ids=[];$quote=0;$secondQuote=0;
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    if (!$user || !$customer || !$warehouse) throw new RuntimeException('Faltan datos base QA.');
    $q=$pdo->prepare("INSERT INTO tbl_quotation(number,status,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES(?,1,?,?,'','QA ciclo','','',0,'2000-01-01','2000-01-01','PEN',0,0,0,0,0,?,?)");
    $q->execute([$key,$customer,$warehouse,$user,$user]);$quote=(int)$pdo->lastInsertId();
    $endpoint='/modules/ventas/solicitudes-comerciales.php';
    $create=['action'=>'create','request_key'=>$key.'_create','received_at'=>'2000-01-01 09:00:00','external_reference'=>$key,'customer_id'=>$customer];
    [$status,$created]=$http->request($endpoint,$create);$first=(int)($created['request_id']??0);if ($status!==200 || !$first) throw new RuntimeException('No se registró la solicitud QA.');$ids[]=$first;
    [$status,$retry]=$http->request($endpoint,$create);if ($status!==200 || (int)$retry['request_id']!==$first) throw new RuntimeException('El reintento duplicó la solicitud.');
    [$status]=$http->request($endpoint,array_replace($create,['external_reference'=>'distinto']));if ($status!==409) throw new RuntimeException('La clave aceptó otro contenido.');
    [$status,$found]=$http->request($endpoint.'?mode=quotations&q='.rawurlencode($key));
    if ($status!==200 || !in_array($quote,array_map('intval',array_column($found['quotations'],'id')),true)) throw new RuntimeException('No se encontró la cotización existente.');
    $link=['action'=>'link','request_key'=>$key.'_link','id'=>$first,'revision'=>1,'quotation_id'=>$quote,'issued_at'=>'2000-01-01 10:00:00'];
    [$status]=$http->request($endpoint,array_replace($link,['issued_at'=>'2000-01-01 08:00:00','request_key'=>$key.'_invalid']));if ($status!==422) throw new RuntimeException('Se aceptaron fechas invertidas.');
    [$status]=$http->request($endpoint,array_replace($link,['issued_at'=>'2000-01-02 10:00:00','request_key'=>$key.'_date_mismatch']));if ($status!==422) throw new RuntimeException('Se aceptó una emisión declarada en fecha distinta a la cotización.');
    [$status]=$http->request($endpoint,$link);if ($status!==200) throw new RuntimeException('No se vinculó la cotización.');
    [$status]=$http->request($endpoint,$link);if ($status!==200) throw new RuntimeException('El vínculo no toleró reintento.');
    [$status,$detail]=$http->request($endpoint.'?id='.$first);
    if ($status!==200 || (int)$detail['request']['revision']!==2 || count($detail['events'])!==2) throw new RuntimeException('La revisión o el historial del vínculo no coinciden.');
    [$status]=$http->request($endpoint,['action'=>'cancel','request_key'=>$key.'_stale','id'=>$first,'revision'=>1,'reason'=>'']);if ($status!==409) throw new RuntimeException('Una revisión obsoleta anuló la solicitud.');
    $create['request_key']=$key.'_second';[$status,$second]=$http->request($endpoint,$create);$secondId=(int)($second['request_id']??0);if ($status!==200 || !$secondId) throw new RuntimeException('No se registró la segunda solicitud.');$ids[]=$secondId;
    $duplicate=array_replace($link,['request_key'=>$key.'_duplicate','id'=>$secondId,'revision'=>1]);[$status]=$http->request($endpoint,$duplicate);if ($status!==200) throw new RuntimeException('No se registró la referencia múltiple para QA.');
    $report='/modules/reportes/consulta.php?report=R04&date_from=2000-01-01&date_to=2000-01-01&q='.rawurlencode($key);
    [$status,$ambiguous]=$http->request($report);if ($status!==200 || $ambiguous['meta']['total_rows']!==2 || $ambiguous['kpis'][0]['value']!==null || $ambiguous['kpis'][2]['denominator']!==2 || $ambiguous['kpis'][3]['numerator']!==2 || $ambiguous['kpis'][3]['denominator']!==2) throw new RuntimeException('La referencia múltiple se presentó como medición válida.');
    [$status,$ambiguousPairs]=$http->request($report.'&cycle_scope=pairs');
    if ($status!==200 || $ambiguousPairs['meta']['total_rows']!==2 || $ambiguousPairs['kpis'][2]['numerator']!==0
        || $ambiguousPairs['kpis'][2]['denominator']!==2) throw new RuntimeException('El detalle de pares ocultó la evidencia ambigua.');
    [$status,$ambiguousMeasured]=$http->request($report.'&cycle_scope=measured');
    if ($status!==200 || $ambiguousMeasured['meta']['total_rows']!==0 || $ambiguousMeasured['kpis'][0]['value']!==null
        || $ambiguousMeasured['kpis'][2]['value']!==null) throw new RuntimeException('Los vínculos ambiguos se mostraron como pares medidos.');
    [$status]=$http->request($endpoint,['action'=>'remove','request_key'=>$key.'_remove','id'=>$secondId,'revision'=>2,'quotation_id'=>$quote,'reason'=>'']);if ($status!==200) throw new RuntimeException('No se retiró el vínculo.');
    $pdo->prepare('UPDATE tbl_sales_cycle_quotation SET issued_at=? WHERE request_id=? AND quotation_id=?')->execute(['2000-01-02 10:00:00',$first,$quote]);
    [$status,$inconsistent]=$http->request($report);
    if ($status!==200 || $inconsistent['kpis'][0]['value']!==null || $inconsistent['kpis'][2]['numerator']!==0
        || $inconsistent['kpis'][2]['denominator']!==1
        || !array_filter($inconsistent['rows'],static fn(array $row):bool=>(int)$row['request_id']===$first && $row['classification']==='Fechas inconsistentes')) {
        throw new RuntimeException('Una emisión con fecha distinta al documento se presentó como medible.');
    }
    $pdo->prepare('UPDATE tbl_sales_cycle_quotation SET issued_at=? WHERE request_id=? AND quotation_id=?')->execute(['2000-01-01 10:00:00',$first,$quote]);
    [$status,$measured]=$http->request($report);if ($status!==200 || $measured['meta']['total_rows']!==2 || (float)$measured['kpis'][0]['value']!==1.0 || $measured['kpis'][0]['sample_size']!==1 || $measured['kpis'][2]['denominator']!==1 || $measured['kpis'][3]['numerator']!==1 || $measured['kpis'][3]['denominator']!==2) throw new RuntimeException('La mediana o cobertura no concilian tras retirar el vínculo.');
    // Two quotations from one request contribute two observed pairs, but only one linked request.
    $q=$pdo->prepare("INSERT INTO tbl_quotation(number,status,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES(?,1,?,?,'','QA ciclo','','',0,'2000-01-01','2000-01-01','PEN',0,0,0,0,0,?,?)");
    $q->execute([$key.'_two',$customer,$warehouse,$user,$user]);$secondQuote=(int)$pdo->lastInsertId();
    [$status]=$http->request($endpoint,['action'=>'link','request_key'=>$key.'_link_two','id'=>$first,'revision'=>2,'quotation_id'=>$secondQuote,'issued_at'=>'2000-01-01 12:00:00']);
    if ($status!==200) throw new RuntimeException('No se vinculó la segunda cotización.');
    [$status,$twoPairs]=$http->request($report);
    if ($status!==200 || $twoPairs['meta']['total_rows']!==3 || (float)$twoPairs['kpis'][0]['value']!==2.0
        || (float)$twoPairs['kpis'][1]['value']!==3.0 || $twoPairs['kpis'][0]['sample_size']!==2
        || $twoPairs['kpis'][2]['numerator']!==2 || $twoPairs['kpis'][2]['denominator']!==2
        || $twoPairs['kpis'][3]['numerator']!==1 || $twoPairs['kpis'][3]['denominator']!==2) {
        throw new RuntimeException('La mediana, p90 o cobertura confunden solicitudes con pares de cotizaciones.');
    }
    [$sourceStatus,$monthlySource]=$http->request('/modules/reportes/consulta.php?report=R04&date_from=2000-01-01&date_to=2000-01-31');
    [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-V03&date_from=2000-01-01&date_to=2000-02-29');
    $point=$series['rows'][0]??[];
    if ($sourceStatus!==200 || $seriesStatus!==200 || count($series['rows'])!==2
        || $point['value']!==$monthlySource['kpis'][0]['value'] || $point['sample_size']!==$monthlySource['kpis'][0]['sample_size']
        || $point['coverage_numerator']!==$monthlySource['kpis'][2]['numerator'] || $point['coverage_denominator']!==$monthlySource['kpis'][2]['denominator']
        || $point['numerator']!==null || $point['denominator']!==null || $point['definition_version']!=='0.2'
        || !str_contains($point['source_path']??'','report=R04') || !str_contains($point['source_path']??'','date_to=2000-01-31')) {
        throw new RuntimeException('La serie de respuesta no concilia con R04 o confunde mediana y tasa.');
    }
    [$status,,$seriesCsv]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-V03&date_from=2000-01-01&date_to=2000-01-31&format=csv');
    if ($status!==200 || !str_contains($seriesCsv,'Pares vinculados') || !str_contains($seriesCsv,'2000-01-01')) throw new RuntimeException('La exportación de la serie no conserva muestra, cobertura y período.');
    $quotePaths=array_column($twoPairs['rows'],'quotation_path');
    if (!in_array('/views/trazabilidad/flujo?type=quotation&id='.$quote,$quotePaths,true)
        || !in_array('/views/trazabilidad/flujo?type=quotation&id='.$secondQuote,$quotePaths,true)) {
        throw new RuntimeException('Las cotizaciones medidas no enlazan a su trazabilidad real.');
    }
    foreach (['measured'=>2,'pairs'=>2,'open'=>3] as $scope=>$expected) {
        [$status,$filtered]=$http->request($report.'&cycle_scope='.$scope);
        if ($status!==200 || $filtered['meta']['total_rows']!==$expected || count($filtered['rows'])!==$expected
            || ($filtered['meta']['filters']['cycle_scope']??null)!==$scope) {
            throw new RuntimeException('El detalle no reproduce el filtro de cobertura '.$scope.'.');
        }
        [$status,,$filteredCsv]=$http->request($report.'&cycle_scope='.$scope.'&format=csv');
        if ($status!==200 || !str_contains($filteredCsv, $key) || ($scope==='measured' && str_contains($filteredCsv,'Sin cotización vinculada'))) {
            throw new RuntimeException('La exportación no conserva el detalle de cobertura '.$scope.'.');
        }
    }
    [$status]=$http->request($report.'&cycle_scope='.rawurlencode("measured' OR 1=1"));
    if ($status!==422) throw new RuntimeException('Se aceptó un filtro de cobertura no autorizado.');
    if (($twoPairs['kpis'][0]['filter']['cycle_scope']??null)!=='measured'
        || ($twoPairs['kpis'][2]['filter']['cycle_scope']??null)!=='pairs'
        || ($twoPairs['kpis'][3]['filter']['cycle_scope']??null)!=='open') {
        throw new RuntimeException('Las tarjetas no identifican el detalle de su universo.');
    }
    [$status,,$csv]=$http->request($report.'&format=csv');if ($status!==200 || !str_contains($csv,'Horas corridas') || !str_contains($csv,$key)) throw new RuntimeException('El CSV del ciclo no conserva la consulta.');
    [$status]=$http->request($endpoint,['action'=>'cancel','request_key'=>$key.'_cancel','id'=>$first,'revision'=>3,'reason'=>'']);if ($status!==200) throw new RuntimeException('No se anuló la solicitud.');
    [$status]=$http->request($endpoint,['action'=>'link','request_key'=>$key.'_after_cancel','id'=>$first,'revision'=>4,'quotation_id'=>$quote,'issued_at'=>'2000-01-01 10:00:00']);if ($status!==409) throw new RuntimeException('Una solicitud anulada aceptó vínculos.');
    echo "PASS R04 capture, retry, chronology, document-date consistency, duplicate links, coverage, audit and CSV\n";
} finally {
    foreach ($ids as $id) {
        $pdo->prepare('DELETE FROM tbl_sales_cycle_event WHERE request_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_sales_cycle_quotation WHERE request_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_sales_cycle_request WHERE id=?')->execute([$id]);
    }
    if ($quote) $pdo->prepare('DELETE FROM tbl_quotation WHERE id=?')->execute([$quote]);
    if ($secondQuote) $pdo->prepare('DELETE FROM tbl_quotation WHERE id=?')->execute([$secondQuote]);
    $pdo->prepare("DELETE FROM tbl_document_request WHERE operation LIKE 'sales_cycle_%' AND request_key LIKE ?")->execute([$key.'%']);
}
