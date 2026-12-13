<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/reporting/query.php';
if (!str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) {
    throw new RuntimeException('Use una base QA local.');
}
class AppR03PlanStatement extends PDOStatement
{
    public static ?string $reportSql=null;
    public static ?array $reportParams=null;
    protected function __construct() {}
    public function execute(?array $params=null): bool
    {
        if (str_starts_with(ltrim($this->queryString),'WITH orders_scope AS')
            && str_contains($this->queryString,'/* R03_SUMMARY */')) {
            self::$reportSql=$this->queryString;self::$reportParams=$params;
        }
        return parent::execute($params);
    }
}
$key='QA-R03-VOL-'.bin2hex(random_bytes(5));
$pdo->beginTransaction();
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    if (!$user || !$customer || !$warehouse) throw new RuntimeException('Faltan maestros QA.');
    $products=[];
    $product=$pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status)
        VALUES(?,'QA','Producto volumen R03','',0,1,'NIU',1)");
    for ($i=0;$i<3;$i++) { $product->execute([$key.'-P'.$i]);$products[]=(int)$pdo->lastInsertId(); }
    $order=$pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,customer_name,reference,issue_date,delivery_date,currency,user_id)
        VALUES(?,'Confirmada',?,?,?, ?,CURDATE(),CURDATE(),'PEN',?)");
    $line=$pdo->prepare("INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_total)
        VALUES(?,?,?,'Producto volumen R03','',1,1,1)");
    $guide=$pdo->prepare("INSERT INTO tbl_remission_guide(number,status,source_type,source_id,warehouse_id,issue_date,transfer_date,created_by,inventory_posted)
        VALUES(?,'Registrada','sales_order',?,?,CURDATE(),CURDATE(),?,1)");
    $guideLine=$pdo->prepare('INSERT INTO tbl_remission_guide_detail(remission_guide_id,source_detail_id,product_id,quantity) VALUES(?,?,?,1)');
    $application=$pdo->prepare("INSERT INTO tbl_document_line_application(source_type,source_id,source_line_id,target_type,target_id,target_line_id,stage,quantity,status,created_by)
        VALUES('sales_order',?,?,'remission_guide',?,?,'FULFILLMENT',1,'ACTIVE',?)");
    $movement=$pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,source_type,source_id,document_line_id,user_id)
        VALUES(3,?,?,-1,0,'QA volumen','remission_guide',?,?,?)");
    for ($i=0;$i<500;$i++) {
        $order->execute([$key.'-'.$i,$customer,$warehouse,$key,$key,$user]);$id=(int)$pdo->lastInsertId();
        $lineIds=[];
        foreach ($products as $position=>$productId) {
            $line->execute([$id,$productId,$key.'-P'.$position]);$lineIds[]=(int)$pdo->lastInsertId();
        }
        if ($i<100) {
            $guide->execute([$key.'-G'.$i,$id,$warehouse,$user]);$guideId=(int)$pdo->lastInsertId();
            foreach ($products as $position=>$productId) {
                $guideLine->execute([$guideId,$lineIds[$position],$productId]);$guideLineId=(int)$pdo->lastInsertId();
                $application->execute([$id,$lineIds[$position],$guideId,$guideLineId,$user]);
                $movement->execute([$productId,$warehouse,$guideId,$guideLineId,$user]);
            }
        }
    }
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS,[AppR03PlanStatement::class,[]]);
    $filters=app_reporting_filters(['report'=>'R03','q'=>$key,'page_size'=>'100'],app_reporting_catalog()['R03']);
    $start=microtime(true);$first=app_reporting_sales_orders($pdo,$filters,false);$firstMs=(microtime(true)-$start)*1000;
    $filters['page']=2;$start=microtime(true);$second=app_reporting_sales_orders($pdo,$filters,false);$secondMs=(microtime(true)-$start)*1000;
    $stats=array_column($first['kpis'],null,'label');
    if ($first['meta']['total_rows']!==1500 || count($first['rows'])!==100 || count($second['rows'])!==100
        || $stats['Órdenes con líneas']['value']!==500 || $stats['Órdenes abiertas verificables']['value']!==400
        || $stats['Órdenes completas verificables']['value']!==100
        || $first['kpis']!==$second['kpis']) throw new RuntimeException('El volumen no conserva el grano o la paginación.');
    $crossFilters=app_reporting_filters(['report'=>'R35','q'=>$key,'page_size'=>'100'],app_reporting_catalog()['R35']);
    $started=microtime(true);$cross=app_reporting_demand_stock($pdo,$crossFilters,false);$crossMs=(microtime(true)-$started)*1000;
    if ($cross['meta']['total_rows']!==3 || count($cross['rows'])!==3
        || count(array_filter($cross['rows'],static fn($row)=>(float)$row['pending_orders']===400.0 && $row['stock']===null))!==3) {
        throw new RuntimeException('R35 no conserva los pendientes de órdenes por SKU sin posición de stock.');
    }
    echo 'PASS R35 500 orders, 1500 lines and three SKU positions: '.round($crossMs).' ms; local QA only'.PHP_EOL;
    $weekly=$first['charts'][1]['series'];$orderCount=0;
    foreach ($weekly as $week) foreach ($week['segments'] as $segment) $orderCount+=$segment['value'];
    if ($orderCount!==500) throw new RuntimeException('El gráfico semanal no concilia órdenes únicas.');
    if (!AppR03PlanStatement::$reportSql || AppR03PlanStatement::$reportParams===null) throw new RuntimeException('No se capturó la consulta real de R03.');
    $explain=$pdo->prepare('EXPLAIN FORMAT=JSON '.AppR03PlanStatement::$reportSql);
    $explain->execute(AppR03PlanStatement::$reportParams);
    $plan=json_decode((string)$explain->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    if (!isset($plan['query_block'])) throw new RuntimeException('EXPLAIN no devolvió un plan de consulta.');
    $accesses=[];
    $visit=static function(array $node) use (&$visit,&$accesses):void {
        if (isset($node['table_name'],$node['access_type'])) {
            $accesses[]=['table'=>$node['table_name'],'access'=>$node['access_type'],'key'=>$node['key']??null];
        }
        foreach ($node as $child) if (is_array($child)) $visit($child);
    };
    $visit($plan);
    if (!$accesses) throw new RuntimeException('EXPLAIN no mostró accesos a tablas.');
    $indexed=count(array_filter($accesses,static fn($row)=>$row['key']!==null));
    $full=count(array_filter($accesses,static fn($row)=>$row['access']==='ALL'));
    $_SESSION['loggedInUser']=['USERID'=>$user,'ROLE_CODE'=>'admin','PERMISSIONS'=>[]];
    $deliveryFilters=app_reporting_filters(['report'=>'R21','q'=>$key,'page_size'=>'100',
        'product_id'=>(string)$products[0],'breakdown'=>'channel'],app_reporting_catalog()['R21']);
    $start=microtime(true);$delivery=app_reporting_delivery_balances($pdo,$deliveryFilters,false);$deliveryMs=(microtime(true)-$start)*1000;
    if ($delivery['meta']['total_rows']!==500 || count($delivery['rows'])!==100
        || (float)$delivery['charts'][0]['series'][0]['value']!==500.0
        || (float)$delivery['charts'][1]['series'][0]['value']!==100.0)
        throw new RuntimeException('R21 no concilia cantidades por canal en la muestra de volumen.');
    echo sprintf("PASS R03 volume 500 orders, 1500 lines, 300 delivery applications and movements, first %.0f ms, second %.0f ms; real summary EXPLAIN available; local QA only\n",$firstMs,$secondMs);
    echo 'EXPLAIN: '.count($accesses).' table accesses, '.$indexed.' with selected key, '.$full." full scans (including derived tables); inspect production-scale plans before rollout\n";
    echo sprintf("PASS R21 channel and SKU filter on same sample: 500 lines, 100 verified outputs, %.0f ms; local QA only\n",$deliveryMs);
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
