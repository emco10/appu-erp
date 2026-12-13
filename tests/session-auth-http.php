<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';
if(!str_ends_with(DB,'_qa'))throw new RuntimeException('Use una base _qa.');
$base=getenv('APPU_QA_URL')?:'http://127.0.0.1:8769';if(!in_array(parse_url($base,PHP_URL_HOST),['localhost','127.0.0.1','::1'],true))throw new RuntimeException('Use loopback QA.');
$cookie='';$csrf='';$key='qa_auth_'.bin2hex(random_bytes(4));$employee=$role=$user=null;$incidentId=$incidentUpper=0;$flowIds=[];$failed=false;
$request=static function(string $path,?array $data=null,bool $withCsrf=true)use($base,&$cookie,&$csrf):array{
 $headers=['Cookie: '.$cookie,'X-Requested-With: XMLHttpRequest','Content-Type: application/x-www-form-urlencoded'];if($withCsrf)$headers[]='X-CSRF-Token: '.$csrf;
 $body=file_get_contents($base.$path,false,stream_context_create(['http'=>['method'=>$data===null?'GET':'POST','header'=>implode("\r\n",$headers),'content'=>$data===null?'':http_build_query($data),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]));
 if($body===false)throw new RuntimeException('No responde servidor QA.');$db='';foreach($http_response_header as $header){if(preg_match('/^Set-Cookie:\s*([^;]+)/i',$header,$match)&&!str_contains($header,'Max-Age=0')&&!str_ends_with($match[1],'=deleted'))$cookie=$match[1];if(preg_match('/^X-APPU-QA-Database:\s*(\S+)/i',$header,$match))$db=$match[1];}
 if($db!==DB)throw new RuntimeException('No coincide la identidad QA del servidor.');preg_match('/\s(\d{3})\s/',$http_response_header[0],$match);return[(int)($match[1]??0),json_decode($body,true),$body];
};
function authHttpAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
try{
 $pdo->prepare("INSERT INTO tbl_employee(name,last_name_1,last_name_2,address,id_doc_type,id_doc_number,civil_status,birth_date,job,admission_date,phone,email,study_level,study_career,active_status)VALUES('QA',?,'Sesión','QA','DNI',?,'Soltero','1990-01-01','QA',CURDATE(),'','','','',1)")->execute([$key,$key]);$employee=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO tbl_role(code,name,description)VALUES(?,?,?)')->execute([$key,'Perfil sesión QA','Temporal']);$role=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO tbl_role_permission(role_id,permission_id)SELECT ?,id FROM tbl_permission WHERE code=?')->execute([$role,'customers.view']);$pdo->prepare('INSERT INTO tbl_user(username,password,employee_id,role_id,active_status)VALUES(?,?,?,?,1)')->execute([$key,password_hash('Prueba#2026',PASSWORD_DEFAULT),$employee,$role]);$user=(int)$pdo->lastInsertId();
 $report = '/modules/reportes/consulta.php?report=R08';
 [$status, $body] = $request($report);
 authHttpAssert($status === 401 && is_array($body), 'Anonymous report did not return JSON 401.');
 [$status]=$request('/modules/gestion/configuracion.php');authHttpAssert($status===401,'El servidor no está usando autenticación real de sesión.');
 [$status,$login]=$request('/modules/login.php',['txtUsername'=>$key,'txtPassword'=>'Prueba#2026'],false);authHttpAssert($status===200&&($login['error']??true)===false,'Falló inicio de sesión QA.');
 [$status,,$html]=$request('/views/clientes/registro-cliente');authHttpAssert($status===200&&preg_match('/name="csrf-token" content="([^"]+)"/',$html,$match),'No accede a la consulta permitida.');$csrf=$match[1];
 [$status]=$request('/modules/clientes/consultar-cliente.php',['FILTER'=>'ALL'],false);authHttpAssert($status===419,'Una lectura POST sin CSRF no fue rechazada.');[$status]=$request('/modules/clientes/consultar-cliente.php',['FILTER'=>'ALL']);authHttpAssert($status===200,'No consulta con permiso y CSRF válido.');
 [$status] = $request($report);
 authHttpAssert($status === 403, 'Report exposed without base permission.');
 [$status] = $request('/views/productos/detalle-movimiento?record_id=1');
 authHttpAssert($status === 403, 'El detalle de inventario se expuso sin permiso.');
 [$status] = $request('/modules/reportes/consulta.php?report=R33');
 authHttpAssert($status === 403, 'KPI catalog exposed without reporting permission.');
 $grant = $pdo->prepare('INSERT INTO tbl_role_permission(role_id,permission_id) SELECT ?,id FROM tbl_permission WHERE code=?');
 $grant->execute([$role, 'dashboard.view']);
 [$status,,$restrictedHome]=$request('/views/home');
 authHttpAssert($status===200 && !str_contains($restrictedHome,'data-report="R32"') && !str_contains($restrictedHome,'dashboard-net-sales')
    && !str_contains($restrictedHome,'Saldo por cobrar'), 'Home exposed metrics without reporting permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'dashboard.view']);
 $grant->execute([$role, 'reports.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R32');
 authHttpAssert($status===403, 'Dashboard accepted reporting access without dashboard permission.');
 $grant->execute([$role, 'dashboard.view']);
 [$status,$emptyDashboard]=$request('/modules/reportes/consulta.php?report=R32');
 authHttpAssert($status===200 && ($emptyDashboard['rows']??null)===[], 'Dashboard exposed data without domain permissions.');
 [$status]=$request('/modules/reportes/consulta.php?report=R32&format=csv');
 authHttpAssert($status===403, 'Dashboard exported without export permission.');
 [$status,,$homeDashboard]=$request('/views/home?report=R01');
 authHttpAssert($status===200 && str_contains($homeDashboard,'data-report="R32"') && !str_contains($homeDashboard,'data-report="R01"'),
    'Home must use only the authorized executive dashboard.');
 $grant->execute([$role, 'inventory.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R13');
 authHttpAssert($status===403, 'R13 exposed inventory value without cost permission.');
 [$status,,$catalogWithoutCost]=$request('/views/reportes/analisis');
 authHttpAssert($status===200 && !str_contains($catalogWithoutCost,'report=R13'), 'R13 was visible without cost permission.');
 $grant->execute([$role,'reports.cost.view']);
 [$status,$valuation]=$request('/modules/reportes/consulta.php?report=R13&q=APPU-QA-NO-EXISTE');
 authHttpAssert($status===200 && ($valuation['meta']['state']??'')==='NO_DATA', 'R13 denied authorized inventory and cost access.');
 [$status]=$request('/modules/reportes/consulta.php?report=R13&format=csv');
 authHttpAssert($status===403, 'R13 exported without export permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.cost.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R35');
 authHttpAssert($status===403, 'R35 exposed the cross-domain analysis without sales access.');
 $grant->execute([$role, 'sales.view']);
 [$status,$crossWithoutPurchases]=$request('/modules/reportes/consulta.php?report=R35');
 authHttpAssert($status===200 && !array_filter($crossWithoutPurchases['rows'],static fn($row)=>$row['open_purchases']!==null
    || $row['uncertain_purchase_lines']!==null || isset($row['purchase_pending_raw']) || isset($row['purchases_view_path'])),
    'R35 denied access or exposed purchase quantities without purchases permission.');
 $grant->execute([$role, 'purchases.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R17');
 authHttpAssert($status===403, 'R17 exposed purchase amounts without cost permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R17&grain=provider');
 authHttpAssert($status===403, 'R17 exposed aggregated amounts without cost permission.');
 $grant->execute([$role,'reports.cost.view']);
 [$status,$purchaseInvoices]=$request('/modules/reportes/consulta.php?report=R17&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && ($purchaseInvoices['meta']['state']??'')==='NO_DATA', 'R17 denied authorized purchasing and cost access.');
 [$status,$purchaseLines]=$request('/modules/reportes/consulta.php?report=R17&date_from=1984-01-01&date_to=1984-01-31&grain=line&product_id=1');
 authHttpAssert($status===200 && ($purchaseLines['meta']['state']??'')==='NO_DATA', 'R17 denied authorized purchase-line access.');
 [$status]=$request('/modules/reportes/consulta.php?report=R17&format=csv');
 authHttpAssert($status===403, 'R17 exported without export permission.');
 [$status,$providers]=$request('/modules/reportes/consulta.php?report=R17&grain=provider&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && $providers['meta']['state']==='NO_DATA' && $providers['rows']===[], 'R17 denied authorized provider access.');
 foreach (['csv','xlsx','pdf'] as $format) {
     [$status]=$request('/modules/reportes/consulta.php?report=R17&grain=provider&format='.$format);
     authHttpAssert($status===403, 'R17 exported provider amounts without export permission.');
 }
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.cost.view']);
 [$status,$crossWithPurchases]=$request('/modules/reportes/consulta.php?report=R35');
 authHttpAssert($status===200 && !array_filter($crossWithPurchases['rows'],static fn($row)=>!isset($row['purchases_view_path'])),
    'R35 denied authorized purchase drilldown.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'purchases.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R35&format=csv');
 authHttpAssert($status===403, 'R35 exported without export permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'sales.view']);
 $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','QA dashboard','',1,0,'UND',1)")->execute([$key]);
 $dashboardProduct=(int)$pdo->lastInsertId();
 try {
 [$status,$inventoryDashboard]=$request('/modules/reportes/consulta.php?report=R32');
 authHttpAssert($status===200 && !array_filter($inventoryDashboard['rows'],static fn($row)=>$row['source']!=='R08' || $row['indicator']==='Inventario valorizado'),
    'Dashboard exposed another domain or restricted inventory costs.');
 $grant->execute([$role, 'reports.audit.view']);
 [$status,$inventoryAuditDashboard]=$request('/modules/reportes/consulta.php?report=R32');
 authHttpAssert($status===200 && !array_filter($inventoryAuditDashboard['rows'],static fn($row)=>$row['source']==='R31'
    && !str_contains($row['indicator_path']??'','rule=stock_total') && !str_contains($row['indicator_path']??'','rule=negative_stock')),
    'Dashboard exposed quality rules outside the authorized domain.');
 authHttpAssert((bool)array_filter($inventoryAuditDashboard['rows'],static fn($row)=>$row['source']==='R31'
    && str_contains($row['indicator_path']??'','rule=stock_total') && $row['value']>=1),
    'Dashboard did not expose an authorized quality exception.');
 } finally { $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$dashboardProduct]); }
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.audit.view']);
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'inventory.view']);
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'dashboard.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-I01');
 authHttpAssert($status===403, 'KPI series exposed inventory measurements without inventory permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V02');
 authHttpAssert($status===403, 'Quotation KPI series exposed sales measurements without sales permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V03');
 authHttpAssert($status===403, 'Response KPI series exposed sales measurements without sales permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V01&series_currency=PEN');
 authHttpAssert($status===403, 'Sales KPI series exposed amounts without sales permission.');
 [$status,,$kpiPageWithoutSales]=$request('/views/reportes/analisis?report=R33');
 authHttpAssert($status===200 && !str_contains($kpiPageWithoutSales,'value="KPI-V03"'), 'Response KPI option was visible without sales permission.');
 authHttpAssert(!str_contains($kpiPageWithoutSales,'name="series_currency"') && !str_contains($kpiPageWithoutSales,'value="KPI-V01"'), 'Sales KPI currency or option was visible without sales permission.');
 [$status,$kpiCatalog] = $request('/modules/reportes/consulta.php?report=R33');
 authHttpAssert($status === 200 && $kpiCatalog['meta']['total_rows']===0, 'KPI catalog exposed domain definitions without domain permission.');
 [$status] = $request($report);
 authHttpAssert($status === 403, 'Report exposed without inventory permission.');
 [$status] = $request('/views/reportes/analisis?report=R08');
 authHttpAssert($status === 403, 'Report page exposed without inventory permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R03');
 authHttpAssert($status === 403, 'R03 exposed sales data without sales permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R01');
 authHttpAssert($status === 403, 'R01 exposed sales data without sales permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R05');
 authHttpAssert($status === 403, 'R05 exposed channel sales without sales permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R07');
 authHttpAssert($status === 403, 'R07 exposed credit notes without sales permission.');
 [$status] = $request('/views/reportes/analisis?report=R07');
 authHttpAssert($status === 403, 'R07 page exposed credit notes without sales permission.');
 foreach (['registro-factura','registro-boleta'] as $originRoute) {
    [$status]=$request('/views/facturacion/'.$originRoute.'?record_id=1');
    authHttpAssert($status===403, 'Credit-note origin page exposed sales documents without sales permission.');
 }
 [$status] = $request('/modules/reportes/consulta.php?report=R16');
 authHttpAssert($status === 403, 'R16 exposed purchasing data without purchasing permission.');
 [$status] = $request('/views/reportes/analisis?report=R16');
 authHttpAssert($status === 403, 'R16 page exposed purchasing data without permission.');
 $grant->execute([$role, 'purchases.view']);
 [$status,$purchaseReport] = $request('/modules/reportes/consulta.php?report=R16');
 authHttpAssert($status === 200 && !in_array('pending_value',array_column($purchaseReport['columns'],'key'),true)
    && !array_filter($purchaseReport['rows'],static fn($row)=>array_key_exists('pending_value',$row)||array_key_exists('line_base',$row)||array_key_exists('currency',$row)),
    'R16 denied purchasing access or exposed costs without cost permission.');
 $grant->execute([$role,'reports.cost.view']);
 [$status,$costReport] = $request('/modules/reportes/consulta.php?report=R16');
 authHttpAssert($status === 200 && in_array('pending_value',array_column($costReport['columns'],'key'),true), 'R16 denied authorized cost coverage.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.cost.view']);
 [$status] = $request('/modules/reportes/consulta.php?report=R16&format=csv');
 authHttpAssert($status === 403, 'R16 exported without export permission.');
 $grant->execute([$role,'reports.export']);
 [$status,,$purchaseCsv] = $request('/modules/reportes/consulta.php?report=R16&format=csv');
 authHttpAssert($status === 200 && !str_contains($purchaseCsv,'Importe pendiente sin IGV') && !str_contains($purchaseCsv,'Moneda original'),
    'R16 exported cost fields without cost permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.export']);
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'purchases.view']);
 $grant->execute([$role, 'sales.view']);
 [$status,$channels]=$request('/modules/reportes/consulta.php?report=R05&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && $channels['meta']['state']==='NO_DATA', 'Authorized sales profile could not consult channel sales.');
 [$status]=$request('/modules/reportes/consulta.php?report=R05&format=csv');
 authHttpAssert($status===403, 'R05 exported without export permission.');
 [$status,$notes]=$request('/modules/reportes/consulta.php?report=R07&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && $notes['meta']['state']==='NO_DATA'
    && !in_array('physical_evidence',array_column($notes['columns'],'key'),true),
    'Authorized sales profile could not consult credit notes or saw inventory evidence without permission.');
 [$status,$filteredNotes]=$request('/modules/reportes/consulta.php?report=R07&date_from=1984-01-01&date_to=1984-01-31&product_id=1');
 authHttpAssert($status===200 && $filteredNotes['meta']['state']==='NO_DATA'
    && !in_array('physical_evidence',array_column($filteredNotes['columns'],'key'),true),
    'R07 product filter denied sales access or exposed inventory evidence.');
 [$status,$reasonNotes]=$request('/modules/reportes/consulta.php?report=R07&date_from=1984-01-01&date_to=1984-01-31&reason_scope=missing');
 authHttpAssert($status===200 && $reasonNotes['meta']['state']==='NO_DATA', 'R07 reason filter denied authorized sales access.');
 [$status]=$request('/modules/reportes/consulta.php?report=R07&format=csv');
 authHttpAssert($status===403, 'R07 exported without export permission.');
 $grant->execute([$role,'reports.export']);
 [$status,,$creditCsv]=$request('/modules/reportes/consulta.php?report=R07&date_from=1984-01-01&date_to=1984-01-31&format=csv');
 authHttpAssert($status===200 && !str_contains($creditCsv,'Evidencia de devolución'), 'R07 exported inventory evidence without inventory permission.');
 [$status,,$creditLineCsv]=$request('/modules/reportes/consulta.php?report=R07&date_from=1984-01-01&date_to=1984-01-31&grain=line&format=csv');
 authHttpAssert($status===200 && str_contains($creditLineCsv,'Código registrado') && !str_contains($creditLineCsv,'Evidencia de devolución'),
    'R07 line export denied sales access or exposed inventory evidence.');
 $grant->execute([$role,'inventory.view']);
 [$status,,$creditInventoryCsv]=$request('/modules/reportes/consulta.php?report=R07&date_from=1984-01-01&date_to=1984-01-31&format=csv');
 authHttpAssert($status===200 && str_contains($creditInventoryCsv,'Evidencia de devolución'), 'R07 failed to export evidence with inventory permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code IN (?,?)')->execute([$role,'reports.export','inventory.view']);
 [$status,$quoteSeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V02&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && count($quoteSeries['rows'])===1, 'Authorized sales profile could not consult quotation KPI series.');
 [$status,$responseSeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V03&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && count($responseSeries['rows'])===1 && $responseSeries['rows'][0]['value']===null, 'Authorized sales profile could not consult empty response KPI series.');
 [$status,$salesSeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V01&series_currency=PEN&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && count($salesSeries['rows'])===1 && $salesSeries['rows'][0]['value']===null, 'Authorized sales profile could not consult empty sales series.');
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-V03&format=csv');
 authHttpAssert($status===403, 'Response KPI series exported without export permission.');
 [$status,$kpiCatalog] = $request('/modules/reportes/consulta.php?report=R33');
 $kpiIds=array_column($kpiCatalog['rows'],'id');
 authHttpAssert($status===200 && in_array('KPI-V01',$kpiIds,true) && in_array('KPI-V02',$kpiIds,true) && !in_array('KPI-V04',$kpiIds,true) && !in_array('KPI-I01',$kpiIds,true) && !in_array('KPI-G02',$kpiIds,true), 'KPI catalog failed to enforce domain and combined permissions.');
 [$status] = $request('/modules/reportes/consulta.php?report=R33&format=csv');
 authHttpAssert($status===403, 'KPI methodology exported without permission.');
 [$status,$salesReport] = $request('/modules/reportes/consulta.php?report=R03');
 authHttpAssert($status === 200 && !in_array('available',array_column($salesReport['columns'],'key'),true),
    'R03 failed or exposed warehouse availability without inventory permission.');
 [$status,$salesNet] = $request('/modules/reportes/consulta.php?report=R01');
 authHttpAssert($status === 200 && !array_filter($salesNet['rows']??[],static fn($row)=>array_key_exists('warehouse_id',$row)), 'R01 denied sales access or exposed warehouse identifiers.');
 [$status] = $request('/modules/reportes/consulta.php?report=R01&warehouse_id=1');
 authHttpAssert($status === 403, 'R01 accepted a warehouse filter without inventory permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R04');
 authHttpAssert($status===200, 'R04 denied an authorized sales reader.');
 [$status]=$request('/modules/ventas/solicitudes-comerciales.php');
 authHttpAssert($status===200, 'Sales cycle list denied an authorized reader.');
 $cycleInput=['action'=>'create','request_key'=>$key.'_cycle','received_at'=>'invalid','external_reference'=>'','customer_id'=>''];
 [$status]=$request('/modules/ventas/solicitudes-comerciales.php',$cycleInput,false);
 authHttpAssert($status===419, 'Sales cycle write accepted missing CSRF.');
 [$status]=$request('/modules/ventas/solicitudes-comerciales.php',$cycleInput);
 authHttpAssert($status===403, 'Sales reader could mutate sales cycle.');
 $grant->execute([$role,'sales.manage']);
 [$status]=$request('/modules/ventas/solicitudes-comerciales.php',$cycleInput);
 authHttpAssert($status===422, 'Sales manager did not reach validated sales cycle write.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'sales.manage']);
 [$status] = $request('/modules/reportes/consulta.php?report=R21');
 authHttpAssert($status === 403, 'R21 exposed logistics references without logistics permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R20');
 authHttpAssert($status === 403, 'R20 exposed logistics data without logistics permission.');
 [$status] = $request('/modules/logistica/recepciones-cliente.php?guide_id=1');
 authHttpAssert($status === 403, 'Receipt confirmation exposed logistics data without permission.');
 [$status] = $request('/modules/logistica/recepciones-cliente.php',['action'=>'create'],false);
 authHttpAssert($status === 419, 'Receipt confirmation accepted a write without CSRF.');
 [$status] = $request('/modules/logistica/recepciones-cliente.php',['action'=>'create']);
 authHttpAssert($status === 403, 'Receipt confirmation accepted a write without logistics manage permission.');
 [$status] = $request('/views/reportes/analisis?report=R21');
 authHttpAssert($status === 403, 'R21 page exposed without logistics permission (status '.$status.').');
 $grant->execute([$role, 'logistics.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-L02');
 authHttpAssert($status===403, 'Incident KPI exposed data without audit permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-G01');
 authHttpAssert($status===403, 'Traceability KPI exposed data without audit permission.');
 [$status,,$kpiPage]=$request('/views/reportes/analisis?report=R33');
 authHttpAssert($status===200 && !str_contains($kpiPage,'value="KPI-L02"'), 'Incident series option was visible without both permissions.');
 [$status] = $request('/modules/logistica/incidencias.php?id=2147483647');
 authHttpAssert($status === 403, 'Las incidencias requieren permiso de auditoría además de logística.');
 [$status] = $request('/views/logistica/incidencias');
 authHttpAssert($status === 403, 'La pantalla de incidencias requiere auditoría además de logística.');
 [$status] = $request('/modules/logistica/incidencias.php',['action'=>'create'],false);
 authHttpAssert($status === 419, 'La incidencia aceptó una escritura sin CSRF.');
 [$status] = $request('/modules/logistica/incidencias.php',['action'=>'create']);
 authHttpAssert($status === 403, 'El perfil de consulta pudo registrar una incidencia.');
 $grant->execute([$role, 'reports.audit.view']);
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-G02&series_rule=stock_total');
 authHttpAssert($status===403, 'Quality history exposed inventory without permission.');
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-G02&series_rule=line_integrity');
 authHttpAssert($status===403, 'Quality history exposed a multi-domain rule with incomplete scope.');
 [$status,,$qualityOptions]=$request('/views/reportes/analisis?report=R33');
 authHttpAssert($status===200 && !str_contains($qualityOptions,'value="stock_total"') && !str_contains($qualityOptions,'value="line_integrity"'), 'Unauthorized quality rules appeared in the selector.');
 [$status,$qualitySeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-G02&series_rule=customer_required&date_from=1901-01-01&date_to=1901-01-05');
 authHttpAssert($status===200 && $qualitySeries['meta']['state']==='NO_DATA', 'Authorized customer quality history was denied.');
 [$status,$traceSeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-G01&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && count($traceSeries['rows'])===1, 'Authorized traceability KPI was denied.');
 foreach (['sales.view','logistics.view'] as $domainPermission) $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,$domainPermission]);
 [$status]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-G01');
 authHttpAssert($status===403, 'Traceability KPI allowed access without any document domain.');
 [$status,,$noTraceOption]=$request('/views/reportes/analisis?report=R33');
 authHttpAssert($status===200 && !str_contains($noTraceOption,'value="KPI-G01"'), 'Traceability KPI option appeared without a document domain.');
 foreach (['sales.view','logistics.view'] as $domainPermission) $grant->execute([$role,$domainPermission]);
 [$status,,$kpiPage]=$request('/views/reportes/analisis?report=R33');
 authHttpAssert($status===200 && str_contains($kpiPage,'value="KPI-L02"'), 'Incident series option was hidden from an authorized profile.');
 [$status] = $request('/modules/logistica/incidencias.php?id=2147483647');
 authHttpAssert($status === 404, 'La consulta de incidencias no respetó los permisos de lectura.');
 [$status,,$incidentView] = $request('/views/logistica/incidencias');
 authHttpAssert($status === 200 && !str_contains($incidentView,'id="incident-create"'), 'La lectura no debe mostrar formularios de modificación.');
 [$status] = $request('/modules/reportes/consulta.php?report=R22');
 authHttpAssert($status === 200, 'R22 no aceptó los permisos de reporte, logística y auditoría.');
 [$status] = $request('/modules/reportes/consulta.php?report=R22&format=csv');
 authHttpAssert($status === 403, 'R22 exportó sin el permiso correspondiente.');
 foreach (['xlsx', 'pdf'] as $format) {
    [$status] = $request('/modules/reportes/consulta.php?report=R22&format=' . $format);
    authHttpAssert($status === 403, 'R22 exportó ' . strtoupper($format) . ' sin el permiso correspondiente.');
 }
 $pdo->prepare("INSERT INTO tbl_process_incident(process_code,stage_code,type_code,symptom,occurred_at,document_type,document_id,severity,created_by,responsible_id) VALUES('VENTAS','ORDEN','RETRASO','QA referencia','2000-01-01 12:00:00','sales_order',2147482801,'LOW',?,?)")->execute([$user,$user]);
 $incidentId=(int)$pdo->lastInsertId();
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'sales.view']);
 [$status] = $request('/modules/logistica/incidencias.php?id='.$incidentId);
 authHttpAssert($status === 403, 'Una incidencia vinculada expuso un documento sin permiso.');
 $scopedReport='/modules/reportes/consulta.php?report=R22&date_from=2000-01-01&date_to=2000-01-01';
 [$status,$incidentReport] = $request($scopedReport);
 authHttpAssert($status === 200 && !in_array($incidentId,array_map('intval',array_column($incidentReport['rows'],'id')),true), 'El reporte expuso una incidencia de otro dominio.');
 $pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,note,previous_data,new_data,actor_id) VALUES(?,2,'REFERENCE_CHANGED','OPEN','OPEN','Referencia sensible',?,?,?)")
    ->execute([$incidentId,json_encode(['document_type'=>'sales_order','document_id'=>2147482801]),json_encode(['document_type'=>null,'document_id'=>null]),$user]);
 $pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,previous_data,new_data,actor_id) VALUES(?,3,'COST_CHANGED','OPEN','OPEN',?,?,?)")
    ->execute([$incidentId,json_encode(['amount'=>null,'currency'=>null]),json_encode(['amount'=>'12.34','currency'=>'USD']),$user]);
 $pdo->prepare("UPDATE tbl_process_incident SET document_type=NULL,document_id=NULL,rework_cost=12.34,rework_currency='USD',revision=3 WHERE id=?")->execute([$incidentId]);
 [$status,$redactedIncident]=$request('/modules/logistica/incidencias.php?id='.$incidentId);
 $event=$redactedIncident['events'][0]??[];
 authHttpAssert($status===200 && !empty($event['reference_redacted']) && $event['previous_data']===null && $event['new_data']===null && $event['note']==='', 'El historial expuso una referencia cuyo permiso fue revocado.');
 $costEvent=$redactedIncident['events'][1]??[];
 authHttpAssert(!isset($redactedIncident['incident']['rework_cost']) && !empty($costEvent['cost_redacted']) && $costEvent['new_data']===null, 'El detalle o historial expuso costos sin permiso.');
 $pdo->prepare("UPDATE tbl_process_incident SET document_type='sales_order',document_id=2147482801 WHERE id=?")->execute([$incidentId]);
 $pdo->prepare("UPDATE tbl_process_incident SET status='RESOLVED',resolved_at='2000-01-01 13:00:00' WHERE id=?")->execute([$incidentId]);
 [$status,$scopedSeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-L02&date_from=2000-01-01&date_to=2000-01-01');
 authHttpAssert($status===200 && ($scopedSeries['rows'][0]['sample_size']??-1)===0, 'Incident KPI included a document outside the authorized domain.');
 $pdo->prepare("UPDATE tbl_process_incident SET status='OPEN',resolved_at=NULL WHERE id=?")->execute([$incidentId]);
 $grant->execute([$role,'reports.cost.view']);
 [$status,$scopedCosts]=$request($scopedReport.'&cost_currency=USD');
 authHttpAssert($status===200 && !in_array($incidentId,array_map('intval',array_column($scopedCosts['rows'],'id')),true) && (int)$scopedCosts['meta']['total_rows']===0, 'La agregacion de costos incluyo un documento fuera del dominio autorizado.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.cost.view']);
 $grant->execute([$role,'logistics.manage']);$grant->execute([$role,'reports.audit.manage']);
 [$status]=$request('/modules/logistica/incidencias.php',['action'=>'reference','request_key'=>$key.'_reference','id'=>$incidentId,'revision'=>3,'document_type'=>'','document_id'=>'','reason'=>'Retiro no permitido']);
 authHttpAssert($status===403, 'La corrección permitió modificar una referencia anterior sin acceso.');
 [$status]=$request('/modules/logistica/incidencias.php',['action'=>'cost','request_key'=>$key.'_cost','id'=>$incidentId,'revision'=>3,'amount'=>'12.34','currency'=>'USD']);
 authHttpAssert($status===403, 'Se modificó un costo sin el permiso de costos.');
 [$status,$users] = $request('/modules/logistica/incidencias.php?mode=assignees&q='.rawurlencode($key));
 authHttpAssert($status === 200 && in_array($user,array_map('intval',array_column($users['users'],'id')),true), 'La búsqueda autorizada no encontró el usuario activo.');
 [$status] = $request('/modules/logistica/incidencias.php?mode=assignees&q=x');
 authHttpAssert($status === 422, 'La búsqueda aceptó una consulta demasiado corta.');
 [$status] = $request('/modules/logistica/incidencias.php?mode=documents&type=sales_order&q=qa');
 authHttpAssert($status === 403, 'El buscador expuso documentos de ventas sin permiso.');
 $incidentCreate=['action'=>'create','request_key'=>$key.'_incident_create','process'=>'VENTAS','stage'=>'ORDEN','type'=>'RETRASO','symptom'=>'Incidencia QA','occurred_at'=>'2000-01-01 12:00:00','severity'=>'LOW','document_type'=>'sales_order','document_id'=>2147482801];
 [$status] = $request('/modules/logistica/incidencias.php',$incidentCreate);
 authHttpAssert($status === 403, 'Se vinculó un documento sin permiso del dominio.');
 foreach (['logistics.manage','reports.audit.manage'] as $permission) $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,$permission]);
 $grant->execute([$role,'sales.view']);
 [$status,$incidentDetail] = $request('/modules/logistica/incidencias.php?id='.$incidentId);
 authHttpAssert($status === 200 && $incidentDetail['incident']['responsible_name']===null, 'La consulta mostró un nombre no autorizado o negó el documento permitido.');
 [$status,$incidentReport] = $request($scopedReport);
 authHttpAssert($status === 200 && in_array($incidentId,array_map('intval',array_column($incidentReport['rows'],'id')),true), 'El reporte ocultó una referencia autorizada.');
 authHttpAssert(!in_array('rework_cost',array_column($incidentReport['columns'],'key'),true) && !in_array('rework_currency',array_column($incidentReport['columns'],'key'),true), 'El reporte expuso columnas de costos sin permiso.');
 authHttpAssert(!in_array('Cobertura de costo declarado',array_column($incidentReport['kpis'],'label'),true), 'Se revelo cobertura de costos sin permiso.');
 [$status]=$request($scopedReport.'&cost_coverage=measured');authHttpAssert($status===403,'El filtro de costo permitio inferencia sin permiso.');
 [$status]=$request($scopedReport.'&cost_currency=USD');authHttpAssert($status===403,'El filtro de moneda permitio inferencia sin permiso.');
 $grant->execute([$role,'reports.cost.view']);
 [$status,$costReport]=$request($scopedReport.'&cost_currency=USD');
 $costKpis=array_values(array_filter($costReport['kpis']??[],static fn($k)=>str_starts_with($k['label'],'Costo de reproceso declarado (')));
 authHttpAssert($status===200 && count($costKpis)===1 && (string)$costKpis[0]['value']==='12.34' && $costKpis[0]['unit']==='USD','El perfil autorizado no consulta el costo correcto.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.cost.view']);
 $grant->execute([$role,'reports.export']);
 [$status,,$kpiCsv]=$request('/modules/reportes/consulta.php?report=R33&format=csv');
 authHttpAssert($status===200 && str_contains($kpiCsv,'KPI-V01') && !str_contains($kpiCsv,'KPI-I01'), 'La exportación de fichas no respetó los dominios autorizados.');
 [$status,,$incidentCsv]=$request($scopedReport.'&format=csv');
 authHttpAssert($status===200 && !str_contains($incidentCsv,'12.34') && !str_contains($incidentCsv,'Costo de reproceso'), 'El CSV expuso costos sin permiso o no respondio correctamente.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.export']);
 $pdo->prepare("INSERT INTO tbl_process_incident(process_code,stage_code,type_code,symptom,occurred_at,document_type,document_id,severity,created_by) VALUES('VENTAS','ORDEN','RETRASO','QA tipo desconocido','2000-01-01 12:00:00','SALES_ORDER',2147482801,'LOW',?)")->execute([$user]);
 $incidentUpper=(int)$pdo->lastInsertId();
 [$status,$incidentReport] = $request($scopedReport);
 authHttpAssert($status === 200 && !in_array($incidentUpper,array_map('intval',array_column($incidentReport['rows'],'id')),true), 'La intercalación amplió el acceso a un tipo documental desconocido.');
 [$status] = $request('/modules/logistica/incidencias.php',['action'=>'create']);
 authHttpAssert($status === 403, 'La lectura de auditoría permitió modificar incidencias.');
 [$status] = $request('/modules/logistica/incidencias.php?mode=assignees&q=qa');
 authHttpAssert($status === 403, 'El buscador de responsables expuso usuarios a un perfil de solo lectura.');
 [$status] = $request('/modules/logistica/incidencias.php?mode=documents&type=sales_order&q=qa');
 authHttpAssert($status === 403, 'El buscador documental permitió acceso sin permisos de gestión.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.audit.view']);
 [$status] = $request('/modules/logistica/recepciones-cliente.php',['action'=>'create']);
 authHttpAssert($status === 403, 'A logistics reader could create a receipt confirmation.');
 [$status] = $request('/modules/reportes/consulta.php?report=R21');
 authHttpAssert($status === 200, 'R21 failed with sales, logistics and reporting permissions.');
 [$status] = $request('/modules/reportes/consulta.php?report=R20');
 authHttpAssert($status === 200, 'R20 failed with sales, logistics and reporting permissions.');
 [$status] = $request('/modules/reportes/consulta.php?report=R20&format=csv');
 authHttpAssert($status === 403, 'R20 exported without export permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R21&format=csv');
 authHttpAssert($status === 403, 'R21 exported without export permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'logistics.view']);
 [$status] = $request('/modules/reportes/consulta.php?report=R01&format=csv');
 authHttpAssert($status === 403, 'R01 exported without export permission.');
 [$status] = $request('/modules/reportes/consulta.php?report=R03&format=csv');
 authHttpAssert($status === 403, 'R03 exported without export permission.');
 $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'sales.view']);
 $grant->execute([$role, 'inventory.view']);
 $qaProduct=(int)$pdo->query('SELECT id FROM tbl_product ORDER BY id LIMIT 1')->fetchColumn();
 $qaWarehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
 $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,source_type,source_id,user_id) VALUES(8,?,?,0,73.4321,'QA detalle','credit_return_value_fix',2147482000,?)")->execute([$qaProduct,$qaWarehouse,$user]);
 $qaMovement=(int)$pdo->lastInsertId();
 try {
   [$status,,$detailWithoutCost]=$request('/views/productos/detalle-movimiento?record_id='.$qaMovement);
   authHttpAssert($status===200 && !str_contains($detailWithoutCost,'73.4321') && !str_contains($detailWithoutCost,'registro-nota-credito?record_id='), 'Detalle expuso costo o documento sin permiso.');
   $grant->execute([$role,'reports.cost.view']);
   [$status,,$detailWithCost]=$request('/views/productos/detalle-movimiento?record_id='.$qaMovement);
   authHttpAssert($status===200 && str_contains($detailWithCost,'73.4321'), 'Detalle ocultó costo a perfil autorizado.');
   $pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'reports.cost.view']);
 } finally { $pdo->prepare('DELETE FROM tbl_warehouse_movement WHERE id=?')->execute([$qaMovement]); }
 [$status,$inventorySeries]=$request('/modules/reportes/consulta.php?report=R33&metric=KPI-I01&date_from=1984-01-01&date_to=1984-01-31');
 authHttpAssert($status===200 && count($inventorySeries['rows'])===1, 'KPI series denied authorized inventory profile.');
 [$status] = $request('/modules/inventory/counts.php',['action'=>'create','warehouse_id'=>1]);
 authHttpAssert($status === 403, 'Read-only inventory profile can create a physical count.');
 [$status] = $request('/modules/inventory/demand-observation.php',['action'=>'cancel','id'=>1,'reason'=>'Prueba QA'],false);
 authHttpAssert($status === 419, 'Demand cancellation accepted a request without CSRF.');
 [$status] = $request('/modules/inventory/demand-observation.php',['action'=>'cancel','id'=>1,'reason'=>'Prueba QA']);
 authHttpAssert($status === 403, 'Read-only inventory profile can cancel demand.');

 [$status] = $request('/modules/reportes/consulta.php?report=R31');
 authHttpAssert($status === 403, 'R31 exposed quality data without audit permission.');
 $qualityWrite = '/modules/reportes/seguimiento-calidad.php';
 [$status] = $request($qualityWrite,['action'=>'capture','rule'=>'stock_total'],false);
 authHttpAssert($status === 419, 'R31 write accepted a request without CSRF.');
 [$status] = $request($qualityWrite,['action'=>'capture','rule'=>'stock_total']);
 authHttpAssert($status === 403, 'R31 write accepted a profile without audit permission.');
 [$status, , $inventoryReport] = $request('/views/reportes/analisis?report=R08');
 authHttpAssert($status === 200 && !str_contains($inventoryReport, 'id="m_r31_quality_report"'),
    'R31 menu item is visible without audit permission.');
 [$status, $body] = $request($report);
 authHttpAssert($status === 200 && !in_array('inventory_value', array_column($body['columns'], 'key'), true)
    && $body['meta']['currency'] === null, 'Report leaked cost without permission.');
 [$status] = $request($report.'&format=csv');
 authHttpAssert($status === 403, 'Report exported without export permission.');
 $kardex = '/modules/reportes/consulta.php?report=R09';
 [$status, $body] = $request($kardex);
 authHttpAssert($status === 200 && !array_intersect(['unit_cost', 'value_delta', 'user_id'], array_column($body['columns'], 'key')),
    'Kardex leaked actor or historical cost without permission.');
 [$status] = $request($kardex.'&user_id=1');
 authHttpAssert($status === 403, 'Kardex allowed actor lookup without audit permission.');
 [$status]=$request('/modules/cotizaciones/consultar-documento.php?id=0');
 authHttpAssert($status===403,'La oferta está accesible sin permiso de ventas.');
 [$status]=$request('/modules/reportes/consulta.php?report=R02');
 authHttpAssert($status===403,'R02 está accesible sin permiso de ventas.');
 $pdo->prepare('INSERT INTO tbl_role_permission(role_id,permission_id)SELECT ?,id FROM tbl_permission WHERE code=?')->execute([$role,'sales.view']);
 [$status]=$request('/modules/cotizaciones/consultar-documento.php?id=0');
 authHttpAssert($status===422,'El permiso de consulta no llegó a la validación de la oferta.');
 [$status]=$request('/modules/reportes/consulta.php?report=R02');
 authHttpAssert($status===200,'R02 no admite el permiso de ventas y reportes.');
 [$status]=$request('/modules/reportes/consulta.php?report=R02&format=csv');
 authHttpAssert($status===403,'R02 permite exportar sin permiso.');
 foreach (['xlsx', 'pdf'] as $format) {
    [$status]=$request('/modules/reportes/consulta.php?report=R02&format=' . $format);
    authHttpAssert($status===403,'R02 permite exportar ' . strtoupper($format) . ' sin permiso.');
 }
 $edge = $pdo->prepare("INSERT INTO tbl_document_flow(source_type,source_id,target_type,target_id,relationship_type,created_by,registration_date)
    VALUES('sales_order',2147482801,?,2147482802,?,?,'2041-03-02')");
 foreach (['invoice','remission_guide'] as $target) {
     $edge->execute([$target,$key,$user]);
     $flowIds[] = (int)$pdo->lastInsertId();
 }
 $trace = '/modules/reportes/consulta.php?report=R30&date_from=2041-03-02&date_to=2041-03-02&q='.$key;
 [$status,$body] = $request($trace);
 authHttpAssert($status === 200 && $body['meta']['total_rows'] === 1 && $body['rows'][0]['target_type'] === 'invoice'
    && !isset($body['rows'][0]['created_by']), 'R30 exposed a restricted endpoint or actor.');
 [$status,$body] = $request('/modules/reportes/flujo-documental.php');
 $newLinks = array_values(array_filter($body['flows'], static fn ($row) => $row['relationship_type'] === $key));
 authHttpAssert($status === 200 && count($newLinks) === 1 && $newLinks[0]['target_type'] === 'invoice'
    && $newLinks[0]['created_by'] === null, 'Legacy document flow exposed a restricted endpoint or actor.');
 [$status] = $request($trace.'&format=csv');
 authHttpAssert($status === 403, 'R30 exported without export permission.');
 [$status]=$request('/modules/cotizaciones/insert-update-cotizacion.php',[]);
 authHttpAssert($status===403,'El permiso de consulta permitió guardar una oferta.');
 [$status]=$request('/modules/cotizaciones/anular-cotizacion.php',[]);
 authHttpAssert($status===403,'El permiso de consulta permitió anular una oferta.');
 [$status]=$request('/modules/gestion/configuracion.php');authHttpAssert($status===403,'El perfil accede a Gestión sin permiso.');$pdo->prepare('INSERT INTO tbl_role_permission(role_id,permission_id)SELECT ?,id FROM tbl_permission WHERE code=?')->execute([$role,'management.view']);
 [$status]=$request('/modules/gestion/configuracion.php');authHttpAssert($status===200,'Los permisos nuevos no se aplican a la sesión abierta.');$pdo->prepare('DELETE assignment FROM tbl_role_permission assignment JOIN tbl_permission permission ON permission.id=assignment.permission_id WHERE assignment.role_id=? AND permission.code=?')->execute([$role,'management.view']);
 [$status]=$request('/modules/gestion/configuracion.php');authHttpAssert($status===403,'El permiso revocado sigue activo en la sesión.');$pdo->prepare('UPDATE tbl_user SET active_status=0 WHERE id=?')->execute([$user]);[$status]=$request('/modules/clientes/consultar-cliente.php',['FILTER'=>'ALL']);authHttpAssert($status===401,'La sesión del usuario desactivado mantiene acceso.');
 echo "PASS HTTP real login CSRF live permission grant/revoke and inactive session invalidation\n";
}catch(Throwable $error){fwrite(STDERR,'FAIL session auth HTTP: '.$error->getMessage().PHP_EOL);$failed=true;}
finally{foreach($flowIds as $flowId)$pdo->prepare('DELETE FROM tbl_document_flow WHERE id=?')->execute([$flowId]);foreach([$incidentId,$incidentUpper] as $caseId)if($caseId){$pdo->prepare('DELETE FROM tbl_process_incident_event WHERE incident_id=?')->execute([$caseId]);$pdo->prepare('DELETE FROM tbl_process_incident WHERE id=?')->execute([$caseId]);}if($user)$pdo->prepare('DELETE FROM tbl_user WHERE id=?')->execute([$user]);if($employee)$pdo->prepare('DELETE FROM tbl_employee WHERE id=?')->execute([$employee]);if($role){$pdo->prepare('DELETE FROM tbl_role_permission WHERE role_id=?')->execute([$role]);$pdo->prepare('DELETE FROM tbl_role WHERE id=?')->execute([$role]);}}
exit($failed?1:0);
