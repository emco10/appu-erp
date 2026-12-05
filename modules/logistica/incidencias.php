<?php
require '../../global/connection.php';
require_once '../../global/process-incident.php';
require_once '../../global/document-engine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST'); http_response_code(405);
    echo json_encode(['error'=>true,'message'=>'Método no permitido.']); return;
}
app_require_permission($method === 'GET' ? 'logistics.view' : 'logistics.manage');
app_require_permission($method === 'GET' ? 'reports.audit.view' : 'reports.audit.manage');

try {
    $available = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('tbl_process_incident','tbl_process_incident_event')")->fetchColumn();
    if ($available !== 2) throw new DomainException('La captura de incidencias no está instalada.',503);
    $positive = static function (mixed $value): int {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if (!$id) throw new InvalidArgumentException('Identificador o revisión inválida.');
        return (int)$id;
    };
    if ($method === 'GET' && ($_GET['mode'] ?? '') === 'documents') {
        app_require_permission('logistics.manage');
        app_require_permission('reports.audit.manage');
        $result=['documents'=>app_incident_search_documents($pdo,$_GET['type']??null,$_GET['q']??null)];
    } elseif ($method === 'GET' && ($_GET['mode'] ?? '') === 'assignees') {
        app_require_permission('logistics.manage');
        app_require_permission('reports.audit.manage');
        $search=$_GET['q']??'';
        if (!is_string($search) || !mb_check_encoding($search,'UTF-8') || mb_strlen(trim($search))<2 || mb_strlen($search)>50 || preg_match('/[[:cntrl:]]/',$search)) throw new InvalidArgumentException('Busca con 2 a 50 caracteres.');
        $query=$pdo->prepare("SELECT u.id,CONCAT_WS(' ',e.name,e.last_name_1,e.last_name_2) AS name,u.username FROM tbl_user u JOIN tbl_employee e ON e.id=u.employee_id WHERE u.active_status=1 AND e.active_status=1 AND (LOCATE(?,u.username)>0 OR LOCATE(?,CONCAT_WS(' ',e.name,e.last_name_1,e.last_name_2))>0) ORDER BY e.name,e.last_name_1,u.id LIMIT 20");
        $query->execute([trim($search),trim($search)]);$result=['users'=>$query->fetchAll()];
    } elseif ($method === 'GET') {
        $id = $positive($_GET['id'] ?? null);
        $costColumns=app_can('reports.cost.view') ? ',rework_cost,rework_currency' : '';
        $q = $pdo->prepare('SELECT id,process_code,stage_code,type_code,symptom,occurred_at,document_type,document_id,responsible_id,severity,status,resolved_at,created_at,created_by,revision,suspected_cause,confirmed_cause,corrective_action,evidence_description,rework_minutes'.$costColumns.' FROM tbl_process_incident WHERE id=?');
        $q->execute([$id]); $incident = $q->fetch();
        if (!$incident) throw new DomainException('La incidencia no existe.',404);
        app_incident_document_access($incident['document_type']);
        $incident['document_label']=$incident['document_type']===null ? null : app_document_flow_catalog()[$incident['document_type']]['label'];
        $incident['document_state']='NONE';
        if ($incident['document_type']!==null) {
            $presence=app_incident_document_presence($pdo,[$incident]);
            $incident['document_state']=isset($presence['unavailable'][$incident['document_type']]) ? 'UNKNOWN' : (isset($presence['found'][$incident['document_type']][(int)$incident['document_id']]) ? 'PRESENT' : 'MISSING');
        }
        $incident['responsible_name']=null;
        if ($incident['responsible_id']!==null && app_can('logistics.manage') && app_can('reports.audit.manage')) {
            $person=$pdo->prepare("SELECT CONCAT_WS(' ',e.name,e.last_name_1,e.last_name_2) AS name,u.username,u.active_status AS user_active,e.active_status AS employee_active FROM tbl_user u JOIN tbl_employee e ON e.id=u.employee_id WHERE u.id=?");
            $person->execute([(int)$incident['responsible_id']]);$identity=$person->fetch();
            if ($identity) $incident['responsible_name']=$identity['name'].' (@'.$identity['username'].')'.((int)$identity['user_active'] && (int)$identity['employee_active'] ? '' : ' (inactivo)');
        }
        $q = $pdo->prepare('SELECT revision,event_type,previous_status,new_status,note,previous_data,new_data,actor_id,created_at FROM tbl_process_incident_event WHERE incident_id=? ORDER BY revision');
        $q->execute([$id]); $result = ['incident'=>$incident,'events'=>app_incident_redact_reference_events($q->fetchAll())];
    } else {
        $action = $_POST['action'] ?? '';
        if (!in_array($action, ['create','status','investigation','assignment','reference','cost'], true) || !is_string($_POST['request_key'] ?? null) || $_POST['request_key'] === '') throw new InvalidArgumentException('Indica una acción y una identificación de solicitud válidas.');
        if ($action==='cost') app_require_permission('reports.cost.view');
        $allowed = match ($action) {
            'create'=>['action','request_key','process','stage','type','symptom','occurred_at','severity','document_type','document_id'],
            'status'=>['action','request_key','id','revision','status','note'],
            'investigation'=>['action','request_key','id','revision','suspected_cause','confirmed_cause','corrective_action','evidence_description','rework_minutes'],
            'assignment'=>['action','request_key','id','revision','responsible_id'],
            'reference'=>['action','request_key','id','revision','document_type','document_id','reason'],
            'cost'=>['action','request_key','id','revision','amount','currency'],
        };
        if (array_diff(array_keys($_POST), $allowed)) throw new InvalidArgumentException('La solicitud contiene campos no admitidos.');
        $actor = (int)$_SESSION['loggedInUser']['USERID'];
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'); $pdo->beginTransaction();
        if ($action === 'create') app_incident_validate_document($pdo,$_POST['document_type']??null,$_POST['document_id']??null);
        else {
            $referenceId=$positive($_POST['id']??null);
            $q=$pdo->prepare('SELECT document_type FROM tbl_process_incident WHERE id=?');$q->execute([$referenceId]);
            $reference=$q->fetch(PDO::FETCH_ASSOC);
            if (!$reference) throw new DomainException('La incidencia no existe.',404);
            app_incident_document_access($reference['document_type']);
        }
        if ($action === 'reference') app_incident_validate_document($pdo,$_POST['document_type']??null,$_POST['document_id']??null);
        $operation = 'incident_'.$action;
        $result = app_document_request_start($pdo,$operation,$_POST,$actor);
        if (!$result) {
            if ($action === 'create') $id = app_incident_create($pdo,$_POST,$actor);
            else {
                $id = $positive($_POST['id'] ?? null); $revision = $positive($_POST['revision'] ?? null);
                if ($action === 'status') {
                    if (!is_string($_POST['status'] ?? null) || !is_string($_POST['note'] ?? null)) throw new InvalidArgumentException('Indica el estado y motivo.');
                    app_incident_change_status($pdo,$id,$revision,$_POST['status'],$_POST['note'],$actor);
                } elseif ($action === 'reference') {
                    if (!is_string($_POST['reason']??null)) throw new InvalidArgumentException('Indica el motivo del cambio.');
                    app_incident_change_reference($pdo,$id,$revision,$_POST['document_type']??null,$_POST['document_id']??null,$_POST['reason'],$actor);
                } elseif ($action === 'cost') {
                    app_incident_set_rework_cost($pdo,$id,$revision,$_POST['amount']??null,$_POST['currency']??null,$actor);
                } elseif ($action === 'assignment') {
                    $responsible=$_POST['responsible_id']??'';
                    if ($responsible!=='') $responsible=$positive($responsible); else $responsible=null;
                    app_incident_assign($pdo,$id,$revision,$responsible,$actor);
                } else {
                    $data = $_POST;
                    if (isset($data['rework_minutes']) && $data['rework_minutes'] !== '') {
                        $value = filter_var($data['rework_minutes'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000000]]);
                        if ($value === false) throw new InvalidArgumentException('Los minutos de reproceso son inválidos.');
                        $data['rework_minutes'] = $value;
                    }
                    app_incident_update_investigation($pdo,$id,$revision,$data,$actor);
                }
            }
            $result = ['incident_id'=>$id,'message'=>'Incidencia registrada.'];
            app_document_request_finish($pdo,$operation,$_POST,$actor,'process_incident',$id,$result);
        }
        $pdo->commit();
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    [$status,$message] = match (true) {
        $exception instanceof AppValidationException, $exception instanceof InvalidArgumentException => [422,$exception->getMessage()],
        $exception instanceof DomainException && in_array($exception->getCode(),[403,404,409,503],true) => [$exception->getCode(),$exception->getMessage()],
        default => [500,'No se pudo procesar la incidencia.'],
    };
    if ($status === 500) error_log('APPU incident: '.$exception->getMessage());
    http_response_code($status); echo json_encode(['error'=>true,'message'=>$message],JSON_UNESCAPED_UNICODE);
}
