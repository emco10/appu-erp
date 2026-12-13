<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../global/connection.php';
require_once __DIR__ . '/qa-http-client.php';
require_once __DIR__ . '/../global/reporting/quality-rules.php';
if (!str_ends_with(DB, '_qa')) {
    throw new RuntimeException('Use una base _qa.');
}
$http = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765', DB);
$url = '/modules/reportes/consulta.php?report=R31&rule=';
$key = 'QA-R31-' . bin2hex(random_bytes(4));
$products = $docs = $credits = $movements = [];
$customer = $provider = $invoice = $warehouse = null;
$cleanupSnapshot = false;
$observedDate = null;

function quality_check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

try {
    [$status,$empty] = $http->request($url.'overapplied');
    quality_check($status === 200 && $empty['kpis'][2]['value'] === null && $empty['kpis'][2]['denominator'] === 0,
        'Un universo sin datos aparecio como conforme.');
    [$status] = $http->request($url.'none');
    quality_check($status === 422, 'Se acepto una regla fuera del catalogo.');
    $pdo->beginTransaction();
    $user = (int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)')->execute([$key,$key]);
    $warehouse = (int)$pdo->lastInsertId();
    $product = $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','QA R31','',?,0,'UND',1)");
    foreach ([[$key,8],[' '.$key,-1],[$key.'-OK',3]] as [$code,$qty]) {
        $product->execute([$code,$qty]);
        $products[] = (int)$pdo->lastInsertId();
    }
    $stock = $pdo->prepare('INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,reserved_quantity) VALUES(?,?,?,?)');
    $stock->execute([$warehouse,$products[0],2,3]);
    $stock->execute([$warehouse,$products[1],-1,0]);
    $stock->execute([$warehouse,$products[2],3,1]);

    $pdo->prepare("INSERT INTO tbl_customer (ruc,business_name,trade_name,email,phone,cellphone,address,department_id,province_id,district_id,
        contact1_name,contact1_phone,contact2_name,contact2_phone,commission)
        VALUES(?,'','','','','','','','','','','','','',0)")->execute([substr($key,0,11)]);
    $customer = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_provider(code,business_name,address,country,city,district,contact1_name,contact1_phone,
        contact2_name,contact2_phone,bank1_name,bank1_currency,bank1_account_number,bank1_account_holder,
        bank2_name,bank2_currency,bank2_account_number,bank2_account_holder)
        VALUES(?,'','','PE','','','','','','','','','','','','','','')")->execute([$key]);
    $provider = (int)$pdo->lastInsertId();
    $header = $pdo->prepare("INSERT INTO tbl_inventory_document(number,document_type,warehouse_id,document_date,status,created_by)
        VALUES(?,'ENTRY',?,?,?,?)");
    foreach ([['unreversed','2026-01-02','Anulado'],['reversed','2026-01-02','Anulado'],['date','0000-00-00','Registrado']] as [$suffix,$date,$state]) {
        $header->execute([$key.'-'.$suffix,$warehouse,$date,$state,$user]);
        $docs[$suffix] = (int)$pdo->lastInsertId();
    }
    $movement = $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,
        observation,source_type,source_id,user_id) VALUES(?,?,?,?,?,'QA',?,?,?)");
    foreach ([
        [1,1,4,null,null], [3,-1,-4,null,null], [9,-1,-4,'inventory_document',2147483000],
        [1,1,4,'inventory_document',$docs['unreversed']], [1,1,4,'inventory_document',$docs['reversed']],
        [5,-1,-4,'inventory_document',$docs['reversed']],
    ] as [$type,$qty,$value,$source,$sourceId]) {
        $movement->execute([$type,$products[0],$warehouse,$qty,$value,$source,$sourceId,$user]);
        $movements[] = (int)$pdo->lastInsertId();
    }

    $pdo->prepare("INSERT INTO tbl_invoice(series,number,status,document_subtype,quotation_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES('Q31',?,1,'STANDARD',0,?,?,'','QA','','',0,CURDATE(),CURDATE(),'PEN',0,0,10,0,10,?,?)")
        ->execute([$key,$customer,$warehouse,$user,$user]);
    $invoice = (int)$pdo->lastInsertId();
    $credit = $pdo->prepare("INSERT INTO tbl_credit_note(series,number,status,referenced_doc_id,referenced_doc_type_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,reason,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES('Q31',?,1,?,1,?,?,'','QA','','',0,CURDATE(),CURDATE(),?,'ANULACION',0,0,5,0,5,?,?)");
    foreach (['MN','USD'] as $currency) {
        $credit->execute([$key.'-'.$currency,$invoice,$customer,$warehouse,$currency,$user,$user]);
        $credits[] = (int)$pdo->lastInsertId();
    }
    $pdo->commit();

    $rules = [
        'stock_total'=>[$products[0]], 'negative_stock'=>[$products[0],$products[1]],
        'movement_reference'=>[$movements[1],$movements[2]], 'duplicate_code'=>[$products[0],$products[1]],
        'customer_required'=>[$customer], 'provider_required'=>[$provider],
        'credit_currency'=>[$credits[1]], 'stock_reversal'=>[$docs['unreversed']], 'document_date'=>[$docs['date']],
    ];
    foreach ($rules as $rule=>$expected) {
        [$status,$report] = $http->request($url.$rule);
        quality_check($status === 200 && $report['meta']['selected_rule'] === $rule,
            'Fallo en '.$rule . ': '.json_encode($report));
        $ids = array_column($report['rows'],'entity_id');
        foreach ($expected as $id) {
            quality_check(in_array($id,$ids,true), 'Excepcion omitida en '.$rule);
        }
        $kpi = $report['kpis'][2];
        quality_check($kpi['denominator']-$kpi['numerator'] === $report['meta']['total_rows']
            && count($report['rule_summary']) === count(app_reporting_quality_rules()), 'Denominador inconsistente en '.$rule);
        $validFixture = ['stock_total'=>$products[2],'negative_stock'=>$products[2],'movement_reference'=>$movements[0],
                'duplicate_code'=>$products[2],'credit_currency'=>$credits[0],'stock_reversal'=>$docs['reversed']][$rule] ?? null;
        if ($validFixture !== null) {
            quality_check(!in_array($validFixture,$ids,true), 'Falso positivo en '.$rule);
        }
    }
    [$status,$dashboard]=$http->request('/modules/reportes/consulta.php?report=R32');
    quality_check($status===200,'No cargó el tablero ejecutivo para controles de calidad.');
    foreach (['stock_total','negative_stock','credit_currency'] as $rule) {
        [$status,$quality]=$http->request($url.$rule);
        $items=array_values(array_filter($dashboard['rows'],static fn($row)=>$row['source']==='R31'
            && str_contains($row['indicator_path']??'', 'rule='.$rule)));
        quality_check($status===200 && count($items)===1
            && $items[0]['value']===$quality['meta']['total_rows'] && $items[0]['sample_size']===$quality['meta']['tested_rows'],
            'El tablero no concilia excepciones o alcance con R31: '.$rule);
    }
    [$status,,$dashboardCsv]=$http->request('/modules/reportes/consulta.php?report=R32&format=csv');
    quality_check($status===200 && str_contains($dashboardCsv,'R31') && !str_contains($dashboardCsv,$key),
        'La exportación del tablero omite calidad o expone identificadores del detalle.');
    [$status, , $csv] = $http->request($url.'provider_required&format=csv');
    quality_check($status === 200 && str_contains($csv,'provider_required') && str_contains($csv,'Evaluados')
        && !str_contains($csv,$key), 'El CSV no explica el universo o expone datos de proveedor.');
    [$status,$page1] = $http->request($url.'duplicate_code&page_size=1');
    [$next,$page2] = $http->request($url.'duplicate_code&page_size=1&page=2');
    quality_check($status === 200 && $next === 200 && $page1['rows'][0]['entity_id'] < $page2['rows'][0]['entity_id'], 'Paginacion inestable.');
    quality_check((int)$pdo->query('SELECT stock_quantity FROM tbl_product WHERE id='.(int)$products[0])->fetchColumn() === 8,
        'La consulta cambio un saldo.');
    require_once __DIR__.'/../global/reporting/quality-tracking.php';
    if (app_reporting_quality_tracking_available($pdo)) {
        $write = '/modules/reportes/seguimiento-calidad.php';
        $capture = ['action'=>'capture','rule'=>'stock_total'];
        // This database may already contain an observation. Never replace an existing snapshot.
        $observedDate = (string)$pdo->query('SELECT CURRENT_DATE()')->fetchColumn();
        $snapshot = $pdo->prepare('SELECT evaluated_rows,exception_rows FROM tbl_reporting_quality_snapshot
            WHERE rule_code=? AND definition_version=? AND observation_date=?');
        $keys = ['stock_total',APPU_REPORTING_QUALITY_VERSION,$observedDate];
        $snapshot->execute($keys);
        $existing = $snapshot->fetch();
        [$status,$response] = $http->request($write,$capture);
        $cleanupSnapshot = !$existing && $status === 200 && ($response['created'] ?? false);
        quality_check($status === 200 && $response['created'] === !$existing, 'Fallo la observacion diaria.');
        $snapshot->execute($keys);
        $record = $snapshot->fetch();
        if ($existing) {
            quality_check($record === $existing, 'La observacion existente cambio.');
        } else {
            quality_check((int)$record['evaluated_rows'] >= 3 && (int)$record['exception_rows'] >= 1,
                'La captura no calcul? cifras desde el servidor.');
        }
        [$status,$repeat] = $http->request($write,$capture);
        quality_check($status === 200 && $repeat['created'] === false, 'La misma fecha cre? una segunda observacion.');
        [$status,$tracked] = $http->request($url.'stock_total');
        quality_check($status === 200 && $tracked['tracking']['can_capture']
            && count(array_filter($tracked['charts'], static fn ($chart) => ($chart['kind'] ?? '') === 'line')) === 1,
            'La observacion no aparece como tendencia.');
        [$status,$qualitySeries]=$http->request('/modules/reportes/consulta.php?'.http_build_query([
            'report'=>'R33','metric'=>'KPI-G02','series_rule'=>'stock_total','date_from'=>$observedDate,'date_to'=>$observedDate]));
        $qualityPoint=$qualitySeries['rows'][0]??[];
        quality_check($status===200 && ($qualityPoint['denominator']??null)===(int)$record['evaluated_rows']
            && ($qualityPoint['exceptions']??null)===(int)$record['exception_rows']
            && ($qualityPoint['numerator']??null)===(int)$record['evaluated_rows']-(int)$record['exception_rows'],
            'La serie R33 no concilia con la observacion R31 guardada.');
        $update = ['action'=>'review','rule'=>'stock_total','entity_id'=>$products[0],'scope_id'=>0,
            'version'=>0,'review_status'=>'IN_REVIEW','assigned_to'=>$user];
        [$status,$saved] = $http->request($write,$update);
        quality_check($status === 200 && empty($saved['error']), 'La revision o asignacion no se guardo.');
        [$status] = $http->request($write,$update);
        quality_check($status === 409, 'Una revision obsoleta sobrescribio la version actual.');
        [$status] = $http->request($write,array_replace($update,['entity_id'=>$products[2]]));
        quality_check($status === 422, 'Se guardo una revision para una entidad sin excepci?n.');
        [$status] = $http->request($write,array_replace($update,['version'=>1,'assigned_to'=>2147483000]));
        quality_check($status === 422, 'Se acepto un responsable inexistente.');
        [$status,$tracked] = $http->request($url.'stock_total');
        $row = array_values(array_filter($tracked['rows'], static fn ($item) => $item['entity_id'] === $products[0]))[0];
        quality_check($status === 200 && $row['review_fields']['version'] === 1 &&
            $row['assigned_to'] === $user && $row['first_detected_at'] !== null, 'La revision no se muestra en R31.');
        $event = $pdo->prepare("SELECT COUNT(*) FROM tbl_reporting_quality_event WHERE rule_code='stock_total' AND entity_id=? AND version=1 AND created_by=?");
        $event->execute([$products[0],$user]);
        quality_check((int)$event->fetchColumn() === 1, 'No se registro el autor o se duplico la revision.');
    }
    echo "PASS HTTP quality controls, separate denominators, no-data, pagination, privacy and read-only behavior\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($cleanupSnapshot) {
        $pdo->prepare("DELETE FROM tbl_reporting_quality_snapshot WHERE rule_code='stock_total' AND observation_date=?")
            ->execute([$observedDate]);
    }
    if (isset($write) && $products) {
        foreach ($products as $id) {
            $pdo->prepare("DELETE FROM tbl_reporting_quality_event WHERE rule_code='stock_total' AND entity_id=?")->execute([$id]);
            $pdo->prepare("DELETE FROM tbl_reporting_quality_case WHERE rule_code='stock_total' AND entity_id=?")->execute([$id]);
        }
    }
    foreach ($movements as $id) $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$id]);
    foreach ($credits as $id) $pdo->prepare('DELETE FROM tbl_credit_note WHERE id=?')->execute([$id]);
    if ($invoice) $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$invoice]);
    foreach ($docs as $id) $pdo->prepare('DELETE FROM tbl_inventory_document WHERE id=?')->execute([$id]);
    foreach ($products as $id) {
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$id]);
    }
    if ($warehouse) $pdo->prepare('DELETE FROM tbl_warehouse WHERE id=?')->execute([$warehouse]);
    if ($provider) $pdo->prepare('DELETE FROM tbl_provider WHERE id=?')->execute([$provider]);
    if ($customer) $pdo->prepare('DELETE FROM tbl_customer WHERE client_id=?')->execute([$customer]);
}
