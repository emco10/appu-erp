<?php
require '../../global/connection.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
app_require_permission('inventory.view');
$cost=app_can('reports.cost.view');
$export=app_can('reports.export');
function stock_query_invalid(): never
{
    http_response_code(422);
    echo json_encode(['error'=>'Revisa el almacén, el artículo y el plazo de vencimiento.']);
    exit;
}
$conditions=[];
$params=[];
foreach (['warehouse_id','product_id'] as $field) {
    $raw=$_GET[$field]??'';
    if ($raw==='') continue;
    $id=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) stock_query_invalid();
    $conditions[]=$field==='warehouse_id'?'warehouse.id=?':'product.id=?';
    $params[]=$id;
}
$state=$_GET['state']??'';
$days=$_GET['expiring_days']??'';
if (!in_array($state,['','available','unavailable','reserved','expired','expiring'],true)) stock_query_invalid();
if ($days!=='') {
    $days=filter_var($days,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>3650]]);
    if ($days===false || $state==='expired') stock_query_invalid();
} elseif ($state==='expiring') $days=30;
$lotConditions=$conditions;
$lotParams=$params;
if ($state==='expired') $lotConditions[]='lot.expiration_date<CURDATE()';
if ($days!=='') {
    $lotConditions[]='lot.expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL ? DAY)';
    $lotParams[]=$days;
}
if ($state==='expiring') $lotConditions[]='lot.quantity>lot.reserved_quantity';
$lotWhere=implode(' AND ',$lotConditions)?:'1=1';
$stockWhere=implode(' AND ',$conditions)?:'1=1';
$costFields=$cost?',stock.average_unit_cost,IF(lot.id IS NULL,stock.inventory_value,ROUND(lot.quantity*stock.average_unit_cost,4)) AS inventory_value':'';
$stockState=match($state) {
    'available'=>'quantity>reserved_quantity',
    'unavailable'=>'quantity<=reserved_quantity',
    'reserved'=>'reserved_quantity>0',
    default=>'1=1'
};
// Filter lots after joining all positive lots so a filtered lot never becomes a second warehouse balance.
$sql="SELECT positions.*,quantity-reserved_quantity AS available_quantity FROM (
    SELECT COALESCE(lot.id,0) AS id,warehouse.id AS warehouse_id,product.id AS product_id,
        warehouse.code AS warehouse_code,warehouse.name AS warehouse_name,
        product.code AS product_code,product.name AS product_name,
        COALESCE(lot.lot_number,'') AS lot_number,lot.expiration_date,
        DATEDIFF(lot.expiration_date,CURDATE()) AS days_left,
        COALESCE(lot.quantity,stock.quantity) AS quantity,
        COALESCE(lot.reserved_quantity,stock.reserved_quantity) AS reserved_quantity
        {$costFields}
    FROM tbl_warehouse_stock stock
    JOIN tbl_warehouse warehouse ON warehouse.id=stock.warehouse_id
    JOIN tbl_product product ON product.id=stock.product_id
    LEFT JOIN tbl_product_lot lot ON lot.warehouse_id=stock.warehouse_id AND lot.product_id=stock.product_id AND lot.quantity>0
    WHERE {$lotWhere}
) positions WHERE {$stockState}
ORDER BY expiration_date IS NULL, expiration_date, product_name, warehouse_id,product_id,id";
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
$pdo->beginTransaction();
try {
    $q=$pdo->prepare($sql);
    $q->execute($lotParams);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    $trace=$pdo->prepare("SELECT application.registration_date,application.source_type,application.source_id,
        warehouse.code AS warehouse_code,warehouse.name AS warehouse_name,
        product.code AS product_code,product.name AS product_name,
        lot.lot_number,lot.expiration_date,application.quantity
        FROM tbl_inventory_lot_application application
        JOIN tbl_warehouse warehouse ON warehouse.id=application.warehouse_id
        JOIN tbl_product product ON product.id=application.product_id
        JOIN tbl_product_lot lot ON lot.id=application.lot_id
        WHERE application.status='ACTIVE' AND {$stockWhere}
        ORDER BY application.registration_date DESC,application.id DESC LIMIT 200");
    $trace->execute($params);
    $consumptions=$trace->fetchAll(PDO::FETCH_ASSOC);
    $warehouses=$pdo->query('SELECT id,code,name FROM tbl_warehouse WHERE active_status=1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    $products=$pdo->query('SELECT id,code,name FROM tbl_product WHERE active_status=1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    $today=$pdo->query('SELECT CURDATE()')->fetchColumn();
} finally {
    $pdo->rollBack();
}
echo json_encode(['rows'=>$rows,'lot_consumptions'=>$consumptions,'warehouses'=>$warehouses,'products'=>$products,
    'cost'=>$cost,'export'=>$export,'today'=>$today,'kardex'=>app_can('reports.view')],JSON_THROW_ON_ERROR);
