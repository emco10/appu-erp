<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../global/connection.php';
require_once __DIR__ . '/qa-http-client.php';
if (!str_ends_with(DB, '_qa')) throw new RuntimeException('Use una base _qa.');
$http = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765', DB);
$key = 'QA-R02-' . bin2hex(random_bytes(4));
$quotes = $orders = [];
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
    $url='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R02','date_from'=>$old,'date_to'=>$today->format('Y-m-d'),'q'=>$key]);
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
    foreach ($quotes as $id) $pdo->prepare("DELETE FROM tbl_document_flow WHERE source_type='quotation' AND source_id=?")->execute([$id]);
    if ($invoice) $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$invoice]);
    foreach ($orders as $id) $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$id]);
    foreach ($quotes as $id) $pdo->prepare('DELETE FROM tbl_quotation WHERE id=?')->execute([$id]);
}
