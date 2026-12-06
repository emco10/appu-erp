<?php
require_once __DIR__.'/qa-commitment-cleanup.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';require_once __DIR__.'/../modules/inventory/stock.php';require_once __DIR__.'/qa-http-client.php';
if(!str_ends_with(DB,'_qa'))throw new RuntimeException('Use una base _qa.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);$key='QA-LS-'.strtoupper(bin2hex(random_bytes(4)));$customer=$product=$quotation=$order=$entry=null;$testMovement=$testFiscal=null;$documents=[];$failed=false;
$quotationKey = bin2hex(random_bytes(16));
$saleKeys = ['invoice' => $quotationKey . '-invoice', 'receipt' => $quotationKey . '-receipt', 'credit_note' => $quotationKey . '-credit'];
function legacySalesAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function legacySalesPost(AppQaHttpClient $http,string $path,array $data,int $expected=200):array{[$status,$json,$body]=$http->request($path,$data);legacySalesAssert($status===$expected,$path.' HTTP '.$status.': '.$body);return [$json,$body];}
try{
 $user=(int)$pdo->query('SELECT id FROM tbl_user WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();$warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();$today=date('Y-m-d');$ruc='20'.str_pad((string)random_int(1,999999999),9,'0',STR_PAD_LEFT);
 $customerInput=['cliente_id'=>'','cliente_ruc'=>$ruc,'cliente_razsoc'=>$key,'cliente_nomcom'=>'Nombre comercial','cliente_correo'=>'ventas@example.test','cliente_telfij'=>'01234567','cliente_telcel'=>'999000111','cliente_direccion'=>'Fiscal QA','cliente_moneda'=>'PEN','cliente_dias_pago'=>'0','cliente_limite_credito'=>'0'];
 [, $createdCustomer]=legacySalesPost($http,'/modules/clientes/insert-update-cliente.php',$customerInput);
 legacySalesAssert(trim($createdCustomer)==='OK_INSERT','No se pudo crear el cliente desde su formulario: '.$createdCustomer);
 $q=$pdo->prepare('SELECT client_id FROM tbl_customer WHERE ruc=?');$q->execute([$ruc]);$customer=(int)$q->fetchColumn();legacySalesAssert($customer>0,'El cliente creado no tiene identidad.');
 $productKey=$quotationKey.'-product';
 [$createdProduct]=legacySalesPost($http,'/modules/productos/insert-update-producto.php',['response_format'=>'json','request_key'=>$productKey,'producto_code'=>$key,'producto_nombre'=>'Artículo ventas HTTP','producto_description'=>'Descripción maestro','producto_marca'=>'QA','producto_unitvalue'=>'UND','producto_precio'=>'10','producto_tax_code'=>'10']);
 legacySalesAssert(($createdProduct['success']??false)===true,'No se pudo crear el artículo desde su formulario.');$product=(int)$createdProduct['id'];
 [$createdEntry]=legacySalesPost($http,'/modules/inventory/documents.php',['action'=>'create','document_type'=>'ENTRY','warehouse_id'=>$warehouse,'document_date'=>$today,'reason'=>'Entrada QA','external_reference'=>$key,'lines'=>json_encode([['product_id'=>$product,'quantity'=>10,'unit_cost'=>5]])]);
 $entry=(int)($createdEntry['document']['id']??0);legacySalesAssert($entry>0,'No se registró la entrada desde Inventario.');
 [$stockStatus,$stockView]=$http->request('/modules/inventory/stock-query.php?warehouse_id='.$warehouse.'&product_id='.$product);
 $stockRow=$stockView['rows'][0]??[];
 legacySalesAssert($stockStatus===200 && count($stockView['rows']??[])===1 && (float)($stockRow['quantity']??-1)===10.0
  && (float)($stockRow['average_unit_cost']??-1)===5.0 && (float)($stockRow['inventory_value']??-1)===50.0,
  'La consulta de existencias no concilia con la entrada registrada.');
 [$status,$lookup]=$http->request('/modules/clientes/obtener-clientes.php?ruc='.$ruc);legacySalesAssert($status===200&&(int)$lookup['customer']['client_id']===$customer&&$lookup['customer']['email']==='ventas@example.test'&&$lookup['customer']['address']==='Fiscal QA','El autocompletado por RUC no devuelve los datos maestros.');
 [$status,$lookup]=$http->request('/modules/clientes/obtener-clientes.php?q='.urlencode('*'.$key.'*'));legacySalesAssert($status===200&&(int)$lookup[0]['id']===$customer,'La búsqueda de cliente entre asteriscos no encuentra el maestro.');
 [$lookup]=legacySalesPost($http,'/modules/productos/consultar-productos.php',['FILTER'=>$product,'ESTADO'=>1,'warehouse_id'=>$warehouse]);legacySalesAssert($lookup[0]['CODPROD']===$key&&$lookup[0]['NOMBRE']==='Artículo ventas HTTP'&&(float)$lookup[0]['PRECIO']===10.0,'La selección del artículo no recupera su maestro.');
 $quote=['id_cotizacion'=>'','cotizacion_cliente'=>$customer,'cotizacion_cliruc'=>'ALTERADO','cotizacion_valcliente'=>'ALTERADO','cotizacion_clidirecc'=>'ALTERADA','cotizacion_clirefer'=>$key,'cotizacion_tipmon'=>'MN','cotizacion_almacen_id'=>$warehouse,'cotizacion_fecentrega'=>$today,'cotizacion_porcdesc'=>0,'cotizacion_cantdesc'=>999,'cotizacion_formpago'=>0,'cotizacion_fecha'=>$today,'cotizacion_opergrab'=>999,'cotizacion_total'=>999,'cotizacion_igv'=>999,'cotiz_prods'=>json_encode([[$product,'ALTERADO','ALTERADO',10,2,0,20,'PR-HTTP','CC-LIMA','LOT-HTTP','SER-HTTP','2035-12-31']]),'cotizacion_estado'=>1,'cotizacion_usuarioid'=>$user];
 $invalid=$quote;$invalid['cotiz_prods']=json_encode([[$product,'QA','QA',10,1.5,15]]);legacySalesPost($http,'/modules/cotizaciones/insert-update-cotizacion.php',$invalid,422);
 $invalid=$quote;$invalid['cotizacion_fecha']='2026-02-30';legacySalesPost($http,'/modules/cotizaciones/insert-update-cotizacion.php',$invalid,422);
 $keyedQuote = $quote + ['request_key' => $quotationKey, 'response_format' => 'json'];
 $invalid = array_replace($keyedQuote, ['cotizacion_fecha' => '2026-02-30']);
 legacySalesPost($http, '/modules/cotizaciones/insert-update-cotizacion.php', $invalid, 422);
 [$created] = legacySalesPost($http, '/modules/cotizaciones/insert-update-cotizacion.php', $keyedQuote);
 $quotation = (int) ($created['quotation_id'] ?? 0);
 legacySalesAssert($quotation > 0 && $created['result'] === 'OK_INSERT', 'El alta no devolvió la identidad de la cotización.');
 [$replay] = legacySalesPost($http, '/modules/cotizaciones/insert-update-cotizacion.php', $keyedQuote);
 legacySalesAssert($replay === $created, 'El reintento no devolvió la cotización original.');
 $conflict = array_replace($keyedQuote, ['cotizacion_clirefer' => 'Referencia distinta']);
 [$rejected] = legacySalesPost($http, '/modules/cotizaciones/insert-update-cotizacion.php', $conflict, 409);
 legacySalesAssert($rejected['code'] === 'CONFLICT', 'La misma clave admitió una solicitud distinta.');
 $q = $pdo->prepare('SELECT COUNT(*) FROM tbl_quotation WHERE customer_id=?');
 $q->execute([$customer]);
 legacySalesAssert((int) $q->fetchColumn() === 1, 'La solicitud repetida creó otra cotización.');
 $q = $pdo->prepare("SELECT COUNT(*) FROM tbl_document_status_history WHERE document_type='quotation' AND document_id=?");
 $q->execute([$quotation]);
 legacySalesAssert((int) $q->fetchColumn() === 1, 'El reintento generó otro evento de historial.');
 $readQuotation = '/modules/cotizaciones/consultar-documento.php';
 [$status] = $http->request($readQuotation . '?id=0');
 legacySalesAssert($status === 422, 'La consulta admitió una identidad inválida.');
 [$status] = $http->request($readQuotation, ['id' => $quotation]);
 legacySalesAssert($status === 405, 'La consulta admitió un método distinto de GET.');
 [$status, $snapshot] = $http->request($readQuotation . '?id=' . $quotation);
 legacySalesAssert($status === 200 && (int) $snapshot['quotation']['id'] === $quotation && $snapshot['has_active_documents'] === false
    && $snapshot['details'][0]['project_code'] === 'PR-HTTP' && preg_match('/^[a-f0-9]{64}$/D', $snapshot['version']),
    'La consulta no devolvió cabecera, líneas y versión de la misma cotización.');
 $unversionedEdit = array_replace($quote, ['id_cotizacion' => $quotation, 'response_format' => 'json']);
 legacySalesPost($http, '/modules/cotizaciones/insert-update-cotizacion.php', $unversionedEdit, 409);
 $q->execute([$quotation]);
 legacySalesAssert((int) $q->fetchColumn() === 1, 'La edición sin versión creó un evento de historial.');
 [$converted]=legacySalesPost($http,'/modules/ventas/ordenes.php',['action'=>'convert_from_quotation','quotation_id'=>$quotation,'warehouse_id'=>$warehouse]);$order=(int)$converted['order_id'];
 if ((int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sales_order_commitment_event'")->fetchColumn()) {
  $commitment=$pdo->prepare("SELECT promised_date,source FROM tbl_sales_order_commitment_event WHERE sales_order_id=? AND event_type='INITIAL'");$commitment->execute([$order]);$event=$commitment->fetch();
  legacySalesAssert($event && $event['source']==='QUOTATION' && $event['promised_date']===date('Y-m-d'),'La conversión no registró el compromiso inicial de la cotización.');
 }
 legacySalesPost($http,'/modules/ventas/ordenes.php',['action'=>'confirm','order_id'=>$order]);
 [, $blockedSnapshot] = $http->request($readQuotation . '?id=' . $quotation);
 legacySalesAssert($blockedSnapshot['has_active_documents'] === true, 'La orden activa no bloqueó las acciones de la cotización.');
 $void = ['ID_COTIZ' => $quotation, 'response_format' => 'json', 'reason' => 'QA cierre cotización'];
 legacySalesPost($http, '/modules/cotizaciones/anular-cotizacion.php', $void + ['version' => $blockedSnapshot['version']], 422);
 $series=[];foreach(['INVOICE','RECEIPT','CREDIT_NOTE'] as $type){$q=$pdo->prepare('SELECT series FROM tbl_document_series WHERE document_type=? AND active_status=1 AND sunat_enabled=0 ORDER BY id LIMIT 1');$q->execute([$type]);$series[$type]=$q->fetchColumn();legacySalesAssert((bool)$series[$type],'Falta serie interna QA '.$type);}
 $sale=['facturacion_series'=>$series['RECEIPT'],'facturacion_nro'=>'999999','facturacion_cliente'=>$customer,'facturacion_cliruc'=>'ALTERADO','facturacion_valcliente'=>'ALTERADO','facturacion_clidirecc'=>'ALTERADA','facturacion_clirefer'=>$key,'facturacion_tipmon'=>'MN','facturacion_fecentrega'=>$today,'facturacion_porcdesc'=>0,'facturacion_cantdesc'=>999,'facturacion_formpago'=>0,'facturacion_fecha'=>$today,'facturacion_opergrab'=>999,'facturacion_total'=>999,'facturacion_igv'=>999,'facturacion_prods'=>json_encode([[$product,'ALTERADO','ALTERADO','ALTERADO',10,2,20,'10',0,'PR-HTTP','CC-LIMA','LOT-HTTP','SER-HTTP','2035-12-31']]),'facturacion_estado'=>1,'facturacion_listadocotiz'=>$quotation,'facturacion_orden_venta'=>$order,'facturacion_almacen_id'=>$warehouse,'facturacion_usuarioid'=>$user];
 $invalid=$sale;$invalid['facturacion_prods']=json_encode([[$product,$key,'QA','QA',10,1.5,15]]);legacySalesPost($http,'/modules/facturacion/insert-boleta.php',$invalid,422);
 $q=$pdo->prepare('SELECT next_number FROM tbl_document_series WHERE document_type=? AND series=?');$q->execute(['RECEIPT',$series['RECEIPT']]);$next=$q->fetchColumn();legacySalesPost($http,'/modules/facturacion/obtener-correlativo-doc.php',['TIPO_DOC'=>'RECEIPT','SERIE'=>$series['RECEIPT']]);legacySalesPost($http,'/modules/facturacion/obtener-correlativo-doc.php',['TIPO_DOC'=>'RECEIPT','SERIE'=>$series['RECEIPT']]);$q->execute(['RECEIPT',$series['RECEIPT']]);legacySalesAssert($q->fetchColumn()===$next,'La vista previa consume correlativos sin guardar documentos.');
 $keyedReceipt = $sale + ['response_format' => 'json', 'request_key' => $saleKeys['receipt']];
 [$receiptResult] = legacySalesPost($http, '/modules/facturacion/insert-boleta.php', $keyedReceipt);
 $q=$pdo->prepare('SELECT * FROM tbl_receipt WHERE customer_id=? ORDER BY id DESC LIMIT 1');$q->execute([$customer]);$receipt=$q->fetch();$receiptId=(int)$receipt['id'];$documents[]=['receipt',$receiptId];legacySalesAssert($receipt['ruc']===$ruc&&$receipt['name']===$key&&(float)$receipt['total_net']===23.6&&$receipt['number']!=='999999','La boleta confió en datos o numeración del navegador.');$line=$pdo->query("SELECT * FROM tbl_receipt_detail WHERE receipt_id={$receiptId} LIMIT 1")->fetch();legacySalesAssert($line['project_code']==='PR-HTTP'&&$line['cost_center_code']==='CC-LIMA'&&$line['lot_number']==='LOT-HTTP'&&$line['serial_number']==='SER-HTTP'&&$line['expiration_date']==='2035-12-31','La conversión cotización → orden → boleta perdió dimensiones de línea.');
 [$receiptReplay] = legacySalesPost($http, '/modules/facturacion/insert-boleta.php', $keyedReceipt);
 legacySalesAssert($receiptResult['error'] === false && $receiptResult['document_id'] === $receiptId && $receiptReplay === $receiptResult, 'El reintento de boleta perdió el comprobante original.');
 $note=$sale;$note['facturacion_series']=$series['CREDIT_NOTE'];$note['facturacion_listadofact']='B:'.$receiptId;$note['facturacion_motivo_nc']='DEVOLUCION_ITEM';$note['facturacion_prods']=json_encode([[$product,$key,'QA','QA',10,1,10,'10',0,'PR-HTTP','CC-LIMA','LOT-HTTP','SER-HTTP','2035-12-31']]);
 $invalid=$note;$invalid['facturacion_estado']=2;legacySalesPost($http,'/modules/facturacion/insert-nota-credito.php',$invalid,422);
 $keyedNote = $note + ['response_format' => 'json', 'request_key' => $saleKeys['credit_note']];
 [$sourceError] = legacySalesPost($http, '/modules/facturacion/insert-nota-credito.php', array_replace($keyedNote, ['facturacion_listadofact' => '']), 422);
 legacySalesAssert($sourceError['errors'][0]['path'] === 'facturacion_listadofact', 'La nota no identificó el documento de origen inválido.');
 [$noteResult] = legacySalesPost($http, '/modules/facturacion/insert-nota-credito.php', $keyedNote);
 $q=$pdo->prepare('SELECT id FROM tbl_credit_note WHERE customer_id=? ORDER BY id DESC LIMIT 1');$q->execute([$customer]);$noteId=(int)$q->fetchColumn();$documents[]=['credit_note',$noteId];
 $query=$pdo->prepare('SELECT series,number FROM tbl_credit_note WHERE id=?');$query->execute([$noteId]);$identity=$query->fetch();
 $filter=['TIPO_DOC'=>'CREDIT_NOTE','fact_nroo'=>$identity['series'].'-'.$identity['number'],'fact_client'=>$key];
 [$matches]=legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter);
 legacySalesAssert(count($matches)===1 && (int)$matches[0]['ID']===$noteId && $matches[0]['SUNAT_STATE']==='missing','Full note number or absent fiscal status failed.');
 $pdo->prepare("INSERT INTO tbl_sunat_document(source_type,source_id,sunat_type,series,number,status,idempotency_key,payload_sha256) VALUES('credit-note',?,'07',?,?,'accepted',?,?)")->execute([$noteId,$identity['series'],$identity['number'],$key.'-fiscal',str_repeat('a',64)]);$testFiscal=(int)$pdo->lastInsertId();
 [$matches]=legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter);
 legacySalesAssert($matches[0]['SUNAT_STATE']==='accepted' && $matches[0]['SUNAT_LABEL']==='Aceptado','El listado no refleja la aceptación registrada.');
 $pdo->prepare("UPDATE tbl_sunat_document SET status='rejected' WHERE id=?")->execute([$testFiscal]);
 [$matches]=legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter);
 legacySalesAssert($matches[0]['SUNAT_STATE']==='rejected','Un rechazo se mostró como aceptación.');
 $pdo->prepare("UPDATE tbl_sunat_document SET status='accepted' WHERE id=?")->execute([$testFiscal]);
 $q=$pdo->prepare("SELECT id FROM tbl_warehouse_movement WHERE source_type='credit_note' AND source_id=? AND type=4 AND product_id=? ORDER BY id DESC LIMIT 1");$q->execute([$noteId,$product]);$returnMovement=(int)$q->fetchColumn();legacySalesAssert($returnMovement>0,'Falta la devolución QA.');
 $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,doc_reference,source_type,source_id,user_id) VALUES(8,?,?,0,29.2370,?,?,'credit_return_value_fix',?,?)")
     ->execute([$product,$warehouse,'Regularizacion auditada de costo de devolucion #'.$returnMovement,'NC-'.$noteId,$noteId,$user]);$testMovement=(int)$pdo->lastInsertId();
 [$status,,$detail]=$http->request('/views/productos/detalle-movimiento?record_id='.$testMovement);
 legacySalesAssert($status===200 && str_contains($detail,'29.2370') && str_contains($detail,'record_id='.$returnMovement) && str_contains($detail,'registro-nota-credito?record_id='.$noteId), 'La regularización no muestra su valor y relaciones.');
 [$status,$history]=$http->request('/modules/productos/consultar-movimientos.php',['product_id'=>$product,'movement_type'=>8]);
 legacySalesAssert($status===200 && count(array_filter($history['data']??[],static fn($row)=>(int)$row['ID']===$testMovement && $row['TIPO']==='Ajuste de costo'))===1,'El historial no identifica el ajuste de costo.');
 $pdo->prepare('UPDATE tbl_warehouse_movement SET type=9 WHERE id=?')->execute([$testMovement]);
 [$status,$issueHistory]=$http->request('/modules/productos/consultar-movimientos.php',['product_id'=>$product,'movement_type'=>9]);
 legacySalesAssert($status===200 && count($issueHistory['data']??[])===1 && (int)$issueHistory['data'][0]['ID']===$testMovement, 'El filtro de salidas de inventario no restringe el historial.');
 $pdo->prepare('UPDATE tbl_warehouse_movement SET type=8 WHERE id=?')->execute([$testMovement]);
 [$status,$ledger]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R09','date_from'=>$today,'date_to'=>$today,'product_id'=>$product]));
 legacySalesAssert($status===200 && count(array_filter($ledger['rows']??[],static fn($row)=>(int)$row['id']===$testMovement && str_contains($row['id_path']??'','record_id='.$testMovement)))===1,'El Kardex no enlaza el ajuste.');
 if (getenv('APPU_COST_TRACE_BROWSER_QA')==='1') {
   putenv('APPU_QA_COST_FIXTURE='.json_encode(['movement'=>$testMovement,'return'=>$returnMovement,'note'=>$noteId,'number'=>$identity['series'].'-'.$identity['number'],'key'=>$key,'date'=>$today]));
   passthru('node '.escapeshellarg(__DIR__.'/cost-trace.browser.cjs'),$browserStatus);
   legacySalesAssert($browserStatus===0,'Falló la revisión de navegador de trazabilidad y estados.');
 }
 $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$testMovement]);$testMovement=null;
 $pdo->prepare('DELETE FROM tbl_sunat_document WHERE id=?')->execute([$testFiscal]);$testFiscal=null;
 [$matches]=legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter+['fact_fini'=>date('Y-m-d',strtotime($today.' +1 day'))]);
 legacySalesAssert(count($matches)===0,'Start date alone must filter the result.');
 [$matches]=legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter+['fact_ffin'=>date('Y-m-d',strtotime($today.' -1 day'))]);
 legacySalesAssert(count($matches)===0,'End date alone must filter the result.');
 legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter+['fact_fini'=>'2026-02-30'],422);
 legacySalesPost($http,'/modules/facturacion/filtrar-doc.php',$filter+['fact_fini'=>'2026-12-10','fact_ffin'=>'2026-12-01'],422);
 $statusProduct = $pdo->prepare('UPDATE tbl_product SET active_status=? WHERE id=?');
 $statusProduct->execute([0, $product]);
 try { [$noteReplay] = legacySalesPost($http, '/modules/facturacion/insert-nota-credito.php', $keyedNote); }
 finally { $statusProduct->execute([1, $product]); }
 legacySalesAssert($noteResult['error'] === false && $noteResult['document_id'] === $noteId && $noteReplay === $noteResult, 'El reintento de nota perdió la confirmación tras un cambio de maestro.');
 legacySalesPost($http, '/modules/facturacion/insert-nota-credito.php', array_replace($keyedNote, ['facturacion_clirefer' => 'Contenido distinto']), 409);
 $account=$pdo->query("SELECT balance_amount FROM tbl_accounts_receivable WHERE document_type='receipt' AND document_id={$receiptId}")->fetchColumn();legacySalesAssert(abs((float)$account-11.8)<.001,'La nota parcial no redujo CxC por el importe calculado.');
 legacySalesPost($http,'/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'RECEIPT','ID_DOC'=>$receiptId,'ESTADO_DOC'=>2,'COMENTARIO'=>'QA dependencia NC'],422);
 legacySalesPost($http,'/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'CREDIT_NOTE','ID_DOC'=>$noteId,'ESTADO_DOC'=>2,'COMENTARIO'=>'QA reversión nota']);legacySalesPost($http,'/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'RECEIPT','ID_DOC'=>$receiptId,'ESTADO_DOC'=>2,'COMENTARIO'=>'QA reversión boleta']);legacySalesPost($http,'/modules/ventas/ordenes.php',['action'=>'cancel','order_id'=>$order,'cancel_reason'=>'QA fin orden']);
 $anonymousCustomer=(int)$pdo->query("SELECT client_id FROM tbl_customer WHERE ruc='' AND active_status=1 LIMIT 1")->fetchColumn();legacySalesAssert($anonymousCustomer>0,'La migración no creó el consumidor final interno.');
 [$status,$anonymousSearch]=$http->request('/modules/clientes/obtener-clientes.php?q=CONSUMIDOR%20FINAL');legacySalesAssert($status===200&&($anonymousSearch[0]['id']??'')==='','El consumidor final interno se expone en la búsqueda de clientes.');
 [$status,$anonymousMaster]=$http->request('/modules/clientes/consultar-cliente.php',['FILTER'=>'ALL']);legacySalesAssert($status===200&&!array_filter($anonymousMaster['data']??[],fn($row)=>($row['RUC']??null)===''),'El consumidor final interno se expone en el maestro.');
 $anonymous=$sale;$anonymous['facturacion_cliente']='';$anonymous['facturacion_cliruc']='';$anonymous['facturacion_valcliente']='';$anonymous['facturacion_clidirecc']='';$anonymous['facturacion_listadocotiz']='';$anonymous['facturacion_orden_venta']='';$anonymous['facturacion_prods']=json_encode([[$product,$key,'QA','QA',10,1,10,'10',0,'','','','','']]);
 [, $body]=legacySalesPost($http,'/modules/facturacion/insert-boleta.php',$anonymous);legacySalesAssert($body==='OK_INSERT','No creó la boleta de consumidor final.');$q=$pdo->prepare("SELECT * FROM tbl_receipt WHERE customer_id=? AND ruc='' ORDER BY id DESC LIMIT 1");$q->execute([$anonymousCustomer]);$anonymousReceipt=$q->fetch();legacySalesAssert($anonymousReceipt&&$anonymousReceipt['name']==='CONSUMIDOR FINAL'&&abs((float)$anonymousReceipt['total_net']-11.8)<.001,'La boleta anónima no conservó la identidad o el total esperado.');$anonymousReceiptId=(int)$anonymousReceipt['id'];$documents[]=['receipt',$anonymousReceiptId];
 $identifiedRequired=$anonymous;$identifiedRequired['facturacion_prods']=json_encode([[$product,$key,'QA','QA',600,1,600,'10',0,'','','','','']]);legacySalesPost($http,'/modules/facturacion/insert-boleta.php',$identifiedRequired,422);
 $foreignAnonymous=$anonymous;$foreignAnonymous['facturacion_tipmon']='ME';legacySalesPost($http,'/modules/facturacion/insert-boleta.php',$foreignAnonymous,422);
 legacySalesPost($http,'/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'RECEIPT','ID_DOC'=>$anonymousReceiptId,'ESTADO_DOC'=>2,'COMENTARIO'=>'QA reversión consumidor final']);
 $direct=$sale;$direct['facturacion_series']=$series['INVOICE'];$direct['facturacion_orden_venta']='';
 for($attempt=0;$attempt<2;$attempt++){
  $invoiceInput = $attempt === 0 ? $direct : $direct + ['response_format' => 'json', 'request_key' => $saleKeys['invoice']];
  [$invoiceResult, $body]=legacySalesPost($http,'/modules/facturacion/insert-factura.php',$invoiceInput);$q=$pdo->prepare('SELECT id FROM tbl_invoice WHERE customer_id=? ORDER BY id DESC LIMIT 1');$q->execute([$customer]);$invoice=(int)$q->fetchColumn();$documents[]=['invoice',$invoice];
  if ($attempt === 0) legacySalesAssert($body==='OK_INSERT','Cambió la respuesta de la factura histórica.');
  else {
      [$invoiceReplay] = legacySalesPost($http, '/modules/facturacion/insert-factura.php', $invoiceInput);
      legacySalesAssert($invoiceResult['error'] === false && $invoiceResult['document_id'] === $invoice && $invoiceReplay === $invoiceResult, 'El reintento de factura perdió la confirmación.');
  }
  $edit=$quote;$edit['id_cotizacion']=$quotation;legacySalesPost($http,'/modules/cotizaciones/insert-update-cotizacion.php',$edit,422);legacySalesPost($http,'/modules/cotizaciones/anular-cotizacion.php',['ID_COTIZ'=>$quotation,'reason'=>'QA bloqueo derivado'],422);
  legacySalesPost($http,'/modules/facturacion/cambiar-estado-doc.php',['TIPO_DOC'=>'INVOICE','ID_DOC'=>$invoice,'ESTADO_DOC'=>2,'COMENTARIO'=>'QA reversión factura']);
 }
 foreach ([['boleta', 'receipt', $receiptId], ['nota-credito', 'credit_note', $noteId], ['factura', 'invoice', $invoice]] as [$screen, $kind, $id]) {
  [$lookup] = legacySalesPost($http, '/modules/facturacion/consultar-' . $screen . '.php', ['FILTER' => $id, 'ESTADO' => 'ALL']);
  legacySalesAssert((int) ($lookup[0]['CODIGOID'] ?? 0) === $id, 'La consulta por identidad no reabrió ' . $screen);
  $createdEvents = $pdo->prepare("SELECT COUNT(*) FROM tbl_document_status_history WHERE document_type=? AND document_id=? AND action='Creacion'");
  $createdEvents->execute([$kind, $id]);
  legacySalesAssert((int) $createdEvents->fetchColumn() === 1, 'El reintento duplicó el historial de ' . $screen);
 }
 legacySalesPost($http, '/modules/cotizaciones/anular-cotizacion.php', $void + ['version' => str_repeat('0', 64)], 409);
 [, $beforeVoid] = $http->request($readQuotation . '?id=' . $quotation);
 legacySalesAssert($beforeVoid['has_active_documents'] === false, 'Los documentos anulados bloquearon indebidamente la cotización.');
 [$voided] = legacySalesPost($http, '/modules/cotizaciones/anular-cotizacion.php', $void + ['version' => $beforeVoid['version']]);
 [$voidReplay] = legacySalesPost($http, '/modules/cotizaciones/anular-cotizacion.php', $void + ['version' => $beforeVoid['version']]);
 legacySalesAssert($voided === $voidReplay && $voided['error'] === false, 'El reintento de anulación no recuperó el resultado.');
 $history = $pdo->prepare("SELECT COUNT(*) FROM tbl_document_status_history WHERE document_type='quotation' AND document_id=? AND action='Anulacion'");
 $history->execute([$quotation]);
 legacySalesAssert((int) $history->fetchColumn() === 1, 'La anulación duplicó el historial.');
 $q=$pdo->prepare('SELECT quantity,reserved_quantity,inventory_value FROM tbl_warehouse_stock WHERE product_id=? AND warehouse_id=?');$q->execute([$product,$warehouse]);$stock=array_map('floatval',$q->fetch());legacySalesAssert($stock===['quantity'=>10.0,'reserved_quantity'=>0.0,'inventory_value'=>50.0],'El flujo no restauró cantidad, reserva y valoración inicial.');
 if (getenv('APPU_SALES_BROWSER_QA') === '1') {
  putenv('APPU_QA_SALES_DOCUMENTS=' . json_encode([
      ['screen' => 'factura', 'id' => $invoice, 'series' => $series['INVOICE']],
      ['screen' => 'boleta', 'id' => $receiptId, 'series' => $series['RECEIPT']],
      ['screen' => 'nota-credito', 'id' => $noteId, 'series' => $series['CREDIT_NOTE']],
  ], JSON_THROW_ON_ERROR));
  passthru('node ' . escapeshellarg(__DIR__ . '/legacy-sales.browser.cjs'), $browserExit);
  legacySalesAssert($browserExit === 0, 'Falló el recorrido en Chromium.');
 }
 echo "PASS HTTP master autocomplete quotation order receipt credit return reversal direct invoice retry and authoritative totals/numbering\n";
}catch(Throwable $error){fwrite(STDERR,'FAIL legacy sales HTTP: '.$error->getMessage().PHP_EOL);$failed=true;}
finally{
 if($testMovement)$pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$testMovement]);
 if($testFiscal)$pdo->prepare('DELETE FROM tbl_sunat_document WHERE id=?')->execute([$testFiscal]);
 if($pdo->inTransaction())$pdo->rollBack();$pdo->beginTransaction();
 $pdo->prepare("DELETE FROM tbl_document_request WHERE operation='quotation_save' AND request_key=?")->execute([$quotationKey]);
 $pdo->prepare('DELETE FROM tbl_document_request WHERE request_key IN (?,?,?)')->execute(array_values($saleKeys));
 if(isset($productKey))$pdo->prepare('DELETE FROM tbl_document_request WHERE request_key=?')->execute([$productKey]);
 foreach(array_reverse($documents) as [$type,$id]){if($type!=='credit_note')$pdo->prepare('DELETE FROM tbl_accounts_receivable WHERE document_type=? AND document_id=?')->execute([$type,$id]);$pdo->prepare('DELETE FROM tbl_'.$type.'_detail WHERE '.$type.'_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_'.$type.' WHERE id=?')->execute([$id]);}
 foreach(array_merge($documents,$order?[['sales_order',$order]]:[],$quotation?[['quotation',$quotation]]:[]) as [$type,$id]){foreach(['tbl_document_status_history'=>'document_type','tbl_custom_field_value'=>'entity'] as $table=>$column)$pdo->prepare("DELETE FROM {$table} WHERE {$column}=? AND ".($table==='tbl_custom_field_value'?'record_id':'document_id').'=?')->execute([$type,$id]);$pdo->prepare('DELETE FROM tbl_document_flow WHERE(source_type=? AND source_id=?)OR(target_type=? AND target_id=?)')->execute([$type,$id,$type,$id]);$pdo->prepare('DELETE FROM tbl_document_line_application WHERE(source_type=? AND source_id=?)OR(target_type=? AND target_id=?)')->execute([$type,$id,$type,$id]);}
 if($order){$pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE sales_order_id=?')->execute([$order]);app_qa_cleanup_commitment($pdo,(int)$order); $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$order]);}if($quotation){$pdo->prepare('DELETE FROM tbl_quotation_detail WHERE quotation_id=?')->execute([$quotation]);$pdo->prepare('DELETE FROM tbl_quotation WHERE id=?')->execute([$quotation]);}if($entry){$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='inventory_document' AND document_id=?")->execute([$entry]);$pdo->prepare('DELETE FROM tbl_inventory_document_detail WHERE inventory_document_id=?')->execute([$entry]);$pdo->prepare('DELETE FROM tbl_inventory_document WHERE id=?')->execute([$entry]);}if($product){foreach(['tbl_inventory_lot_application','tbl_warehouse_movement','tbl_product_lot','tbl_warehouse_stock'] as $table)$pdo->prepare('DELETE FROM '.$table.' WHERE product_id=?')->execute([$product]);$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='product' AND record_id=?")->execute([$product]);$pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);}if($customer){$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='customer' AND record_id=?")->execute([$customer]);$pdo->prepare('DELETE FROM tbl_customer WHERE client_id=?')->execute([$customer]);}$pdo->commit();
}exit($failed?1:0);
