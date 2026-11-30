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
    if ($method === 'GET') {
        $id = $positive($_GET['id'] ?? null);
        $q = $pdo->prepare('SELECT id,process_code,stage_code,type_code,symptom,occurred_at,document_type,document_id,responsible_id,severity,status,resolved_at,created_at,created_by,revision,suspected_cause,confirmed_cause,corrective_action,evidence_description,rework_minutes FROM tbl_process_incident WHERE id=?');
        $q->execute([$id]); $incident = $q->fetch();
        if (!$incident) throw new DomainException('La incidencia no existe.',404);
        app_incident_document_access($incident['document_type']);
        $incident['document_label']=$incident['document_type']===null ? null : app_document_flow_catalog()[$incident['document_type']]['label'];
        $q = $pdo->prepare('SELECT revision,event_type,previous_status,new_status,note,previous_data,new_data,actor_id,created_at FROM tbl_process_incident_event WHERE incident_id=? ORDER BY revision');
        $q->execute([$id]); $result = ['incident'=>$incident,'events'=>$q->fetchAll()];
    } else {
        $action = $_POST['action'] ?? '';
        if (!in_array($action, ['create','status','investigation','assignment'], true) || !is_string($_POST['request_key'] ?? null) || $_POST['request_key'] === '') throw new InvalidArgumentException('Indica una acción y una identificación de solicitud válidas.');
        $allowed = match ($action) {
            'create'=>['action','request_key','process','stage','type','symptom','occurred_at','severity','document_type','document_id'],
            'status'=>['action','request_key','id','revision','status','note'],
            'investigation'=>['action','request_key','id','revision','suspected_cause','confirmed_cause','corrective_action','evidence_description','rework_minutes'],
            'assignment'=>['action','request_key','id','revision','responsible_id'],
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
        $operation = 'incident_'.$action;
        $result = app_document_request_start($pdo,$operation,$_POST,$actor);
        if (!$result) {
            if ($action === 'create') $id = app_incident_create($pdo,$_POST,$actor);
            else {
                $id = $positive($_POST['id'] ?? null); $revision = $positive($_POST['revision'] ?? null);
                if ($action === 'status') {
                    if (!is_string($_POST['status'] ?? null) || !is_string($_POST['note'] ?? null)) throw new InvalidArgumentException('Indica el estado y motivo.');
                    app_incident_change_status($pdo,$id,$revision,$_POST['status'],$_POST['note'],$actor);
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
