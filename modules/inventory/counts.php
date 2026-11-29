<?php

require '../../global/connection.php';
require_once '../../global/inventory-count.php';
require_once '../../global/document-engine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$isRead = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
app_require_permission($isRead ? 'inventory.view' : 'inventory.manage');
try {
    if (!app_inventory_count_available($pdo)) {
        throw new DomainException('La captura de conteos requiere la migración de inventario.',503);
    }
    if ($isRead) {
        if (($_GET['mode'] ?? '') === 'catalog') {
            $q = $_GET['q'] ?? '';
            if (!is_string($q) || mb_strlen($q)>100) throw new InvalidArgumentException('La búsqueda admite hasta 100 caracteres.');
            $query = $pdo->prepare("SELECT id,code,name FROM tbl_product WHERE active_status=1
                AND LOCATE(?,CONCAT_WS(' ',code,name))>0 ORDER BY code,id LIMIT 30");
            $query->execute([trim($q)]);
            $result = ['products'=>$query->fetchAll(),'warehouses'=>$pdo->query(
                'SELECT id,code,name FROM tbl_warehouse WHERE active_status=1 ORDER BY name,id')->fetchAll()];
        } elseif (isset($_GET['id'])) {
            $id = app_inventory_count_id($_GET['id'],'conteo');
            $query = $pdo->prepare('SELECT c.*,w.name AS warehouse FROM tbl_inventory_count c JOIN tbl_warehouse w ON w.id=c.warehouse_id WHERE c.id=?');
            $query->execute([$id]);
            $header = $query->fetch();
            if (!$header) throw new DomainException('El conteo no existe.',404);
            $costFields = app_can('reports.cost.view') ? ',snapshot_unit_cost' : '';
            $query = $pdo->prepare("SELECT id,product_id,product_code,product_name,lot_number,unit,tracking_type,snapshot_qty,
                counted_qty,count_note,counted_by,counted_at,version{$costFields}
                FROM tbl_inventory_count_line WHERE count_id=? ORDER BY product_code,lot_number,id");
            $query->execute([$id]);
            $result = ['header'=>$header,'lines'=>$query->fetchAll()];
        } else {
            $result = ['counts'=>$pdo->query('SELECT c.id,c.cutoff_at,c.status,w.name AS warehouse
                FROM tbl_inventory_count c JOIN tbl_warehouse w ON w.id=c.warehouse_id ORDER BY c.id DESC LIMIT 100')->fetchAll()];
        }
    } else {
        $action = $_POST['action'] ?? '';
        if (!in_array($action,['create','record','review','close','cancel'],true)) {
            throw new InvalidArgumentException('Selecciona una acción de conteo válida.');
        }
        $actor = (int)$_SESSION['loggedInUser']['USERID'];
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->beginTransaction();
        if ($action === 'create') {
            if (empty($_POST['request_key'])) {
                throw new InvalidArgumentException('Abre el conteo con una identificación de solicitud válida.');
            }
            $result = app_document_request_start($pdo,'inventory_count_create',$_POST,$actor);
            if (!$result) {
                $result = ['count_id'=>app_inventory_count_create($pdo,$_POST,$actor)];
                app_document_request_finish($pdo,'inventory_count_create',$_POST,$actor,'inventory_count',$result['count_id'],$result);
            }
        } elseif ($action === 'record') {
            $result = ['count_id'=>app_inventory_count_record($pdo,$_POST,$actor)];
        } else {
            $id = app_inventory_count_id($_POST['count_id'] ?? null,'conteo');
            $result = ['count_id'=>app_inventory_count_finish($pdo,$action,$id,$actor)];
        }
        $pdo->commit();
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    [$status,$message] = match (true) {
        $exception instanceof AppValidationException, $exception instanceof InvalidArgumentException => [422,$exception->getMessage()],
        $exception instanceof DomainException && in_array($exception->getCode(),[404,409,503],true) =>
            [$exception->getCode(),$exception->getMessage()],
        default => [500,'No se pudo procesar el conteo.'],
    };
    if ($status === 500) error_log('APPU physical count: '.$exception->getMessage());
    http_response_code($status);
    echo json_encode(['error'=>true,'message'=>$message],JSON_UNESCAPED_UNICODE);
}
