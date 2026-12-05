<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';require_once __DIR__.'/qa-http-client.php';
require_once __DIR__.'/../global/purchase-receipt.php';
if(!str_ends_with(DB,'_qa'))throw new RuntimeException('Use una base _qa.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);$key='QA-PC-'.strtoupper(bin2hex(random_bytes(4)));$provider=$product=null;$requests=[];$orders=[];$purchases=[];$receipts=[];$requestKeys=[];$failed=false;
function purchaseHttpAssert(bool $valid,string $message):void{if(!$valid)throw new RuntimeException($message);}
function purchaseHttpRequest(AppQaHttpClient $http,string $path,array $data,int $expected=200):array{[$status,$json,$body]=$http->request($path,$data);purchaseHttpAssert($status===$expected,$path.' HTTP '.$status.': '.$body);return [$json,$body];}
function purchaseHttpEligibleBalance(AppQaHttpClient $http, string $type, int $id): ?int
{
    [$status,$list]=$http->request('/modules/compras/goods-receipts.php?action=eligible');
    purchaseHttpAssert($status===200,'No se pudo consultar los documentos aptos para recepción.');
    $matching=array_values(array_filter($list['bases'],static fn ($row) => $row['base_type']===$type && (int)$row['id']===$id));
    purchaseHttpAssert(count($matching)<=1,'El selector muestra el mismo documento más de una vez.');
    if ($type==='PURCHASE') {
        $legacy=array_values(array_filter($list['purchases'],static fn ($row) => (int)$row['id']===$id));
        purchaseHttpAssert($matching===$legacy,'El contrato legado de facturas devolvió otro saldo.');
    }
    return $matching ? (int)$matching[0]['pending_quantity'] : null;
}
try{
 $employee=(int)$pdo->query('SELECT id FROM tbl_employee WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();$warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();purchaseHttpAssert($employee>0&&$warehouse>0,'Faltan empleado o almacén QA.');
 [, $providerResponse]=purchaseHttpRequest($http,'/modules/proveedores/insert-update-proveedor.php',['proveedor_id'=>'','proveedor_numero'=>$key,'proveedor_razsoc'=>$key.' proveedor','proveedor_direccion'=>'Dirección QA','proveedor_pais'=>'Perú','proveedor_ciudad'=>'Lima','proveedor_distrito'=>'Lima','proveedor_moneda'=>'PEN']);
 purchaseHttpAssert(trim($providerResponse)==='OK_INSERT','No se creó el proveedor desde su formulario: '.$providerResponse);
 $q=$pdo->prepare('SELECT id FROM tbl_provider WHERE code=?');$q->execute([$key]);$provider=(int)$q->fetchColumn();purchaseHttpAssert($provider>0,'El proveedor no tiene identidad.');
 $productKey=$requestKeys[]=bin2hex(random_bytes(16));
 [$createdProduct]=purchaseHttpRequest($http,'/modules/productos/insert-update-producto.php',['response_format'=>'json','request_key'=>$productKey,'producto_code'=>$key,'producto_nombre'=>'Artículo proceso compras HTTP','producto_description'=>'Temporal','producto_marca'=>'QA','producto_unitvalue'=>'UND','producto_precio'=>'10','producto_tax_code'=>'10']);
 purchaseHttpAssert(($createdProduct['success']??false)===true,'No se creó el artículo desde su formulario.');$product=(int)$createdProduct['id'];$today=date('Y-m-d');
 foreach(['STANDARD','RESERVE'] as $subtype){
  $requestPayload=['requester_id'=>$employee,'issue_date'=>$today,'required_date'=>$today,'currency'=>'PEN','details'=>json_encode([['product_id'=>$product,'item_name'=>'Nombre proporcionado por UI','quantity'=>10,'estimated_unit_price'=>10,'discount_rate'=>0,'project_code'=>'PR-COMPRA','cost_center_code'=>'CC-LIMA','lot_number'=>'LOT-COMPRA','serial_number'=>'SER-COMPRA','expiration_date'=>'2035-12-31']])]+['request_key'=>$requestKeys[]=bin2hex(random_bytes(16))];
  [$created]=purchaseHttpRequest($http,'/modules/compras/solicitudes.php',$requestPayload);$request=(int)$created['id'];$requests[]=$request;
  if ($subtype==='STANDARD') {
      $endpoint='/modules/compras/solicitudes.php';
      $olderBrowser=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
      [$status,$before]=$olderBrowser->request($endpoint.'?id='.$request);
      $previousVersion=$before['request']['version']??'';
      purchaseHttpAssert($status===200 && preg_match('/^[a-f0-9]{64}$/D',$previousVersion)===1,'El formulario no recibió la versión persistida.');
      $edit=array_replace($requestPayload,['id'=>$request,'version'=>$previousVersion,'observation'=>'Edición de la primera sesión','request_key'=>$requestKeys[]=bin2hex(random_bytes(16))]);
      $unversioned=$edit;
      unset($unversioned['version']);
      purchaseHttpRequest($http,$endpoint,$unversioned,409);
      [$accepted]=purchaseHttpRequest($http,$endpoint,$edit);
      [$retry]=purchaseHttpRequest($http,$endpoint,$edit);
      purchaseHttpAssert($accepted===$retry,'El reintento con la versión original perdió la confirmación.');
      $staleEdit=array_replace($edit,['observation'=>'Edición con una versión antigua','request_key'=>$requestKeys[]=bin2hex(random_bytes(16))]);
      purchaseHttpRequest($olderBrowser,$endpoint,$staleEdit,409);
      [$status,$after]=$olderBrowser->request($endpoint.'?id='.$request);
      purchaseHttpAssert($status===200 && $after['request']['observation']===$edit['observation'] &&
          $after['request']['version']!==$previousVersion && count($after['request']['details'])===1,
          'El intento obsoleto alteró el contenido o la versión persistida.');
      echo "PASS HTTP purchase request optimistic version, lost response replay and stale editor conflict\n";
  }
  purchaseHttpRequest($http,'/modules/aprobaciones/procesar.php',['document_type'=>'purchase_request','document_id'=>$request,'approval_action'=>'approve']);
  $common=['orden_tipo'=>'COMPRA','orden_id'=>'','orden_tccompra'=>0,'orden_tcventa'=>0,'orden_nrocuenta'=>'','orden_autorizador'=>'','orden_tipomoneda'=>'PEN','orden_fecemision'=>$today,'orden_fecentrega'=>$today,'orden_observ'=>$key.'-'.$subtype,'orden_tipopago'=>15,'orden_proveedor'=>$provider,'orden_cotizacion'=>'','orden_solicitante'=>'QA HTTP','orden_totneto'=>118,'orden_totcompra'=>100,'orden_igv'=>18];
  $orderPayload=$common+['orden_solicitud_compra'=>$request,'orden_lstprods'=>json_encode([[1,$key,'Artículo proceso compras HTTP','','UND',10,10,0,100,$product,'PR-COMPRA','CC-LIMA','LOT-COMPRA','SER-COMPRA','2035-12-31']])];
  if($subtype==='STANDARD')$orderPayload+=['response_format'=>'json','request_key'=>$requestKeys[]=bin2hex(random_bytes(16))];
  $missing=$orderPayload;$missing['orden_fecemision']='';$missing['orden_fecentrega']='';$missing['orden_tipomoneda']='';$missing['orden_tipopago']='';$missing['orden_lstprods']='[]';[$missingErrors]=purchaseHttpRequest($http,'/modules/ordenes/insert-update-orden.php',$missing,422);$missingPaths=array_column($missingErrors['errors']??[],'path');foreach(['orden_fecemision','orden_fecentrega','orden_tipomoneda','orden_tipopago','orden_lstprods'] as $requiredPath)purchaseHttpAssert(in_array($requiredPath,$missingPaths,true),'La respuesta de validación no identifica el campo faltante '.$requiredPath.'.');
  $invalid=$orderPayload;$invalid['orden_totneto']=1;purchaseHttpRequest($http,'/modules/ordenes/insert-update-orden.php',$invalid,422);
  $invalid=$orderPayload;$invalid['orden_fecemision']='2026-02-30';purchaseHttpRequest($http,'/modules/ordenes/insert-update-orden.php',$invalid,422);
  [$savedOrder, $body]=purchaseHttpRequest($http,'/modules/ordenes/insert-update-orden.php',$orderPayload);
  $query=$pdo->prepare('SELECT id FROM tbl_order WHERE purchase_request_id=?');$query->execute([$request]);$order=(int)$query->fetchColumn();$orders[]=$order;
  purchaseHttpAssert($order>0&&($subtype==='STANDARD'?(int)$savedOrder['document_id']===$order&&$savedOrder['result']==='OK_INSERT':$body==='OK_INSERT'),'La orden no confirmó su identificador o la respuesta legada.');
  [$requestReplay]=purchaseHttpRequest($http,'/modules/compras/solicitudes.php',$requestPayload);
  purchaseHttpAssert($requestReplay===$created,'El reintento de solicitud cambió el resultado después de convertirla.');
  purchaseHttpRequest($http,'/modules/compras/solicitudes.php',$requestPayload+['observation'=>'Distinta'],409);
  purchaseHttpRequest($http,'/modules/aprobaciones/procesar.php',['document_type'=>'order','document_id'=>$order,'approval_action'=>'approve']);$approvedOrder=$pdo->prepare('SELECT status,approver,approved_by,approved_at FROM tbl_order WHERE id=?');$approvedOrder->execute([$order]);$approval=$approvedOrder->fetch();purchaseHttpAssert($approval&&$approval['status']==='Aprobado'&&trim((string)$approval['approver'])!==''&&(int)$approval['approved_by']>0&&!empty($approval['approved_at']),'La aprobación no registró usuario, nombre y fecha.');$orderLine=(int)$pdo->query('SELECT id FROM tbl_order_detail WHERE order_id='.$order)->fetchColumn();
  $firstQuantity=$subtype==='STANDARD'?10:4;
  $receiptPayload=['base_type'=>'ORDER','base_id'=>$order,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['base_line_id'=>$orderLine,'quantity'=>$firstQuantity,'project_code'=>'PR-COMPRA','cost_center_code'=>'CC-LIMA','lot_number'=>'LOT-COMPRA','serial_number'=>'SER-COMPRA','expiration_date'=>'2035-12-31']])]+['request_key'=>$requestKeys[]=bin2hex(random_bytes(16))];
  [$result]=purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',$receiptPayload,201);$orderReceipt=(int)$result['receipt_id'];$receipts[]=$orderReceipt;$receiptLine=$pdo->query('SELECT * FROM tbl_goods_receipt_detail WHERE goods_receipt_id='.$orderReceipt)->fetch();purchaseHttpAssert($receiptLine['project_code']==='PR-COMPRA'&&$receiptLine['cost_center_code']==='CC-LIMA'&&$receiptLine['lot_number']==='LOT-COMPRA'&&$receiptLine['serial_number']==='SER-COMPRA'&&$receiptLine['expiration_date']==='2035-12-31','La recepción perdió dimensiones de la solicitud y orden de compra.');
  [$receiptReplay]=purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',$receiptPayload,201);
  $movements=$pdo->prepare("SELECT COUNT(*) FROM tbl_warehouse_movement WHERE source_type='goods_receipt' AND source_id=?");$movements->execute([$orderReceipt]);
  purchaseHttpAssert($receiptReplay===$result&&(int)$movements->fetchColumn()===1,'El reintento de la entrada modificó su confirmación o duplicó inventario.');
  purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',$receiptPayload+['notes'=>'Distintas'],409);
  purchaseHttpAssert(purchaseHttpEligibleBalance($http,'ORDER',$order)===($subtype==='STANDARD'?null:6),'El selector no refleja el saldo físico de la orden.');
  $purchasePayload=$common+['orden_nro'=>$key.'-'.$subtype,'orden_compra_id'=>$order,'orden_tipo_documento'=>$subtype,'orden_lstprods'=>json_encode([[$product,$key,'Artículo proceso compras HTTP','','UND',10,10,0,100,$product,'PR-COMPRA','CC-LIMA','LOT-COMPRA','SER-COMPRA','2035-12-31']])];
  if($subtype==='STANDARD')$purchasePayload+=['response_format'=>'json','request_key'=>$requestKeys[]=bin2hex(random_bytes(16))];
  [$savedPurchase, $body]=purchaseHttpRequest($http,'/modules/compras/insert-update-compra.php',$purchasePayload);
  $query=$pdo->prepare('SELECT id FROM tbl_purchase WHERE purchase_order_id=?');$query->execute([$order]);$purchase=(int)$query->fetchColumn();$purchases[]=$purchase;
  purchaseHttpAssert($purchase>0&&($subtype==='STANDARD'?(int)$savedPurchase['document_id']===$purchase&&$savedPurchase['result']==='OK_INSERT':$body==='OK_INSERT'),'La factura no confirmó su identificador o la respuesta legada.');
  purchaseHttpRequest($http,'/modules/aprobaciones/procesar.php',['document_type'=>'purchase','document_id'=>$purchase,'approval_action'=>'approve']);$purchaseLine=(int)$pdo->query('SELECT id FROM tbl_purchase_detail WHERE purchase_id='.$purchase)->fetchColumn();
  if($subtype==='STANDARD'){
   [$orderReplay]=purchaseHttpRequest($http,'/modules/ordenes/insert-update-orden.php',$orderPayload);purchaseHttpAssert($orderReplay===$savedOrder,'El reintento de orden cambió el resultado después de aprobación y facturación.');
   [$purchaseReplay]=purchaseHttpRequest($http,'/modules/compras/insert-update-compra.php',$purchasePayload);purchaseHttpAssert($purchaseReplay===$savedPurchase,'El reintento de factura cambió el resultado al aprobarla.');
   [$header]=purchaseHttpRequest($http,'/modules/compras/consultar-compra.php',['FILTER'=>$purchase,'ESTADO'=>'ALL']);
   purchaseHttpAssert((int)$header[0]['IDORDEN']===$purchase&&(int)$header[0]['PURCHASE_ORDER_ID']===$order&&(int)$header[0]['TIPOORDEN']===1,'La cabecera de reapertura perdió el tipo o el vínculo de la factura.');
  }
  [$status,$legacy]=$http->request('/modules/compras/recepciones.php?purchase_id='.$purchase);purchaseHttpAssert($status===200&&(int)$legacy['purchase']['id']===$purchase&&isset($legacy['base']),'El adaptador no conserva el contrato de la pantalla de compras.');
  purchaseHttpAssert(purchaseHttpEligibleBalance($http,'ORDER',$order)===null,'El selector permite una orden con factura activa.');
  purchaseHttpAssert(purchaseHttpEligibleBalance($http,'PURCHASE',$purchase)===($subtype==='STANDARD'?null:6),'El selector de facturas no hereda las entradas de la orden.');
  $payable=$pdo->prepare("SELECT balance_amount,status FROM tbl_accounts_payable WHERE document_type='purchase' AND document_id=?");$payable->execute([$purchase]);$account=$payable->fetch();purchaseHttpAssert($account&&(float)$account['balance_amount']===118.0,'No creó la cuenta por pagar correcta.');
  if($subtype==='STANDARD'){
   purchaseHttpAssert((int)$legacy['details'][0]['pending_quantity']===0&&$legacy['purchase']['status']==='Atendido','La factura estándar volvió a abrir mercancía ya recibida desde la OC.');
   purchaseHttpRequest($http,'/modules/compras/recepciones.php',['purchase_id'=>$purchase,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['purchase_detail_id'=>$purchaseLine,'quantity'=>1]])],422);
   purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',['action'=>'cancel','receipt_id'=>$orderReceipt,'reason'=>'QA intento antes de factura'],422);
   purchaseHttpRequest($http,'/modules/compras/anular-compra.php',['ID_ORDEN'=>$purchase,'reason'=>'QA anulación factura estándar']);
   $http->request('/modules/finanzas/cuentas.php?type=payable');$payable->execute([$purchase]);$account=$payable->fetch();purchaseHttpAssert($account['status']==='Anulada'&&(float)$account['balance_amount']===0.0,'Finanzas reabrió una factura de proveedor anulada.');
   purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',['action'=>'cancel','receipt_id'=>$orderReceipt,'reason'=>'QA reversión entrada orden']);
  }else{
   purchaseHttpAssert((int)$legacy['details'][0]['pending_quantity']===6,'La reserva no heredó el saldo de la orden parcialmente recibida.');
   // Some imported details retain both document references. A physical line still counts once.
   $pdo->beginTransaction();
   try {
       $pdo->prepare('UPDATE tbl_goods_receipt_detail SET purchase_detail_id=? WHERE goods_receipt_id=?')->execute([$purchaseLine,$orderReceipt]);
       foreach (['ORDER'=>$order,'PURCHASE'=>$purchase] as $baseType=>$baseId) {
           $line=app_purchase_receipt_lines($pdo,$baseType,$baseId)[0];
           purchaseHttpAssert((int)$line['received_quantity']===4 && $line['pending_quantity']===6,'Se contó dos veces una recepción con referencias a orden y factura.');
       }
       $candidate=array_values(array_filter(app_purchase_receipt_eligible($pdo),static fn ($row) => $row['base_type']==='PURCHASE' && (int)$row['id']===$purchase));
       purchaseHttpAssert(count($candidate)===1 && $candidate[0]['pending_quantity']===6,'El selector no deduplica la recepción de origen doble.');
   } finally {
       $pdo->rollBack();
   }
   purchaseHttpRequest($http,'/modules/compras/recepciones.php',['purchase_id'=>$purchase,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['purchase_detail_id'=>$purchaseLine,'quantity'=>1.5]])],422);
   purchaseHttpRequest($http,'/modules/compras/recepciones.php',['purchase_id'=>$purchase,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['purchase_detail_id'=>$purchaseLine,'quantity'=>7]])],422);
   purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',['base_type'=>'ORDER','base_id'=>$order,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['base_line_id'=>$orderLine,'quantity'=>1]])],422);
   [$result]=purchaseHttpRequest($http,'/modules/compras/recepciones.php',['purchase_id'=>$purchase,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['purchase_detail_id'=>$purchaseLine,'quantity'=>6]])],201);
   $receipts[]=$reserveReceipt=(int)$result['receipt_id'];
   purchaseHttpAssert($pdo->query('SELECT status FROM tbl_order WHERE id='.$order)->fetchColumn()==='Atendido','La recepción de reserva no cerró logísticamente la OC.');
   purchaseHttpAssert(purchaseHttpEligibleBalance($http,'PURCHASE',$purchase)===null,'La factura recibida por completo todavía aparece disponible.');
   purchaseHttpRequest($http,'/modules/compras/recepciones.php',['action'=>'cancel','receipt_id'=>$reserveReceipt,'reason'=>'QA reversión entrada reserva']);
   purchaseHttpAssert(purchaseHttpEligibleBalance($http,'PURCHASE',$purchase)===6,'Revertir la entrada no restituyó el saldo pendiente.');
   $payable->execute([$purchase]);purchaseHttpAssert((float)$payable->fetch()['balance_amount']===118.0,'Anular recepción de reserva eliminó indebidamente CxP.');
   purchaseHttpRequest($http,'/modules/compras/anular-compra.php',['ID_ORDEN'=>$purchase,'reason'=>'QA anulación factura reserva']);
   purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',['action'=>'cancel','receipt_id'=>$orderReceipt,'reason'=>'QA reversión entrada orden reserva']);
  }
 }
 echo "PASS HTTP request approval order receipt standard invoice and reserve invoice receipt with physical balance, idempotent retries and reversals\n";
}catch(Throwable $error){fwrite(STDERR,'FAIL purchase process HTTP: '.$error->getMessage().PHP_EOL);$failed=true;}
finally{
 if($pdo->inTransaction())$pdo->rollBack();$pdo->beginTransaction();
 foreach($receipts as $id){$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='goods_receipt' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='goods_receipt' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_line_application WHERE target_type='goods_receipt' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_warehouse_movement WHERE source_type='goods_receipt' AND source_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_goods_receipt_detail WHERE goods_receipt_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_goods_receipt WHERE id=?')->execute([$id]);}
 foreach($purchases as $id){$pdo->prepare("DELETE FROM tbl_accounts_payable WHERE document_type='purchase' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='purchase' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='purchase' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_approval_history WHERE document_type='purchase' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase_detail WHERE purchase_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase WHERE id=?')->execute([$id]);}
 foreach($orders as $id){$pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='order' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='order' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_approval_history WHERE document_type='order' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_order_detail WHERE order_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_order WHERE id=?')->execute([$id]);}
 foreach($requests as $id){$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='purchase_request' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_approval_history WHERE document_type='purchase_request' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase_request_detail WHERE request_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase_request WHERE id=?')->execute([$id]);}
 foreach($requestKeys as $requestKey)$pdo->prepare('DELETE FROM tbl_document_request WHERE request_key=?')->execute([$requestKey]);
 if($product){$pdo->prepare('DELETE FROM tbl_product_lot WHERE product_id=?')->execute([$product]);$pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='product' AND record_id=?")->execute([$product]);$pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);}if($provider){$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='provider' AND record_id=?")->execute([$provider]);$pdo->prepare('DELETE FROM tbl_provider WHERE id=?')->execute([$provider]);}$pdo->commit();
}exit($failed?1:0);
