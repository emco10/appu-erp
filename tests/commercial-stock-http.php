<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (DB!=='db_appu_qa' || !in_array(SERVER,['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Solo QA local.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
function commercialCheck($ok,$message) { if (!$ok) throw new RuntimeException($message); }
$key='QP'.bin2hex(random_bytes(4));
$quote=$order=$product=$purchase=0;
$electronic=[];
try {
    $user=$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $warehouse=$pdo->query('SELECT id FROM tbl_warehouse WHERE active_status=1 ORDER BY id LIMIT 1')->fetchColumn();
    $customer=$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','Artículo de prueba','',8,10,'NIU',1)")->execute([$key]);
    $product=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,reserved_quantity,inventory_value,average_unit_cost)
        VALUES(?,?,8,2,40,5)")->execute([$warehouse,$product]);
    $lot=$pdo->prepare("INSERT INTO tbl_product_lot(warehouse_id,product_id,lot_number,quantity,reserved_quantity,expiration_date)
        VALUES(?,?,?,2,?,DATE_ADD(CURDATE(),INTERVAL ? DAY))");
    foreach ([-1,0,30,31] as $days) $lot->execute([$warehouse,$product,$key.'-'.$days,$days===0?2:0,$days]);
    $pdo->prepare("INSERT INTO tbl_quotation(number,status,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,
        delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES(?,1,?,?,'20000000001','Cliente QA','Lima','',0,CURDATE(),CURDATE(),'PEN',10,1.18,10,1.80,10.62,?,?)")
        ->execute([$key,$customer,$warehouse,$user,$user]);
    $quote=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_quotation_detail(quotation_id,item_id,item_name,item_description,item_quantity,item_unit_price,item_discounted_total)
        VALUES(?,?,'Artículo de prueba','Prueba de PDF',1,10,10)")->execute([$quote,$product]);
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,ruc,customer_name,address,issue_date,delivery_date,currency,
        total_sub,total_tax,total_net,user_id,notes) VALUES(?,'Pendiente',?,?,'20000000001','Cliente QA','Lima',CURDATE(),CURDATE(),'USD',10,1.80,11.80,?,'NOTA_INTERNA_QA')")
        ->execute([$key,$customer,$warehouse,$user]);
    $order=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total,item_total)
        VALUES(?,?,?,'Artículo de prueba','Prueba de PDF',1,10,10,10)")->execute([$order,$product,$key]);
    $provider=$pdo->query('SELECT id FROM tbl_provider ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare("INSERT INTO tbl_order(type,number,status,currency,issue_date,delivery_date,provider_id,provider_address,payment_days,account_number,quotation,requester,approver,created_by,observation,total_purchase,total_tax,total_net,exchange_rate_sale,exchange_rate_purchase)
        VALUES(1,?,'Aprobado','MN',CURDATE(),CURDATE(),?,'Dirección de entrega QA',30,'PRIVADO','','','',?,'INTERNO',90,16.2,106.2,0,0)")->execute([$key,$provider,$user]);
    $purchase=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_order_detail(order_id,item_id,item_code,item_description,item_gloss,item_unit_value,item_unit_price,item_quantity,item_discount_rate,item_discounted_total)
        VALUES(?,?,?,?,?,'UND',10,10,10,90)")->execute([$purchase,$product,$key,'Artículo QA','PRIVADO']);
    foreach (['invoice'=>'FQA','receipt'=>'BQA'] as $kind=>$series) {
        $pdo->prepare("INSERT INTO tbl_$kind(series,number,status,quotation_id,customer_id,warehouse_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
            VALUES(?,?,1,0,?,?,'20000000001','Cliente QA','Lima','',0,CURDATE(),CURDATE(),'PEN',0,0,100,18,118,?,?)")
            ->execute([$series,random_int(1000000,9999999),$customer,$warehouse,$user,$user]);
        $electronic[$kind]=(int)$pdo->lastInsertId();
    }
    $pdo->commit();
    $purchasePath='/modules/ordenes/consultar-pdf-compra.php?id='.$purchase;
    [$status,,$raw,$headers]=$http->request($purchasePath);
    commercialCheck($status===200 && str_starts_with($raw,'%PDF-') && str_contains(implode(' ',$headers),'Orden-compra-'.$key.'.pdf'),'PDF de compras');
    foreach ($electronic as $kind=>$id) {
        [$status,,$raw]=$http->request('/modules/facturacion/pdf-documento.php?type='.$kind.'&id='.$id);
        commercialCheck($status===200 && str_starts_with($raw,'%PDF-'),'PDF electrónico '.$kind);
    }
    $pdf='/modules/ventas/documento-comercial.php?';
    foreach (['quotation'=>$quote,'sales_order'=>$order] as $type=>$id) {
        [$status,,$raw,$headers]=$http->request($pdf.http_build_query(compact('type','id')));
        commercialCheck($status===200 && str_starts_with($raw,'%PDF-') && str_ends_with(rtrim($raw),'%%EOF')
            && str_contains(implode(' ',$headers),'application/pdf')
            && str_contains(implode(' ',$headers),'nosniff') && str_contains(implode(' ',$headers),'private, no-store'),'Error PDF '.$type.' '.$status.' '.substr($raw,0,100));
    }
    commercialCheck($http->request($pdf.'type=purchase_order&id='.$purchase)[0]===422,'Compras por la ruta de ventas');
    commercialCheck($http->request($pdf.'type=invoice&id=1')[0]===422,'Tipo incorrecto');
    commercialCheck($http->request($pdf.'type=quotation&id=0')[0]===422,'ID incorrecto');
    $stock='/modules/inventory/stock-query.php?product_id='.$product.'&warehouse_id='.$warehouse;
    foreach ([''=>4,'&state=expired'=>1,'&expiring_days=0'=>1,'&expiring_days=30'=>2,'&state=expiring'=>1,'&state=unavailable'=>1,'&state=reserved'=>1] as $extra=>$expected) {
        [$status,$data]=$http->request($stock.$extra);
        commercialCheck($status===200 && count($data['rows'])===$expected,'Filtro de stock '.$extra.' HTTP '.$status);
    }
    if (getenv('APPU_COMMERCIAL_BROWSER_QA')==='1') {
        $process=proc_open(['node',__DIR__.'/commercial-stock.browser.cjs',(string)$quote,(string)$order,(string)$product,(string)$warehouse,$key,(string)$purchase,(string)$electronic['invoice'],(string)$electronic['receipt']],
            [0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,dirname(__DIR__));
        commercialCheck(is_resource($process) && proc_close($process)===0,'Revisión de navegador fallida');
    }
    $pdo->prepare('UPDATE tbl_order SET total_net=1 WHERE id=?')->execute([$purchase]);
    commercialCheck($http->request($purchasePath)[0]===409,'Importe inconsistente de compras');
    $pdo->prepare('UPDATE tbl_order SET type=2 WHERE id=?')->execute([$purchase]);
    commercialCheck($http->request($purchasePath)[0]===404,'Una orden de servicio se exportó como compra');
    $pdo->prepare('UPDATE tbl_quotation SET total_net=1 WHERE id=?')->execute([$quote]);
    commercialCheck($http->request($pdf.'type=quotation&id='.$quote)[0]===409,'Se exportó un importe inconsistente');
    echo "PASS commercial PDFs, inconsistent total, inventory expiry and availability\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->beginTransaction();
    foreach ($electronic as $kind=>$id) $pdo->prepare("DELETE FROM tbl_$kind WHERE id=? AND series IN ('FQA','BQA')")->execute([$id]);
    if ($purchase) {
        $pdo->prepare('DELETE FROM tbl_order_detail WHERE order_id=?')->execute([$purchase]);
        $pdo->prepare('DELETE FROM tbl_order WHERE id=? AND number=?')->execute([$purchase,$key]);
    }
    if ($order) {
        $pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE sales_order_id=?')->execute([$order]);
        $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=? AND number=?')->execute([$order,$key]);
    }
    if ($quote) {
        $pdo->prepare('DELETE FROM tbl_quotation_detail WHERE quotation_id=?')->execute([$quote]);
        $pdo->prepare('DELETE FROM tbl_quotation WHERE id=? AND number=?')->execute([$quote,$key]);
    }
    if ($product) {
        $pdo->prepare('DELETE FROM tbl_product_lot WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=? AND code=?')->execute([$product,$key]);
    }
    $pdo->commit();
}
