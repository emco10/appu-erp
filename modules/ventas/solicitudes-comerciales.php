<?php
require '../../global/connection.php';
require_once '../../global/document-engine.php';
require_once '../../global/sales-cycle-capture.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST');http_response_code(405);echo json_encode(['error'=>true,'message'=>'Método no permitido.']);return; }
app_require_permission($method==='GET'?'sales.view':'sales.manage');
try {
    $available=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('tbl_sales_cycle_request','tbl_sales_cycle_quotation','tbl_sales_cycle_event')")->fetchColumn();
    if ($available!==3) throw new DomainException('La captura de solicitudes comerciales no está instalada.',503);
    $positive=static function(mixed $value): int {
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if (!$id) throw new InvalidArgumentException('Identificador o revisión inválida.');
        return (int)$id;
    };
    if ($method==='GET' && ($_GET['mode']??'')==='quotations') {
        $search=app_sales_cycle_text($_GET['q']??'',50);
        if (mb_strlen($search)<2) throw new InvalidArgumentException('Busca con al menos dos caracteres.');
        $q=$pdo->prepare('SELECT id,number,date,name FROM tbl_quotation WHERE LOCATE(?,number)>0 ORDER BY id DESC LIMIT 20');
        $q->execute([$search]);$result=['quotations'=>$q->fetchAll(PDO::FETCH_ASSOC)];
    } elseif ($method==='GET' && isset($_GET['id'])) {
        $id=$positive($_GET['id']);
        $q=$pdo->prepare('SELECT id,received_at,external_reference,customer_id,status,revision,created_at FROM tbl_sales_cycle_request WHERE id=?');
        $q->execute([$id]);$request=$q->fetch(PDO::FETCH_ASSOC);
        if (!$request) throw new DomainException('La solicitud no existe.',404);
        $q=$pdo->prepare('SELECT l.quotation_id,l.issued_at,l.status,q.number,q.date FROM tbl_sales_cycle_quotation l JOIN tbl_quotation q ON q.id=l.quotation_id WHERE l.request_id=? ORDER BY l.quotation_id');
        $q->execute([$id]);$links=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$pdo->prepare('SELECT revision,event_type,quotation_id,issued_at,reason,actor_id,created_at FROM tbl_sales_cycle_event WHERE request_id=? ORDER BY revision');
        $q->execute([$id]);$result=['request'=>$request,'quotations'=>$links,'events'=>$q->fetchAll(PDO::FETCH_ASSOC)];
    } elseif ($method==='GET') {
        $q=$pdo->query('SELECT id,received_at,external_reference,customer_id,status,revision FROM tbl_sales_cycle_request ORDER BY id DESC LIMIT 50');
        $result=['requests'=>$q->fetchAll(PDO::FETCH_ASSOC)];
    } else {
        $action=$_POST['action']??'';
        if (!in_array($action,['create','link','remove','cancel'],true) || !is_string($_POST['request_key']??null) || $_POST['request_key']==='') throw new InvalidArgumentException('Indica una acción e identificación de solicitud válidas.');
        $allowed=match($action) {
            'create'=>['action','request_key','received_at','external_reference','customer_id'],
            'link'=>['action','request_key','id','revision','quotation_id','issued_at'],
            'remove'=>['action','request_key','id','revision','quotation_id','reason'],
            'cancel'=>['action','request_key','id','revision','reason'],
        };
        if (array_diff(array_keys($_POST),$allowed)) throw new InvalidArgumentException('La solicitud contiene campos no admitidos.');
        $actor=(int)($_SESSION['loggedInUser']['USERID']??0);$operation='sales_cycle_'.$action;
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$pdo->beginTransaction();
        $result=app_document_request_start($pdo,$operation,$_POST,$actor);
        if (!$result) {
            if ($action==='create') {
                $customer=$_POST['customer_id']??'';$customer=$customer===''?null:$positive($customer);
                $id=app_sales_cycle_create($pdo,$_POST['received_at']??null,$_POST['external_reference']??'',$customer,$actor);
            } else {
                $id=$positive($_POST['id']??null);$revision=$positive($_POST['revision']??null);
                if ($action==='link') app_sales_cycle_link_quote($pdo,$id,$revision,$positive($_POST['quotation_id']??null),$_POST['issued_at']??null,$actor);
                elseif ($action==='remove') app_sales_cycle_remove_quote($pdo,$id,$revision,$positive($_POST['quotation_id']??null),$_POST['reason']??'',$actor);
                else app_sales_cycle_cancel($pdo,$id,$revision,$_POST['reason']??'',$actor);
            }
            $result=['request_id'=>$id,'message'=>'Solicitud comercial actualizada.'];
            app_document_request_finish($pdo,$operation,$_POST,$actor,'sales_cycle_request',$id,$result);
        }
        $pdo->commit();
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    [$status,$message]=match(true) {
        $exception instanceof AppValidationException,$exception instanceof InvalidArgumentException=>[422,$exception->getMessage()],
        $exception instanceof DomainException && in_array($exception->getCode(),[403,404,409,503],true)=>[$exception->getCode(),$exception->getMessage()],
        default=>[500,'No se pudo procesar la solicitud comercial.'],
    };
    if ($status===500) error_log('APPU sales cycle: '.$exception->getMessage());
    http_response_code($status);echo json_encode(['error'=>true,'message'=>$message],JSON_UNESCAPED_UNICODE);
}
