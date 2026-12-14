<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (!str_ends_with(DB,'_qa')) throw new RuntimeException('Use una base QA.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$key='QAR01'.bin2hex(random_bytes(4));$invoices=$receipts=$credits=$fiscal=$demand=$returnMovements=[];$product=null;$channelProduct=0;$temporaryChannelId=0;
function r01_check(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','Producto R01','',0,1,'NIU',1)")->execute([$key]);$product=(int)$pdo->lastInsertId();
    $date='2039-03-05';
    $makeFiscal=function(string $type,int $id,string $series,string $number,string $status,string $sunatType)use($pdo,$key,&$fiscal):void {
        $pdo->prepare('INSERT INTO tbl_sunat_document(source_type,source_id,sunat_type,series,number,status,idempotency_key,payload_sha256) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$type,$id,$sunatType,$series,$number,$status,$key.'-'.$type.'-'.$id,str_repeat('a',64)]);
        $fiscal[]=(int)$pdo->lastInsertId();
    };
    $makeInvoice=function(string $suffix,string $currency,float $base,float $tax,float $total,string $subtype,int $status,float $discount,float $discountValue,float $lineBase,?string $fiscalStatus)
        use($pdo,$key,$user,$customer,$warehouse,$date,$product,&$invoices,$makeFiscal):int {
        $series='QF1';$number=$key.$suffix;
        $pdo->prepare('INSERT INTO tbl_invoice(series,number,status,document_subtype,quotation_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$series,$number,$status,$subtype,0,$customer,$warehouse,'',$key,'','',0,$date,$date,$currency,$discount,$discountValue,$base,$tax,$total,$user,$user]);
        $id=(int)$pdo->lastInsertId();$invoices[]=$id;
        $pdo->prepare('INSERT INTO tbl_invoice_detail(invoice_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,?,?,1,?,?)')
            ->execute([$id,$product,$key,'Producto QA','',$lineBase,$lineBase]);
        if ($fiscalStatus!==null) $makeFiscal('invoice',$id,$series,$number,$fiscalStatus,'01');
        return $id;
    };
    $original=$makeInvoice('A','MN',100,18,118,'STANDARD',1,0,0,100,'accepted');
    $usdSource=$makeInvoice('B','ME',50,9,59,'STANDARD',1,0,0,50,'observed');
    $advance=$makeInvoice('C','PEN',30,5.4,35.4,'ADVANCE',1,0,0,30,'accepted');
    $makeInvoice('D','PEN',20,3.6,23.6,'STANDARD',1,0,0,20,'rejected');
    $makeInvoice('E','PEN',15,2.7,17.7,'STANDARD',2,0,0,15,'accepted');
    $discounted=$makeInvoice('F','PEN',100,18,106.2,'STANDARD',1,10,11.8,100,'accepted');
    $makeInvoice('G','PEN',40,7.2,47.2,'STANDARD',1,0,0,40,null);
    $makeInvoice('H','PEN',70,12.6,82.6,'STANDARD',1,0,0,60,'accepted');
    $series='QB1';$number=$key.'R';
    $pdo->prepare('INSERT INTO tbl_receipt(series,number,status,quotation_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$series,$number,1,0,$customer,$warehouse,'',$key,'','',0,$date,$date,'PEN',0,0,50,9,59,$user,$user]);
    $receipt=(int)$pdo->lastInsertId();$receipts[]=$receipt;
    $pdo->prepare('INSERT INTO tbl_receipt_detail(receipt_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,?,?,1,?,?)')
        ->execute([$receipt,$product,$key,'Producto QA','',50,50]);
    $makeFiscal('receipt',$receipt,$series,$number,'accepted','03');
    $makeCredit=function(string $suffix,int $source,float $base,string $currency='PEN')use($pdo,$key,$user,$customer,$warehouse,$date,$product,&$credits,$makeFiscal):void {
        $series='QC1';$number=$key.$suffix;$tax=round($base*.18,2);
        $pdo->prepare('INSERT INTO tbl_credit_note(series,number,status,referenced_doc_id,referenced_doc_type_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,reason,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$series,$number,1,$source,1,$customer,$warehouse,'',$key,'','',0,$date,$date,$currency,'DESCUENTO',0,0,$base,$tax,$base+$tax,$user,$user]);
        $id=(int)$pdo->lastInsertId();$credits[]=$id;
        $pdo->prepare('INSERT INTO tbl_credit_note_detail(credit_note_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,?,?,1,?,?)')
            ->execute([$id,$product,$key,'Producto QA','',$base,$base]);
        $makeFiscal('credit-note',$id,$series,$number,'accepted','07');
    };
    $makeCredit('N',$original,20);$makeCredit('O',2147482000,10);$makeCredit('P',$advance,5);
    require_once __DIR__.'/../global/reporting/query.php';
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'admin','PERMISSIONS'=>[]];
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
    foreach ([[],['document_type'=>'credit_note']] as $extra) {
        $report=app_reporting_catalog()['R01'];
        $filters=app_reporting_filters(array_merge(['date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key],$extra),$report);
        $collated=app_reporting_run($pdo,'R01',$report,$filters,false);
        $matching=array_values(array_filter($collated['rows'],static fn($row)=>$row['doc_type']==='credit_note' && (int)$row['id']===$credits[0]));
        r01_check(count($matching)===1 && $matching[0]['fiscal_status']==='Aceptado'
            && $matching[0]['classification']==='Base ERP conciliada' && (float)$matching[0]['net_base']===-20.0,
            'R01 perdió aceptación propia, evidencia fiscal del origen o importe con la intercalación Unicode de Hostinger.');
    }
    foreach ([
        [['fact_nroo'=>'QC1-'.$key.'N','fact_fini'=>'2039-03-05'],1],
        [['fact_nroo'=>'QC1-'.$key.'N','fact_fini'=>'2039-03-06'],0],
        [['fact_nroo'=>'QC1-'.$key.'N','fact_ffin'=>'2039-03-05'],1],
        [['fact_nroo'=>'QC1-'.$key.'N','fact_ffin'=>'2039-03-04'],0],
    ] as [$filters,$expected]) {
        [$listStatus,$listed]=$http->request('/modules/facturacion/filtrar-doc.php',array_merge(['TIPO_DOC'=>'CREDIT_NOTE'],$filters));
        r01_check($listStatus===200 && is_array($listed) && count($listed)===$expected,
            'El filtro de número completo o fecha independiente de notas de crédito es incorrecto.');
    }
    $url='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R01','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]);
    [$status,$result]=$http->request($url);
    r01_check($status===200 && $result['meta']['total_rows']===12 && $result['meta']['state']==='PARTIAL_COVERAGE',
        'No se obtuvo el universo R01: '.json_encode($result));
    $totals=[];foreach($result['kpis'] as $kpi) if ($kpi['label']==='Base neta ERP conciliada') $totals[$kpi['unit']]=$kpi['value'];
    r01_check(isset($totals['PEN'],$totals['USD']) && (float)$totals['PEN']===130.0 && (float)$totals['USD']===50.0 && $result['kpis'][1]['value']===4,
        'Las bases por moneda o la cobertura son incorrectas: '.json_encode($totals));
    $creditUrl='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R07','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]);
    $unicodeCreditReport=app_reporting_catalog()['R07'];
    app_reporting_run($pdo,'R07',$unicodeCreditReport,app_reporting_filters(['date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key],$unicodeCreditReport));
    [$creditStatus,$creditReport]=$http->request($creditUrl);
    $creditRows=$creditReport['rows']??[];
    $coveredNotes=array_values(array_filter($creditRows,static fn($row)=>($row['classification']??'')==='Base ERP conciliada'));
    r01_check($creditStatus===200 && ($creditReport['meta']['total_rows']??0)===3 && count($coveredNotes)===1
        && (float)$coveredNotes[0]['credit_base']===20.0 && str_contains($coveredNotes[0]['origin'],'QF1-')
        && str_contains($coveredNotes[0]['document_path']??'','type=credit_note')
        && ($coveredNotes[0]['origin_path']??'')==='/views/facturacion/registro-factura?record_id='.$original
        && count(array_filter($creditRows,static fn($row)=>$row['origin']==='Origen no identificado' && !isset($row['origin_path'])))===1
        && count(array_filter($creditRows,static fn($row)=>$row['credit_base']===null))===2
        && (float)($creditReport['charts'][0]['series'][0]['value']??-1)===20.0,
        'R07 no preserva notas huérfanas, anticipos, conciliación o trazabilidad: '.json_encode([$creditStatus,$creditReport]));
    [$creditCsvStatus,,$creditCsv]=$http->request($creditUrl.'&format=csv');
    r01_check($creditCsvStatus===200 && str_contains($creditCsv,'Base conciliada sin IGV') && str_contains($creditCsv,$key),
        'R07 no exporta el universo filtrado.');
    [$coveredStatus,$coveredReport]=$http->request($creditUrl.'&coverage=covered&currency=PEN');
    [$exceptionStatus,$exceptionReport]=$http->request($creditUrl.'&coverage=exceptions&currency=PEN');
    [$coveredCsvStatus,,$coveredCsv]=$http->request($creditUrl.'&coverage=covered&currency=PEN&format=csv');
    r01_check($coveredStatus===200 && ($coveredReport['meta']['total_rows']??0)===1
        && (float)$coveredReport['rows'][0]['credit_base']===20.0
        && $exceptionStatus===200 && ($exceptionReport['meta']['total_rows']??0)===2
        && count(array_filter($exceptionReport['rows'],static fn($row)=>$row['credit_base']===null))===2
        && $coveredCsvStatus===200 && str_contains($coveredCsv,$key.'N')
        && !str_contains($coveredCsv,$key.'O') && !str_contains($coveredCsv,$key.'P')
        && ($creditReport['kpis'][0]['filter']['coverage']??'')==='covered',
        'R07 no mantiene cobertura y moneda en indicadores, detalle y CSV.');
    [$invalidCoverage]=$http->request($creditUrl.'&coverage=invalid');
    r01_check($invalidCoverage===422,'R07 aceptó un filtro de cobertura inválido.');
    $pdo->prepare("UPDATE tbl_credit_note SET reason='OTROS' WHERE id=?")->execute([$credits[1]]);
    $pdo->prepare("UPDATE tbl_credit_note SET reason='' WHERE id=?")->execute([$credits[2]]);
    [$reasonStatus,$reasonReport]=$http->request($creditUrl);
    $reasonCharts=array_values(array_filter($reasonReport['charts']??[],static fn($chart)=>$chart['title']==='Notas por motivo registrado'));
    $reasonLabels=array_column($reasonCharts[0]['series']??[],'value','label');
    [$unknownStatus,$unknownReport]=$http->request($creditUrl.'&reason_scope=unrecognized');
    [$otherStatus,$otherReport]=$http->request($creditUrl.'&reason_scope=otros');
    [$missingStatus,$missingReport]=$http->request($creditUrl.'&reason_scope=missing');
    [$reasonCsvStatus,,$reasonCsv]=$http->request($creditUrl.'&reason_scope=otros&format=csv');
    r01_check($reasonStatus===200 && count($reasonLabels)===3 && ($reasonLabels['Otros conceptos']??0)===1
        && ($reasonLabels['Sin motivo registrado']??0)===1 && ($reasonLabels['Motivo no reconocido']??0)===1
        && $unknownStatus===200 && ($unknownReport['meta']['total_rows']??0)===1
        && str_contains($unknownReport['rows'][0]['document'],$key.'N')
        && $otherStatus===200 && str_contains($otherReport['rows'][0]['document'],$key.'O')
        && $missingStatus===200 && str_contains($missingReport['rows'][0]['document'],$key.'P')
        && $reasonCsvStatus===200 && str_contains($reasonCsv,$key.'O') && !str_contains($reasonCsv,$key.'N'),
        'R07 confundió otros conceptos, motivos ausentes o no reconocidos.');
    [$invalidReason]=$http->request($creditUrl.'&reason_scope=unknown');
    r01_check($invalidReason===422,'R07 aceptó un motivo fuera de la lista permitida.');
    $pdo->prepare("UPDATE tbl_credit_note SET reason='DESCUENTO' WHERE id IN (?,?)")->execute([$credits[1],$credits[2]]);
    $pdo->prepare('DELETE FROM tbl_credit_note_detail WHERE credit_note_id=?')->execute([$credits[1]]);
    [$missingLineStatus,$missingLineReport]=$http->request($creditUrl.'&grain=line');
    r01_check($missingLineStatus===200 && count(array_filter($missingLineReport['rows']??[],static fn($row)=>
        str_contains($row['document'],$key.'O') && $row['item_code']==='Sin línea registrada' && $row['credit_base']===null))===1,
        'R07 ocultó una nota sin líneas o le asignó un importe conciliado.');
    $pdo->prepare("INSERT INTO tbl_credit_note_detail(credit_note_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,'Producto QA','',1,10,10)")
        ->execute([$credits[1],$product,$key]);
    $pdo->prepare('UPDATE tbl_credit_note_detail SET item_unit_price=12,item_discounted_total=12 WHERE credit_note_id=?')->execute([$credits[0]]);
    $secondCreditProduct=(int)$pdo->query('SELECT id FROM tbl_product WHERE id<>'.(int)$product.' ORDER BY id LIMIT 1')->fetchColumn();
    r01_check($secondCreditProduct>0,'Se requiere un segundo artículo QA.');
    $pdo->prepare("INSERT INTO tbl_credit_note_detail(credit_note_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,'Artículo de prueba','',1,8,8)")
        ->execute([$credits[0],$secondCreditProduct,'QA-OTRO']);$creditExtraLine=(int)$pdo->lastInsertId();
    [$lineStatus,$creditLines]=$http->request($creditUrl.'&grain=line');
    $coveredLines=array_values(array_filter($creditLines['rows']??[],static fn($row)=>($row['classification']??'')==='Base ERP conciliada'));
    r01_check($lineStatus===200 && ($creditLines['meta']['total_rows']??0)===4 && count($coveredLines)===2
        && (float)array_sum(array_column($coveredLines,'credit_base'))===20.0
        && $creditLines['kpis']===$creditReport['kpis'] && $creditLines['charts']===$creditReport['charts'],
        'R07 por línea duplicó indicadores o perdió importes de la nota.');
    [$linePageStatus,$linePage]=$http->request($creditUrl.'&grain=line&page_size=1&page=2');
    r01_check($linePageStatus===200 && count($linePage['rows']??[])===1 && $linePage['meta']['total_rows']===4,
        'R07 por línea no pagina el universo real.');
    [$lineCsvStatus,,$lineCsv]=$http->request($creditUrl.'&grain=line&format=csv');
    r01_check($lineCsvStatus===200 && str_contains($lineCsv,'QA-OTRO') && str_contains($lineCsv,'Base de línea conciliada'),
        'R07 no exporta el detalle por línea.');
    [$productStatus,$productNotes]=$http->request($creditUrl.'&product_id='.$secondCreditProduct);
    [$productLineStatus,$productLines]=$http->request($creditUrl.'&grain=line&product_id='.$secondCreditProduct);
    [$productCsvStatus,,$productCsv]=$http->request($creditUrl.'&grain=line&product_id='.$secondCreditProduct.'&format=csv');
    r01_check($productStatus===200 && ($productNotes['meta']['total_rows']??0)===1
        && (float)($productNotes['rows'][0]['credit_base']??-1)===20.0
        && $productLineStatus===200 && ($productLines['meta']['total_rows']??0)===2
        && (float)array_sum(array_column($productLines['rows'],'credit_base'))===20.0
        && $productNotes['kpis']===$productLines['kpis']
        && $productCsvStatus===200 && str_contains($productCsv,'QA-OTRO') && str_contains($productCsv,$key.'N')
        && !str_contains($productCsv,$key.'O') && !str_contains($productCsv,$key.'P')
        && str_contains(implode(' ',$productLines['warnings']),'toda la nota'),
        'El filtro de artículo debe seleccionar notas completas sin ocultar líneas ni cambiar el grano del indicador.');
    [$invalidProductStatus]=$http->request($creditUrl.'&product_id=-1');
    r01_check($invalidProductStatus===422,'R07 aceptó un identificador de artículo inválido.');
    $pdo->prepare('DELETE FROM tbl_credit_note_detail WHERE id=?')->execute([$creditExtraLine]);
    $pdo->prepare('UPDATE tbl_credit_note_detail SET item_unit_price=20,item_discounted_total=20 WHERE credit_note_id=?')->execute([$credits[0]]);
    $channelId=(int)$pdo->query("SELECT id FROM tbl_custom_field_definition WHERE entity='invoice' AND field_key='canal_venta'")->fetchColumn();
    if (!$channelId) { $pdo->exec("INSERT INTO tbl_custom_field_definition(entity,field_key,label,field_type,required_status) VALUES('invoice','canal_venta','Canal QA','text',0)");$channelId=$temporaryChannelId=(int)$pdo->lastInsertId(); }
    $channelInsert=$pdo->prepare("INSERT INTO tbl_custom_field_value(field_definition_id,entity,record_id,field_value) VALUES(?,'invoice',?,?)");
    $channelInsert->execute([$channelId,$original,$key]);$channelInsert->execute([$channelId,$usdSource,$key]);
    foreach (['','sku'] as $grain) {
        $channelReport=app_reporting_catalog()['R05'];
        $channelFilters=app_reporting_filters(['date_from'=>'2039-03-01','date_to'=>'2039-03-31',
            'q'=>$key,'currency'=>'PEN','grain'=>$grain],$channelReport);
        $collatedChannel=app_reporting_run($pdo,'R05',$channelReport,$channelFilters,false);
        $row=$collatedChannel['rows'][0]??[];
        r01_check(count($collatedChannel['rows'])===1 && (float)($row['net']??-1)===80.0
            && (float)($row['credits']??-1)===20.0 && (int)($row['covered']??0)===2,
            'R05 perdió la nota o su origen bajo intercalación Unicode para grano '.$grain.'.');
    }
    $channelUrl='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R05','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]);
    [$channelStatus,$channels]=$http->request($channelUrl);$byCurrency=array_column($channels['rows']??[],null,'currency');
    r01_check($channelStatus===200 && count($byCurrency)===2 && (float)$byCurrency['PEN']['net']===80.0
        && (float)$byCurrency['PEN']['credits']===20.0 && $byCurrency['PEN']['documents']===2
        && $byCurrency['PEN']['sales_documents']===1 && (float)$byCurrency['PEN']['average_base']===100.0
        && (float)$byCurrency['USD']['net']===50.0 && $byCurrency['USD']['documents']===1 && (float)$byCurrency['USD']['average_base']===50.0 && count($channels['charts'])===2,
        'R05 no concilia notas con el canal de origen o mezcló monedas.');
    r01_check(str_contains($byCurrency['PEN']['source_view_path']??'','currency=PEN')
        && str_contains($byCurrency['PEN']['source_view_path']??'','date_from=2039-03-01')
        && str_contains($byCurrency['PEN']['source_view']??'','todos los canales'),
        'El detalle de R05 perdió alcance o presenta el canal como filtro de R01.');
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','Segundo artículo','',0,1,'NIU',1)")->execute(['SKU-'.bin2hex(random_bytes(6))]);
    $channelProduct=(int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE tbl_invoice_detail SET item_unit_price=50,item_discounted_total=50 WHERE invoice_id=?')->execute([$original]);
    $pdo->prepare("INSERT INTO tbl_invoice_detail(invoice_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,'Segundo','',1,40,40)")
        ->execute([$original,$channelProduct,'QA-SECOND']);$channelLine=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_invoice_detail(invoice_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,'Repetido','',1,10,10)")
        ->execute([$original,$product,$key]);$duplicateLine=(int)$pdo->lastInsertId();
    [$skuStatus,$skuReport]=$http->request($channelUrl.'&grain=sku');
    $penSku=array_values(array_filter($skuReport['rows']??[],static fn($row)=>$row['currency']==='PEN'));
    r01_check($skuStatus===200 && count($penSku)===2 && count(array_filter($penSku,static fn($row)=>(float)$row['net']===40.0))===2
        && $skuReport['kpis']===$channels['kpis'] && $skuReport['charts']===$channels['charts'] && !in_array('average_base',array_column($skuReport['columns'],'key'),true)
        && count(array_filter($penSku,static fn($row)=>(int)$row['product_id']===$product && $row['documents']===2 && $row['covered']===2 && (float)$row['gross_units']===2.0))===1
        && count(array_filter($penSku,static fn($row)=>(int)$row['product_id']===$channelProduct && (float)$row['gross_units']===1.0))===1
        && count(array_filter($penSku,static fn($row)=>str_contains($row['source_view_path']??'','product_id=')))===2,
        'El detalle por SKU duplicó KPI o no distribuyó la base y nota.');
    $pdo->prepare('UPDATE tbl_invoice_detail SET item_id=0 WHERE id=?')->execute([$channelLine]);
    [$missingSkuStatus,$missingSku]=$http->request($channelUrl.'&grain=sku');
    r01_check($missingSkuStatus===200 && count(array_filter($missingSku['rows']??[],static fn($row)=>$row['currency']==='PEN'
        && $row['product_code']==='Sin artículo identificado' && (float)$row['net']===40.0 && $row['gross_units']===null))===1,
        'R05 ocultó el importe de una línea sin artículo identificado.');
    $pdo->prepare('DELETE FROM tbl_invoice_detail WHERE id=?')->execute([$channelLine]);
    $pdo->prepare('DELETE FROM tbl_invoice_detail WHERE id=?')->execute([$duplicateLine]);
    $pdo->prepare('UPDATE tbl_invoice_detail SET item_unit_price=100,item_discounted_total=100 WHERE invoice_id=?')->execute([$original]);
    $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$channelProduct]);$channelProduct=0;
    [$unassignedStatus,$unassigned]=$http->request('/modules/reportes/consulta.php?report=R05&date_from=2039-03-01&date_to=2039-03-31&q=Sin%20asignar');
    r01_check($unassignedStatus===200 && array_filter($unassigned['rows']??[],static fn($row)=>$row['channel']==='Sin asignar' && $row['documents']>0),
        'R05 ocultó documentos sin canal.');
    $pdo->prepare("UPDATE tbl_custom_field_value SET field_value='Sin asignar' WHERE entity='invoice' AND record_id=? AND field_definition_id=?")->execute([$original,$channelId]);
    [$collisionStatus,$collision]=$http->request('/modules/reportes/consulta.php?report=R05&date_from=2039-03-01&date_to=2039-03-31&q=Sin%20asignar');
    $collisionLabels=array_column($collision['rows']??[],'channel');
    r01_check($collisionStatus===200 && in_array('Sin asignar',$collisionLabels,true) && in_array('Canal: Sin asignar',$collisionLabels,true),
        'Un canal llamado Sin asignar se confundió con la ausencia de canal.');
    $pdo->prepare("UPDATE tbl_custom_field_value SET field_value=? WHERE entity='invoice' AND record_id=? AND field_definition_id=?")->execute([$key,$original,$channelId]);
    $pdo->prepare("UPDATE tbl_credit_note SET date='2039-04-04' WHERE id=?")->execute([$credits[0]]);
    [$splitStatus,$split]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R05','date_from'=>'2039-03-01','date_to'=>'2039-04-30','q'=>$key,'currency'=>'PEN']));
    $months=array_column($split['rows']??[],null,'month');
    r01_check($splitStatus===200 && count($months)===2 && (float)$months['2039-03']['net']===100.0
        && (float)$months['2039-04']['net']===-20.0 && $months['2039-04']['sales_documents']===0
        && $months['2039-04']['average_base']===null && $months['2039-04']['net_share']===null,
        'R05 atribuyó la nota al mes de la factura o calculó un ticket o participación con un neto negativo.');
    $pdo->prepare('UPDATE tbl_credit_note SET date=? WHERE id=?')->execute([$date,$credits[0]]);
    $ticketInvoice=$makeInvoice('T','PEN',50,9,59,'STANDARD',1,0,0,50,'accepted');
    $channelInsert->execute([$channelId,$ticketInvoice,$key]);$channelInsert->execute([$channelId,$invoices[3],$key]);
    [$ticketStatus,$ticketReport]=$http->request($channelUrl.'&currency=PEN');$ticketRow=$ticketReport['rows'][0]??[];
    r01_check($ticketStatus===200 && ($ticketRow['documents']??0)===4 && ($ticketRow['sales_documents']??0)===2 && (float)$ticketRow['average_base']===75.0
        && (float)$ticketRow['gross']===150.0 && (float)$ticketRow['net']===130.0,
        'La base media debe dividir facturas elegibles y no restar notas ni duplicar documentos.');
    $otherInvoice=$makeInvoice('U','PEN',50,9,59,'STANDARD',1,0,0,50,'accepted');
    $channelInsert->execute([$channelId,$otherInvoice,'OTHER-'.$key]);
    [$shareStatus,$shareReport]=$http->request($channelUrl.'&currency=PEN');$shares=array_column($shareReport['rows']??[],null,'channel');
    r01_check($shareStatus===200 && (float)$shares['Canal: '.$key]['net_share']===72.22
        && (float)$shares['Canal: OTHER-'.$key]['net_share']===27.78,
        'La participación no usa la base neta conciliada por canal del mismo mes y moneda.');
    [$pageStatus,$pageOne]=$http->request($channelUrl.'&currency=PEN&page_size=1&page=1');
    [$nextStatus,$pageTwo]=$http->request($channelUrl.'&currency=PEN&page_size=1&page=2');
    r01_check($pageStatus===200 && $nextStatus===200 && count($pageOne['rows'])===1 && count($pageTwo['rows'])===1
        && abs((float)$pageOne['rows'][0]['net_share']+(float)$pageTwo['rows'][0]['net_share']-100)<0.001,
        'La participación no debe usar solo los canales de la página visible.');
    $pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='invoice' AND record_id=?")->execute([$otherInvoice]);
    $pdo->prepare('DELETE FROM tbl_sunat_document WHERE id=?')->execute([array_pop($fiscal)]);
    $pdo->prepare('DELETE FROM tbl_invoice_detail WHERE invoice_id=?')->execute([$otherInvoice]);
    $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([array_pop($invoices)]);
    $pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='invoice' AND record_id=?")->execute([$ticketInvoice]);
    $pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='invoice' AND record_id=?")->execute([$invoices[3]]);
    $pdo->prepare('DELETE FROM tbl_sunat_document WHERE id=?')->execute([array_pop($fiscal)]);
    $pdo->prepare('DELETE FROM tbl_invoice_detail WHERE invoice_id=?')->execute([$ticketInvoice]);
    $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([array_pop($invoices)]);
    [$channelCsvStatus,,$channelCsv]=$http->request($channelUrl.'&format=csv');
    r01_check($channelCsvStatus===200 && str_contains($channelCsv,$key) && str_contains($channelCsv,'Base neta conciliada'), 'R05 no conservó canal y cobertura en CSV.');
    foreach (['xlsx'=>'PK','pdf'=>'%PDF-'] as $format=>$signature) {
        [$formatStatus,,$download]=$http->request($channelUrl.'&format='.$format);
        r01_check($formatStatus===200 && str_starts_with($download,$signature), 'R05 no generó el formato '.$format.'.');
    }
    foreach (['PEN','USD','EUR'] as $currency) {
        $query=http_build_query(['date_from'=>'2039-03-01','date_to'=>'2039-03-31','currency'=>$currency]);
        [$baseStatus,$base]=$http->request('/modules/reportes/consulta.php?report=R01&'.$query);
        [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?'.http_build_query([
            'report'=>'R33','metric'=>'KPI-V01','date_from'=>'2039-03-01','date_to'=>'2039-03-31','series_currency'=>$currency]));
        $baseValue=null;foreach($base['kpis'] as $sourceKpi) if($sourceKpi['label']==='Base neta ERP conciliada' && $sourceKpi['unit']===$currency) $baseValue=$sourceKpi['value'];
        $point=$series['rows'][0]??[];
        r01_check($baseStatus===200 && $seriesStatus===200 && ($point['value']??null)===$baseValue
            && ($point['coverage_numerator']??null)===($base['kpis'][2]['numerator']??null)
            && ($point['coverage_denominator']??null)===($base['kpis'][2]['denominator']??null)
            && ($point['numerator']??null)===null && ($point['denominator']??null)===null
            && str_contains($point['source_path']??'','currency='.$currency),
            'La serie no concilia la base y cobertura R01 por moneda '.$currency.'.');
    }
    [$invalidCurrency]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-V01&series_currency=XXX');
    [$missingCurrency]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-V01');
    r01_check($invalidCurrency===422 && $missingCurrency===422,'La serie aceptó moneda inválida o sin selección.');
    [$csvStatus,,$seriesCsv]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-V01&series_currency=USD&date_from=2039-03-01&date_to=2039-03-31&format=csv');
    r01_check($csvStatus===200 && str_contains($seriesCsv,'Valor (USD)') && str_contains($seriesCsv,'Documentos conciliados'), 'CSV de serie perdió moneda o cobertura.');
    $pdo->prepare("UPDATE tbl_invoice SET currency='EUR',date='2038-03-05' WHERE id=?")->execute([$invoices[3]]);
    [$excludedStatus,$excludedSeries]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-V01&series_currency=EUR&date_from=2038-03-01&date_to=2038-03-31');
    r01_check($excludedStatus===200 && $excludedSeries['rows'][0]['value']===null
        && $excludedSeries['rows'][0]['coverage_numerator']===0 && $excludedSeries['rows'][0]['coverage_denominator']>=1
        && $excludedSeries['rows'][0]['state']==='Sin documentos conciliados',
        'Un período con comprobantes rechazados se confundió con fuente ausente o importe cero.');
    $pdo->prepare("UPDATE tbl_invoice SET currency='PEN',date=? WHERE id=?")->execute([$date,$invoices[3]]);
    [$crossStatus,$cross]=$http->request('/modules/reportes/consulta.php?'.http_build_query([
        'report'=>'R35','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]));
    $crossRows=array_values(array_filter($cross['rows']??[],static fn($row)=>(int)$row['product_id']===$product && (int)$row['warehouse_id']===$warehouse));
    r01_check($crossStatus===200 && count($crossRows)===1 && (float)$crossRows[0]['sales']===3.0
        && (int)$crossRows[0]['unverified_sales_lines']===4 && $crossRows[0]['stock']===null
        && str_contains($crossRows[0]['sales_view_path'],'product_id='.$product),
        'R35 no separa unidades facturadas conciliadas, excluidas y almacén registrado.');
    foreach (['A','B'] as $channel) {
        $pdo->prepare("INSERT INTO tbl_demand_observation(request_key,product_id,warehouse_id,requested_qty,available_qty,shortage_qty,disposition,channel,created_by,created_at)
            VALUES(?,?,?,1,0,1,'WAIT',?,?,'2039-03-05 12:00:00')")->execute([$key.$channel,$product,$warehouse,$channel,$user]);
        $demand[]=(int)$pdo->lastInsertId();
    }
    [$crossStatus,$shared]=$http->request('/modules/reportes/consulta.php?'.http_build_query([
        'report'=>'R35','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]));
    r01_check($crossStatus===200 && count($shared['rows'])===2 && count(array_filter($shared['rows'],static fn($row)=>
        (float)$row['sales']===3.0 && (int)$row['unverified_sales_lines']===4))===2,
        'R35 atribuyó o sumó unidades de comprobantes por canales no equivalentes.');
    r01_check($shared['rows'][0]['returns']===null && $shared['rows'][0]['unverified_returns']===null,
        'Una nota financiera no debe convertirse en devolución física.');
    $checkCreditEvidence=function(string $expected) use($http,$creditUrl,$key):void {
        [$status,$report]=$http->request($creditUrl);
        $notes=array_values(array_filter($report['rows']??[],static fn($row)=>str_contains($row['document'],$key.'N')));
        $rate=end($report['kpis']);
        if ($expected==='Movimientos conciliados') r01_check($rate['numerator']===1 && $rate['denominator']>=1,'R07 perdió la nota conciliada.');
        r01_check($status===200 && count($notes)===1 && ($notes[0]['physical_evidence']??null)===$expected,
            'R07 no coincide con la evidencia de devolución esperada: '.$expected);
    };
    $checkCreditEvidence('Motivo distinto de devolución');
    $pdo->prepare("UPDATE tbl_credit_note SET reason='DEVOLUCION_ITEM' WHERE id=?")->execute([$credits[0]]);
    $checkCreditEvidence('Sin conciliar');
    [$unitsStatus,$units]=$http->request($channelUrl.'&grain=sku');
    $returned=array_values(array_filter($units['rows'],static fn($row)=>$row['currency']==='PEN' && (int)$row['product_id']===$product));
    r01_check($unitsStatus===200 && count($returned)===1 && $returned[0]['returned_units']==1
        && $returned[0]['net_units']===$returned[0]['gross_units']-1,'R05 perdió la devolución documental del artículo.');
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,observation,source_type,source_id,user_id) VALUES(4,?,?,1,'QA','credit_note',?,?)")
        ->execute([$product,$warehouse,$credits[0],$user]);$returnMovements[]=(int)$pdo->lastInsertId();
    $crossUrl='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R35','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]);
    [$returnStatus,$returns]=$http->request($crossUrl);
    r01_check($returnStatus===200 && count($returns['rows'])===2 && count(array_filter($returns['rows'],static fn($row)=>
        (float)$row['returns']===1.0 && (int)$row['unverified_returns']===0 && (float)$row['sales']===3.0))===2,
        'La devolución conciliada no aparece o modificó las ventas brutas.');
    $checkCreditEvidence('Movimientos conciliados');
    [$evidenceCsvStatus,,$evidenceCsv]=$http->request($creditUrl.'&format=csv');
    r01_check($evidenceCsvStatus===200 && str_contains($evidenceCsv,'Evidencia de devolución')
        && str_contains($evidenceCsv,'Movimientos conciliados'), 'R07 omitió la evidencia autorizada en CSV.');
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,observation,source_type,source_id,user_id) VALUES(4,?,?,1,'QA duplicado','credit_note',?,?)")
        ->execute([$product,$warehouse,$credits[0],$user]);$returnMovements[]=(int)$pdo->lastInsertId();
    $checkCreditEvidence('Sin conciliar');
    $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([array_pop($returnMovements)]);
    $pdo->prepare("INSERT INTO tbl_credit_note_detail(credit_note_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total) VALUES(?,?,?,'Duplicado QA','',1,0,0)")
        ->execute([$credits[0],$product,$key]);$duplicateLine=(int)$pdo->lastInsertId();
    $checkCreditEvidence('Sin conciliar');
    $pdo->prepare('DELETE FROM tbl_credit_note_detail WHERE id=?')->execute([$duplicateLine]);
    [$returnStatus,$warehouseReturns]=$http->request($crossUrl.'&warehouse_id='.$warehouse);
    r01_check($returnStatus===200 && (float)$warehouseReturns['rows'][0]['returns']===1.0,
        'El filtro por almacén perdió la devolución conciliada.');
    $pdo->prepare("UPDATE tbl_sunat_document SET status='rejected' WHERE source_type='credit-note' AND source_id=?")->execute([$credits[0]]);
    [$returnStatus,$returns]=$http->request($crossUrl);
    r01_check($returnStatus===200 && $returns['rows'][0]['returns']===null && (int)$returns['rows'][0]['unverified_returns']===1,
        'Una nota sin aceptación fiscal registrada no se presenta como devolución conciliada.');
    $checkCreditEvidence('Sin conciliar');
    $pdo->prepare("UPDATE tbl_sunat_document SET status='accepted' WHERE source_type='credit-note' AND source_id=?")->execute([$credits[0]]);
    $otherProduct=(int)$pdo->query('SELECT id FROM tbl_product WHERE id<>'.(int)$product.' ORDER BY id LIMIT 1')->fetchColumn();
    r01_check($otherProduct>0,'Falta otro artículo QA para movimiento huérfano.');
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,observation,source_type,source_id,user_id) VALUES(4,?,?,1,'QA','credit_note',?,?)")
        ->execute([$otherProduct,$warehouse,$credits[0],$user]);$returnMovements[]=(int)$pdo->lastInsertId();
    [$returnStatus,$returns]=$http->request($crossUrl);
    r01_check($returnStatus===200 && $returns['rows'][0]['returns']===null && (int)$returns['rows'][0]['unverified_returns']===1,
        'Un movimiento de otro artículo deja la nota sin conciliar.');
    $checkCreditEvidence('Sin conciliar');
    $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([array_pop($returnMovements)]);
    $pdo->prepare('UPDATE tbl_warehouse_movement SET quantity=2 WHERE id=?')->execute([$returnMovements[0]]);
    [$returnStatus,$returns]=$http->request($crossUrl);
    r01_check($returnStatus===200 && count(array_filter($returns['rows'],static fn($row)=>
        $row['returns']===null && (int)$row['unverified_returns']===1))===2,
        'Una devolución con movimiento incompatible debe quedar N/D.');
    $checkCreditEvidence('Sin conciliar');
    $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$returnMovements[0]]);$returnMovements=[];
    [$returnStatus,$returns]=$http->request($crossUrl);
    r01_check($returnStatus===200 && (int)$returns['rows'][0]['unverified_returns']===1 && $returns['rows'][0]['returns']===null,
        'Una devolución sin movimiento debe quedar N/D.');
    $pdo->prepare("UPDATE tbl_credit_note SET reason='DESCUENTO' WHERE id=?")->execute([$credits[0]]);
    [$sourceStatus,$productDocuments]=$http->request('/modules/reportes/consulta.php?'.http_build_query([
        'report'=>'R01','date_from'=>'2039-03-01','date_to'=>'2039-03-31','product_id'=>$product,'warehouse_id'=>$warehouse]));
    r01_check($sourceStatus===200 && $productDocuments['meta']['total_rows']===12,
        'El detalle de comprobantes no conservó el filtro de artículo y almacén.');
    [$dashboardStatus,$dashboard]=$http->request('/modules/reportes/consulta.php?report=R32&date_from=2039-03-01&date_to=2039-03-31');
    [$sourceStatus,$source]=$http->request('/modules/reportes/consulta.php?report=R01&date_from=2039-03-01&date_to=2039-03-31');
    r01_check($dashboardStatus===200 && $sourceStatus===200,'No cargó el tablero o su fuente R01.');
    [$exportStatus,,$dashboardCsv]=$http->request('/modules/reportes/consulta.php?report=R32&date_from=2039-03-01&date_to=2039-03-31&format=csv');
    r01_check($exportStatus===200 && str_contains($dashboardCsv,'R32') && str_contains($dashboardCsv,'R01')
        && str_contains($dashboardCsv,'2039-03-01'),'La exportación del tablero perdió fuentes o período.');
    foreach ($source['kpis'] as $sourceKpi) {
        if (!in_array($sourceKpi['label'],['Base neta ERP conciliada','Cobertura de documentos'],true)) continue;
        $matches=array_values(array_filter($dashboard['rows'],static fn($row)=>$row['source']==='R01'
            && $row['indicator']===$sourceKpi['label'] && $row['unit']===$sourceKpi['unit']));
        r01_check(count($matches)===1 && $matches[0]['value']===$sourceKpi['value']
            && str_contains($matches[0]['indicator_path'],'report=R01'),'El tablero no concilia una métrica o enlace de R01.');
    }
    [$stockStatus,$stock]=$http->request('/modules/reportes/consulta.php?report=R08');
    foreach ($stock['kpis'] as $sourceKpi) {
        if (!in_array($sourceKpi['label'],['Inventario valorizado','Posiciones sin stock'],true)) continue;
        $matches=array_values(array_filter($dashboard['rows'],static fn($row)=>$row['source']==='R08' && $row['indicator']===$sourceKpi['label']));
        r01_check($stockStatus===200 && count($matches)===1 && $matches[0]['value']===$sourceKpi['value'],
            'El tablero no concilia el saldo actual con R08.');
    }
    r01_check(count($result['charts'])===3 && $result['charts'][1]['observations']===true
        && $result['charts'][2]['observations']===true, 'La tendencia no conserva períodos sin observaciones.');
    $byNumber=array_column($result['rows'],null,'number');
    r01_check($byNumber[$key.'A']['fiscal_status']==='Aceptado'
        && $byNumber[$key.'B']['fiscal_status']==='Aceptado con observaciones'
        && $byNumber[$key.'G']['fiscal_status']==='Sin registro','El estado fiscal no se representa claramente.');
    foreach (['C'=>'Anticipo excluido','D'=>'Estado SUNAT sin aceptación registrada','E'=>'Anulado o cancelado',
        'F'=>'Descuento global sin conciliar','G'=>'Estado SUNAT sin aceptación registrada','H'=>'Líneas no conciliadas',
        'O'=>'Origen de nota ausente','P'=>'Nota de anticipo excluida'] as $suffix=>$expected) {
        r01_check(($byNumber[$key.$suffix]['classification']??null)===$expected && $byNumber[$key.$suffix]['net_base']===null,
            'La exclusión '.$suffix.' no quedó explicada.');
    }
    [$status,$usd]=$http->request($url.'&currency=USD');
    r01_check($status===200 && $usd['meta']['total_rows']===1 && (float)$usd['kpis'][3]['value']===50.0,'El filtro de moneda no conserva el alias histórico.');
    [$status,$page]=$http->request($url.'&page_size=1&page=2');
    r01_check($status===200 && count($page['rows'])===1 && $page['kpis']===$result['kpis'],'La paginación alteró los KPI.');
    [$status,,$csv]=$http->request($url.'&format=csv');
    r01_check($status===200 && str_contains($csv,'Base neta conciliada'),'CSV sin columna conciliada.');
    [$status]=$http->request($url.'&currency=XXX');r01_check($status===422,'Se aceptó una moneda no registrada.');
    $makeCredit('Q',$discounted,5);$makeCredit('M',$usdSource,5);$makeCredit('Z',$original,90,'MN');
    $outside=$makeInvoice('I','PEN',25,4.5,29.5,'STANDARD',1,0,0,20,'accepted');
    $pdo->prepare("UPDATE tbl_invoice SET date='2039-01-01' WHERE id=?")->execute([$outside]);
    $makeCredit('L',$outside,5);
    [$status,$inconsistent]=$http->request($url);$extra=array_column($inconsistent['rows'],null,'number');
    r01_check($status===200 && $inconsistent['meta']['total_rows']===16
        && $extra[$key.'Q']['classification']==='Origen de nota sin base conciliada'
        && $extra[$key.'M']['classification']==='Moneda de origen inconsistente'
        && $extra[$key.'L']['classification']==='Origen de nota sin líneas conciliadas'
        && $extra[$key.'N']['classification']==='Notas exceden base del origen'
        && $extra[$key.'Z']['classification']==='Notas exceden base del origen'
        && $extra[$key.'N']['net_base']===null && $extra[$key.'Z']['net_base']===null,
        'Se aceptó una nota de origen inconciliable, moneda incompatible o sobreacreditación.');
    $makeCredit('BOL',$receipt,5);$receiptCredit=(int)end($credits);
    $pdo->prepare('UPDATE tbl_credit_note SET referenced_doc_type_id=2 WHERE id=?')->execute([$receiptCredit]);
    [$receiptLinkStatus,$receiptLinks]=$http->request($creditUrl);
    $receiptRows=array_values(array_filter($receiptLinks['rows']??[],static fn($row)=>str_contains($row['document'],$key.'BOL')));
    r01_check($receiptLinkStatus===200 && count($receiptRows)===1
        && $receiptRows[0]['origin']==='Boleta QB1-'.$key.'R'
        && ($receiptRows[0]['origin_path']??'')==='/views/facturacion/registro-boleta?record_id='.$receipt,
        'R07 no identifica y enlaza directamente la boleta de origen.');
    [$originPageStatus]=$http->request($receiptRows[0]['origin_path']);
    r01_check($originPageStatus===200,'La ruta de la boleta de origen no es accesible en QA.');
    if (getenv('APPU_REPORTING_ORIGIN_BROWSER_QA')==='1') {
        $process=proc_open(['node',__DIR__.'/reporting-origin.browser.cjs',$key,(string)$original,(string)$receipt],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
        if (!is_resource($process)) throw new RuntimeException('No inició Chromium QA de origen documental.');
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($process);
        if ($code!==0) throw new RuntimeException('Falló navegación de origen QA: '.$stderr);
        echo $stdout;
    }
    echo "PASS R01 net by currency, credit notes, fiscal coverage, exclusions and pagination\n";
} finally {
    foreach($returnMovements as $id)$pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$id]);
    foreach($invoices as $id)$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='invoice' AND record_id=?")->execute([$id]);
    if ($temporaryChannelId) $pdo->prepare('DELETE FROM tbl_custom_field_definition WHERE id=?')->execute([$temporaryChannelId]);
    foreach($demand as $id)$pdo->prepare('DELETE FROM tbl_demand_observation WHERE id=?')->execute([$id]);
    foreach($fiscal as $id)$pdo->prepare('DELETE FROM tbl_sunat_document WHERE id=?')->execute([$id]);
    foreach($credits as $id){$pdo->prepare('DELETE FROM tbl_credit_note_detail WHERE credit_note_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_credit_note WHERE id=?')->execute([$id]);}
    foreach($receipts as $id){$pdo->prepare('DELETE FROM tbl_receipt_detail WHERE receipt_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_receipt WHERE id=?')->execute([$id]);}
    foreach($invoices as $id){$pdo->prepare('DELETE FROM tbl_invoice_detail WHERE invoice_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$id]);}
    if ($channelProduct) $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$channelProduct]);
    if ($product) $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
}
