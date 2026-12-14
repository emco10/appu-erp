<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../global/connection.php';
require __DIR__.'/../global/reporting/query.php';
if (DB!=='db_appu_qa'||!in_array(SERVER,['localhost','127.0.0.1'],true)) throw new RuntimeException('Solo QA local.');
$_SESSION['loggedInUser']=['ROLE_CODE'=>'admin','PERMISSIONS'=>[]];
function management_check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$run=static function(string $code,array $input=[],bool $export=false) use ($pdo) {
    $entry=app_reporting_catalog()[$code];
    $input+=['date_from'=>'2020-02-01','date_to'=>'2020-02-29'];
    return app_reporting_run($pdo,$code,$entry,app_reporting_filters($input,$entry),$export);
};
$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
foreach (['accounts_receivable','accounts_payable','incoming_payment','incoming_payment_detail','outgoing_payment',
    'outgoing_payment_detail','customer','invoice','invoice_detail','receipt','credit_note','sunat_document',
    'landed_cost','landed_cost_detail','goods_receipt','goods_receipt_detail','document_status_history','approval_history'] as $table) {
    $pdo->exec("CREATE TEMPORARY TABLE report_fixture LIKE db_appu_qa.tbl_{$table}");
    $pdo->exec("ALTER TABLE report_fixture RENAME TO tbl_{$table}");
}
foreach (['R26'=>'receivable','R27'=>'payable'] as $code=>$type) {
    $config=app_finance_payment_config($type);
    $party=$config['party_column'];$accounts=$config['account_table'];
    $pdo->exec("INSERT INTO {$accounts}(id,document_type,document_id,document_number,{$party},issue_date,due_date,currency,total_amount,paid_amount,balance_amount,status)
        VALUES (1,'manual',1,'A',3,'2020-02-10','2020-02-20','MN',100,40,60,'Parcial'),
        (2,'manual',2,'B',3,'2020-02-11','2020-02-22','ME',200,0,200,'Pendiente'),
        (3,'manual',3,'C',3,'2020-02-11','2020-02-22','USD',20,1,19,'Parcial')");
    $pdo->exec("INSERT INTO {$config['header_table']}(id,payment_number,{$party},payment_date,currency,total_amount,status,created_by)
        VALUES(1,'PAY',3,'2020-02-12','PEN',40,'Registrado',1),(2,'VOID',3,'2020-02-13','USD',100,'Anulado',1)");
    $pdo->exec("INSERT INTO {$config['detail_table']}({$config['detail_header_column']},{$config['detail_account_column']},applied_amount)
        VALUES(1,1,40),(2,2,100)");
    $data=$run($code);
    management_check($data['kpis'][0]['value']==60 && $data['kpis'][2]['value']==200 && $data['rows'][1]['reversals']==1
        && $data['rows'][2]['outstanding']===null && $run($code,['aging'=>'review'])['meta']['total_rows']===1,$code.' saldos');
    management_check($run($code,['page_size'=>1,'page'=>2])['kpis']===$data['kpis'],$code.' paginación');
    $pdo->exec("UPDATE {$config['header_table']} SET currency='USD' WHERE id=1");
    management_check($run($code,['currency'=>'PEN'])['kpis'][0]['value']===null,$code.' cambio de moneda');
    $pdo->exec("UPDATE {$config['header_table']} SET currency='PEN' WHERE id=1");
}
$pdo->exec("INSERT INTO tbl_goods_receipt(id,number,provider_id,receipt_date,received_by,currency,valuation_currency,valuation_exchange_rate)
    VALUES (1,'A',1,'2020-01-11',1,'PEN','PEN',1),(2,'B',1,'2020-02-11',1,'USD','PEN',3)");
$pdo->exec("INSERT INTO tbl_goods_receipt_detail(id,goods_receipt_id,product_id,item_code,unit_of_measure,quantity,base_inventory_value,base_unit_cost,document_inventory_value)
    VALUES(1,1,1,'A','NIU',2,20,10,20),(2,2,1,'A','NIU',2,30,15,10)");
$pdo->exec("INSERT INTO tbl_landed_cost(id,number,goods_receipt_id,provider_id,warehouse_id,cost_date,concept,allocation_method,currency,total_cost,created_by)
    VALUES(1,'C',2,1,1,'2020-02-12','Transporte','VALUE','PEN',4,1)");
$pdo->exec("INSERT INTO tbl_landed_cost_detail(landed_cost_id,goods_receipt_detail_id,product_id,quantity,base_value,allocation_factor,allocated_cost)
    VALUES(1,2,1,2,30,1,4)");
management_check($run('R19')['rows'][0]['variation']==70,'R19 costo anterior y flete');
$pdo->exec("UPDATE tbl_landed_cost SET status='Anulado'");
management_check($run('R19')['rows'][0]['variation']==50,'R19 reversión');
$pdo->exec('UPDATE tbl_goods_receipt SET valuation_exchange_rate=NULL WHERE id=2');
management_check($run('R19')['rows'][0]['variation']===null,'R19 sin tasa');
foreach ([1=>80,2=>15,3=>5,4=>120] as $id=>$amount) {
    $taxId=$id===4?'':(string)$id;
    $pdo->exec("INSERT INTO tbl_customer(client_id,ruc,business_name,trade_name,email,phone,cellphone,address,department_id,province_id,district_id,
        contact1_name,contact1_phone,contact2_name,contact2_phone,commission) VALUES({$id},'{$taxId}','PRIVADO','','','','','','','','','','','','',0)");
    $pdo->exec("INSERT INTO tbl_invoice(id,series,number,status,quotation_id,customer_id,ruc,name,address,reference,payment_days,date,delivery_date,currency,
        discount_rate,discount_value,total_sub,total_tax,total_net,seller_id,user_id)
        VALUES({$id},'QA','{$id}',1,0,{$id},'','PRIVADO','','',0,'2020-02-02','2020-02-02','PEN',0,0,{$amount},0,{$amount},1,1)");
    $pdo->exec("INSERT INTO tbl_invoice_detail(invoice_id,item_id,item_code,item_name,item_description,item_quantity,item_unit_price,item_discounted_total)
        VALUES({$id},1,'A','A','',1,{$amount},{$amount})");
    $pdo->exec("INSERT INTO tbl_sunat_document(source_type,source_id,sunat_type,series,number,status,idempotency_key,payload_sha256)
        VALUES('invoice',{$id},'01','QA','{$id}','accepted','key{$id}',REPEAT('a',64))");
}
$abc=$run('R24');
management_check(array_column($abc['rows'],'segment')===['A','B','C'] && $abc['kpis'][0]['value']==100 && !str_contains(json_encode($abc),'PRIVADO'),'R24 ABC');
management_check($run('R23')['rows'][0]['segment']==='Nuevo en el registro','R23 alta');
management_check($run('R23',['date_from'=>'2020-09-01','date_to'=>'2020-09-30'])['rows'][0]['segment']==='Inactivo','R23 inactividad');
$pdo->exec("INSERT INTO tbl_document_status_history(document_type,document_id,document_number,previous_status,new_status,action,comment,user_id,registration_date)
    VALUES('invoice',1,'QA','A','B','Cambio','PRIVADO',1,'2020-02-04'),('order',2,'QB','A','B','Cambio','PRIVADO',2,'2020-02-05')");
$summary=$run('R36',[],true);
foreach (['R19','R26','R27'] as $code) {
    $first=$run($code)['kpis'][0];
    $matches=array_filter($summary['rows'],static fn($row)=>$row['source']===$code && $row['unit']===$first['unit']);
    management_check(count($matches)===1 && reset($matches)['value']===$first['value'],'R36 '.$code);
}
$_SESSION['loggedInUser']=['ROLE_CODE'=>'qa','PERMISSIONS'=>['reports.view','sales.view','reports.audit.view']];
$history=$run('R34');
management_check(count($history['rows'])===1 && !isset($history['rows'][0]['actor_id']) && !str_contains(json_encode($history),'PRIVADO'),'R34 privacidad');
foreach (['R19','R23','R24','R26','R27','R36'] as $code) {
    try {$run($code);throw new RuntimeException('Acceso indebido '.$code);} catch (AppReportingPermissionException $expected) {}
}
try {$run('R33',['metric'=>'KPI-C02','purchase_currency'=>'PEN']);throw new RuntimeException('Serie sin permisos');} catch (AppReportingPermissionException $expected) {}
$_SESSION['loggedInUser']['PERMISSIONS'][]='dashboard.view';
$_SESSION['loggedInUser']['PERMISSIONS'][]='reports.export';
$restricted=$run('R36',[],true);
management_check(!array_intersect(['R08','R16','R17','R19','R26','R27','R35'],array_column($restricted['rows'],'source')),'R36 filtrado por perfil');
echo "PASS R19 R23 R24 R26 R27 R34 R36, reconciliación y permisos\n";
