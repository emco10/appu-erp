<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/delivery-receipt.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
if (!app_delivery_receipt_available($pdo)) throw new RuntimeException('Faltan tablas de recepción QA.');
function receiptAssert(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
$customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
$warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
if (!$user || !$customer || !$warehouse) throw new RuntimeException('Faltan maestros QA.');
$pdo->beginTransaction();
try {
    $key='QA-REC-'.bin2hex(random_bytes(5));$today=date('Y-m-d');
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','Recepción QA','',0,1,'NIU',1)")->execute([$key]);$product=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,issue_date,delivery_date,user_id) VALUES(?,'Confirmada',?,?,?,?,?)")->execute([$key,$customer,$warehouse,$today,$today,$user]);$order=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_quantity,item_unit_price,item_total) VALUES(?,?,?,?,10,1,10)')->execute([$order,$product,$key,'Recepción QA']);$orderLine=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_remission_guide(number,status,source_type,source_id,warehouse_id,issue_date,transfer_date,created_by,inventory_posted) VALUES(?,'Entregada','sales_order',?,?,?,?,?,1)")->execute([$key,$order,$warehouse,$today,$today,$user]);$guide=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_remission_guide_detail(remission_guide_id,source_detail_id,product_id,quantity) VALUES(?,?,?,10)')->execute([$guide,$orderLine,$product]);$guideLine=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_document_line_application(source_type,source_id,source_line_id,target_type,target_id,target_line_id,stage,quantity,status,created_by) VALUES('sales_order',?,?,'remission_guide',?,?,'FULFILLMENT',10,'ACTIVE',?)")->execute([$order,$orderLine,$guide,$guideLine,$user]);
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,source_type,source_id,document_line_id,user_id) VALUES(3,?,?,-10,0,'QA','remission_guide',?,?,?)")->execute([$product,$warehouse,$guide,$guideLine,$user]);
    $before=(int)$pdo->query('SELECT COUNT(*) FROM tbl_warehouse_movement')->fetchColumn();
    $input=['guide_id'=>$guide,'received_date'=>$today,'lines'=>[['guide_line_id'=>$guideLine,'quantity'=>'4']],'note'=>'Recepción declarada'];
    $pdo->prepare("UPDATE tbl_remission_guide SET status='En transito' WHERE id=?")->execute([$guide]);$rejected=false;
    try { app_delivery_receipt_create($pdo,$input,$user); } catch (DomainException $e) { $rejected=$e->getCode()===409; }
    receiptAssert($rejected,'Se aceptó una guía no entregada.');
    $pdo->prepare("UPDATE tbl_remission_guide SET status='Entregada' WHERE id=?")->execute([$guide]);
    $pdo->prepare("UPDATE tbl_warehouse_movement SET quantity=-9 WHERE source_type='remission_guide' AND source_id=?")->execute([$guide]);$rejected=false;
    try { app_delivery_receipt_create($pdo,$input,$user); } catch (DomainException $e) { $rejected=$e->getCode()===409; }
    receiptAssert($rejected,'Se aceptó una salida física no conciliada.');
    $pdo->prepare("UPDATE tbl_warehouse_movement SET quantity=-10 WHERE source_type='remission_guide' AND source_id=?")->execute([$guide]);
    $first=app_delivery_receipt_create($pdo,$input,$user);
    $input['lines'][0]['quantity']='7';$rejected=false;
    try { app_delivery_receipt_create($pdo,$input,$user); } catch (DomainException $e) { $rejected=$e->getCode()===409; }
    receiptAssert($rejected,'No se rechazó una cantidad mayor al saldo.');
    $input['lines'][0]['quantity']='6';$second=app_delivery_receipt_create($pdo,$input,$user);
    app_delivery_receipt_cancel($pdo,$first,$user,'Corrección de prueba');
    $input['lines'][0]['quantity']='4';$third=app_delivery_receipt_create($pdo,$input,$user);
    $q=$pdo->prepare("SELECT SUM(l.received_qty) FROM tbl_delivery_receipt_confirmation_line l JOIN tbl_delivery_receipt_confirmation h ON h.id=l.confirmation_id WHERE h.guide_id=? AND h.status='ACTIVE'");$q->execute([$guide]);
    receiptAssert((float)$q->fetchColumn()===10.0 && $second!==$third,'La anulación no liberó el saldo de recepción.');
    receiptAssert((int)$pdo->query('SELECT COUNT(*) FROM tbl_warehouse_movement')->fetchColumn()===$before,'La recepción alteró movimientos de inventario.');
    $future=$input;$future['received_date']=date('Y-m-d',strtotime('+1 day'));$rejected=false;
    try { app_delivery_receipt_create($pdo,$future,$user); } catch (InvalidArgumentException $e) { $rejected=true; }
    receiptAssert($rejected,'Se aceptó una recepción futura.');
    echo "PASS receipt declaration partial quantities, overreceipt, cancellation, future date and unchanged inventory\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
