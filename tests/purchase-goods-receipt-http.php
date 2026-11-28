<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';require_once __DIR__.'/qa-http-client.php';
if(!str_ends_with(DB,'_qa'))throw new RuntimeException('Use una base _qa.');
require_once __DIR__.'/../modules/inventory/stock.php';
require_once __DIR__.'/../global/document-history.php';
require_once __DIR__.'/../global/landed-cost.php';

if (($argv[1] ?? '') === 'cancel-worker') {
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    $pdo->query('SELECT MAX(id) FROM tbl_warehouse_movement')->fetchColumn();
    echo "SNAPSHOT\n";
    fflush(STDOUT);
    try {
        app_cancel_landed_cost($pdo, (int)$argv[2], 'Anulación paralela QA', (int)$argv[3]);
        $pdo->rollBack();
        throw new RuntimeException('La anulación ignoró una salida más reciente que su snapshot.');
    } catch (DomainException $error) {
        $pdo->rollBack();
        echo $error->getMessage(), PHP_EOL;
        exit(0);
    }
}

$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);$key='QA-GRH-'.bin2hex(random_bytes(4));$provider=$product=$order=$line=$receipt=$costId=$raceReceipt=$raceCost=null;$failed=false;
$worker = null;
$pipes = [];
function receiptHttpAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
try{
 $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();$warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();receiptHttpAssert($user>0&&$warehouse>0,'Faltan usuario o almacén QA.');
 $pdo->prepare("INSERT INTO tbl_provider(code,business_name,address,country,city,district,contact1_name,contact1_phone,contact2_name,contact2_phone,bank1_name,bank1_currency,bank1_account_number,bank1_account_holder,bank2_name,bank2_currency,bank2_account_number,bank2_account_holder)VALUES(?,?,'Dirección QA','Perú','Lima','Lima','','','','','','','','','','','','')")->execute([$key,'Proveedor HTTP recepción']);$provider=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)VALUES(?,'QA','Artículo HTTP recepción','Temporal',0,10,'UND',1)")->execute([$key]);$product=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO tbl_order(type,number,status,currency,issue_date,delivery_date,provider_id,provider_address,payment_days,account_number,quotation,requester,approver,created_by,observation,total_purchase,total_tax,total_net,exchange_rate_sale,exchange_rate_purchase)VALUES(1,?,'Aprobado','PEN',CURDATE(),CURDATE(),?,'Dirección documento',0,'','','','',?,'QA',100,18,118,0,0)")->execute([$key,$provider,$user]);$order=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO tbl_order_detail(order_id,item_id,item_code,item_description,item_gloss,item_unit_value,item_unit_price,item_quantity,item_discount_rate,item_discounted_total)VALUES(?,?,?,?,?,'UND',10,10,0,100)")->execute([$order,$product,$key,'Artículo HTTP recepción','']);$line=(int)$pdo->lastInsertId();
 [$status,$eligible]=$http->request('/modules/compras/goods-receipts.php?action=eligible');receiptHttpAssert($status===200&&count(array_filter($eligible['bases'],fn($row)=>$row['base_type']==='ORDER'&&(int)$row['id']===$order))===1,'La orden aprobada no aparece como base elegible.');
 [$status,$base]=$http->request('/modules/compras/goods-receipts.php?base_type=ORDER&base_id='.$order);receiptHttpAssert($status===200&&(int)$base['details'][0]['pending_quantity']===10,'No cargó el saldo de la línea base.');
 $items=json_encode([['base_line_id'=>$line,'quantity'=>4,'lot_number'=>$key.'-L1','expiration_date'=>date('Y-m-d',strtotime('+180 days'))]]);
 [$status,$created]=$http->request('/modules/compras/goods-receipts.php',['action'=>'create','base_type'=>'ORDER','base_id'=>$order,'warehouse_id'=>$warehouse,'receipt_date'=>date('Y-m-d'),'supplier_delivery_reference'=>'GUÍA-'.$key,'items'=>$items]);receiptHttpAssert($status===201,'No creó la entrada: '.json_encode($created));$receipt=(int)($created['receipt_id']??0);receiptHttpAssert($receipt>0,'No devolvió el ID de entrada.');
 receiptHttpAssert($pdo->query("SELECT status FROM tbl_order WHERE id={$order}")->fetchColumn()==='Parcial','La recepción parcial no actualizó la orden.');$stock=$pdo->prepare('SELECT quantity,inventory_value FROM tbl_warehouse_stock WHERE warehouse_id=? AND product_id=?');$stock->execute([$warehouse,$product]);$stockRow=$stock->fetch();receiptHttpAssert((float)$stockRow['quantity']===4.0&&(float)$stockRow['inventory_value']===40.0,'La entrada no contabilizó cantidad y valor.');
 [$status,$saved]=$http->request('/modules/compras/goods-receipts.php?action=receipt&receipt_id='.$receipt);receiptHttpAssert($status===200&&$saved['receipt']['base_document_type']==='ORDER'&&(int)$saved['details'][0]['quantity']===4,'La consulta no reconstruye la entrada guardada.');
 [$status,$error]=$http->request('/modules/compras/goods-receipts.php',['action'=>'create','base_type'=>'ORDER','base_id'=>$order,'warehouse_id'=>$warehouse,'receipt_date'=>date('Y-m-d'),'items'=>json_encode([['base_line_id'=>$line,'quantity'=>7]])]);receiptHttpAssert($status===422&&str_contains((string)($error['message']??''),'supera'),'Se permitió recibir más que el saldo pendiente.');

 $costEndpoint = '/modules/compras/costos-entrega.php';
 $costInput = ['request_key'=>$key.'-cost','action'=>'create','goods_receipt_id'=>$receipt,'concept'=>'Flete QA','allocation_method'=>'VALUE','total_cost'=>'9.85','cost_date'=>date('Y-m-d')];
 [$status, $validation] = $http->request($costEndpoint, array_replace($costInput, ['total_cost'=>'9.851', 'cost_date'=>'2026-02-30']));
 receiptHttpAssert($status===422 && array_column($validation['errors'], 'path')===['cost_date','total_cost'], 'Costo de entrega no indicó los dos campos inválidos.');
 [$status, $createdCost] = $http->request($costEndpoint, $costInput);
 $costId = (int) ($createdCost['cost']['id'] ?? 0);
 receiptHttpAssert($status===201 && $costId>0, 'No se pudo registrar el costo: '.json_encode($createdCost));
 $secondClient = new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765', DB);
 [$status, $retried] = $secondClient->request($costEndpoint, $costInput);
 receiptHttpAssert($status===201 && $retried===$createdCost, 'El reintento desde otra sesión no recuperó el costo original.');
 [$status] = $secondClient->request($costEndpoint, array_replace($costInput, ['total_cost'=>'12.00']));
 receiptHttpAssert($status===409, 'Una misma clave permitió cambiar el importe.');
 [$status, $snapshot] = $http->request($costEndpoint.'?action=detail&id='.$costId);
 receiptHttpAssert($status===200 && (int)$snapshot['cost']['goods_receipt_id']===$receipt && $snapshot['cost']['currency']==='PEN'
    && (float)$snapshot['details'][0]['allocated_cost']===9.85 && $snapshot['details'][0]['code']===$key, 'No se recuperó lo distribuido y la identidad histórica de la línea.');
 $movements = $pdo->prepare("SELECT COUNT(*) AS movements,SUM(inventory_value_delta) AS net FROM tbl_warehouse_movement WHERE source_type='landed_cost' AND source_id=?");
 $movements->execute([$costId]);
 $adjustment = $movements->fetch();
 $stock->execute([$warehouse,$product]);
 $stockRow = $stock->fetch();
 receiptHttpAssert((int)$adjustment['movements']===1 && (float)$adjustment['net']===9.85
    && (float)$stockRow['quantity']===4.0 && (float)$stockRow['inventory_value']===49.85, 'El reintento modificó dos veces la valorización o afectó la cantidad.');
 [$status, $blocked] = $http->request('/modules/compras/goods-receipts.php',['action'=>'cancel','receipt_id'=>$receipt,'reason'=>'Reversión QA con costo activo']);
 receiptHttpAssert($status===422 && str_contains($blocked['message'], 'costos de entrega'), 'La recepción con costo activo permitió revertirse.');
 $cancelPayload = ['action'=>'cancel','landed_cost_id'=>$costId,'reason'=>'Reversión de costo HTTP QA'];
 [$status] = $http->request($costEndpoint, $cancelPayload);
 receiptHttpAssert($status===200, 'No anuló el costo de entrega.');
 [$status] = $secondClient->request($costEndpoint, $cancelPayload);
 receiptHttpAssert($status===200, 'La repetición de una anulación no devolvió un resultado válido.');
 [$status, $snapshot] = $http->request($costEndpoint.'?action=detail&id='.$costId);
 $stock->execute([$warehouse,$product]);
 $movements->execute([$costId]);
 $adjustment = $movements->fetch();
 receiptHttpAssert($status===200 && $snapshot['cost']['status']==='Anulado' && $snapshot['cost']['cancellation_reason']===$cancelPayload['reason']
    && (float)$stock->fetch()['inventory_value']===40.0 && (int)$adjustment['movements']===2 && (float)$adjustment['net']===0.0,
    'La reversión repetida cambió el valor o no quedó registrada para consulta.');
 echo "PASS HTTP landed cost validation, persisted breakdown, idempotency conflict and stock reversal\n";

 [$status,$cancelled]=$http->request('/modules/compras/goods-receipts.php',['action'=>'cancel','receipt_id'=>$receipt,'reason'=>'Reversión integral HTTP QA']);receiptHttpAssert($status===200,'No anuló la entrada: '.json_encode($cancelled));receiptHttpAssert($pdo->query("SELECT status FROM tbl_order WHERE id={$order}")->fetchColumn()==='Aprobado','La anulación no reabrió la orden.');$stock->execute([$warehouse,$product]);$stockRow=$stock->fetch();receiptHttpAssert((float)$stockRow['quantity']===0.0&&(float)$stockRow['inventory_value']===0.0,'La anulación no revirtió cantidad y valor.');
 $flow=$pdo->prepare("SELECT COUNT(*) FROM tbl_document_line_application WHERE source_type='order' AND source_id=? AND target_type='goods_receipt' AND target_id=? AND status='REVERSED'");$flow->execute([$order,$receipt]);receiptHttpAssert((int)$flow->fetchColumn()===1,'La anulación no revirtió la trazabilidad de línea.');echo "PASS HTTP purchase order goods receipt partial stock value overreceipt and cancellation\n";
 [$status, $secondReceipt] = $http->request('/modules/compras/goods-receipts.php', [
     'action'=>'create','base_type'=>'ORDER','base_id'=>$order,'warehouse_id'=>$warehouse,'receipt_date'=>date('Y-m-d'),
     'items'=>json_encode([['base_line_id'=>$line,'quantity'=>4,'lot_number'=>$key.'-L2','expiration_date'=>date('Y-m-d',strtotime('+180 days'))]])
 ]);
 $raceReceipt = (int)($secondReceipt['receipt_id'] ?? 0);
 receiptHttpAssert($status===201 && $raceReceipt>0, 'No se pudo preparar la recepción para la concurrencia.');
 [$status, $secondCost] = $http->request($costEndpoint, array_replace($costInput, ['request_key'=>$key.'-race','goods_receipt_id'=>$raceReceipt,'total_cost'=>'6.00']));
 $raceCost = (int)($secondCost['cost']['id'] ?? 0);
 receiptHttpAssert($status===201 && $raceCost>0, 'No se pudo preparar el costo para la concurrencia.');
 $pdo->beginTransaction();
 warehouse_apply_stock_delta($pdo,$product,-1,STOCK_MOVEMENT_SALE,$user,'Salida concurrente QA','qa_landed_cost',$raceCost,$key,null,$warehouse);
 $worker = proc_open([PHP_BINARY,__FILE__,'cancel-worker',(string)$raceCost,(string)$user],
     [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,null,['bypass_shell'=>true]);
 receiptHttpAssert(is_resource($worker), 'No se pudo iniciar la segunda conexión.');
 stream_set_timeout($pipes[1], 15);
 receiptHttpAssert(trim((string)fgets($pipes[1]))==='SNAPSHOT', 'No se estableció un snapshot anterior a la salida.');
 $pdo->commit();
 $outcome = trim((string)fgets($pipes[1]));
 receiptHttpAssert(str_contains($outcome,'salidas posteriores'), 'No se rechazó la anulación después de la salida: '.$outcome);
 foreach ($pipes as $pipe) fclose($pipe);
 $workerStatus = proc_close($worker);
 $worker = null;
 receiptHttpAssert($workerStatus===0, 'Falló el proceso concurrente.');
 [$status, $snapshot] = $http->request($costEndpoint.'?action=detail&id='.$raceCost);
 $stock->execute([$warehouse,$product]);
 $stockRow = $stock->fetch();
 receiptHttpAssert($status===200 && $snapshot['cost']['status']==='Registrado' && (float)$stockRow['quantity']===3.0
    && (float)$stockRow['inventory_value']===34.5, 'La anulación concurrente afectó el costo o el valor de la salida.');
 echo "PASS two connections: a stock issue committed after an old snapshot blocks landed cost reversal\n";
}catch(Throwable $e){fwrite(STDERR,'FAIL goods receipt HTTP: '.$e->getMessage().PHP_EOL);$failed=true;}
finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (is_resource($worker)) {
        proc_terminate($worker);
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        proc_close($worker);
    }
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM tbl_document_request WHERE operation='landed_cost_create' AND request_key IN (?,?)")->execute([$key.'-cost',$key.'-race']);
    foreach (array_filter([$costId,$raceCost]) as $testCost) {
        $pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='landed_cost' AND document_id=?")->execute([$testCost]);
        $pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='landed_cost' AND target_id=?")->execute([$testCost]);
        $pdo->prepare("DELETE FROM tbl_warehouse_movement WHERE source_type IN ('landed_cost','qa_landed_cost') AND source_id=?")->execute([$testCost]);
        $pdo->prepare('DELETE FROM tbl_landed_cost_detail WHERE landed_cost_id=?')->execute([$testCost]);
        $pdo->prepare('DELETE FROM tbl_landed_cost WHERE id=?')->execute([$testCost]);
    }
    foreach (array_filter([$receipt,$raceReceipt]) as $testReceipt) {
        $pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='goods_receipt' AND document_id=?")->execute([$testReceipt]);
        $pdo->prepare("DELETE FROM tbl_document_flow WHERE target_type='goods_receipt' AND target_id=?")->execute([$testReceipt]);
        $pdo->prepare("DELETE FROM tbl_document_line_application WHERE target_type='goods_receipt' AND target_id=?")->execute([$testReceipt]);
        $pdo->prepare("DELETE FROM tbl_warehouse_movement WHERE source_type='goods_receipt' AND source_id=?")->execute([$testReceipt]);
        $pdo->prepare('DELETE FROM tbl_goods_receipt_detail WHERE goods_receipt_id=?')->execute([$testReceipt]);
        $pdo->prepare('DELETE FROM tbl_goods_receipt WHERE id=?')->execute([$testReceipt]);
    }
    if ($order) {
        $pdo->prepare("DELETE FROM tbl_document_status_history WHERE document_type='order' AND document_id=?")->execute([$order]);
        $pdo->prepare('DELETE FROM tbl_order_detail WHERE order_id=?')->execute([$order]);
        $pdo->prepare('DELETE FROM tbl_order WHERE id=?')->execute([$order]);
    }
    if ($product) {
        $pdo->prepare('DELETE FROM tbl_inventory_lot_application WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_product_lot WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
    }
    if ($provider) $pdo->prepare('DELETE FROM tbl_provider WHERE id=?')->execute([$provider]);
    $pdo->commit();
}
exit($failed ? 1 : 0);
