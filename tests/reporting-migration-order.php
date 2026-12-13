<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../global/config.php';
require_once __DIR__ . '/../global/sales-commitment-history.php';
require_once __DIR__ . '/../global/process-incident.php';
require_once __DIR__ . '/../global/sales-cycle-capture.php';
require_once __DIR__ . '/../global/authorization.php';
if (!str_ends_with(DB, '_qa') || !in_array(strtolower(SERVER), ['localhost','127.0.0.1','::1'], true)) {
    throw new RuntimeException('La prueba requiere una base QA local.');
}
$name = 'appu_reporting_' . bin2hex(random_bytes(6)) . '_qa';
if (!preg_match('/^appu_reporting_[a-f0-9]{12}_qa$/D', $name)) throw new LogicException('Nombre de prueba inválido.');
$admin = new PDO('mysql:host=' . SERVER . ';charset=utf8mb4', DB_USER, DB_PASSWORD, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$created = false;
$previous = getenv('APPU_DB_NAME');
try {
    $admin->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $db = new PDO('mysql:host=' . SERVER . ';dbname=' . $name . ';charset=utf8mb4', DB_USER, DB_PASSWORD,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    foreach ([
        'CREATE TABLE tbl_employee (id INT NOT NULL PRIMARY KEY,active_status TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB',
        'CREATE TABLE tbl_user (id INT NOT NULL PRIMARY KEY,employee_id INT NOT NULL DEFAULT 1,active_status TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB',
        'CREATE TABLE tbl_customer (client_id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_quotation (id INT NOT NULL PRIMARY KEY,customer_id INT NOT NULL,date DATE NOT NULL) ENGINE=InnoDB',
        'CREATE TABLE tbl_warehouse (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_product (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_sales_order (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_sales_order_detail (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_remission_guide (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_remission_guide_detail (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB',
        'CREATE TABLE tbl_permission (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(100) NOT NULL UNIQUE,name VARCHAR(200) NOT NULL) ENGINE=InnoDB',
        'CREATE TABLE appu_schema_migrations (version VARCHAR(255) NOT NULL PRIMARY KEY,checksum CHAR(64) NOT NULL,applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,baseline TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB',
    ] as $sql) $db->exec($sql);
    $db->beginTransaction();
    app_record_sales_commitment($db,1,'2026-11-29',1,'DIRECT');
    $db->rollBack(); // Without the optional migration, recording does not block existing order creation.
    $files=glob(__DIR__ . '/../db/migrations/*.sql'); sort($files,SORT_STRING);
    $first='20261128_create_reporting_quality_tracking.sql';
    $expected=['20261128_create_reporting_quality_tracking.sql','20261129_create_demand_observations.sql',
        '20261129_create_inventory_counts.sql','20261129_z_create_demand_cancellations.sql','20261129_zz_create_sales_commitment_events.sql',
        '20261129_zzz_create_delivery_receipts.sql','20261130_create_process_incidents.sql','20261130_z_incident_assignments.sql','20261203_incident_reference_changes.sql','20261203_z_incident_rework_cost.sql','20261204_create_sales_cycle_capture.sql'];
    $pending=[];
    $insert=$db->prepare('INSERT INTO appu_schema_migrations(version,checksum,baseline) VALUES(?,?,1)');
    foreach ($files as $file) {
        $version=basename($file);
        if (strcmp($version,$first)<0) $insert->execute([$version,hash_file('sha256',$file)]);
        else $pending[]=$version;
    }
    if ($pending!==$expected) throw new RuntimeException('El conjunto u orden de migraciones de reportería cambió; revise sus dependencias.');
    putenv('APPU_DB_NAME='.$name);
    $run = static function (string $mode): string {
        $process=proc_open([PHP_BINARY,__DIR__.'/../db/migrate.php',$mode],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
        if (!is_resource($process)) throw new RuntimeException('No se inició el migrador QA.');
        fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
        if ($code!==0) throw new RuntimeException('Migrador QA falló: '.$err.$out);
        return $out;
    };
    $out=$run('--apply');
    if (!str_contains($out,'applied=11')) throw new RuntimeException('El migrador no aplicó las once migraciones esperadas.');
    if (!str_contains($run('--apply'),'applied=0')) throw new RuntimeException('La segunda ejecución no fue idempotente.');
    $count=(int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN
        ('tbl_reporting_quality_case','tbl_reporting_quality_event','tbl_reporting_quality_snapshot','tbl_demand_observation',
         'tbl_demand_observation_cancellation','tbl_inventory_count','tbl_inventory_count_line','tbl_inventory_count_capture','tbl_sales_order_commitment_event',
         'tbl_delivery_receipt_confirmation','tbl_delivery_receipt_confirmation_line','tbl_process_incident','tbl_process_incident_event',
         'tbl_sales_cycle_request','tbl_sales_cycle_quotation','tbl_sales_cycle_event')")->fetchColumn();
    if ($count!==16) throw new RuntimeException('Faltan tablas de reportería después de migrar.');
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'admin'];
    $referenceCoverage=app_incident_document_presence($db,[['document_type'=>'invoice','document_id'=>1],['document_type'=>'sales_order','document_id'=>1]]);
    if (empty($referenceCoverage['unavailable']['invoice']) || isset($referenceCoverage['unavailable']['sales_order']) || isset($referenceCoverage['found']['sales_order'][1])) throw new RuntimeException('No se distinguen tabla ausente y documento no encontrado.');
    if ((int)$db->query("SELECT COUNT(*) FROM tbl_permission WHERE code IN ('reports.audit.view','reports.audit.manage')")->fetchColumn()!==2)
        throw new RuntimeException('Faltan permisos de auditoría.');
    $db->exec('INSERT INTO tbl_employee(id) VALUES(1)');
    $db->exec('INSERT INTO tbl_user(id) VALUES(1)');
    $db->beginTransaction();
    $incident=app_incident_create($db,['process'=>'VENTAS','stage'=>'ENTREGA','type'=>'RETRASO','symptom'=>'Entrega demorada','occurred_at'=>'2000-01-01 12:00:00','severity'=>'MEDIUM'],1);
    app_incident_change_status($db,$incident,1,'RESOLVED','Atendido por operador',1);
    try { app_incident_change_status($db,$incident,1,'OPEN','Intento obsoleto',1); throw new RuntimeException('Se aceptó una revisión obsoleta.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    app_incident_change_status($db,$incident,2,'OPEN','Reabierta para revisión',1);
    app_incident_update_investigation($db,$incident,3,['suspected_cause'=>'Demora','corrective_action'=>'Reprogramar','rework_minutes'=>0],1);
    app_incident_update_investigation($db,$incident,4,['suspected_cause'=>'Demora','corrective_action'=>'Reprogramar','rework_minutes'=>0],1);
    $events=$db->query('SELECT revision,previous_status,new_status FROM tbl_process_incident_event ORDER BY revision')->fetchAll();
    if (count($events)!==4 || $events[1]['new_status']!=='RESOLVED' || $events[2]['previous_status']!=='RESOLVED') throw new RuntimeException('El historial de incidencia no conserva la resolución.');
    $record=$db->query('SELECT suspected_cause,confirmed_cause,corrective_action,rework_minutes,revision FROM tbl_process_incident')->fetch();
    if ($record['suspected_cause']!=='Demora' || $record['confirmed_cause']!=='' || (int)$record['rework_minutes']!==0 || (int)$record['revision']!==4) throw new RuntimeException('La investigación perdió distinciones o duplicó cambios.');
    try { app_incident_update_investigation($db,$incident,3,[],1); throw new RuntimeException('Se aceptó una investigación obsoleta.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    app_incident_assign($db,$incident,4,1,1);
    app_incident_assign($db,$incident,5,1,1); // No-op preserves revision.
    try { app_incident_assign($db,$incident,4,null,1); throw new RuntimeException('Se aceptó una asignación obsoleta.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    app_incident_assign($db,$incident,5,null,1);
    try { app_incident_assign($db,$incident,6,9999,1); throw new RuntimeException('Se aceptó un usuario inexistente.'); }
    catch (InvalidArgumentException $e) { /* No change or audit event. */ }
    $db->exec('UPDATE tbl_employee SET active_status=0 WHERE id=1');
    try { app_incident_assign($db,$incident,6,1,1); throw new RuntimeException('Se aceptó un empleado inactivo.'); }
    catch (InvalidArgumentException $e) { /* No change or audit event. */ }
    $history=$db->query("SELECT previous_data,new_data FROM tbl_process_incident_event WHERE event_type='ASSIGNMENT_CHANGED' ORDER BY revision")->fetchAll();
    if (count($history)!==2 || json_decode($history[0]['new_data'],true)['responsible_id']!==1 || json_decode($history[1]['new_data'],true)['responsible_id']!==null) throw new RuntimeException('La asignación no conserva cambios de responsable.');
    $db->exec('INSERT INTO tbl_sales_order(id) VALUES(1)');
    app_incident_change_reference($db,$incident,6,'sales_order',1,'Enlace verificado',1);
    try { app_incident_change_reference($db,$incident,6,null,null,'Intento obsoleto',1); throw new RuntimeException('Se aceptó referencia obsoleta.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    app_incident_change_reference($db,$incident,7,null,null,'Retiro verificado',1);
    $referenceEvents=$db->query("SELECT event_type,note,previous_data,new_data FROM tbl_process_incident_event WHERE event_type='REFERENCE_CHANGED' ORDER BY revision")->fetchAll();
    if (count($referenceEvents)!==2 || json_decode($referenceEvents[0]['new_data'],true)['document_id']!==1) throw new RuntimeException('No se conservó la referencia histórica.');
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'restricted','PERMISSIONS'=>[]];
    $redacted=app_incident_redact_reference_events($referenceEvents);
    if (empty($redacted[0]['reference_redacted']) || $redacted[0]['previous_data']!==null || $redacted[0]['new_data']!==null || $redacted[0]['note']!=='') throw new RuntimeException('El historial expuso una referencia restringida.');
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'admin'];
    $unexpected=[['event_type'=>'REFERENCE_CHANGED','note'=>'QA','previous_data'=>'{"document_type":null,"document_id":null,"extra":"secreto"}','new_data'=>'{"document_type":"sales_order","document_id":1}']];
    $clean=app_incident_redact_reference_events($unexpected);
    if (str_contains($clean[0]['previous_data'],'secreto')) throw new RuntimeException('El historial expuso campos inesperados.');
    $unexpected[0]['previous_data']='{"document_type":null,"document_id":1}';
    $clean=app_incident_redact_reference_events($unexpected);
    if (empty($clean[0]['reference_redacted'])) throw new RuntimeException('Una referencia histórica inválida quedó visible.');
    app_incident_set_rework_cost($db,$incident,8,'0','PEN',1);
    app_incident_set_rework_cost($db,$incident,9,'0.00','PEN',1);
    app_incident_set_rework_cost($db,$incident,9,'12.34','USD',1);
    try { app_incident_set_rework_cost($db,$incident,9,'3','PEN',1); throw new RuntimeException('Se aceptó un costo obsoleto.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    try { app_incident_set_rework_cost($db,$incident,10,'1.234','PEN',1); throw new RuntimeException('Se aceptó precisión monetaria inválida.'); }
    catch (InvalidArgumentException $e) { /* No change. */ }
    try { app_incident_set_rework_cost($db,$incident,10,'1','',1); throw new RuntimeException('Se aceptó costo sin moneda.'); }
    catch (InvalidArgumentException $e) { /* No change. */ }
    app_incident_set_rework_cost($db,$incident,10,'','',1);
    $costEvents=$db->query("SELECT event_type,note,previous_data,new_data FROM tbl_process_incident_event WHERE event_type='COST_CHANGED' ORDER BY revision")->fetchAll();
    if (count($costEvents)!==3 || json_decode($costEvents[0]['new_data'],true)['amount']!=='0.00' || json_decode($costEvents[2]['new_data'],true)['amount']!==null) throw new RuntimeException('Costo cero, sin medición o historial incorrectos.');
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'restricted','PERMISSIONS'=>[]];
    $costHidden=app_incident_redact_reference_events($costEvents);
    if (empty($costHidden[0]['cost_redacted']) || $costHidden[0]['new_data']!==null) throw new RuntimeException('El historial expuso costos sin permiso.');
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'admin'];
    $db->exec('INSERT INTO tbl_customer(client_id) VALUES(1),(2)');
    $db->exec("INSERT INTO tbl_quotation(id,customer_id,date) VALUES(1,1,'2000-01-01'),(2,2,'2000-01-01')");
    $request=app_sales_cycle_create($db,'2000-01-01 10:00:00','QA',1,1);
    try { app_sales_cycle_link_quote($db,$request,1,1,'2000-01-01 09:59:59',1); throw new RuntimeException('Se aceptó una secuencia invertida.'); }
    catch (InvalidArgumentException $e) { /* No change. */ }
    try { app_sales_cycle_link_quote($db,$request,1,2,'2000-01-01 11:00:00',1); throw new RuntimeException('Se aceptó otro cliente.'); }
    catch (InvalidArgumentException $e) { /* No change. */ }
    app_sales_cycle_link_quote($db,$request,1,1,'2000-01-01 11:00:00',1);
    app_sales_cycle_link_quote($db,$request,2,1,'2000-01-01 11:00:00',1);
    try { app_sales_cycle_remove_quote($db,$request,1,1,'',1); throw new RuntimeException('Se aceptó una revisión obsoleta.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    app_sales_cycle_remove_quote($db,$request,2,1,'',1);
    app_sales_cycle_link_quote($db,$request,3,1,'2000-01-01 11:05:00',1);
    app_sales_cycle_cancel($db,$request,4,'',1);
    try { app_sales_cycle_link_quote($db,$request,5,1,'2000-01-01 11:05:00',1); throw new RuntimeException('Una solicitud anulada aceptó cambios.'); }
    catch (DomainException $e) { if ($e->getCode()!==409) throw $e; }
    if ((int)$db->query('SELECT COUNT(*) FROM tbl_sales_cycle_event WHERE request_id='.(int)$request)->fetchColumn()!==5) throw new RuntimeException('El historial del ciclo quedó incompleto.');
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'restricted','PERMISSIONS'=>[]];
    try { app_sales_cycle_create($db,'2000-01-01 10:00:00','',null,1); throw new RuntimeException('Se aceptó escritura sin permiso.'); }
    catch (DomainException $e) { if ($e->getCode()!==403) throw $e; }
    $_SESSION['loggedInUser']=['ROLE_CODE'=>'admin'];
    $db->rollBack();
    if ((int)$db->query('SELECT COUNT(*) FROM tbl_process_incident_event')->fetchColumn()!==0) throw new RuntimeException('El rollback dejó historial parcial.');
    if ((int)$db->query('SELECT COUNT(*) FROM tbl_sales_cycle_event')->fetchColumn()!==0) throw new RuntimeException('El rollback dejó eventos de ciclo.');
    echo "PASS incident revision conflicts, audit history and transactional rollback\n";
    echo "PASS reporting migration order, foreign keys and repeatable runner on isolated QA database\n";
} finally {
    if ($previous===false) putenv('APPU_DB_NAME'); else putenv('APPU_DB_NAME='.$previous);
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    $db=null;
    if ($created) $admin->exec("DROP DATABASE `{$name}`");
}
