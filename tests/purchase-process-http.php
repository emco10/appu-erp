<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';require_once __DIR__.'/qa-http-client.php';
require_once __DIR__.'/../global/purchase-receipt.php';
if(!str_ends_with(DB,'_qa'))throw new RuntimeException('Use una base _qa.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);$key='QA-PC-'.strtoupper(bin2hex(random_bytes(4)));$provider=$product=null;$extraProviders=[];$requests=[];$orders=[];$purchases=[];$receipts=[];$requestKeys=[];$failed=false;
function purchaseHttpAssert(bool $valid,string $message):void{if(!$valid)throw new RuntimeException($message);}
function purchaseHttpRequest(AppQaHttpClient $http,string $path,array $data,int $expected=200):array{[$status,$json,$body]=$http->request($path,$data);purchaseHttpAssert($status===$expected,$path.' HTTP '.$status.': '.$body);return [$json,$body];}
function purchaseReportBalance(AppQaHttpClient $http,int $order,string $date,int $expectedReceived,int $expectedPending):void
{
 [$status,$report]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$date.'&date_to='.$date);
 $row=$report['rows'][0]??[];
 purchaseHttpAssert($status===200 && ($report['meta']['total_rows']??0)===1 && (float)($row['received']??-1)===$expectedReceived*1.0
  && (float)($row['pending']??-1)===$expectedPending*1.0,'R16 no concilia la recepción física con la orden.');
 purchaseHttpAssert(($row['currency']??null)==='PEN' && (float)($row['pending_value']??-1)===$expectedPending*10.0
  && !array_key_exists('document_base',$row) && !array_key_exists('line_base',$row),'R16 no calcula el importe pendiente proporcional en la moneda de origen.');
 $amounts=array_values(array_filter($report['kpis']??[],static fn($kpi)=>$kpi['label']==='Importe pendiente sin IGV' && $kpi['unit']==='PEN'));
 purchaseHttpAssert(count($amounts)===1 && (float)$amounts[0]['value']===(float)$row['pending_value'],
  'R16 no concilia el indicador monetario con el detalle filtrado.');
 $period='&date_from='.$date.'&date_to='.$date;
 [$detailStatus,$all]=$http->request('/modules/reportes/consulta.php?report=R16&currency=PEN'.$period);
 [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-C02&purchase_currency=PEN'.$period);
 $pending=array_values(array_filter($all['kpis'],static fn($x)=>$x['label']==='Importe pendiente sin IGV'));
 $point=$series['rows'][0]??[];
 purchaseHttpAssert($detailStatus===200 && $seriesStatus===200 && count($pending)===1 && $pending[0]['value']===$point['value']
    && $pending[0]['sample_size']===$point['coverage_numerator'] && $point['coverage_denominator']===$all['meta']['total_rows']
    && str_contains($point['source_path'],'currency=PEN'),'R33 no reproduce la cohorte PEN de R16.');
}
function purchaseCrossBalance(AppQaHttpClient $http,string $sku,string $date,int $expectedPending, bool $withoutDestination=false):void
{
 [$status,$report]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R35','date_from'=>$date,'date_to'=>$date,'q'=>$sku]));
 $rows=$report['rows']??[];
 purchaseHttpAssert($status===200 && count($rows)>0 && count(array_filter($rows,static fn($row)=>
     (float)($row['open_purchases']??-1)===$expectedPending*1.0 && str_contains($row['purchases_view_path']??'','date_scope=all_open')))===count($rows),
     'R35 no concilia el pendiente del SKU con órdenes de compra vigentes.');
 if ($withoutDestination) purchaseHttpAssert(count($rows)===1 && $rows[0]['warehouse_id']===null
     && $rows[0]['warehouse']==='Sin almacén de destino' && $rows[0]['stock']===null
     && $rows[0]['pending_orders']===null && $rows[0]['uncertain_order_lines']===null,
     'R35 asignó un destino inventado a una orden de compra.');
}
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
  if ($subtype==='STANDARD') purchaseCrossBalance($http,$key,$today,10,true);
  $firstQuantity=$subtype==='STANDARD'?10:4;
  $receiptPayload=['base_type'=>'ORDER','base_id'=>$order,'warehouse_id'=>$warehouse,'receipt_date'=>$today,'items'=>json_encode([['base_line_id'=>$orderLine,'quantity'=>$firstQuantity,'project_code'=>'PR-COMPRA','cost_center_code'=>'CC-LIMA','lot_number'=>'LOT-COMPRA','serial_number'=>'SER-COMPRA','expiration_date'=>'2035-12-31']])]+['request_key'=>$requestKeys[]=bin2hex(random_bytes(16))];
  [$result]=purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',$receiptPayload,201);$orderReceipt=(int)$result['receipt_id'];$receipts[]=$orderReceipt;$receiptLine=$pdo->query('SELECT * FROM tbl_goods_receipt_detail WHERE goods_receipt_id='.$orderReceipt)->fetch();purchaseHttpAssert($receiptLine['project_code']==='PR-COMPRA'&&$receiptLine['cost_center_code']==='CC-LIMA'&&$receiptLine['lot_number']==='LOT-COMPRA'&&$receiptLine['serial_number']==='SER-COMPRA'&&$receiptLine['expiration_date']==='2035-12-31','La recepción perdió dimensiones de la solicitud y orden de compra.');
  [$receiptReplay]=purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',$receiptPayload,201);
  $movements=$pdo->prepare("SELECT COUNT(*) FROM tbl_warehouse_movement WHERE source_type='goods_receipt' AND source_id=?");$movements->execute([$orderReceipt]);
  purchaseHttpAssert($receiptReplay===$result&&(int)$movements->fetchColumn()===1,'El reintento de la entrada modificó su confirmación o duplicó inventario.');
  purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',$receiptPayload+['notes'=>'Distintas'],409);
  purchaseHttpAssert(purchaseHttpEligibleBalance($http,'ORDER',$order)===($subtype==='STANDARD'?null:6),'El selector no refleja el saldo físico de la orden.');
  purchaseReportBalance($http,$order,$today,$firstQuantity,10-$firstQuantity);
  purchaseCrossBalance($http,$key,$today,10-$firstQuantity+($subtype==='RESERVE'?10:0));
  if ($subtype==='RESERVE') {
   [$status,$purchaseDetail]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R16','date_from'=>$today,'date_to'=>$today,'date_scope'=>'all_open','product_id'=>$product]));
   purchaseHttpAssert($status===200 && ($purchaseDetail['meta']['total_rows']??0)===2
       && array_sum(array_map(static fn($row)=>(float)$row['pending'],$purchaseDetail['rows']))===16.0,
       'El detalle R16 no concilia el pendiente de compras con R35.');
   $originalStatus=$pdo->query('SELECT status FROM tbl_order WHERE id='.$order)->fetchColumn();
   $pdo->prepare("UPDATE tbl_order SET status='Atendido' WHERE id=?")->execute([$order]);
   try {
    [$status,$invalidState]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R16','date_from'=>$today,'date_to'=>$today,'order_id'=>$order]));
    $invalidRow=$invalidState['rows'][0]??[];
    purchaseHttpAssert($status===200 && ($invalidRow['evidence']??'')==='Estado atendido sin recepción completa' && $invalidRow['pending']===null,
        'R16 aceptó una orden atendida con recepción incompleta.');
    [$status,$invalidCross]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R35','date_from'=>$today,'date_to'=>$today,'q'=>$key]));
    purchaseHttpAssert($status===200 && count($invalidCross['rows']??[])>0 && !array_filter($invalidCross['rows'],static fn($row)=>$row['open_purchases']!==null),
        'R35 presentó una orden atendida inconsistente como pendiente verificable.');
   } finally { $pdo->prepare('UPDATE tbl_order SET status=? WHERE id=?')->execute([$originalStatus,$order]); }
  }
  $pdo->prepare('UPDATE tbl_order SET total_purchase=101 WHERE id=?')->execute([$order]);
  try {
   [$status,$mismatch]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today);
   $mismatchRow=$mismatch['rows'][0]??[];
   purchaseHttpAssert($status===200 && array_key_exists('pending_value',$mismatchRow) && $mismatchRow['pending_value']===null
       && ($mismatchRow['amount_evidence']??'')==='Sin base conciliada o saldo verificable'
       && end($mismatch['kpis'])['numerator']===0,'R16 asignó importe a una base no conciliada.');
  } finally { $pdo->prepare('UPDATE tbl_order SET total_purchase=100 WHERE id=?')->execute([$order]); }
  if ($subtype==='RESERVE') {
   $previousDate=date('Y-m-d',strtotime($today.' -1 day'));
   $pdo->prepare('UPDATE tbl_order SET delivery_date=? WHERE id=?')->execute([$previousDate,$order]);
   try {
    $url='/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today;
    [$status,$overdue]=$http->request($url.'&purchase_state=overdue');
    purchaseHttpAssert($status===200 && $overdue['meta']['total_rows']===1 && (int)$overdue['rows'][0]['delay_days']===1
        && $overdue['kpis'][2]['value']===1 && $overdue['kpis'][2]['filter']['purchase_state']==='overdue',
        'R16 no identifica una línea pendiente vencida con fecha prevista actual.');
    [$status,$badFilter]=$http->request($url.'&purchase_state='.rawurlencode("overdue' OR 1=1"));
    purchaseHttpAssert($status===422,'R16 aceptó un estado de seguimiento no válido.');
   } finally { $pdo->prepare('UPDATE tbl_order SET delivery_date=? WHERE id=?')->execute([$today,$order]); }
  }
  $movement=$pdo->prepare("SELECT id,quantity FROM tbl_warehouse_movement WHERE source_type='goods_receipt' AND source_id=? AND type=1");
  $movement->execute([$orderReceipt]);$entryMovement=$movement->fetch();
  purchaseHttpAssert((bool)$entryMovement,'Falta el movimiento de entrada QA.');
  $pdo->prepare('UPDATE tbl_warehouse_movement SET quantity=0 WHERE id=?')->execute([$entryMovement['id']]);
  try {
   [$status,$missingMovement]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today);
   $missingRow=$missingMovement['rows'][0]??[];
   purchaseHttpAssert($status===200 && ($missingRow['evidence']??'')==='Movimiento de recepción no conciliado'
       && $missingRow['received']===null && $missingRow['pending']===null,'R16 aceptó una recepción sin movimiento concordante.');
  } finally { $pdo->prepare('UPDATE tbl_warehouse_movement SET quantity=? WHERE id=?')->execute([$entryMovement['quantity'],$entryMovement['id']]); }
  $pdo->prepare('UPDATE tbl_goods_receipt_detail SET quantity=-1 WHERE id=?')->execute([$receiptLine['id']]);
  try {
   [$status,$invalidReceipt]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today);
   $invalidRow=$invalidReceipt['rows'][0]??[];
   purchaseHttpAssert($status===200 && ($invalidRow['evidence']??'')==='Recepción directa incompatible'
       && $invalidRow['received']===null && $invalidRow['pending']===null,'R16 calculó saldo con una recepción inválida.');
  } finally { $pdo->prepare('UPDATE tbl_goods_receipt_detail SET quantity=? WHERE id=?')->execute([$firstQuantity,$receiptLine['id']]); }
  $purchasePayload=$common+['orden_nro'=>$key.'-'.$subtype,'orden_compra_id'=>$order,'orden_tipo_documento'=>$subtype,'orden_lstprods'=>json_encode([[$product,$key,'Artículo proceso compras HTTP','','UND',10,10,0,100,$product,'PR-COMPRA','CC-LIMA','LOT-COMPRA','SER-COMPRA','2035-12-31']])];
  if($subtype==='STANDARD')$purchasePayload+=['response_format'=>'json','request_key'=>$requestKeys[]=bin2hex(random_bytes(16))];
  [$savedPurchase, $body]=purchaseHttpRequest($http,'/modules/compras/insert-update-compra.php',$purchasePayload);
  $query=$pdo->prepare('SELECT id FROM tbl_purchase WHERE purchase_order_id=?');$query->execute([$order]);$purchase=(int)$query->fetchColumn();$purchases[]=$purchase;
  purchaseHttpAssert($purchase>0&&($subtype==='STANDARD'?(int)$savedPurchase['document_id']===$purchase&&$savedPurchase['result']==='OK_INSERT':$body==='OK_INSERT'),'La factura no confirmó su identificador o la respuesta legada.');
  purchaseHttpRequest($http,'/modules/aprobaciones/procesar.php',['document_type'=>'purchase','document_id'=>$purchase,'approval_action'=>'approve']);$purchaseLine=(int)$pdo->query('SELECT id FROM tbl_purchase_detail WHERE purchase_id='.$purchase)->fetchColumn();
  $invoiceReportUrl='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R17','date_from'=>$today,'date_to'=>$today,'q'=>$key.'-'.$subtype]);
  [$invoiceReportStatus,$invoiceReport]=$http->request($invoiceReportUrl);
  $invoiceRow=$invoiceReport['rows'][0]??[];
  purchaseHttpAssert($invoiceReportStatus===200 && ($invoiceReport['meta']['total_rows']??0)===1
      && ($invoiceRow['coverage']??'')==='Base ERP conciliada' && (float)($invoiceRow['base']??-1)===100.0
      && ($invoiceRow['purchase_type']??'')==='Mercancías' && str_contains($invoiceRow['document_path']??'','type=purchase')
      && (float)($invoiceReport['kpis'][0]['value']??-1)===100.0
      && (float)($invoiceReport['charts'][0]['series'][0]['value']??-1)===100.0,
      'R17 no concilia la factura de proveedor o duplicó orden y recepción.');
  $ranking=$invoiceReport['charts'][1]['series'][0]??[];
  [$providerStatus,$providerReport]=$http->request($invoiceReportUrl.'&provider_id='.$provider.'&purchase_type=goods&currency=PEN');
  [$noProviderStatus,$noProvider]=$http->request($invoiceReportUrl.'&provider_id=2147482000');
  purchaseHttpAssert(($ranking['filter']['provider_id']??0)===$provider && ($ranking['filter']['currency']??'')==='PEN'
      && ($ranking['filter']['purchase_type']??'')==='goods' && (float)($ranking['value']??-1)===100.0
      && $providerStatus===200 && ($providerReport['meta']['total_rows']??0)===1
      && (float)($providerReport['rows'][0]['base']??-1)===100.0 && $noProviderStatus===200 && ($noProvider['meta']['total_rows']??-1)===0,
      'R17 no concilia el ranking con el detalle del proveedor y la moneda.');
  [$badProviderStatus]=$http->request($invoiceReportUrl.'&provider_id=-1');
  purchaseHttpAssert($badProviderStatus===422,'R17 aceptó un proveedor inválido.');
  [$invoiceCsvStatus,,$invoiceCsv]=$http->request($invoiceReportUrl.'&format=csv');
  purchaseHttpAssert($invoiceCsvStatus===200 && str_contains($invoiceCsv,$key.'-'.$subtype) && str_contains($invoiceCsv,'Base conciliada sin IGV'),
      'R17 no exporta la factura filtrada.');
  $secondSku=(int)$pdo->query('SELECT id FROM tbl_product WHERE id<>'.(int)$product.' ORDER BY id LIMIT 1')->fetchColumn();
  purchaseHttpAssert($secondSku>0,'Falta segundo artículo QA para R17.');
  $pdo->prepare('UPDATE tbl_purchase_detail SET item_quantity=5,item_discounted_total=50 WHERE id=?')->execute([$purchaseLine]);
  $pdo->prepare("INSERT INTO tbl_purchase_detail(purchase_id,item_id,item_code,item_description,item_gloss,item_unit_value,item_unit_price,item_quantity,item_discount_rate,item_discounted_total,project_code,cost_center_code) VALUES(?,?,'QA-SEGUNDO','Segundo artículo','', 'UND',10,5,0,50,'PR-QA','CC-QA')")
      ->execute([$purchase,$secondSku]);$extraPurchaseLine=(int)$pdo->lastInsertId();
  try {
      [$status,$lineReport]=$http->request($invoiceReportUrl.'&grain=line&product_id='.$secondSku);
      [$csvStatus,,$lineCsv]=$http->request($invoiceReportUrl.'&grain=line&product_id='.$secondSku.'&format=csv');
      purchaseHttpAssert($status===200 && ($lineReport['meta']['total_rows']??0)===2
          && (float)array_sum(array_column($lineReport['rows'],'base'))===100.0
          && $lineReport['kpis']===$invoiceReport['kpis'] && $lineReport['charts']===$invoiceReport['charts']
          && !in_array('total',array_column($lineReport['columns'],'key'),true)
          && str_contains(implode(' ',$lineReport['warnings']),'factura completa')
          && $csvStatus===200 && str_contains($lineCsv,'QA-SEGUNDO') && str_contains($lineCsv,'CC-QA'),
          'R17 por línea duplicó cabecera o perdió líneas, filtros o exportación.');
      [$status,$grouped]=$http->request($invoiceReportUrl.'&grain=provider&product_id='.$secondSku);
      purchaseHttpAssert($status===200 && ($grouped['meta']['total_rows']??0)===1
          && $grouped['rows'][0]['documents']===1 && (float)$grouped['rows'][0]['base']===100.0
          && $grouped['kpis']===$invoiceReport['kpis'] && $grouped['charts']===$invoiceReport['charts'],
          'R17 por proveedor no conserva la factura completa al filtrar una de dos líneas.');
      [$badStatus]=$http->request($invoiceReportUrl.'&product_id=-1');
      purchaseHttpAssert($badStatus===422,'R17 aceptó un artículo inválido.');
  } finally {
      $pdo->prepare('DELETE FROM tbl_purchase_detail WHERE id=?')->execute([$extraPurchaseLine]);
      $pdo->prepare('UPDATE tbl_purchase_detail SET item_quantity=10,item_discounted_total=100 WHERE id=?')->execute([$purchaseLine]);
  }
  $pdo->prepare('UPDATE tbl_purchase SET total_purchase=99 WHERE id=?')->execute([$purchase]);
  try {
      [$status,$mismatch]=$http->request($invoiceReportUrl);
      purchaseHttpAssert($status===200 && ($mismatch['rows'][0]['base']??null)===null
          && ($mismatch['rows'][0]['coverage']??'')==='Cabecera no conciliada', 'R17 aceptó una cabecera incoherente.');
  } finally { $pdo->prepare('UPDATE tbl_purchase SET total_purchase=100 WHERE id=?')->execute([$purchase]); }
  $pdo->prepare("UPDATE tbl_purchase SET type=2,currency='USD' WHERE id=?")->execute([$purchase]);
  try {
      [$status,$serviceReport]=$http->request($invoiceReportUrl.'&purchase_type=service&currency=USD');
      [$otherStatus,$goodsReport]=$http->request($invoiceReportUrl.'&purchase_type=goods');
      purchaseHttpAssert($status===200 && ($serviceReport['meta']['total_rows']??0)===1
          && ($serviceReport['rows'][0]['purchase_type']??'')==='Servicios'
          && ($serviceReport['rows'][0]['currency']??'')==='USD' && (float)($serviceReport['kpis'][0]['value']??-1)===100.0
          && ($serviceReport['charts'][1]['series'][0]['filter']['currency']??'')==='USD'
          && ($serviceReport['charts'][1]['series'][0]['filter']['purchase_type']??'')==='service'
          && $otherStatus===200 && ($goodsReport['meta']['total_rows']??-1)===0,
          'R17 no separa servicios y monedas originales.');
  } finally { $pdo->prepare("UPDATE tbl_purchase SET type=1,currency='PEN' WHERE id=?")->execute([$purchase]); }
  purchaseReportBalance($http,$order,$today,$firstQuantity,10-$firstQuantity);
  purchaseCrossBalance($http,$key,$today,10-$firstQuantity+($subtype==='RESERVE'?10:0));
  if ($subtype==='RESERVE') {
   $pdo->prepare("UPDATE tbl_order SET currency='USD' WHERE id=?")->execute([$order]);
   try {
    [$status,$currencyReport]=$http->request('/modules/reportes/consulta.php?report=R16&date_from='.$today.'&date_to='.$today.'&q='.rawurlencode($key));
    $amounts=[];foreach ($currencyReport['kpis']??[] as $kpi) if ($kpi['label']==='Importe pendiente sin IGV') $amounts[$kpi['unit']]=$kpi['value'];
    purchaseHttpAssert($status===200 && isset($amounts['PEN'],$amounts['USD']) && (float)$amounts['PEN']===100.0 && (float)$amounts['USD']===60.0,
        'R16 mezcló o no separó los importes en PEN y USD.');
   } finally { $pdo->prepare("UPDATE tbl_order SET currency='PEN' WHERE id=?")->execute([$order]); }
   $pdo->prepare("UPDATE tbl_order SET currency='XYZ' WHERE id=?")->execute([$order]);
   try {
    [$status,$unknown]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today);
    $unknownRow=$unknown['rows'][0]??[];
    purchaseHttpAssert($status===200 && array_key_exists('pending_value',$unknownRow) && $unknownRow['pending_value']===null
        && end($unknown['kpis'])['numerator']===0,'R16 presentó importe para una moneda no reconocida.');
   } finally { $pdo->prepare("UPDATE tbl_order SET currency='PEN' WHERE id=?")->execute([$order]); }
  }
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
   purchaseReportBalance($http,$order,$today,10,0);
   purchaseCrossBalance($http,$key,$today,10);
   purchaseHttpAssert($pdo->query('SELECT status FROM tbl_order WHERE id='.$order)->fetchColumn()==='Atendido','La recepción de reserva no cerró logísticamente la OC.');
   purchaseHttpAssert(purchaseHttpEligibleBalance($http,'PURCHASE',$purchase)===null,'La factura recibida por completo todavía aparece disponible.');
   purchaseHttpRequest($http,'/modules/compras/recepciones.php',['action'=>'cancel','receipt_id'=>$reserveReceipt,'reason'=>'QA reversión entrada reserva']);
   purchaseReportBalance($http,$order,$today,4,6);
   purchaseCrossBalance($http,$key,$today,16);
   [$reportStatus,,$reportCsv]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today.'&format=csv');
   purchaseHttpAssert($reportStatus===200 && str_contains($reportCsv,'Filas;1') && str_contains($reportCsv,'Pendiente verificable')
       && str_contains($reportCsv,$key),'El CSV R16 no conserva el universo y las columnas de la orden.');
   $pdo->prepare('INSERT INTO tbl_order_detail(order_id,item_id,item_code,item_description,item_gloss,item_unit_value,item_unit_price,item_quantity,item_discount_rate,item_discounted_total,project_code,cost_center_code,lot_number,serial_number,expiration_date)
       SELECT order_id,item_id,item_code,item_description,item_gloss,item_unit_value,item_unit_price,item_quantity,item_discount_rate,item_discounted_total,project_code,cost_center_code,lot_number,serial_number,expiration_date FROM tbl_order_detail WHERE id=?')->execute([$orderLine]);
   $duplicateLine=(int)$pdo->lastInsertId();
   try {
       [$reportStatus,$ambiguous]=$http->request('/modules/reportes/consulta.php?report=R16&order_id='.$order.'&date_from='.$today.'&date_to='.$today);
       purchaseHttpAssert($reportStatus===200 && count($ambiguous['rows']??[])===2
           && count(array_filter($ambiguous['rows'],static fn($row)=>$row['received']===null && $row['pending']===null && $row['evidence']==='Artículo repetido en orden'))===2,
           'R16 repartió o duplicó una recepción con líneas de orden ambiguas.');
       [$crossStatus,$ambiguousCross]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R35','date_from'=>$today,'date_to'=>$today,'q'=>$key]));
       purchaseHttpAssert($crossStatus===200 && count($ambiguousCross['rows']??[])>0
           && count(array_filter($ambiguousCross['rows'],static fn($row)=>$row['open_purchases']===null && (int)$row['uncertain_purchase_lines']===2))===count($ambiguousCross['rows']),
           'R35 mostró como completa la cantidad de compras de un SKU con líneas ambiguas.');
   } finally { $pdo->prepare('DELETE FROM tbl_order_detail WHERE id=?')->execute([$duplicateLine]); }
   purchaseHttpAssert(purchaseHttpEligibleBalance($http,'PURCHASE',$purchase)===6,'Revertir la entrada no restituyó el saldo pendiente.');
   $payable->execute([$purchase]);purchaseHttpAssert((float)$payable->fetch()['balance_amount']===118.0,'Anular recepción de reserva eliminó indebidamente CxP.');
   purchaseHttpRequest($http,'/modules/compras/anular-compra.php',['ID_ORDEN'=>$purchase,'reason'=>'QA anulación factura reserva']);
   purchaseHttpRequest($http,'/modules/compras/goods-receipts.php',['action'=>'cancel','receipt_id'=>$orderReceipt,'reason'=>'QA reversión entrada orden reserva']);
  }
 }
 $servicePayload=array_replace($common,['orden_tipo'=>'SERVICIO','orden_id'=>'','orden_nro'=>$key.'-SERVICIO',
     'orden_lstservicios'=>json_encode([[1,'Consultoría QA','Servicio profesional',50,2,0,100]]),
     'response_format'=>'json','request_key'=>$requestKeys[]=bin2hex(random_bytes(16))]);
 [$serviceSaved]=purchaseHttpRequest($http,'/modules/compras/insert-update-compra.php',$servicePayload);
 $servicePurchase=(int)($serviceSaved['document_id']??0);purchaseHttpAssert($servicePurchase>0,'No se creó factura de servicio QA.');$purchases[]=$servicePurchase;
 purchaseHttpRequest($http,'/modules/aprobaciones/procesar.php',['document_type'=>'purchase','document_id'=>$servicePurchase,'approval_action'=>'approve']);
 $serviceUrl='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R17','date_from'=>$today,'date_to'=>$today,'q'=>$key.'-SERVICIO','grain'=>'line']);
 [$serviceStatus,$serviceReport]=$http->request($serviceUrl);$serviceRow=$serviceReport['rows'][0]??[];
 purchaseHttpAssert($serviceStatus===200 && ($serviceReport['meta']['total_rows']??0)===1
     && ($serviceRow['purchase_type']??'')==='Servicios' && ($serviceRow['coverage']??'')==='Base ERP conciliada'
     && ($serviceRow['item_description']??'')==='Consultoría QA' && (float)($serviceRow['base']??-1)===100.0
     && (float)($serviceReport['kpis'][0]['value']??-1)===100.0,
     'R17 no representa una factura de servicio aprobada mediante el flujo real.');
 $pdo->prepare('DELETE FROM tbl_purchase_detail WHERE purchase_id=?')->execute([$servicePurchase]);
 [$noLineStatus,$noLine]=$http->request($serviceUrl);$noLineRow=$noLine['rows'][0]??[];
 purchaseHttpAssert($noLineStatus===200 && ($noLine['meta']['total_rows']??0)===1
     && ($noLineRow['item_code']??'')==='Sin línea registrada' && ($noLineRow['coverage']??'')==='Líneas no conciliadas'
     && array_key_exists('base',$noLineRow) && $noLineRow['base']===null,
     'R17 ocultó una factura sin líneas o presentó una base conciliada.');
 $providerInsert=$pdo->prepare("INSERT INTO tbl_provider(code,business_name,address,country,city,district,contact1_name,contact1_phone,contact2_name,contact2_phone,bank1_name,bank1_currency,bank1_account_number,bank1_account_holder,bank2_name,bank2_currency,bank2_account_number,bank2_account_holder) VALUES(?,?,'QA','Perú','Lima','Lima','','','','','','','','','','','','')");
 for ($rankIndex=1;$rankIndex<=12;$rankIndex++) {
     $providerInsert->execute([$key.'-P'.$rankIndex,'Proveedor QA '.$rankIndex]);$rankProvider=(int)$pdo->lastInsertId();$extraProviders[]=$rankProvider;
     $base=$rankIndex===12?1000:min($rankIndex,10)*10;$tax=round($base*.18,2);
     $rankPayload=array_replace($servicePayload,['orden_nro'=>$key.'-RANK'.$rankIndex,'orden_proveedor'=>$rankProvider,
         'orden_totcompra'=>$base,'orden_igv'=>$tax,'orden_totneto'=>$base+$tax,
         'orden_lstservicios'=>json_encode([[1,'Servicio ranking QA','', $base,1,0,$base]]),
         'request_key'=>$requestKeys[]=bin2hex(random_bytes(16))]);
     [$savedRank]=purchaseHttpRequest($http,'/modules/compras/insert-update-compra.php',$rankPayload);
     $rankPurchase=(int)($savedRank['document_id']??0);purchaseHttpAssert($rankPurchase>0,'No se creó factura de ranking QA.');$purchases[]=$rankPurchase;
     if ($rankIndex<12) purchaseHttpRequest($http,'/modules/aprobaciones/procesar.php',['document_type'=>'purchase','document_id'=>$rankPurchase,'approval_action'=>'approve']);
 }
 $rankingUrl='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R17','date_from'=>$today,'date_to'=>$today,'q'=>$key.'-RANK','purchase_type'=>'service','currency'=>'PEN']);
 [$rankingStatus,$rankingReport]=$http->request($rankingUrl);
 [$rankingPageStatus,$rankingPage]=$http->request($rankingUrl.'&page_size=1&page=2');
 $rankingSeries=$rankingReport['charts'][1]['series']??[];$rankingValues=array_map('floatval',array_column($rankingSeries,'value'));
 $sortedValues=$rankingValues;rsort($sortedValues);$tied=array_values(array_filter($rankingSeries,static fn($point)=>(float)$point['value']===100.0));
 purchaseHttpAssert($rankingStatus===200 && ($rankingReport['meta']['total_rows']??0)===12 && count($rankingSeries)===10
     && $rankingValues===$sortedValues && $rankingValues[0]===100.0 && min($rankingValues)===20.0
     && count($tied)===2 && $tied[0]['filter']['provider_id']<$tied[1]['filter']['provider_id']
     && (float)($rankingReport['kpis'][0]['value']??-1)===650.0
     && $rankingPageStatus===200 && $rankingPage['charts']===$rankingReport['charts'] && $rankingPage['kpis']===$rankingReport['kpis'],
     'R17 no ordena top 10, desempata por ID, excluye pendiente o preserva el universo al paginar.');
 [$rankFilterStatus,$rankDetail]=$http->request($rankingUrl.'&provider_id='.$rankingSeries[0]['filter']['provider_id']);
 purchaseHttpAssert($rankFilterStatus===200 && ($rankDetail['meta']['total_rows']??0)===1
     && (float)($rankDetail['rows'][0]['base']??-1)===$rankingValues[0], 'R17 no abre el detalle del proveedor clasificado.');
 $groupUrl=$rankingUrl.'&grain=provider';
 [$status,$groups]=$http->request($groupUrl);
 [$pageStatus,$groupPage]=$http->request($groupUrl.'&page_size=1&page=11');
 $rows=$groups['rows']??[];
 purchaseHttpAssert($status===200 && ($groups['meta']['total_rows']??0)===12 && count($rows)===12
     && $groups['charts']===$rankingReport['charts'] && $groups['kpis']===$rankingReport['kpis']
     && array_column($rows,'position')===array_merge(range(1,11),[null])
     && array_map('floatval',array_column(array_slice($rows,0,10),'base'))===$rankingValues
     && $rows[0]['provider_code']===$key.'-P10' && $rows[1]['provider_code']===$key.'-P11'
     && $rows[11]['base']===null && $rows[11]['covered']===0 && $rows[11]['exceptions']===1
     && (float)array_sum(array_column($rows,'base'))===650.0
     && $pageStatus===200 && $groupPage['rows']===[$rows[10]] && $groupPage['charts']===$groups['charts'],
     'R17 perdió puestos, excepciones o importes al agrupar por proveedor.');
 [$csvStatus,,$csv]=$http->request($groupUrl.'&page=2&page_size=1&format=csv');
 $csvRows=array_map(static fn($line)=>str_getcsv($line,';','"',''),array_slice(preg_split('/\R/',trim($csv)),-12));
 purchaseHttpAssert($csvStatus===200 && array_column($csvRows,0)===array_column($rows,'provider_code')
     && (float)array_sum(array_column($csvRows,8))===650.0 && $csvRows[11][2]==='' && $csvRows[11][8]==='',
     'R17 CSV no exportó todos los proveedores o convirtió un importe desconocido en cero.');
 foreach (['xlsx'=>'PK','pdf'=>'%PDF-'] as $format=>$signature) {
     [$status,,$body]=$http->request($groupUrl.'&page=2&page_size=1&format='.$format);
     purchaseHttpAssert($status===200 && str_starts_with($body,$signature),'R17 falló al exportar '.$format);
     if (getenv('APPU_QA_INSPECT_R17')==='1') {
         $process=proc_open(['python',__DIR__.'/reporting-purchase-inspect.py',$format],[0=>['pipe','r']],$pipes);
         purchaseHttpAssert(is_resource($process),'No se inició la inspección R17.');
         fwrite($pipes[0],$body);
         fclose($pipes[0]);
         purchaseHttpAssert(proc_close($process)===0,'Falló la inspección R17 de '.$format);
     }
 }
 // Simular en las facturas QA un proveedor con dos conciliadas y una pendiente.
 $move=$pdo->prepare('UPDATE tbl_purchase SET provider_id=? WHERE provider_id IN (?,?) AND supplier_reference LIKE ?');
 $move->execute([$extraProviders[0],$extraProviders[1],$extraProviders[11],$key.'-RANK%']);
 purchaseHttpAssert($move->rowCount()===2,'No se preparó el grupo mixto de QA.');
 [$status,$mixed]=$http->request($groupUrl.'&provider_id='.$extraProviders[0]);
 $row=$mixed['rows'][0]??[];
 purchaseHttpAssert($status===200 && ($mixed['meta']['total_rows']??0)===1 && $row['documents']===3
     && $row['covered']===2 && $row['exceptions']===1 && (float)$row['base']===30.0
     && $mixed['charts'][1]['series'][0]['evaluated_rows']===2,
     'R17 agrupó incorrectamente facturas con distinta cobertura.');
 echo "PASS R17 provider totals, top 10, pagination, exceptions and exports\n";
 echo "PASS HTTP request approval order receipt standard invoice and reserve invoice receipt with physical balance, idempotent retries and reversals; service invoice and missing lines R17\n";
}catch(Throwable $error){fwrite(STDERR,'FAIL purchase process HTTP: '.$error->getMessage().PHP_EOL);$failed=true;}
finally{
 if($pdo->inTransaction())$pdo->rollBack();$pdo->beginTransaction();
 foreach($receipts as $id){$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='goods_receipt' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='goods_receipt' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_line_application WHERE target_type='goods_receipt' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_warehouse_movement WHERE source_type='goods_receipt' AND source_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_goods_receipt_detail WHERE goods_receipt_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_goods_receipt WHERE id=?')->execute([$id]);}
 foreach($purchases as $id){$pdo->prepare("DELETE FROM tbl_accounts_payable WHERE document_type='purchase' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='purchase' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='purchase' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_approval_history WHERE document_type='purchase' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase_detail WHERE purchase_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase WHERE id=?')->execute([$id]);}
 foreach($orders as $id){$pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='order' AND target_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='order' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_approval_history WHERE document_type='order' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_order_detail WHERE order_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_order WHERE id=?')->execute([$id]);}
 foreach($requests as $id){$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='purchase_request' AND document_id=?")->execute([$id]);$pdo->prepare("DELETE FROM tbl_approval_history WHERE document_type='purchase_request' AND document_id=?")->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase_request_detail WHERE request_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_purchase_request WHERE id=?')->execute([$id]);}
 foreach($requestKeys as $requestKey)$pdo->prepare('DELETE FROM tbl_document_request WHERE request_key=?')->execute([$requestKey]);
 if($product){$pdo->prepare('DELETE FROM tbl_product_lot WHERE product_id=?')->execute([$product]);$pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);$pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);}foreach($extraProviders as $extraProvider)$pdo->prepare('DELETE FROM tbl_provider WHERE id=?')->execute([$extraProvider]);if($provider)$pdo->prepare('DELETE FROM tbl_provider WHERE id=?')->execute([$provider]);$pdo->commit();
}exit($failed?1:0);
