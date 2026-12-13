<?php
require_once __DIR__.'/qa-commitment-cleanup.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../global/connection.php';
require_once __DIR__ . '/../global/document-flow-query.php';
require_once __DIR__ . '/qa-http-client.php';
if (!str_ends_with(DB, '_qa')) {
    throw new RuntimeException('Use una base _qa.');
}

$http = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765', DB);
$key = 'QA-R30-' . bin2hex(random_bytes(4));
$order = $product = $invoice = null;
$guides = [];
$qualitySnapshotDate = null;
$qualityCases = [];
$date = '2041-02-01';

function flow_check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

try {
    $pdo->beginTransaction();
    $user = (int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer = (int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse = (int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','QA R30','',0,10,'UND',1)")->execute([$key]);
    $product = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,customer_name,issue_date,delivery_date,currency,total_sub,total_tax,total_net,user_id)
        VALUES(?,'Confirmada',?,?,'QA',?,?,'PEN',100,18,118,?)")->execute([$key,$customer,$warehouse,$date,$date,$user]);
    $order = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_total)
        VALUES(?,?,'QA','QA','',10,10,100)")->execute([$order,$product]);
    $orderLine = (int)$pdo->lastInsertId();
    $guideLines = [];
    foreach ([4,2,4] as $index => $qty) {
        $pdo->prepare("INSERT INTO tbl_remission_guide(number,status,source_type,source_id,warehouse_id,issue_date,transfer_date,created_by)
            VALUES(?,'Registrada','sales_order',?,?,?,?,?)")->execute([$key.'-G'.$index,$order,$warehouse,$date,$date,$user]);
        $guide = (int)$pdo->lastInsertId();
        $guides[] = $guide;
        $pdo->prepare('INSERT INTO tbl_remission_guide_detail(remission_guide_id,source_detail_id,product_id,quantity) VALUES(?,?,?,?)')
            ->execute([$guide,$orderLine,$product,$qty]);
        $line = (int)$pdo->lastInsertId();
        $guideLines[] = $line;
        app_apply_document_line($pdo,'sales_order',$order,$orderLine,'remission_guide',$guide,$line,'FULFILLMENT',(float)$qty,$user);
        app_record_document_flow($pdo,'sales_order',$order,'remission_guide',$guide,$user,'DELIVERY',$qty);
    }
    app_reverse_document_lines($pdo,'remission_guide',$guides[2],$user);
    $pdo->prepare("UPDATE tbl_remission_guide SET status='Anulada' WHERE id=?")->execute([$guides[2]]);
    $pdo->prepare("INSERT INTO tbl_invoice(series,number,status,document_subtype,quotation_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES('Q30',?,1,'STANDARD',0,?,?,'','QA','','',0,?,?,'PEN',0,0,40,0,40,?,?)")
        ->execute([$key,$customer,$warehouse,$date,$date,$user,$user]);
    $invoice = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_invoice_detail(item_description,item_id,item_code,item_name,item_quantity,item_unit_price,invoice_id)
        VALUES('QA',?,?,'QA',4,10,?)")->execute([$product,$key,$invoice]);
    $invoiceLine = (int)$pdo->lastInsertId();
    foreach ([0,1] as $index) {
        app_apply_document_line($pdo,'remission_guide',$guides[$index],$guideLines[$index],'invoice',$invoice,$invoiceLine,'BILLING',2,$user);
        app_record_document_flow($pdo,'remission_guide',$guides[$index],'invoice',$invoice,$user,'DELIVERY_BILLING');
    }
    app_record_document_flow($pdo,'sales_order',$order,'invoice',2147483000,$user,'ORPHAN_QA');
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,source_type,source_id,document_line_id,user_id)
        VALUES(3,?,?,-4,-40,'QA','remission_guide',?,?,?)")->execute([$product,$warehouse,$guides[0],$guideLines[0],$user]);
    $pdo->prepare('UPDATE tbl_document_flow SET registration_date=? WHERE (source_type=? AND source_id=?) OR (target_type=? AND target_id=?)')
        ->execute([$date,'sales_order',$order,'invoice',$invoice]);
    $pdo->prepare('UPDATE tbl_document_line_application SET created_at=?,reversed_at=IF(status=\'REVERSED\',?,NULL) WHERE (source_type=? AND source_id=?) OR (target_type=? AND target_id=?)')
        ->execute([$date,$date,'sales_order',$order,'invoice',$invoice]);
    $pdo->commit();

    $url = '/modules/reportes/consulta.php?report=R30&date_from='.$date.'&date_to='.$date.'&q='.$key;
    [$status,$headers] = $http->request($url);
    flow_check($status === 200 && $headers['meta']['total_rows'] === 6 && $headers['kpis'][1]['numerator'] === 5
        && $headers['kpis'][1]['denominator'] === 6, 'Las aristas o el huérfano no se reconciliaron.');
    [$sourceStatus,$source]=$http->request('/modules/reportes/consulta.php?report=R30&date_from='.$date.'&date_to='.$date);
    [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-G01&date_from='.$date.'&date_to='.$date);
    $point=$series['rows'][0]??[];$sourceKpi=$source['kpis'][1]??[];
    flow_check($sourceStatus===200 && $seriesStatus===200 && ($point['value']??null)===$sourceKpi['value']
        && $point['numerator']===$sourceKpi['numerator'] && $point['denominator']===$sourceKpi['denominator']
        && $point['coverage_numerator']===$sourceKpi['denominator'] && $point['coverage_denominator']===$sourceKpi['sample_size'],
        'La serie de trazabilidad no concilia con R30 y su cobertura.');
    $orphan = array_values(array_filter($headers['rows'], static fn ($row) => $row['relation'] === 'ORPHAN_QA'))[0];
    flow_check($orphan['target_status'] === null && !isset($orphan['target_document_path']), 'El huérfano ofrece navegación.');
    [$status,$lines] = $http->request($url.'&grain=line');
    flow_check($status === 200 && $lines['meta']['total_rows'] === 5 && $lines['kpis'][1]['numerator'] === 5
        && $lines['kpis'][1]['denominator'] === 5, 'La vista no acepta uno a muchos y muchos a uno válidos.');
    $billing = array_values(array_filter($lines['rows'], static fn ($row) => $row['relation'] === 'BILLING'));
    flow_check(count($billing) === 2 && $billing[0]['target_line_id'] === $billing[1]['target_line_id'], 'Falta la aplicación de dos orígenes.');
    $reversal = array_values(array_filter($lines['rows'], static fn ($row) => $row['application_status'] === 'REVERSED'))[0];
    flow_check((float)$reversal['open_qty'] === 4.0 && $reversal['reversed_at'] !== null, 'Se descontó una línea revertida.');
    $setReversal=$pdo->prepare('UPDATE tbl_document_line_application SET reversed_at=? WHERE id=?');
    foreach ([[$reversal['id'],null,'Reversión sin fecha'],[$reversal['id'],'2040-01-01','Reversión anterior a la aplicación'],
        [$billing[0]['id'],$date,'Aplicación activa con fecha de reversión']] as [$id,$stamp,$expected]) {
        $setReversal->execute([$stamp,$id]);
        [$status,$invalid]=$http->request($url.'&grain=line');
        $byId=array_column($invalid['rows']??[],null,'id');
        flow_check($status===200 && ($byId[$id]['integrity']??'')===$expected && $invalid['kpis'][1]['numerator']===4
            && $invalid['kpis'][1]['denominator']===5,'R30 aceptó una fecha de reversión incoherente.');
        [$status,$audit]=$http->request('/modules/reportes/consulta.php?report=R31&rule=line_integrity&sort=highest');
        flow_check($status===200 && $audit['meta']['definition_version']==='1.1'
            && in_array($id,array_column($audit['rows'],'entity_id'),true),'R31 omitió la incoherencia temporal de R30.');
        $setReversal->execute([$id===$reversal['id']?$date:null,$id]);
    }
    $stockLink = array_values(array_filter($lines['rows'], static fn ($row) => $row['movements'] > 0))[0];
    flow_check((int)$stockLink['movements'] === 1 && str_contains($stockLink['target_document_path'],'type=remission_guide'),
        'Falta la traza del movimiento o el enlace al mapa existente.');
    [$status,$page1] = $http->request($url.'&grain=line&page_size=2');
    [$nextStatus,$page2] = $http->request($url.'&grain=line&page_size=2&page=2');
    flow_check($status === 200 && $nextStatus === 200 && $page1['rows'][1]['id'] > $page2['rows'][0]['id'], 'No hay paginación estable.');
    [$status, , $csv] = $http->request($url.'&grain=line&format=csv');
    flow_check($status === 200 && str_contains($csv,'REVERSED') && !str_contains($csv,'ORPHAN_QA'), 'La exportación mezcló niveles.');
    $pdo->prepare('UPDATE tbl_document_line_application SET quantity=3 WHERE source_type=? AND source_id=? AND target_type=? AND target_id=?')
        ->execute(['remission_guide',$guides[0],'invoice',$invoice]);
    [$status,$over] = $http->request($url.'&grain=line');
    flow_check($status === 200 && $over['kpis'][2]['value'] === 2
        && count(array_filter($over['rows'], static fn ($row) => $row['integrity'] === 'Cantidad acumulada superior al destino')) === 2,
        'No se detecto sobreaplicacion acumulada al destino.');
    $quality = '/modules/reportes/consulta.php?report=R31&rule=';
    [$status,$excess] = $http->request($quality.'overapplied');
    $ownBilling = array_column($billing,'id');
    $matches = array_intersect($ownBilling,array_column($excess['rows'],'entity_id'));
    flow_check($status === 200 && count($matches) === 2, 'R31 did not verify excessive application totals.');
    require_once __DIR__.'/../global/reporting/quality-tracking.php';
    if (app_reporting_quality_tracking_available($pdo)) {
        $write = '/modules/reportes/seguimiento-calidad.php';
        [$status,$capture] = $http->request($write,['action'=>'capture','rule'=>'overapplied']);
        flow_check($status === 200, 'Could not capture a CTE-based rule observation.');
        if ($capture['created']) {
            $qualitySnapshotDate = $pdo->query('SELECT CURRENT_DATE()')->fetchColumn();
            $qualityCases = $ownBilling;
            $case = $pdo->prepare("SELECT COUNT(*) FROM tbl_reporting_quality_case WHERE rule_code='overapplied' AND entity_id IN (?,?)");
            $case->execute($ownBilling);
            flow_check((int)$case->fetchColumn() === 2, 'The CTE capture did not persist the exceptions.');
        }
    }
    $pdo->prepare('UPDATE tbl_document_line_application SET target_line_id=2147483000 WHERE id=?')->execute([$reversal['id']]);
    [$status,$broken] = $http->request($quality.'line_integrity');
    flow_check($status === 200 && in_array($reversal['id'],array_column($broken['rows'],'entity_id'),true),
        'R31 did not detect an invalid application line.');
    echo "PASS HTTP traceability grain, graph links, one-to-many, many-to-one, reversals, inventory and orphan\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($qualitySnapshotDate) {
        $pdo->prepare("DELETE FROM tbl_reporting_quality_snapshot WHERE rule_code='overapplied' AND observation_date=?")->execute([$qualitySnapshotDate]);
        $pdo->prepare("DELETE FROM tbl_reporting_quality_case WHERE rule_code='overapplied' AND entity_id IN (?,?)")->execute($qualityCases);
    }
    if ($order) {
        foreach (['tbl_document_flow','tbl_document_line_application'] as $table) {
            $pdo->prepare("DELETE FROM {$table} WHERE (source_type=? AND source_id=?) OR (target_type=? AND target_id=?)")
                ->execute(['sales_order',$order,'invoice',$invoice]);
        }
    }
    if ($product) {
        $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE product_id=?')->execute([$product]);
    }
    if ($invoice) {
        $pdo->prepare('DELETE FROM tbl_invoice_detail WHERE invoice_id=?')->execute([$invoice]);
        $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$invoice]);
    }
    foreach ($guides as $guide) {
        $pdo->prepare('DELETE FROM tbl_remission_guide_detail WHERE remission_guide_id=?')->execute([$guide]);
        $pdo->prepare('DELETE FROM tbl_remission_guide WHERE id=?')->execute([$guide]);
    }
    if ($order) {
        $pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE sales_order_id=?')->execute([$order]);
        app_qa_cleanup_commitment($pdo,(int)$order); $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$order]);
    }
    if ($product) {
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
    }
}
