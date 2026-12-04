<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (DB !== 'db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
$http = new AppQaHttpClient(getenv('APPU_QA_URL') ?: 'http://127.0.0.1:8765',DB);
$key = 'INCIDENTQA_'.bin2hex(random_bytes(12)); $id = $linkedId = $orderId = 0;
$base = '/modules/logistica/incidencias.php';
$input = ['action'=>'create','request_key'=>$key,'process'=>'LOGISTICA','stage'=>'ENTREGA','type'=>'RETRASO','symptom'=>'Entrega <img src=x onerror=alert(1)> en QA','occurred_at'=>'2000-01-01 12:00:00','severity'=>'MEDIUM'];
try {
    [$status,$body]=$http->request($base,$input);
    if ($status!==200 || !($id=(int)($body['incident_id']??0))) throw new RuntimeException('Falló el alta de incidencia.');
    [$status,$body]=$http->request($base,$input);
    if ($status!==200 || (int)$body['incident_id']!==$id) throw new RuntimeException('El reintento no fue idempotente.');
    $changed=$input; $changed['symptom']='Una solicitud distinta';
    [$status]=$http->request($base,$changed);
    if ($status!==409) throw new RuntimeException('Se aceptó reutilizar la clave con otros datos.');
    $update=['action'=>'investigation','request_key'=>$key.'_update','id'=>$id,'revision'=>1,'suspected_cause'=>'Demora de transporte','confirmed_cause'=>'','corrective_action'=>'Reprogramación','evidence_description'=>'Revisión del registro','rework_minutes'=>'0'];
    [$status]=$http->request($base,$update);
    if ($status!==200) throw new RuntimeException('Falló la investigación.');
    [$status,$body,,$headers]=$http->request($base.'?id='.$id);
    $headerText=strtolower(implode("\n",$headers));
    if ($status!==200 || (int)$body['incident']['revision']!==2 || (int)$body['incident']['rework_minutes']!==0 || count($body['events'])!==2 || $body['incident']['symptom']!==$input['symptom'] || !str_contains($headerText,'content-type: application/json') || !str_contains($headerText,'x-content-type-options: nosniff')) throw new RuntimeException('La consulta no conserva la investigación o los límites JSON.');
    $report='/modules/reportes/consulta.php?report=R22&date_from=2000-01-01&date_to=2000-01-01&process_code=LOGISTICA&type_code=RETRASO';
    [$status,$reportBody]=$http->request($report);
    $matches=array_values(array_filter($reportBody['rows']??[],static fn($row)=>(int)$row['id']===$id));
    if ($status!==200 || count($matches)!==1 || isset($matches[0]['symptom']) || isset($matches[0]['suspected_cause'])) throw new RuntimeException('R22 no respeta el alcance o expone detalles.');
    [$status,,$csv]=$http->request($report.'&format=csv');
    if ($status!==200 || str_contains($csv,'onerror=alert') || str_contains($csv,'Demora de transporte')) throw new RuntimeException('R22 exportó información sensible.');
    $user=(int)$pdo->query('SELECT u.id FROM tbl_user u JOIN tbl_employee e ON e.id=u.employee_id WHERE u.active_status=1 AND e.active_status=1 ORDER BY u.id LIMIT 1')->fetchColumn();
    if (!$user) throw new RuntimeException('Falta un usuario activo para QA.');
    $assignment=['action'=>'assignment','request_key'=>$key.'_assign','id'=>$id,'revision'=>2,'responsible_id'=>$user];
    [$status]=$http->request($base,$assignment);
    if ($status!==200) throw new RuntimeException('No se pudo asignar al responsable.');
    [$status]=$http->request($base,$assignment);
    if ($status!==200) throw new RuntimeException('El reintento de asignación no fue idempotente.');
    [$status,$body]=$http->request($base.'?id='.$id);
    if ($status!==200 || (int)$body['incident']['responsible_id']!==$user || empty($body['incident']['responsible_name']) || (int)$body['incident']['revision']!==3 || count($body['events'])!==3) throw new RuntimeException('La asignación no conservó su historia o identidad autorizada.');
    [$status,$reportBody]=$http->request($report);
    $match=array_values(array_filter($reportBody['rows']??[],static fn($row)=>(int)$row['id']===$id));
    if ($status!==200 || (int)$match[0]['responsible_id']!==$user) throw new RuntimeException('El reporte no muestra al responsable autorizado.');
    [$status,,$csv]=$http->request($report.'&format=csv');
    if ($status!==200 || str_contains($csv,'Responsable (ID)')) throw new RuntimeException('El CSV expuso el responsable.');
    $unassign=['action'=>'assignment','request_key'=>$key.'_unassign','id'=>$id,'revision'=>3,'responsible_id'=>''];
    [$status]=$http->request($base,$unassign);
    if ($status!==200) throw new RuntimeException('No se pudo retirar la asignación.');
    [$status]=$http->request($base,['action'=>'status','request_key'=>$key.'_stale','id'=>$id,'revision'=>1,'status'=>'RESOLVED','note'=>'Resuelto en QA']);
    if ($status!==409) throw new RuntimeException('Se aceptó una revisión obsoleta.');
    $invalid=$input; $invalid['request_key']=$key.'_invalid'; $invalid['type']='DESCONOCIDO';
    [$status]=$http->request($base,$invalid);
    if ($status!==422) throw new RuntimeException('Se aceptó una clasificación desconocida.');
    $linked=$input; $linked['request_key']=$key.'_linked'; $linked['document_type']='sales_order'; $linked['document_id']=2147482800;
    [$status]=$http->request($base,$linked);
    if ($status!==404) throw new RuntimeException('Se aceptó un documento inexistente.');
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    if (!$user || !$customer || !$warehouse) throw new RuntimeException('Faltan maestros para la prueba QA.');
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,issue_date,delivery_date,user_id) VALUES(?,'Pendiente',?,?,CURDATE(),CURDATE(),?)")->execute([substr($key,0,30),$customer,$warehouse,$user]);
    $orderId=(int)$pdo->lastInsertId();$linked['document_id']=$orderId;
    foreach (['quotation','sales_order','remission_guide','invoice','receipt','credit_note','purchase_request','order','purchase','goods_receipt','incoming_payment','outgoing_payment','landed_cost'] as $type) {
        [$status,$lookup]=$http->request($base.'?mode=documents&type='.rawurlencode($type).'&q='.rawurlencode(substr($key,0,25)));
        if ($status!==200 || !isset($lookup['documents'])) throw new RuntimeException('Falló la búsqueda documental para '.$type.'.');
        if ($type==='sales_order' && !in_array($orderId,array_map('intval',array_column($lookup['documents'],'id')),true)) throw new RuntimeException('No se encontró la orden QA por su número.');
    }
    [$status]=$http->request($base.'?mode=documents&type=sales_order&q=x');
    if ($status!==422) throw new RuntimeException('Se aceptó una búsqueda documental demasiado corta.');
    [$status]=$http->request($base.'?mode=documents&type='.rawurlencode('sales_order UNION SELECT').'&q=qa');
    if ($status!==422) throw new RuntimeException('Se aceptó un tipo documental no válido.');
    [$status,$body]=$http->request($base,$linked);
    if ($status!==200 || !($linkedId=(int)($body['incident_id']??0))) throw new RuntimeException('No se vinculó la orden QA.');
    [$status,$body]=$http->request($base.'?id='.$linkedId);
    if ($status!==200 || $body['incident']['document_type']!=='sales_order' || (int)$body['incident']['document_id']!==$orderId || $body['incident']['document_state']!=='PRESENT') throw new RuntimeException('La referencia no se conservó o no se verificó.');
    [$status,$reportBody]=$http->request($report);
    $linkedRows=array_values(array_filter($reportBody['rows']??[],static fn($row)=>(int)$row['id']===$linkedId));
    if ($status!==200 || count($linkedRows)!==1 || $linkedRows[0]['document_state']!=='Encontrado' || empty($linkedRows[0]['document_path'])) throw new RuntimeException('R22 no mostró la referencia disponible.');
    $detach=['action'=>'reference','request_key'=>$key.'_detach','id'=>$linkedId,'revision'=>1,'document_type'=>'','document_id'=>'','reason'=>'Revisar vinculación'];
    [$status]=$http->request($base,$detach);
    if ($status!==200) throw new RuntimeException('No se pudo retirar la referencia para corregirla.');
    $restore=['action'=>'reference','request_key'=>$key.'_restore','id'=>$linkedId,'revision'=>2,'document_type'=>'sales_order','document_id'=>$orderId,'reason'=>'Vincular documento comprobado'];
    [$status]=$http->request($base,$restore);
    if ($status!==200) throw new RuntimeException('No se pudo vincular el documento comprobado.');
    [$status,$body]=$http->request($base.'?id='.$linkedId);
    if ($status!==200 || $body['incident']['document_state']!=='PRESENT' || (int)$body['incident']['revision']!==3 || count($body['events'])!==3) throw new RuntimeException('La referencia corregida no conservó su historial.');
    $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$orderId]);$orderId=0;
    [$status,$body]=$http->request($base.'?id='.$linkedId);
    if ($status!==200 || $body['incident']['document_state']!=='MISSING' || count($body['events'])!==3) throw new RuntimeException('La referencia ausente ocultó la incidencia o su historial.');
    [$status,$reportBody]=$http->request($report);
    $linkedRows=array_values(array_filter($reportBody['rows']??[],static fn($row)=>(int)$row['id']===$linkedId));
    if ($status!==200 || count($linkedRows)!==1 || $linkedRows[0]['document_state']!=='No encontrado' || isset($linkedRows[0]['document_path'])) throw new RuntimeException('R22 no identificó una referencia ausente.');
    [$status,,$csv]=$http->request($report.'&format=csv');
    if ($status!==200 || !str_contains($csv,'No encontrado')) throw new RuntimeException('El CSV no informa la referencia ausente.');
    $correction=['action'=>'reference','request_key'=>$key.'_ref','id'=>$linkedId,'revision'=>3,'document_type'=>'','document_id'=>'','reason'=>'Retirar referencia no encontrada'];
    [$status]=$http->request($base,$correction);
    if ($status!==200) throw new RuntimeException('No se pudo retirar la referencia ausente.');
    [$status]=$http->request($base,$correction);
    if ($status!==200) throw new RuntimeException('El reintento de corrección no fue idempotente.');
    [$status,$body]=$http->request($base.'?id='.$linkedId);
    if ($status!==200 || $body['incident']['document_state']!=='NONE' || (int)$body['incident']['revision']!==4 || count($body['events'])!==4 || $body['events'][3]['event_type']!=='REFERENCE_CHANGED') throw new RuntimeException('La corrección no conservó el historial esperado.');
    echo "PASS incident HTTP creation, retries, classification, investigation and stale revision\n";
} finally {
    if ($id) {
        $pdo->prepare('DELETE FROM tbl_process_incident_event WHERE incident_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tbl_process_incident WHERE id=?')->execute([$id]);
    }
    if ($linkedId) {
        $pdo->prepare('DELETE FROM tbl_process_incident_event WHERE incident_id=?')->execute([$linkedId]);
        $pdo->prepare('DELETE FROM tbl_process_incident WHERE id=?')->execute([$linkedId]);
    }
    if ($orderId) $pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$orderId]);
    $pdo->prepare("DELETE FROM tbl_document_request WHERE request_key IN (?,?,?,?,?,?,?,?,?,?) AND operation IN ('incident_create','incident_investigation','incident_status','incident_assignment','incident_reference')")
        ->execute([$key,$key.'_update',$key.'_stale',$key.'_invalid',$key.'_linked',$key.'_assign',$key.'_unassign',$key.'_ref',$key.'_detach',$key.'_restore']);
}
