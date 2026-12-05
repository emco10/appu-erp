<?php
require_once __DIR__.'/qa-commitment-cleanup.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../global/connection.php';
require_once __DIR__ . '/qa-http-client.php';
if (!str_ends_with(DB, '_qa')) throw new RuntimeException('Use una base _qa.');
$http = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765', DB);
$key = 'QA-R02-' . bin2hex(random_bytes(4));
$quotes = $orders = [];
$products = $quoteLines = $orderLines = [];
$invoice = null;
function quotation_report_assert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    $today = new DateTimeImmutable('today',new DateTimeZone('America/Lima'));
    $old=$today->modify('-100 days')->format('Y-m-d');
    $young=$today->modify('-2 days')->format('Y-m-d');
    $insert=$pdo->prepare("INSERT INTO tbl_quotation(number,status,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES(?,?,?,?,? ,?,'','',0,?,?,'PEN',0,0,100,18,118,?,?)");
    foreach ([[$old,1],[$old,1],[$old,2],[$young,1],[$old,1],[$old,1],[$old,1],[$old,1],[$old,1],[$old,1],[$old,1],[$old,1]] as $i=>[$date,$status]) {
        $insert->execute([$key.'-'.$i,$status,$customer,$warehouse,'',$key,$date,$date,$user,$user]);
        $quotes[]=(int)$pdo->lastInsertId();
    }
    $insert=$pdo->prepare("INSERT INTO tbl_sales_order(number,status,quotation_id,customer_id,warehouse_id,customer_name,issue_date,delivery_date,currency,total_sub,total_tax,total_net,user_id,registration_date)
        VALUES(?,?,?,?,?, ?,?,?,'PEN',100,18,118,?,?)");
    foreach ([[$quotes[0],'Confirmada','-90 days'],[$quotes[0],'Pendiente','-80 days'],
        [$quotes[1],'Anulada','-90 days'],[$quotes[4],'Confirmada','-50 days']] as $i=>[$qid,$status,$when]) {
        $event=$today->modify($when)->format('Y-m-d H:i:s');
        $insert->execute([$key.'-O'.$i,$status,$qid,$customer,$warehouse,$key,$old,$old,$user,$event]);
        $orders[]=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO tbl_document_flow(source_type,source_id,target_type,target_id,relationship_type,created_by,registration_date)
            VALUES('quotation',?,'sales_order',?,'CONVERSION',?,?)")->execute([$qid,$orders[$i],$user,$event]);
    }
    $event=$today->modify('-90 days')->format('Y-m-d H:i:s');
    $pdo->prepare("INSERT INTO tbl_invoice(series,number,status,document_subtype,quotation_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id,registration_date)
        VALUES('Q02',?,1,'STANDARD',?,?,?,'',?,'','',0,?,?,'PEN',0,0,100,18,118,?,?,?)")
        ->execute([$key,$quotes[5],$customer,$warehouse,$key,$old,$old,$user,$user,$event]);
    $invoice=(int)$pdo->lastInsertId();
    // An orphan, a contradictory origin and a timestamp preceding issue must not become failed conversions.
    $flow=$pdo->prepare("INSERT INTO tbl_document_flow(source_type,source_id,target_type,target_id,relationship_type,created_by,registration_date)
        VALUES('quotation',?,'sales_order',?,'CONVERSION',?,?)");
    $flow->execute([$quotes[6],2147483000,$user,$event]);
    $flow->execute([$quotes[7],$orders[0],$user,$event]);
    $badDate=$today->modify('-110 days')->format('Y-m-d H:i:s');
    $insert->execute([$key.'-OBAD','Confirmada',$quotes[8],$customer,$warehouse,$key,$old,$old,$user,$badDate]);
    $orders[]=(int)$pdo->lastInsertId();
    foreach ([[$quotes[9],'Confirmada',$today->modify('-70 days')->format('Y-m-d').' 23:59:59'],
        [$quotes[10],'Confirmada',$today->modify('-69 days')->format('Y-m-d').' 00:00:00'],
        [$quotes[11],'Desconocido',$event]] as $i=>[$qid,$state,$created]) {
        $insert->execute([$key.'-OBOUND'.$i,$state,$qid,$customer,$warehouse,$key,$old,$old,$user,$created]);
        $orders[]=(int)$pdo->lastInsertId();
    }
    $productInsert=$pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','Artículo R02','',0,10,'NIU',1)");
    foreach ([0,1] as $i) { $productInsert->execute([$key.'-P'.$i]); $products[]=(int)$pdo->lastInsertId(); }
    $lineInsert=$pdo->prepare("INSERT INTO tbl_quotation_detail(quotation_id,item_id,item_name,item_description,item_unit_price,item_quantity,item_discounted_total)
        VALUES(?,?,'Artículo QA','',10,?,?)");
    foreach ([[$quotes[0],$products[0],10],[$quotes[0],$products[1],5],[$quotes[5],$products[0],2],[$quotes[2],$products[0],1]] as [$qid,$product,$qty]) {
        $lineInsert->execute([$qid,$product,$qty,$qty*10]); $quoteLines[]=(int)$pdo->lastInsertId();
    }
    $lineInsert=$pdo->prepare("INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_total)
        VALUES(?,?,'QA','Artículo QA','',?,10,?)");
    foreach ([[$orders[0],3],[$orders[1],2],[$orders[0],3],[$orders[0],1]] as [$order,$qty]) {
        $lineInsert->execute([$order,$products[0],$qty,$qty*10]); $orderLines[]=(int)$pdo->lastInsertId();
    }
    $app=$pdo->prepare("INSERT INTO tbl_document_line_application(source_type,source_id,source_line_id,target_type,target_id,target_line_id,stage,quantity,status,created_by)
        VALUES('quotation',?,?,'sales_order',?,?,'CONVERSION',?,?,?)");
    $app->execute([$quotes[0],$quoteLines[0],$orders[0],$orderLines[0],3,'ACTIVE',$user]);
    $app->execute([$quotes[0],$quoteLines[0],$orders[1],$orderLines[1],2,'ACTIVE',$user]);
    $app->execute([$quotes[0],$quoteLines[1],$orders[0],$orderLines[2],1,'ACTIVE',$user]);
    $app->execute([$quotes[5],$quoteLines[2],$orders[0],$orderLines[2],1,'REVERSED',$user]);
    $app->execute([$quotes[2],$quoteLines[3],$orders[0],$orderLines[3],1,'ACTIVE',$user]);
    $url='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R02','date_from'=>$old,'date_to'=>$today->format('Y-m-d'),'q'=>$key]);
    foreach (['','7'] as $window) {
        $period=['date_from'=>$old,'date_to'=>$old];
        $sourceQuery=http_build_query(['report'=>'R02']+$period+['maturity'=>$window]);
        $seriesQuery=http_build_query(['report'=>'R33','metric'=>'KPI-V02']+$period+['series_maturity'=>$window]);
        [$sourceStatus,$source]=$http->request('/modules/reportes/consulta.php?'.$sourceQuery);
        [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?'.$seriesQuery);
        quotation_report_assert($sourceStatus===200 && $seriesStatus===200 && count($series['rows'])===1
            && $series['rows'][0]['numerator']===$source['kpis'][3]['numerator']
            && $series['rows'][0]['denominator']===$source['kpis'][3]['denominator']
            && $series['rows'][0]['value']===$source['kpis'][3]['value'], 'La serie de cotizaciones no concilia con R02 en su ventana.');
        parse_str((string)parse_url($series['rows'][0]['source_path']??'',PHP_URL_QUERY),$link);
        quotation_report_assert(($link['report']??null)==='R02' && ($link['linked']??null)==='1'
            && ($link['date_from']??null)===$old && ($link['date_to']??null)===$old
            && ($link['maturity']??'')===$window, 'El enlace de la serie no preserva periodo o ventana.');
    }
    [$immatureStatus,$immatureSeries]=$http->request('/modules/reportes/consulta.php?'.http_build_query([
        'report'=>'R33','metric'=>'KPI-V02','date_from'=>$young,'date_to'=>$young]));
    quotation_report_assert($immatureStatus===200 && $immatureSeries['rows'][0]['denominator']===0
        && $immatureSeries['rows'][0]['value']===null && $immatureSeries['rows'][0]['state']==='Sin cohorte elegible',
        'Una cohorte inmadura se presentó como tasa medida.');
    [$status,$result]=$http->request($url);
    quotation_report_assert($status===200 && $result['meta']['total_rows']===12, 'Cohorte incorrecta: '.json_encode($result));
    quotation_report_assert($result['kpis'][1]['value']===6 && $result['kpis'][2]['value']===3
        && abs($result['kpis'][3]['value']-50.0)<0.01, 'Conteo o tasa incorrectos.');
    $byNumber=array_column($result['rows'],null,'number');
    quotation_report_assert($byNumber[$key.'-0']['classification']==='Convertida'
        && $byNumber[$key.'-1']['classification']==='Sin conversión vigente en ventana'
        && $byNumber[$key.'-2']['classification']==='Anulada o cancelada'
        && $byNumber[$key.'-3']['classification']==='Cohorte inmadura'
        && $byNumber[$key.'-4']['classification']==='Sin conversión vigente en ventana'
        && $byNumber[$key.'-5']['classification']==='Convertida'
        && $byNumber[$key.'-6']['classification']==='Evidencia inconsistente'
        && $byNumber[$key.'-7']['classification']==='Evidencia inconsistente'
        && $byNumber[$key.'-8']['classification']==='Evidencia inconsistente'
        && $byNumber[$key.'-9']['classification']==='Convertida'
        && $byNumber[$key.'-10']['classification']==='Sin conversión vigente en ventana'
        && $byNumber[$key.'-11']['classification']==='Evidencia inconsistente', 'Clasificación incorrecta.');
    quotation_report_assert($result['kpis'][5]['value']===4
        && str_contains($byNumber[$key.'-6']['evidence_issue'],'Destino ausente')
        && str_contains($byNumber[$key.'-7']['evidence_issue'],'Origen contradictorio')
        && str_contains($byNumber[$key.'-8']['evidence_issue'],'anterior')
        && str_contains($byNumber[$key.'-11']['evidence_issue'],'Estado de destino desconocido'), 'No se explicaron las excepciones.');
    quotation_report_assert(count($result['charts'])===3
        && $result['charts'][0]['series'][0]['value']===12
        && $result['charts'][0]['series'][1]['value']===6
        && $result['charts'][0]['series'][2]['value']===3
        && $result['charts'][1]['series'][0]['label']===substr($old,0,7).'-01'
        && (int)$result['charts'][1]['series'][0]['evaluated_rows']===6
        && (int)$result['charts'][1]['series'][0]['numerator']===3
        && (float)$result['charts'][1]['series'][0]['value']===50.0
        && (int)$result['charts'][2]['series'][0]['evaluated_rows']===6
        && (int)$result['charts'][2]['series'][0]['numerator']===3, 'Los gráficos no concilian con la cohorte.');
    [$status,$convertedOnly]=$http->request($url.'&cohort_state=converted');
    quotation_report_assert($status===200 && $convertedOnly['meta']['total_rows']===3
        && count($convertedOnly['rows'])===3 && $convertedOnly['kpis'][2]['value']===3,
        'El filtro de conversión no reproduce el detalle.');
    [$status,$exceptionsOnly]=$http->request($url.'&cohort_state=inconsistent');
    quotation_report_assert($status===200 && $exceptionsOnly['meta']['total_rows']===4
        && $exceptionsOnly['kpis'][5]['value']===4 && $exceptionsOnly['kpis'][3]['value']===null,
        'El filtro de incidencias no reproduce el detalle o inventa una tasa.');
    [$status,$sellerOnly]=$http->request($url.'&seller_id='.$user);
    quotation_report_assert($status===200 && $sellerOnly['meta']['total_rows']===12,
        'El filtro de vendedor no respeta el universo.');
    [$status,$lineResult]=$http->request($url.'&grain=line');
    quotation_report_assert($status===200 && $lineResult['meta']['total_rows']===4
        && $lineResult['kpis']===$result['kpis']
        && !in_array('total_net',array_column($lineResult['columns'],'key'),true),
        'El grano de línea alteró los KPI o incluyó el total repetido de cabecera.');
    $byLine=array_column($lineResult['rows'],null,'line_id');
    quotation_report_assert((float)$byLine[$quoteLines[0]]['applied_qty']===5.0
        && $byLine[$quoteLines[0]]['line_evidence']==='Aplicaciones activas verificadas'
        && $byLine[$quoteLines[1]]['applied_qty']===null
        && $byLine[$quoteLines[1]]['line_evidence']==='Aplicación de línea inconsistente'
        && $byLine[$quoteLines[2]]['applied_qty']===null
        && $byLine[$quoteLines[2]]['line_evidence']==='Sin aplicaciones activas por línea'
        && $byLine[$quoteLines[3]]['applied_qty']===null
        && $byLine[$quoteLines[3]]['line_evidence']==='Cotización no vigente con aplicaciones activas',
        'Cantidades de línea, reversión o evidencia incorrectas.');
    [$status,$linePage]=$http->request($url.'&grain=line&page_size=1&page=2');
    quotation_report_assert($status===200 && count($linePage['rows'])===1 && $linePage['kpis']===$result['kpis'],
        'La paginación de líneas alteró los indicadores.');
    [$status,,$lineCsv]=$http->request($url.'&grain=line&format=csv');
    quotation_report_assert($status===200 && str_contains($lineCsv,'Cantidad aplicada observada'), 'CSV sin detalle de líneas.');
    $lineInsert->execute([$orders[0],$products[0],6,60]); $extraLine=(int)$pdo->lastInsertId(); $orderLines[]=$extraLine;
    $app->execute([$quotes[0],$quoteLines[0],$orders[0],$extraLine,6,'ACTIVE',$user]);
    $extraApplication=(int)$pdo->lastInsertId();
    [$status,$overApplied]=$http->request($url.'&grain=line');
    $overLine=array_column($overApplied['rows'],null,'line_id')[$quoteLines[0]];
    quotation_report_assert($status===200 && $overLine['applied_qty']===null
        && $overLine['line_evidence']==='Cantidad aplicada supera el origen', 'No se detectó la sobreaplicación.');
    $pdo->prepare('DELETE FROM tbl_document_line_application WHERE id=?')->execute([$extraApplication]);
    $pdo->prepare("UPDATE tbl_sales_order SET status='Atendida' WHERE id=?")->execute([$orders[0]]);
    [$status,$fulfilled]=$http->request($url);
    $fulfilledQuote=array_column($fulfilled['rows'],null,'number')[$key.'-0'];
    quotation_report_assert($status===200 && $fulfilledQuote['classification']==='Convertida'
        && $fulfilled['kpis'][2]['value']===3, 'Una orden atendida dejó de contar como conversión vigente.');
    [$status,$fulfilledLines]=$http->request($url.'&grain=line');
    $fulfilledLine=array_column($fulfilledLines['rows'],null,'line_id')[$quoteLines[0]];
    quotation_report_assert($status===200 && (float)$fulfilledLine['applied_qty']===5.0
        && $fulfilledLine['line_evidence']==='Aplicaciones activas verificadas', 'Una orden atendida perdió su aplicación válida.');
    [$status,$shortWindow]=$http->request($url.'&maturity=7');
    quotation_report_assert($status===200 && $shortWindow['kpis'][1]['value']===6
        && $shortWindow['kpis'][2]['value']===0 && $shortWindow['kpis'][3]['value']==0, 'Ventana de siete días incorrecta.');
    quotation_report_assert($byNumber[$key.'-0']['converted_amount']===null, 'Se inventó un monto convertido.');
    [$status,$page]=$http->request($url.'&page_size=1&page=2');
    quotation_report_assert($status===200 && count($page['rows'])===1 && $page['kpis']===$result['kpis'], 'Paginación alteró los KPI.');
    [$status,,$csv]=$http->request($url.'&format=csv');
    quotation_report_assert($status===200 && str_contains($csv,$key.'-0'), 'Exportación no coincide.');
    [$status]=$http->request($url.'&maturity=200');
    quotation_report_assert($status===422, 'Se aceptó una ventana no registrada.');
    echo "PASS R02 conversion, maturity, cancellation, duplicate destinations and pagination\n";
} finally {
    foreach ($quotes as $id) $pdo->prepare("DELETE FROM tbl_document_line_application WHERE source_type='quotation' AND source_id=?")->execute([$id]);
    foreach ($quotes as $id) $pdo->prepare("DELETE FROM tbl_document_flow WHERE source_type='quotation' AND source_id=?")->execute([$id]);
    if ($invoice) $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$invoice]);
    foreach ($orderLines as $id) $pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE id=?')->execute([$id]);
    foreach ($quoteLines as $id) $pdo->prepare('DELETE FROM tbl_quotation_detail WHERE id=?')->execute([$id]);
    foreach ($orders as $id) { app_qa_cleanup_commitment($pdo,(int)$id); $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$id]); }
    foreach ($quotes as $id) $pdo->prepare('DELETE FROM tbl_quotation WHERE id=?')->execute([$id]);
    foreach ($products as $id) $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$id]);
}
