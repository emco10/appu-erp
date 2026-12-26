<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);require $root.'/global/config.php';session_set_save_handler(fn()=>true,fn()=>true,fn($id)=>'',fn($id,$data)=>true,fn($id)=>true,fn($max)=>0);app_start_session();
require $root.'/global/connection.php';$userId=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();$warehouseId=(int)$pdo->query('SELECT id FROM tbl_warehouse WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();
$browserQa = getenv('APPU_QUOTATION_BROWSER_QA') === '1';
if ($browserQa && !str_ends_with(DB, '_qa')) {
    throw new RuntimeException('La prueba de navegador requiere una base _qa.');
}
$_SESSION['loggedInUser']=['USERID'=>$userId,'ROLE_CODE'=>'admin','PERMISSIONS'=>[]];$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
$ruc='20'.str_pad((string)random_int(1,999999999),9,'0',STR_PAD_LEFT);$customerId=$productId=$quotationId=null;
$browserFieldIds = [];
try{
  $pdo->prepare('INSERT INTO tbl_customer(ruc,business_name,trade_name,email,phone,cellphone,address,department_id,province_id,district_id,contact1_name,contact1_phone,contact2_name,contact2_phone,commission) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$ruc,'CLIENTE QA COT','QA','','','','Direccion inicial','15','1501','150101','','','','',0]);$customerId=(int)$pdo->lastInsertId();
  $code='QA-COT-'.substr(uniqid(),-7);$pdo->prepare('INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,?,?,?,?,?,?,1)')->execute([$code,'APPU','ARTICULO COT QA','Temporal',0,10,'UND']);$productId=(int)$pdo->lastInsertId();
  $base=['id_cotizacion'=>'','cotizacion_cliente'=>$customerId,'cotizacion_cliruc'=>'RUC ALTERADO','cotizacion_valcliente'=>'NOMBRE ALTERADO','cotizacion_clidirecc'=>'ALTERADA','cotizacion_direccion_fiscal_id'=>'','cotizacion_direccion_entrega_id'=>'','cotizacion_clirefer'=>'QA','cotizacion_tipmon'=>'MN','cotizacion_almacen_id'=>$warehouseId,'cotizacion_fecentrega'=>date('Y-m-d',strtotime('+2 days')),'cotizacion_porcdesc'=>'10','cotizacion_cantdesc'=>'999','cotizacion_formpago'=>'30','cotizacion_fecha'=>date('Y-m-d'),'cotizacion_opergrab'=>'999','cotizacion_total'=>'999','cotizacion_igv'=>'999','cotiz_prods'=>json_encode([[$productId,'ARTICULO COT QA','Temporal','10','2','20']]),'cotizacion_estado'=>'2','cotizacion_usuarioid'=>$userId,'custom_field'=>[]];
  if ($browserQa) {
      require_once $root . '/global/business-partner-details.php';
      $browserAddress = ['address_type' => 'billing', 'address_code' => $code, 'address_name' => 'Dirección fiscal QA', 'address_line' => 'Dirección guardada en oferta QA'];
      $browserAddress['id'] = app_partner_save_address($pdo, 'customer', $customerId, $browserAddress);
      $base['cotizacion_direccion_fiscal_id'] = $browserAddress['id'];
  }
  chdir($root.'/modules/cotizaciones');$_POST=$base;ob_start();include 'insert-update-cotizacion.php';$result=trim(ob_get_clean());if($result!=='OK_INSERT')throw new RuntimeException('No creo la cotizacion: '.$result);
  $find=$pdo->prepare('SELECT * FROM tbl_quotation WHERE customer_id=? ORDER BY id DESC LIMIT 1');$find->execute([$customerId]);$quote=$find->fetch();if(!$quote)throw new RuntimeException('No recupero la cotizacion creada.');$quotationId=(int)$quote['id'];
  if((int)$quote['status']!==1||$quote['ruc']!==$ruc||$quote['name']!=='CLIENTE QA COT')throw new RuntimeException('La cabecera confio en datos manipulables del navegador.');
  if(abs((float)$quote['total_sub']-20)>0.01||abs((float)$quote['total_tax']-3.6)>0.01||abs((float)$quote['discount_value']-2.36)>0.01||abs((float)$quote['total_net']-21.24)>0.01)throw new RuntimeException('Los totales no fueron recalculados en servidor.');
  $_POST=array_merge($base,['id_cotizacion'=>$quotationId,'cotiz_prods'=>json_encode([[$productId,'ARTICULO COT QA','Temporal','10','3','10','27','PR-COT','CC-LIMA','LOTE-1','SERIE-1','2030-12-31']]),'cotizacion_porcdesc'=>'0']);ob_start();include 'insert-update-cotizacion.php';$result=trim(ob_get_clean());if($result!=='OK_UPDATE')throw new RuntimeException('No edito la cotizacion: '.$result);
  $find->execute([$customerId]);$quote=$find->fetch();if(abs((float)$quote['total_net']-31.86)>0.01)throw new RuntimeException('La edicion no persistio el total canonico con descuento de linea.');
  $line=$pdo->query("SELECT * FROM tbl_quotation_detail WHERE quotation_id={$quotationId} LIMIT 1")->fetch();if((float)$line['item_discount_rate']!==10.0||$line['project_code']!=='PR-COT'||$line['cost_center_code']!=='CC-LIMA'||$line['expiration_date']!=='2030-12-31')throw new RuntimeException('La cotizacion no conservo dimensiones opcionales de linea.');
  $_POST=['FILTER'=>$quotationId,'ESTADO'=>'ALL'];ob_start();include 'consultar-cotizacion.php';$consult=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);if((int)($consult[0]['CODIGOID']??0)!==$quotationId)throw new RuntimeException('La consulta no recupero la cotizacion.');
  if ($browserQa) {
      $browserAddress['address_line'] = 'Dirección actual del maestro QA';
      app_partner_save_address($pdo, 'customer', $customerId, $browserAddress);
      $createField = $pdo->prepare("INSERT INTO tbl_custom_field_definition(entity,field_key,label,field_type,visible,default_value) VALUES ('quotation',?,?,?,?,?)");
      $storeValue = $pdo->prepare("INSERT INTO tbl_custom_field_value(field_definition_id,entity,record_id,field_value) VALUES (?,'quotation',?,?)");
      foreach (['text' => 'Detalle QA', 'checkbox' => '1'] as $type => $value) {
          $createField->execute([$code . '-' . $type, 'Campo QA ' . $type, $type, 1, null]);
          $browserFieldIds[$type] = (int) $pdo->lastInsertId();
          $storeValue->execute([$browserFieldIds[$type], $quotationId, $value]);
      }
      $createField->execute([$code . '-hidden', 'Campo QA oculto', 'text', 0, 'Valor inicial']);
      $browserFieldIds['hidden'] = (int) $pdo->lastInsertId();
      $storeValue->execute([$browserFieldIds['hidden'], $quotationId, 'Valor previo']);
      putenv('APPU_QA_QUOTATION_ID=' . $quotationId);
      putenv('APPU_QA_QUOTATION_TEXT=' . $browserFieldIds['text']);
      putenv('APPU_QA_QUOTATION_FLAG=' . $browserFieldIds['checkbox']);
      putenv('APPU_QA_QUOTATION_HIDDEN=' . $browserFieldIds['hidden']);
      passthru('node ' . escapeshellarg($root . '/tests/quotation-new.browser.cjs'), $exitCode);
      if ($exitCode !== 0) throw new RuntimeException('Falló la prueba de Nuevo en Chromium.');
      $balance = $pdo->prepare('SELECT stock_quantity FROM tbl_product WHERE id=?');
      $balance->execute([$productId]);
      if ((float)$balance->fetchColumn() !== 0.0) throw new RuntimeException('La oferta alteró el stock del artículo.');
      $hiddenField = $pdo->prepare("SELECT field_value FROM tbl_custom_field_value WHERE entity='quotation' AND record_id=? AND field_definition_id=?");
      $hiddenField->execute([$quotationId, $browserFieldIds['hidden']]);
      if ($hiddenField->fetchColumn() !== 'Valor previo') throw new RuntimeException('La edición sobrescribió el dato de un campo oculto.');
  }
  $_POST=['ID_COTIZ'=>$quotationId,'reason'=>'Cotizacion anulada por prueba automatizada'];ob_start();include 'anular-cotizacion.php';$cancel=trim(ob_get_clean());if($cancel!=='1'||(int)$pdo->query("SELECT status FROM tbl_quotation WHERE id={$quotationId}")->fetchColumn()!==2)throw new RuntimeException('La anulacion no cerro la cotizacion.');
  echo "PASS quotation create canonical totals edit retrieve cancel lifecycle\n";
}finally{
  if($quotationId){$pdo->prepare("DELETE FROM tbl_document_request WHERE operation='quotation_save' AND result_type='quotation' AND result_id=?")->execute([$quotationId]);$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='quotation' AND record_id=?")->execute([$quotationId]);$pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='quotation' AND document_id=?")->execute([$quotationId]);$pdo->prepare('DELETE FROM tbl_quotation_detail WHERE quotation_id=?')->execute([$quotationId]);$pdo->prepare('DELETE FROM tbl_quotation WHERE id=?')->execute([$quotationId]);}
  if(isset($browserAddress['id']))$pdo->prepare('DELETE FROM tbl_business_partner_address WHERE id=?')->execute([$browserAddress['id']]);
  if($productId)$pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$productId]);if($customerId)$pdo->prepare('DELETE FROM tbl_customer WHERE client_id=?')->execute([$customerId]);
  foreach ($browserFieldIds as $id) $pdo->prepare('DELETE FROM tbl_custom_field_definition WHERE id=?')->execute([$id]);
}
