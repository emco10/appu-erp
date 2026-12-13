<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (!str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use una base QA local.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$key='QA-R35-'.bin2hex(random_bytes(5));$product=$order=$purchaseOrder=$guide=$guideLine=$application=$movement=0;$warehouses=[];$observations=[];
function r35_check(bool $condition,string $message):void { if (!$condition) throw new RuntimeException($message); }
try {
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','R35 QA','',7,0,'UND',1)")->execute([$key]);
    $product=(int)$pdo->lastInsertId();
    for ($i=0;$i<2;$i++) { $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)')->execute([$key.$i,$key.$i]);$warehouses[]=(int)$pdo->lastInsertId(); }
    $pdo->prepare('INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,reserved_quantity) VALUES(?,?,7,2),(?,?,0,0)')->execute([$warehouses[0],$product,$warehouses[1],$product]);
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $provider=(int)$pdo->query('SELECT id FROM tbl_provider ORDER BY id LIMIT 1')->fetchColumn();
    r35_check($user>0 && $customer>0 && $provider>0,'Faltan maestros QA para órdenes.');
    $pdo->prepare("INSERT INTO tbl_order(type,number,status,currency,issue_date,delivery_date,provider_id,payment_days,account_number,quotation,requester,approver,observation,total_purchase,total_tax,total_net,exchange_rate_sale,exchange_rate_purchase)
        VALUES(1,?,'Aprobado','PEN','2000-01-01','2000-01-02',?,0,'','','QA','','',10,0,10,0,0)")->execute([$key,$provider]);
    $purchaseOrder=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_order_detail(order_id,item_id,item_code,item_description,item_gloss,item_unit_value,item_unit_price,item_quantity,item_discount_rate,item_discounted_total)
        VALUES(?,?,?,'QA','','UND',1,10,0,10)")->execute([$purchaseOrder,$product,$key]);
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,customer_name,reference,issue_date,delivery_date,currency,user_id)
        VALUES(?,'Confirmada',?,?,'QA','', '2000-01-01','2000-01-02','PEN',?)")->execute([$key,$customer,$warehouses[0],$user]);
    $order=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_total)
        VALUES(?,?,?,'QA','',10,1,10)")->execute([$order,$product,$key]);$orderLine=(int)$pdo->lastInsertId();
    foreach ([['A','8'],['B','2'],['C','9']] as $index=>[$channel,$quantity]) {
        $payload=['request_key'=>$key.$index,'product_id'=>$product,'warehouse_id'=>$warehouses[0],
            'requested_qty'=>$quantity,'disposition'=>'WAIT','channel'=>$channel];
        [$status,$observation]=$http->request('/modules/inventory/demand-observation.php',$payload);
        r35_check($status===200 && (int)($observation['id']??0)>0,'No se capturó demanda QA.');
        $observations[]=(int)$observation['id'];
        if ($index===0) { [$status,$retry]=$http->request('/modules/inventory/demand-observation.php',$payload);r35_check($status===200 && $retry['id']===$observation['id'],'El reintento duplicó la observación.'); }
    }
    [$status]=$http->request('/modules/inventory/demand-observation.php',['action'=>'cancel','id'=>$observations[2],'reason'=>'Cancelación de prueba']);
    r35_check($status===200,'No se anuló la observación QA.');
    $today=(string)$pdo->query('SELECT CURDATE()')->fetchColumn();
    $url='/modules/reportes/consulta.php?'.http_build_query(['report'=>'R35','date_from'=>$today,'date_to'=>$today,'q'=>$key]);
    [$status,$report]=$http->request($url);
    r35_check($status===200 && $report['meta']['total_rows']===3 && $report['meta']['state']==='PARTIAL_COVERAGE',
        'El cruce no conserva las dos posiciones y los dos canales.');
    $rows=[];foreach ($report['rows'] as $row) $rows[$row['warehouse_id'].'|'.$row['channel']]=$row;
    $a=$rows[$warehouses[0].'|A']??[];$b=$rows[$warehouses[0].'|B']??[];$empty=$rows[$warehouses[1].'|Sin canal registrado']??[];
    r35_check((float)($a['requested']??-1)===8.0 && (float)($a['shortage']??-1)===3.0 && (float)($a['available']??-1)===5.0
        && (float)($b['requested']??-1)===2.0 && (float)($b['shortage']??-1)===0.0 && (float)($b['available']??-1)===5.0,
        'El cruce duplicó demanda o mezcló stock de canales.');
    r35_check((float)$a['pending_orders']===10.0 && (float)$b['pending_orders']===10.0
        && str_contains($a['orders_view_path'],'date_scope=all_open'),'El cruce perdió una orden anterior al período o la asignó a un canal.');
    r35_check((float)$a['open_purchases']===10.0 && (float)$b['open_purchases']===10.0
        && str_contains($a['purchases_view_path'],'date_scope=all_open'),'El cruce perdió la OC antigua o atribuyó un destino por canal.');
    r35_check(isset($empty['observations']) && (int)$empty['observations']===0 && $empty['requested']===null && $empty['shortage']===null
        && (float)$empty['available']===0.0 && $empty['sales']===null && (float)$empty['open_purchases']===10.0 && $empty['coverage']===null,
        'Una posición sin demanda se convirtió en demanda o venta ficticia.');
    r35_check($report['kpis'][0]['value']===2 && $report['kpis'][1]['value']===2 && $report['kpis'][2]['value']===1,
        'Los indicadores sumaron dos veces posiciones o incluyeron la demanda anulada.');
    $pdo->prepare("INSERT INTO tbl_remission_guide(number,status,source_type,source_id,warehouse_id,issue_date,transfer_date,created_by,inventory_posted)
        VALUES(?,'Registrada','sales_order',?,?,'2000-01-01','2000-01-01',?,1)")->execute([$key,$order,$warehouses[0],$user]);$guide=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_remission_guide_detail(remission_guide_id,source_detail_id,product_id,quantity) VALUES(?,?,?,3)')->execute([$guide,$orderLine,$product]);$guideLine=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_document_line_application(source_type,source_id,source_line_id,target_type,target_id,target_line_id,stage,quantity,status,created_by)
        VALUES('sales_order',?,?,'remission_guide',?,?,'FULFILLMENT',3,'ACTIVE',?)")->execute([$order,$orderLine,$guide,$guideLine,$user]);$application=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,source_type,source_id,document_line_id,user_id)
        VALUES(3,?,?,-3,0,'QA R35','remission_guide',?,?,?)")->execute([$product,$warehouses[0],$guide,$guideLine,$user]);$movement=(int)$pdo->lastInsertId();
    [$status,$partial]=$http->request($url);$partialRows=array_values(array_filter($partial['rows']??[],static fn($row)=>(int)$row['warehouse_id']===$warehouses[0]));
    r35_check($status===200 && count($partialRows)===2 && (float)$partialRows[0]['pending_orders']===7.0 && (float)$partialRows[1]['pending_orders']===7.0,
        'El pendiente no descontó la salida parcial o se duplicó por canal.');
    $movementLink=$partialRows[0]['movements_view_path']??'';
    parse_str((string)parse_url($movementLink,PHP_URL_QUERY),$movementFilters);
    r35_check(($movementFilters['report']??'')==='R09' && ($movementFilters['linked']??'')==='1'
        && (int)($movementFilters['product_id']??0)===$product && (int)($movementFilters['warehouse_id']??0)===$warehouses[0]
        && ($movementFilters['date_from']??'')===$today && ($movementFilters['date_to']??'')===$today,
        'El enlace al Kardex no conserva artículo, almacén y período.');
    unset($movementFilters['linked']);
    [$movementStatus,$ledger]=$http->request('/modules/reportes/consulta.php?'.http_build_query($movementFilters));
    r35_check($movementStatus===200 && count(array_filter($ledger['rows']??[],static fn($row)=>(int)$row['id']===$movement && (float)$row['outgoing']===3.0))===1,
        'El Kardex enlazado no contiene el movimiento correspondiente.');
    [$status,$orders]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R03','date_from'=>$today,'date_to'=>$today,
        'date_scope'=>'all_open','product_id'=>$product,'warehouse_id'=>$warehouses[0]]));
    $matches=array_values(array_filter($orders['rows']??[],static fn($row)=>(int)$row['order_id']===$order));
    r35_check($status===200 && count($matches)===1 && (float)$matches[0]['pending']===7.0,
        'El detalle R03 no conserva la orden antigua y su saldo.');
    $pdo->prepare('UPDATE tbl_warehouse_movement SET quantity=-2 WHERE id=?')->execute([$movement]);
    [$status,$uncertain]=$http->request($url);$uncertainRows=array_values(array_filter($uncertain['rows']??[],static fn($row)=>(int)$row['warehouse_id']===$warehouses[0]));
    r35_check($status===200 && count($uncertainRows)===2 && $uncertainRows[0]['pending_orders']===null && (int)$uncertainRows[0]['uncertain_order_lines']===1,
        'El cruce calculó un pendiente con movimiento inconsistente.');
    $pdo->prepare('UPDATE tbl_warehouse_movement SET quantity=-3 WHERE id=?')->execute([$movement]);
    $pdo->prepare("UPDATE tbl_sales_order SET status='Anulada' WHERE id=?")->execute([$order]);
    try {
        [$status,$cancelled]=$http->request($url);$cancelledRows=array_values(array_filter($cancelled['rows']??[],static fn($row)=>(int)$row['warehouse_id']===$warehouses[0]));
        r35_check($status===200 && count($cancelledRows)===2 && (float)$cancelledRows[0]['pending_orders']===0.0,
            'Una orden anulada quedó incluida en pendientes actuales.');
    } finally { $pdo->prepare("UPDATE tbl_sales_order SET status='Confirmada' WHERE id=?")->execute([$order]); }
    [$status,$r11]=$http->request('/modules/reportes/consulta.php?'.http_build_query(['report'=>'R11','date_from'=>$today,'date_to'=>$today,'product_id'=>$product,'warehouse_id'=>$warehouses[0]]));
    r35_check($status===200 && $r11['meta']['total_rows']===2 && str_contains($a['demand_view_path'],'product_id='.$product),
        'El detalle R11 no conserva el SKU y almacén.');
    $excluded=end($r11['kpis']);
    r35_check($r11['kpis'][2]['denominator']===2 && $excluded['value']===1 && $excluded['sample_size']===3,
        'R11 no separa las anulaciones del denominador de faltantes.');
    [$status,$second]=$http->request($url.'&warehouse_id='.$warehouses[1]);
    r35_check($status===200 && $second['meta']['total_rows']===1 && $second['kpis'][1]['value']===null,'El filtro de almacén o N/D falló.');
    [$status,,$csv]=$http->request($url.'&format=csv');
    r35_check($status===200 && str_contains($csv,'Filas;3') && str_contains($csv,$key),'El CSV no conserva el universo filtrado.');
    [$status]=$http->request($url.'&sort='.rawurlencode('shortage; DROP TABLE tbl_product'));
    r35_check($status===422,'Se aceptó un ordenamiento no autorizado.');
    $pdo->prepare('INSERT INTO tbl_warehouse(code,name) VALUES(?,?)')->execute([$key.'3',$key.'3']);
    $warehouses[]=(int)$pdo->lastInsertId();$withoutStock=end($warehouses);
    [$status,$observation]=$http->request('/modules/inventory/demand-observation.php',[
        'request_key'=>$key.'nostock','product_id'=>$product,'warehouse_id'=>$withoutStock,'requested_qty'=>'1','disposition'=>'WAIT','channel'=>'D']);
    r35_check($status===200 && (int)($observation['id']??0)>0,'No se registró la demanda sin posición de stock.');
    $observations[]=(int)$observation['id'];
    [$status,$missing]=$http->request($url.'&warehouse_id='.$withoutStock);
    $missingRow=$missing['rows'][0]??[];
    r35_check($status===200 && ($missing['meta']['total_rows']??0)===1 && $missingRow['stock']===null && $missingRow['available']===null
        && (float)$missingRow['shortage']===1.0,'La ausencia de posición de stock se presentó como saldo actual cero.');
    echo "PASS R35 observed demand, cancellations, shared stock, no demand, drilldown, filters and CSV\n";
} finally {
    if ($movement) $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$movement]);
    if ($application) $pdo->prepare('DELETE FROM tbl_document_line_application WHERE id=?')->execute([$application]);
    if ($guideLine) $pdo->prepare('DELETE FROM tbl_remission_guide_detail WHERE id=?')->execute([$guideLine]);
    if ($guide) $pdo->prepare('DELETE FROM tbl_remission_guide WHERE id=?')->execute([$guide]);
    if ($order) { $pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE sales_order_id=?')->execute([$order]);$pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$order]); }
    if ($purchaseOrder) { $pdo->prepare('DELETE FROM tbl_order_detail WHERE order_id=?')->execute([$purchaseOrder]);$pdo->prepare('DELETE FROM tbl_order WHERE id=?')->execute([$purchaseOrder]); }
    foreach ($observations as $id) { $pdo->prepare('DELETE FROM tbl_demand_observation_cancellation WHERE observation_id=?')->execute([$id]);$pdo->prepare('DELETE FROM tbl_demand_observation WHERE id=?')->execute([$id]); }
    if ($product) { $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);$pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]); }
    foreach ($warehouses as $id) $pdo->prepare('DELETE FROM tbl_warehouse WHERE id=?')->execute([$id]);
}
