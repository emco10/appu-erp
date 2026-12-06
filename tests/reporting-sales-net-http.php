<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (!str_ends_with(DB,'_qa')) throw new RuntimeException('Use una base QA.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$key='QAR01'.bin2hex(random_bytes(4));$invoices=$receipts=$credits=$fiscal=[];$product=null;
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
    $url='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R01','date_from'=>'2039-03-01','date_to'=>'2039-03-31','q'=>$key]);
    [$status,$result]=$http->request($url);
    r01_check($status===200 && $result['meta']['total_rows']===12 && $result['meta']['state']==='PARTIAL_COVERAGE',
        'No se obtuvo el universo R01: '.json_encode($result));
    $totals=[];foreach($result['kpis'] as $kpi) if ($kpi['label']==='Base neta ERP conciliada') $totals[$kpi['unit']]=$kpi['value'];
    r01_check(isset($totals['PEN'],$totals['USD']) && (float)$totals['PEN']===130.0 && (float)$totals['USD']===50.0 && $result['kpis'][1]['value']===4,
        'Las bases por moneda o la cobertura son incorrectas: '.json_encode($totals));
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
    echo "PASS R01 net by currency, credit notes, fiscal coverage, exclusions and pagination\n";
} finally {
    foreach($fiscal as $id)$pdo->prepare('DELETE FROM tbl_sunat_document WHERE id=?')->execute([$id]);
    foreach($credits as $id){$pdo->prepare('DELETE FROM tbl_credit_note_detail WHERE credit_note_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_credit_note WHERE id=?')->execute([$id]);}
    foreach($receipts as $id){$pdo->prepare('DELETE FROM tbl_receipt_detail WHERE receipt_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_receipt WHERE id=?')->execute([$id]);}
    foreach($invoices as $id){$pdo->prepare('DELETE FROM tbl_invoice_detail WHERE invoice_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$id]);}
    if ($product) $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
}
