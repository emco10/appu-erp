<?php
require '../../global/connection.php';
require_once '../../global/delivery-receipt.php';
require_once '../../global/document-engine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST');http_response_code(405);echo json_encode(['error'=>true,'message'=>'Método no permitido.']);return; }
app_require_permission($method==='GET'?'logistics.view':'logistics.manage');
try {
    if (!app_delivery_receipt_available($pdo)) throw new DomainException('La recepción requiere la migración correspondiente.',503);
    if ($method==='GET') {
        $id=filter_var($_GET['guide_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if (!$id) throw new InvalidArgumentException('Indica una guía válida.');
        $q=$pdo->prepare('SELECT id,number,status,source_type,source_id,issue_date,inventory_posted FROM tbl_remission_guide WHERE id=?');$q->execute([$id]);$guide=$q->fetch();
        if (!$guide) throw new DomainException('No existe la guía.',404);
        $q=$pdo->prepare("SELECT d.id,d.item_code,d.description,d.quantity,
            COALESCE((SELECT SUM(l.received_qty) FROM tbl_delivery_receipt_confirmation_line l
                JOIN tbl_delivery_receipt_confirmation h ON h.id=l.confirmation_id AND h.status='ACTIVE' WHERE l.guide_line_id=d.id),0) AS received_qty
            FROM tbl_remission_guide_detail d WHERE d.remission_guide_id=? ORDER BY d.id");
        $q->execute([$id]);$lines=$q->fetchAll();
        $q=$pdo->prepare('SELECT id,received_date,note,status,created_at,cancelled_at,cancellation_reason FROM tbl_delivery_receipt_confirmation WHERE guide_id=? ORDER BY id DESC');
        $q->execute([$id]);$result=['guide'=>$guide,'lines'=>$lines,'confirmations'=>$q->fetchAll()];
    } else {
        $action=$_POST['action']??'';
        if (!in_array($action,['create','cancel'],true) || empty($_POST['request_key'])) throw new InvalidArgumentException('Indica la acción y una identificación de solicitud válida.');
        $actor=(int)$_SESSION['loggedInUser']['USERID'];$operation=$action==='create'?'receipt_confirmation_create':'receipt_confirmation_cancel';
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$pdo->beginTransaction();
        $result=app_document_request_start($pdo,$operation,$_POST,$actor);
        if (!$result) {
            if ($action==='create') $id=app_delivery_receipt_create($pdo,$_POST,$actor);
            else {
                $id=filter_var($_POST['confirmation_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX]]);
                if (!$id) throw new InvalidArgumentException('Indica una confirmación válida.');
                $reason=$_POST['reason']??'';
                if (!is_string($reason)) throw new InvalidArgumentException('Indica un motivo válido.');
                app_delivery_receipt_cancel($pdo,(int)$id,$actor,$reason);
            }
            $result=['confirmation_id'=>(int)$id,'message'=>$action==='create'?'Recepción declarada registrada.':'Confirmación anulada.'];
            app_document_request_finish($pdo,$operation,$_POST,$actor,'delivery_receipt_confirmation',(int)$id,$result);
        }
        $pdo->commit();
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    [$status,$message]=match(true) {
        $exception instanceof AppValidationException,$exception instanceof InvalidArgumentException=>[422,$exception->getMessage()],
        $exception instanceof DomainException && in_array($exception->getCode(),[404,409,422,503],true)=>[$exception->getCode(),$exception->getMessage()],
        default=>[500,'No se pudo procesar la recepción.'],
    };
    if ($status===500) error_log('APPU delivery receipt: '.$exception->getMessage());
    http_response_code($status);echo json_encode(['error'=>true,'message'=>$message],JSON_UNESCAPED_UNICODE);
}
