<?php
require_once __DIR__.'/qa-commitment-cleanup.php';
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../modules/inventory/stock.php';
require_once __DIR__.'/qa-http-client.php';
if (!str_ends_with(DB,'_qa')) throw new RuntimeException('Use una base _qa.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
function flowAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$key='QAFLOW-'.bin2hex(random_bytes(4));$order=$product=$field=null;$channelId=0;$channelCreated=false;$guides=[];$invoices=[];$receipts=[];$testFailed=false;
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    [$status,$catalog]=$http->request('/modules/ventas/ordenes.php?catalog=1');$warehouse=(int)$catalog['warehouses'][0]['id'];$customer=(int)$catalog['customers'][0]['id'];
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','Articulo flujo HTTP','Temporal',0,10,'UND',1)")->execute([$key]);$product=(int)$pdo->lastInsertId();
    warehouse_apply_stock_delta($pdo,$product,10,STOCK_MOVEMENT_ENTRY,$user,'Inicial HTTP QA','goods_receipt',999005,$key,null,$warehouse,50);
    warehouse_apply_lot_delta($pdo,$product,$warehouse,$key.'-LOT','2028-01-01',10);$pdo->commit();
    $stock=function()use($pdo,$warehouse,$product):array {$q=$pdo->prepare('SELECT quantity,reserved_quantity,inventory_value FROM tbl_warehouse_stock WHERE warehouse_id=? AND product_id=?');$q->execute([$warehouse,$product]);return array_map('floatval',$q->fetch());};
    $input=['action'=>'create_direct','customer_id'=>$customer,'warehouse_id'=>$warehouse,'delivery_date'=>date('Y-m-d'),'currency'=>'PEN','reference'=>$key,'details'=>json_encode([['product_id'=>$product,'quantity'=>10,'unit_price'=>10]])];
    [$status,$created]=$http->request('/modules/ventas/ordenes.php',$input);flowAssert($status===200,'No se creó la orden: '.json_encode($created));$order=(int)$created['order_id'];
    [$status,$channelChart]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product.'&breakdown=channel');
    flowAssert($status===200 && ($channelChart['charts'][0]['series'][0]['label']??'')==='Sin asignar'
        && ($channelChart['charts'][0]['series'][0]['filter']['channel_presence']??'')==='unassigned', 'R21 perdió el canal sin asignar.');
    $channelId=(int)$pdo->query("SELECT id FROM tbl_custom_field_definition WHERE entity='sales_order' AND field_key='canal_venta'")->fetchColumn();
    if (!$channelId) {
        $pdo->exec("INSERT INTO tbl_custom_field_definition(entity,field_key,label,field_type,required_status) VALUES('sales_order','canal_venta','Canal QA','text',0)");
        $channelId=(int)$pdo->lastInsertId();$channelCreated=true;
    }
    $pdo->prepare("INSERT INTO tbl_custom_field_value(field_definition_id,entity,record_id,field_value) VALUES(?,'sales_order',?,'MARKETPLACE') ON DUPLICATE KEY UPDATE field_value=VALUES(field_value)")->execute([$channelId,$order]);
    $pdo->prepare("UPDATE tbl_custom_field_value SET field_value='Sin asignar' WHERE field_definition_id=? AND entity='sales_order' AND record_id=?")->execute([$channelId,$order]);
    [$status,$channelChart]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product.'&breakdown=channel');
    flowAssert($status===200 && ($channelChart['charts'][0]['series'][0]['label']??'')==='Canal: Sin asignar'
        && ($channelChart['charts'][0]['series'][0]['filter']['channel_presence']??'')==='assigned', 'Un canal literal se confundió con un dato no asignado.');
    $pdo->prepare("UPDATE tbl_custom_field_value SET field_value='MARKETPLACE' WHERE field_definition_id=? AND entity='sales_order' AND record_id=?")->execute([$channelId,$order]);
    [$status,$confirmed]=$http->request('/modules/ventas/ordenes.php',['action'=>'confirm','order_id'=>$order]);flowAssert($status===200,'No se confirmó la orden: '.json_encode($confirmed));
    $reportData=function(string $extra='')use($http,$order):array {
        [$status,$data]=$http->request('/modules/reportes/consulta.php?report=R03&order_id='.$order.$extra);
        flowAssert($status===200,'No se consultó R03: '.json_encode($data));
        return $data;
    };
    $report=function()use($reportData):array {
        $data=$reportData();
        flowAssert(($data['meta']['total_rows']??0)===1,'R03 no devolvió una línea: '.json_encode($data));
        return $data['rows'][0];
    };
    $deliveryReport=function()use($http,$order):array {
        [$status,$data]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order);
        flowAssert($status===200 && ($data['meta']['total_rows']??0)===1,'No se consultó R21: '.json_encode($data));
        return $data['rows'][0];
    };
    $r03=$report();flowAssert((float)$r03['delivered']===0.0 && (float)$r03['pending']===10.0,'R03 no muestra la orden confirmada pendiente.');
    [$status,$otif]=$http->request('/modules/reportes/consulta.php?report=R20&order_id='.$order);
    $hasCommitment=(bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sales_order_commitment_event'")->fetchColumn();
    flowAssert($status===200 && $otif['meta']['total_rows']===1 && $otif['meta']['state']==='NOT_COMPUTABLE'
        && $otif['rows'][0]['otif']===null && $otif['rows'][0]['first_receipt']===null
        && ($hasCommitment ? $otif['rows'][0]['original_commitment']===date('Y-m-d') : $otif['rows'][0]['original_commitment']===null),
        'R20 atribuyó recepción u omitió cobertura del compromiso.');
    [$status,$known]=$http->request('/modules/reportes/consulta.php?report=R20&order_id='.$order.'&commitment_coverage=known');
    flowAssert($status===200 && $known['meta']['total_rows']===($hasCommitment?1:0),'R20 no filtra la cobertura original.');
    $r21=$deliveryReport();flowAssert((float)$r21['pending']===10.0 && $r21['applications']==='Sin aplicaciones registradas','R21 no conserva saldo inicial.');
    [$status,$detail]=$http->request('/modules/reportes/consulta.php?report=R21&grain=application&order_id='.$order);
    flowAssert($status===200 && $detail['meta']['total_rows']===1 && $detail['rows'][0]['application_document']==='Sin aplicación registrada','R21 oculta líneas sin aplicaciones.');
    $pdo->prepare('UPDATE tbl_sales_order SET delivery_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY) WHERE id=?')->execute([$order]);
    [$status,$unknown]=$http->request('/modules/reportes/consulta.php?report=R20&order_id='.$order.'&commitment_coverage=unknown');
    flowAssert($status===200 && $unknown['meta']['total_rows']===1 && $unknown['rows'][0]['original_commitment']===null,
        'R20 aceptó un compromiso que no concuerda con la orden.');
    $r03=$report();$metrics=array_column($reportData()['kpis'],null,'label');
    flowAssert($r03['fulfillment_state']==='Sin salida' && $r03['delay_days']===1
        && $metrics['Vencidas según compromiso actual']['value']===1
        && $metrics['Órdenes abiertas verificables']['value']===1
        && $reportData('&fulfillment=overdue')['meta']['total_rows']===1, 'R03 no identifica el vencimiento actual.');
    foreach ([0=>null,1=>'1_7',7=>'1_7',8=>'8_30',30=>'8_30',31=>'31_plus'] as $days=>$bucket) {
        $pdo->prepare('UPDATE tbl_sales_order SET delivery_date=DATE_SUB(CURDATE(),INTERVAL ? DAY) WHERE id=?')->execute([$days,$order]);
        [$status,$delay]=$http->request('/modules/reportes/consulta.php?report=R21&breakdown=delay&order_id='.$order);
        flowAssert($status===200 && count($delay['charts'])===1,'R21 no calculó el gráfico de atraso actual.');
        $points=array_column($delay['charts'][0]['series'],null,'label');
        $sum=array_sum(array_column($points,'value'));
        flowAssert($sum===($bucket===null?0:1),'R21 clasificó incorrectamente '.$days.' días de atraso.');
        if ($bucket!==null) {
            [$status,$drill]=$http->request('/modules/reportes/consulta.php?report=R21&breakdown=delay&order_id='.$order.'&delay_bucket='.$bucket);
            flowAssert($status===200 && $drill['meta']['total_rows']===1,'R21 no abre el rango de atraso correcto.');
        }
    }
    $pdo->prepare('UPDATE tbl_sales_order SET delivery_date=CURDATE() WHERE id=?')->execute([$order]);
    flowAssert($stock()===['quantity'=>10.0,'reserved_quantity'=>10.0,'inventory_value'=>50.0],'La orden no comprometió stock.');
    [$status,$source]=$http->request('/modules/logistica/guias.php?action=source&source_type=sales_order&source_id='.$order);flowAssert($status===200,'No se consultó el origen.');$sourceLine=(int)$source['details'][0]['source_detail_id'];
    [$status,$error]=$http->request('/modules/logistica/guias.php',['action'=>'create']);flowAssert($status===422 && count($error['errors']??[])>=8,'La entrega vacía no devuelve todos los errores.');
    $delivery=['action'=>'create','source_type'=>'sales_order','source_id'=>$order,'warehouse_id'=>$warehouse,'transfer_date'=>date('Y-m-d'),'sender_name'=>'Empresa QA','sender_address'=>'Origen QA','recipient_name'=>'Cliente QA','recipient_address'=>'Destino QA','origin_address'=>'Origen QA','destination_address'=>'Destino QA'];
    $deliver=function(int $quantity)use($http,$delivery,$sourceLine):array {return $http->request('/modules/logistica/guias.php',$delivery+['items'=>json_encode([['source_detail_id'=>$sourceLine,'quantity'=>$quantity]])]);};
    $retryDelivery=$delivery+['request_key'=>$key.'-delivery','items'=>json_encode([['source_detail_id'=>$sourceLine,'quantity'=>6]])];
    [$status,$first]=$http->request('/modules/logistica/guias.php',$retryDelivery);flowAssert($status===201,'No se entregaron 6: '.json_encode($first));$guides[]=$first['guide_id'];
    [$status,$replayed]=$http->request('/modules/logistica/guias.php',$retryDelivery);flowAssert($status===201 && $replayed['guide_id']===$first['guide_id'],'El reintento duplicó la entrega.');
    $changed=$retryDelivery;$changed['items']=json_encode([['source_detail_id'=>$sourceLine,'quantity'=>2]]);[$status]=$http->request('/modules/logistica/guias.php',$changed);flowAssert($status===409,'Se reutilizó una operación con datos diferentes.');
    flowAssert($stock()===['quantity'=>4.0,'reserved_quantity'=>4.0,'inventory_value'=>20.0],'La primera entrega no descontó físico/liberó reserva.');
    $r03=$report();flowAssert((float)$r03['delivered']===6.0 && (float)$r03['pending']===4.0,'R03 no concilia la primera salida.');
    $r21=$deliveryReport();flowAssert((float)$r21['delivered']===6.0 && (float)$r21['pending']===4.0 && str_contains($r21['applications'],'activa'),'R21 no muestra la primera salida.');
    [$status,$comparison]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product);
    flowAssert($status===200 && (float)$comparison['charts'][0]['series'][0]['value']===10.0
        && (float)$comparison['charts'][1]['series'][0]['value']===6.0,'R21 no compara el solicitado con la salida parcial.');
    [$status,$channelChart]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product.'&breakdown=channel');
    flowAssert($status===200 && ($channelChart['charts'][0]['series'][0]['label']??'')==='Canal: MARKETPLACE'
        && (float)$channelChart['charts'][0]['series'][0]['value']===10.0 && (float)$channelChart['charts'][1]['series'][0]['value']===6.0
        && ($channelChart['charts'][0]['series'][0]['filter']['channel']??'')==='MARKETPLACE','R21 no compara el canal registrado.');
    [$status,$filtered]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&channel_presence=assigned&channel=MARKETPLACE');
    flowAssert($status===200 && $filtered['meta']['total_rows']===1,'El canal no filtra la orden registrada.');
    [$status,$filtered]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&channel_presence=unassigned');
    flowAssert($status===200 && $filtered['meta']['total_rows']===0,'El filtro Sin asignar incluye una orden con canal.');
    [$status,$filtered]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&channel='.rawurlencode("MARKETPLACE' OR 1=1 --"));
    flowAssert($status===200 && $filtered['meta']['total_rows']===0,'El filtro de canal no trató texto SQL como dato.');
    $summary=$reportData();$metrics=array_column($summary['kpis'],null,'label');
    flowAssert($r03['fulfillment_state']==='Parcial' && $metrics['Órdenes parcialmente atendidas']['value']===1
        && $reportData('&fulfillment=partial')['meta']['total_rows']===1
        && $summary['charts'][1]['series'][0]['segments'][0]['value']===1
        && $summary['charts'][1]['series'][0]['segments'][0]['filter']['fulfillment']==='partial'
        && $summary['charts'][1]['series'][0]['segments'][0]['filter']['date_to']===date('Y-m-d'),
        'R03 no identifica el cumplimiento parcial o su semana no respeta los filtros.');
    $hasCommitment=(bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sales_order_commitment_event'")->fetchColumn();
    flowAssert($r03['reserved']===null && ($hasCommitment ? $r03['original_commitment']===date('Y-m-d') : $r03['original_commitment']===null),
        'R03 atribuyó reserva o compromiso original sin evidencia.');
    $q=$pdo->prepare("SELECT id,document_line_id FROM tbl_warehouse_movement WHERE source_type='remission_guide' AND source_id=? AND type=3 LIMIT 1");
    $q->execute([$first['guide_id']]);$movement=$q->fetch();
    $pdo->prepare('UPDATE tbl_warehouse_movement SET document_line_id=NULL WHERE id=?')->execute([$movement['id']]);
    $pdo->prepare('UPDATE tbl_sales_order SET delivery_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY) WHERE id=?')->execute([$order]);
    $r03=$report();flowAssert($r03['delivered']===null && $r03['pending']===null
        && $r03['evidence']==='Aplicación o movimiento inconsistente' && $r03['fulfillment_state']==='Sin evidencia suficiente'
        && $reportData('&fulfillment=uncertain')['meta']['total_rows']===1
        && $reportData('&fulfillment=overdue')['meta']['total_rows']===0,'R03 inventó un saldo o atraso sin movimiento trazable.');
    $r21=$deliveryReport();flowAssert($r21['delivered']===null && $r21['pending']===null && str_contains($r21['applications'],'activa'),'R21 trató una referencia no conciliada como salida válida.');
    [$status,$detail]=$http->request('/modules/reportes/consulta.php?report=R21&grain=application&order_id='.$order);
    flowAssert($status===200 && $detail['rows'][0]['delivered']===null && $detail['rows'][0]['pending']===null && (float)$detail['rows'][0]['application_quantity']===6.0,'R21 confundió aplicación con salida conciliada.');
    [$status,$comparison]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product);
    flowAssert($status===200 && !in_array('Solicitado por cliente: artículo seleccionado',array_column($comparison['charts'],'title'),true),
        'R21 incluyó una línea no conciliada en la comparación.');
    [$status,$delay]=$http->request('/modules/reportes/consulta.php?report=R21&breakdown=delay&order_id='.$order);
    flowAssert($status===200 && array_sum(array_column($delay['charts'][0]['series'],'value'))===0,'R21 contabilizó atraso sin saldo verificable.');
    $pdo->prepare('UPDATE tbl_sales_order SET delivery_date=CURDATE() WHERE id=?')->execute([$order]);
    $pdo->prepare('UPDATE tbl_warehouse_movement SET document_line_id=? WHERE id=?')->execute([$movement['document_line_id'],$movement['id']]);
    $q=$pdo->prepare("SELECT id FROM tbl_document_line_application WHERE source_type='sales_order' AND source_id=? AND target_type='remission_guide' AND target_id=? AND stage='FULFILLMENT'");
    $q->execute([$order,$first['guide_id']]);$applicationId=(int)$q->fetchColumn();
    $pdo->prepare("UPDATE tbl_document_line_application SET status='REVERSED' WHERE id=?")->execute([$applicationId]);
    $r03=$report();flowAssert($r03['pending']===null && $r03['evidence']==='Documento sin aplicación por línea',
        'R03 no detectó el documento sin aplicación vigente.');
    $pdo->prepare("UPDATE tbl_document_line_application SET status='ACTIVE' WHERE id=?")->execute([$applicationId]);
    $legacy=['facturacion_series'=>'QAI1','facturacion_cliente'=>$customer,'facturacion_cliruc'=>'20999999980','facturacion_valcliente'=>'QA','facturacion_clidirecc'=>'QA','facturacion_clirefer'=>$key,'facturacion_tipmon'=>'PEN','facturacion_fecentrega'=>date('Y-m-d'),'facturacion_porcdesc'=>0,'facturacion_cantdesc'=>0,'facturacion_formpago'=>0,'facturacion_fecha'=>date('Y-m-d'),'facturacion_opergrab'=>100,'facturacion_total'=>118,'facturacion_igv'=>18,'facturacion_prods'=>json_encode([[$product,$key,'QA','Temporal',10,10,100]]),'facturacion_estado'=>1,'facturacion_listadocotiz'=>'','facturacion_orden_venta'=>$order,'facturacion_almacen_id'=>$warehouse,'facturacion_usuarioid'=>$user,'facturacion_nro'=>'NO-CREAR'];
    [$status,$guard]=$http->request('/modules/facturacion/insert-factura.php',$legacy);flowAssert($status===422 && str_contains($guard['message']??'','entregas físicas'),'La factura directa ignoró las entregas físicas.');
    [$status,$rejected]=$deliver(5);flowAssert($status===422 && str_contains($rejected['errors'][0]['message']??'','4 unidades pendientes'),'No se rechazó 5 con saldo 4.');
    $lastBilling=null;
    $bill=function(int $guide)use($http,$key,&$lastBilling):array {[$status,$preview]=$http->request('/modules/ventas/documentos.php?action=delivery_billing_preview&guide_ids='.$guide);flowAssert($status===200,'No se cargó la entrega para facturar.');$line=$preview['lines'][0];$lastBilling=['action'=>'invoice_from_deliveries','request_key'=>$key.'-bill-'.$guide,'document_date'=>date('Y-m-d'),'lines'=>json_encode([['guide_id'=>$guide,'guide_line_id'=>$line['guide_line_id'],'quantity'=>$line['open_quantity']]])];return $http->request('/modules/ventas/documentos.php',$lastBilling);};
    [$status,$invoiceOne]=$bill($first['guide_id']);flowAssert($status===201 && abs($invoiceOne['total']-70.8)<.001,'No se facturó la primera entrega: '.json_encode($invoiceOne));$invoices[]=$invoiceOne['invoice_id'];
    [$status,$replayed]=$http->request('/modules/ventas/documentos.php',$lastBilling);flowAssert($status===201 && $replayed['invoice_id']===$invoiceOne['invoice_id'],'El reintento duplicó la factura.');
    flowAssert($stock()===['quantity'=>4.0,'reserved_quantity'=>4.0,'inventory_value'=>20.0],'Facturar volvió a descontar stock.');
    $r03=$report();flowAssert((float)$r03['delivered']===6.0 && (float)$r03['pending']===4.0,'R03 duplicó la salida al facturar la guía.');
    $r21=$deliveryReport();flowAssert((float)$r21['delivered']===6.0 && (float)$r21['pending']===4.0 && substr_count($r21['applications'],'Guía ')===1,'R21 duplicó la salida al facturar la guía.');
    [$status,$blocked]=$http->request('/modules/logistica/guias.php',['action'=>'cancel','guide_id'=>$first['guide_id'],'cancellation_reason'=>'Prueba de dependencia']);flowAssert($status===422 && str_contains($blocked['message']??'','factura activa'),'Se anuló una entrega facturada.');
    [$status,$second]=$deliver(4);flowAssert($status===201,'No se completó la segunda entrega: '.json_encode($second));$guides[]=$second['guide_id'];
    [$status,$invoiceTwo]=$bill($second['guide_id']);flowAssert($status===201 && abs($invoiceTwo['total']-47.2)<.001,'No se facturó la entrega final.');$invoices[]=$invoiceTwo['invoice_id'];
    flowAssert($stock()===['quantity'=>0.0,'reserved_quantity'=>0.0,'inventory_value'=>0.0],'No concilia el flujo completo.');
    $r03=$report();flowAssert((float)$r03['delivered']===10.0 && (float)$r03['pending']===0.0,'R03 no concilia las dos salidas.');
    $r21=$deliveryReport();flowAssert((float)$r21['delivered']===10.0 && (float)$r21['pending']===0.0 && substr_count($r21['applications'],'Guía ')===2,'R21 no muestra las dos entregas.');
    // Local delivered-guide fixture, separate from GRE issuance.
    $coverage=function(string $filter)use($http,$order):array {
        [$status,$data]=$http->request('/modules/reportes/consulta.php?report=R20&order_id='.$order.'&declaration='.$filter);
        flowAssert($status===200 && $data['meta']['total_rows']===1 && $data['meta']['state']==='NOT_COMPUTABLE'
            && $data['rows'][0]['otif']===null && $data['rows'][0]['last_receipt']===null
            && (int)$data['rows'][0]['line_count']===1 && $data['charts'][1]['series'][0]['filter']['declaration']===$filter
            && $data['charts'][1]['series'][0]['value']===1,'R20 no concilia la cobertura '.$filter);
        return $data['rows'][0];
    };
    flowAssert((int)$coverage('none')['declared_lines']===0 && $r21['declared_qty']===null,'Una factura se contó como recepción.');
    $setGuide=$pdo->prepare('UPDATE tbl_remission_guide SET status=? WHERE id=? AND source_id=?');
    foreach ($guides as $id) $setGuide->execute(['Entregada',$id,$order]);
    $endpoint='/modules/logistica/recepciones-cliente.php';
    $confirmations=[];
    foreach ([[$first,2],[$first,4],[$second,4]] as $index=>[$doc,$qty]) {
        $q=$pdo->prepare('SELECT id FROM tbl_remission_guide_detail WHERE remission_guide_id=?');
        $q->execute([$doc['guide_id']]);
        $payload=['action'=>'create','request_key'=>$key.'-rcpt-'.$index,'guide_id'=>$doc['guide_id'],
            'received_date'=>date('Y-m-d'),'note'=>'Nota privada '.$key,
            'lines'=>json_encode([['guide_line_id'=>(int)$q->fetchColumn(),'quantity'=>(string)$qty]])];
        [$status,$createdReceipt]=$http->request($endpoint,$payload);
        flowAssert($status===200,'No se creó la declaración QA '.json_encode($createdReceipt));
        $confirmations[]=$createdReceipt['confirmation_id'];
        $row=$coverage($index===2?'complete':'partial');
        $line=$deliveryReport();
        flowAssert((int)$row['declared_lines']===1 && (int)$row['complete_lines']===($index===2?1:0)
            && $row['first_declared']===date('Y-m-d') && $row['last_declared']===$line['last_declared']
            && (float)$line['declared_qty']===[2.0,6.0,10.0][$index] && (float)$line['pending']===0.0
            && (float)$line['delivered']===10.0 && $row['declaration']===$line['declaration'],'R20 y R21 discrepan por línea.');
    }
    [$status,,$csv]=$http->request('/modules/reportes/consulta.php?report=R20&format=csv&order_id='.$order.'&declaration=complete');
    flowAssert($status===200 && str_contains($csv,'Declaración completa') && !str_contains($csv,'Nota privada'),'CSV de R20 incorrecto.');
    [$status,$none]=$http->request('/modules/reportes/consulta.php?report=R20&order_id='.$order.'&declaration=none');
    flowAssert($status===200 && $none['meta']['total_rows']===0 && !$none['rows'],'R20 ignoró el filtro de declaración.');
    $pdo->prepare('UPDATE tbl_warehouse_movement SET document_line_id=NULL WHERE id=?')->execute([$movement['id']]);
    flowAssert($coverage('invalid')['first_declared']===null && $deliveryReport()['declared_qty']===null,'Se aceptó una recepción sin movimiento trazable.');
    $pdo->prepare('UPDATE tbl_warehouse_movement SET document_line_id=? WHERE id=?')->execute([$movement['document_line_id'],$movement['id']]);
    foreach (array_reverse($confirmations) as $index=>$id) {
        [$status]=$http->request($endpoint,['action'=>'cancel','request_key'=>$key.'-void-'.$index,
            'confirmation_id'=>$id,'reason'=>'Reversión QA de recepción']);
        flowAssert($status===200,'No se anuló la declaración QA.');
        $coverage($index===2?'none':'partial');
    }
    flowAssert($deliveryReport()['declared_qty']===null,'R21 sumó declaraciones anuladas.');
    foreach ($guides as $id) $setGuide->execute(['Registrada',$id,$order]);
    echo "PASS R20/R21 receipt coverage, two guides, reconciliation, CSV and cancellations\n";
    [$status,$detail]=$http->request('/modules/reportes/consulta.php?report=R21&grain=application&order_id='.$order.'&page_size=1&page=2');
    flowAssert($status===200 && $detail['meta']['total_rows']===2 && $detail['meta']['page']===2 && count($detail['rows'])===1
        && (float)$detail['rows'][0]['application_quantity']===4.0 && $detail['rows'][0]['application_status']==='Activa'
        && str_contains($detail['rows'][0]['application_document_path'],'type=remission_guide'),'R21 no pagina aplicaciones al grano correcto.');
    [$status,$comparison]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product);
    flowAssert($status===200 && count($comparison['charts'])===2
        && (float)$comparison['charts'][0]['series'][0]['value']===10.0
        && (float)$comparison['charts'][1]['series'][0]['value']===10.0
        && (int)$comparison['charts'][0]['series'][0]['filter']['customer_id']===$customer,
        'R21 no compara cantidades conciliadas por cliente y artículo.');
    [$status,$filtered]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id='.$product.'&customer_id='.$customer);
    flowAssert($status===200 && $filtered['meta']['total_rows']===1,'El filtro del gráfico de R21 no abre las líneas correctas.');
    [$status,$filtered]=$http->request('/modules/reportes/consulta.php?report=R21&order_id='.$order.'&product_id=2147483000');
    flowAssert($status===200 && $filtered['meta']['total_rows']===0,'El filtro de artículo de R21 mezcló SKU.');
    $metrics=array_column($reportData()['kpis'],null,'label');
    flowAssert($r03['fulfillment_state']==='Completa' && $metrics['Órdenes completas verificables']['value']===1
        && $reportData('&fulfillment=complete')['meta']['total_rows']===1,'R03 no identifica la orden completa.');
    [$status,$snapshot]=$http->request('/modules/ventas/ordenes.php?view_id='.$order);flowAssert($snapshot['order']['domain_status']==='CLOSED' && $snapshot['order']['status']==='Atendida','La orden no cerró cumplimiento/facturación.');
    [$status,$flow]=$http->request('/modules/ventas/documentos.php?action=flow&type=sales_order&id='.$order);flowAssert($status===200 && count($flow['nodes']??[])===5 && count($flow['line_applications']??[])===2,'El mapa no conecta orden, entregas y facturas.');
    [$status,$flow]=$http->request('/modules/ventas/documentos.php?action=flow&type=invoice&id='.$invoiceOne['invoice_id']);flowAssert($status===200 && (int)$flow['line_applications'][0]['source_line_number']===1 && (float)$flow['line_applications'][0]['quantity']===6.0,'La factura perdió su relación de línea con la entrega.');
    [$status,$detail]=$http->request('/modules/logistica/guias.php?action=detail&guide_id='.$first['guide_id']);flowAssert($status===200 && (int)$detail['guide']['inventory_posted']===1 && $detail['guide']['source_number']===$created['number'],'No se abre la entrega con su origen.');
    $duplicateRequest=$lastBilling;$duplicateRequest['request_key']=$key.'-duplicate';[$status,$duplicate]=$http->request('/modules/ventas/documentos.php',$duplicateRequest);flowAssert($status===422,'Se facturó dos veces el mismo saldo.');
    foreach(array_reverse($invoices) as $index=>$invoice) {
        [$status,,$raw]=$http->request('/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'INVOICE','ID_DOC'=>$invoice,'ESTADO_DOC'=>2,'COMENTARIO'=>'Reversión HTTP de prueba']);flowAssert($status===200 && trim($raw)==='1','No se anuló la factura: '.$raw);
        $expected=$index===0?0.0:4.0;flowAssert($stock()['quantity']===$expected && $stock()['reserved_quantity']===$expected,'Anular factura alteró inventario/compromiso.');
        $guide=$index===0?$second['guide_id']:$first['guide_id'];
        [$status,$cancelled]=$http->request('/modules/logistica/guias.php',['action'=>'cancel','guide_id'=>$guide,'cancellation_reason'=>'Reversión HTTP de entrega']);flowAssert($status===200,'No se anuló la entrega: '.json_encode($cancelled));
    }
    flowAssert($stock()===['quantity'=>10.0,'reserved_quantity'=>10.0,'inventory_value'=>50.0],'La reversión no restauró físico/reserva/valor.');
    $r03=$report();flowAssert((float)$r03['delivered']===0.0 && (float)$r03['pending']===10.0,'R03 no excluyó salidas revertidas.');
    $r21=$deliveryReport();flowAssert((float)$r21['delivered']===0.0 && (float)$r21['pending']===10.0 && substr_count($r21['applications'],'revertida')===2,'R21 no muestra las reversiones.');
    [$status,$detail]=$http->request('/modules/reportes/consulta.php?report=R21&grain=application&order_id='.$order);
    flowAssert($status===200 && $detail['meta']['total_rows']===2 && count(array_filter($detail['rows'],fn($row)=>$row['application_status']==='Revertida'))===2,'R21 no muestra aplicaciones revertidas en detalle.');
    $pdo->prepare("INSERT INTO tbl_invoice(series,number,status,document_subtype,quotation_id,sales_order_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES('QAR3',?,1,'RESERVE',0,?,?,?,?,?,'QA','',0,?,?,'PEN',0,0,100,18,118,?,?)")
        ->execute([$key,$order,$customer,$warehouse,'','QA',date('Y-m-d'),date('Y-m-d'),$user,$user]);
    $reserveFixture=(int)$pdo->lastInsertId();$invoices[]=$reserveFixture;
    $r03=$report();flowAssert($r03['pending']===null && $r03['evidence']==='Factura de reserva requiere trazabilidad adicional',
        'R03 supuso el saldo de una factura de reserva sin cadena completa.');
    $pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$reserveFixture]);array_pop($invoices);
    $legacy['facturacion_nro']=$key.'-DIRECT';
    [$status,,$raw]=$http->request('/modules/facturacion/insert-factura.php',$legacy);flowAssert($status===200 && trim($raw)==='OK_INSERT','La factura directa no puede consumir su propio compromiso: '.$raw);
    $q=$pdo->prepare('SELECT id FROM tbl_invoice WHERE sales_order_id=? AND series=? ORDER BY id DESC LIMIT 1');$q->execute([$order,$legacy['facturacion_series']]);$direct=(int)$q->fetchColumn();$invoices[]=$direct;
    flowAssert($stock()===['quantity'=>0.0,'reserved_quantity'=>0.0,'inventory_value'=>0.0],'La factura directa no liberó solo su reserva antes de consumir stock.');
    $r03=$report();flowAssert((float)$r03['delivered']===10.0 && (float)$r03['pending']===0.0,'R03 no concilia factura directa.');
    [$status,$directOrder]=$http->request('/modules/ventas/ordenes.php?view_id='.$order);flowAssert($directOrder['order']['domain_status']==='CLOSED' && (float)$directOrder['details'][0]['open_quantity']===0.0,'La factura directa dejó cantidad pendiente de cumplir.');
    [$status,$directFlow]=$http->request('/modules/ventas/documentos.php?action=flow&type=invoice&id='.$direct);$directEdges=array_values(array_filter($directFlow['edges']??[],fn($edge)=>$edge['source']==='sales_order:'.$order && $edge['target']==='invoice:'.$direct));flowAssert($status===200 && (float)($directEdges[0]['quantity']??0)===10.0,'El mapa suma dos veces las etapas de una misma cantidad.');
    [$status,,$raw]=$http->request('/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'INVOICE','ID_DOC'=>$direct,'ESTADO_DOC'=>2,'COMENTARIO'=>'Reversión de factura directa QA']);flowAssert($status===200 && trim($raw)==='1','No se anuló la factura directa.');
    flowAssert($stock()===['quantity'=>10.0,'reserved_quantity'=>10.0,'inventory_value'=>50.0],'La factura directa no restauró existencias y compromiso.');
    $boleta=$legacy;$boleta['facturacion_series']='QAB1';$boleta['facturacion_nro']=$key.'-RECEIPT';
    [$status,,$raw]=$http->request('/modules/facturacion/insert-boleta.php',$boleta);flowAssert($status===200 && trim($raw)==='OK_INSERT','La boleta no puede consumir su propio compromiso: '.$raw);
    $q=$pdo->prepare('SELECT id FROM tbl_receipt WHERE sales_order_id=? AND series=? ORDER BY id DESC LIMIT 1');$q->execute([$order,$boleta['facturacion_series']]);$receipt=(int)$q->fetchColumn();$receipts[]=$receipt;
    flowAssert($stock()===['quantity'=>0.0,'reserved_quantity'=>0.0,'inventory_value'=>0.0],'La boleta no concilia la reserva consumida.');
    $q=$pdo->prepare("SELECT balance_amount FROM tbl_accounts_receivable WHERE document_type='receipt' AND document_id=?");$q->execute([$receipt]);flowAssert((float)$q->fetchColumn()===118.0,'La boleta no generó su obligación comercial.');
    [$status,,$raw]=$http->request('/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'RECEIPT','ID_DOC'=>$receipt,'ESTADO_DOC'=>2,'COMENTARIO'=>'Reversión de boleta QA']);flowAssert($status===200 && trim($raw)==='1','No se anuló la boleta.');
    flowAssert($stock()===['quantity'=>10.0,'reserved_quantity'=>10.0,'inventory_value'=>50.0],'La boleta no restauró existencias y compromiso.');
    // Failure after movement posting must roll back header, numbering, lots and balances.
    $pdo->prepare("INSERT INTO tbl_custom_field_definition(entity,field_key,label,field_type,required_status) VALUES('remission_guide',?,'Motivo obligatorio QA','text',1)")->execute([strtolower(str_replace('-','_',$key))]);$field=(int)$pdo->lastInsertId();
    $q=$pdo->query("SELECT next_number FROM tbl_document_series WHERE document_type='REMISSION_GUIDE' AND active_status=1 ORDER BY id LIMIT 1");$next=(int)$q->fetchColumn();
    [$status,$lateFailure]=$deliver(2);flowAssert($status===422 && isset($lateFailure['errors']),'La falta de UDF no falló después del posteo.');
    flowAssert($stock()===['quantity'=>10.0,'reserved_quantity'=>10.0,'inventory_value'=>50.0],'El fallo dejó stock parcial.');
    $q=$pdo->prepare('SELECT SUM(quantity) FROM tbl_product_lot WHERE product_id=? AND warehouse_id=?');$q->execute([$product,$warehouse]);flowAssert((float)$q->fetchColumn()===10.0,'El fallo dejó lotes parcialmente consumidos.');
    $q=$pdo->prepare("SELECT COUNT(*) FROM tbl_inventory_lot_application WHERE product_id=? AND status='ACTIVE'");$q->execute([$product]);flowAssert((int)$q->fetchColumn()===0,'El fallo dejó aplicaciones de lote activas.');
    $q=$pdo->prepare("SELECT COUNT(*) FROM tbl_document_line_application WHERE source_type='sales_order' AND source_id=? AND status='ACTIVE'");$q->execute([$order]);flowAssert((int)$q->fetchColumn()===0,'El fallo dejó aplicaciones documentales activas.');
    $q=$pdo->query("SELECT next_number FROM tbl_document_series WHERE document_type='REMISSION_GUIDE' AND active_status=1 ORDER BY id LIMIT 1");flowAssert((int)$q->fetchColumn()===$next,'El fallo consumió numeración.');
    $q=$pdo->prepare("SELECT COUNT(*) FROM tbl_remission_guide WHERE source_type='sales_order' AND source_id=?");$q->execute([$order]);flowAssert((int)$q->fetchColumn()===2,'El fallo dejó una cabecera huérfana.');
    $pdo->prepare('DELETE FROM tbl_custom_field_definition WHERE id=?')->execute([$field]);$field=null;
    [$status,$cancelled]=$http->request('/modules/ventas/ordenes.php',['action'=>'cancel','order_id'=>$order,'cancel_reason'=>'Fin del proceso QA']);flowAssert($status===200,'No se liberó la orden al finalizar.');
    $r03=$report();flowAssert($r03['fulfillment_state']==='Anulada' && $r03['pending']===null
        && $reportData('&fulfillment=cancelled')['meta']['total_rows']===1,'R03 no separó la orden anulada.');
    flowAssert($stock()===['quantity'=>10.0,'reserved_quantity'=>0.0,'inventory_value'=>50.0],'Cancelar la orden no liberó el compromiso.');
    $q=$pdo->prepare('SELECT SUM(quantity) FROM tbl_warehouse_movement WHERE product_id=?');$q->execute([$product]);flowAssert((float)$q->fetchColumn()===10.0,'El ledger no concilia.');
    echo "PASS HTTP order reserve partial delivery open balance overdelivery rejection delivery billing stock independence cancellation and late-failure rollback\n";
}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'FAIL fulfillment HTTP: '.$error->getMessage().PHP_EOL);$testFailed=true;}
finally {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM tbl_document_request WHERE request_key LIKE ?')->execute([$key.'%']);
    foreach($invoices as $id){$pdo->prepare('DELETE FROM tbl_sales_advance_application WHERE final_invoice_id=?')->execute([$id]);$pdo->prepare("DELETE FROM tbl_accounts_receivable WHERE document_type='invoice' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_invoice_detail WHERE invoice_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_invoice WHERE id=?')->execute([$id]);}
    foreach($receipts as $id){$pdo->prepare("DELETE FROM tbl_accounts_receivable WHERE document_type='receipt' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_receipt_detail WHERE receipt_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_receipt WHERE id=?')->execute([$id]);}
    if($order){$q=$pdo->prepare("SELECT id FROM tbl_remission_guide WHERE source_type='sales_order' AND source_id=?");$q->execute([$order]);$guides=$q->fetchAll(PDO::FETCH_COLUMN);}
    foreach ($guides as $id) {
        $pdo->prepare('DELETE l FROM tbl_delivery_receipt_confirmation_line l JOIN tbl_delivery_receipt_confirmation h ON h.id=l.confirmation_id WHERE h.guide_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_delivery_receipt_confirmation WHERE guide_id=?')->execute([$id]);
    }
    foreach($guides as $id){$pdo->prepare('DELETE FROM tbl_remission_guide_detail WHERE remission_guide_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_remission_guide WHERE id=?')->execute([$id]);}
    foreach(['sales_order'=>$order,'remission_guide'=>null,'invoice'=>null,'receipt'=>null] as $type=>$id){$ids=$type==='sales_order'?($id?[$id]:[]):($type==='invoice'?$invoices:($type==='receipt'?$receipts:$guides));foreach($ids as $record){$pdo->prepare('DELETE FROM tbl_document_status_history WHERE document_type=? AND document_id=?')->execute([$type,$record]);$pdo->prepare('DELETE FROM tbl_document_flow WHERE (source_type=? AND source_id=?) OR (target_type=? AND target_id=?)')->execute([$type,$record,$type,$record]);$pdo->prepare('DELETE FROM tbl_document_line_application WHERE (source_type=? AND source_id=?) OR (target_type=? AND target_id=?)')->execute([$type,$record,$type,$record]);$pdo->prepare('DELETE FROM tbl_custom_field_value WHERE entity=? AND record_id=?')->execute([$type,$record]);}}
    if($order){$pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE sales_order_id=?')->execute([$order]);app_qa_cleanup_commitment($pdo,(int)$order); $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$order]);}
    if($product){foreach(['tbl_inventory_lot_application','tbl_warehouse_movement','tbl_product_lot','tbl_warehouse_stock'] as $table)$pdo->prepare('DELETE FROM '.$table.' WHERE product_id=?')->execute([$product]);$pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);}
    if($field)$pdo->prepare('DELETE FROM tbl_custom_field_definition WHERE id=?')->execute([$field]);
    if($channelCreated)$pdo->prepare('DELETE FROM tbl_custom_field_definition WHERE id=?')->execute([$channelId]);
    $pdo->commit();
}
exit($testFailed?1:0);
