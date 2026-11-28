<?php
require '../../global/connection.php';
require_once '../inventory/stock.php';
require_once '../../global/document-numbering.php';
require_once '../../global/document-history.php';
require_once '../../global/document-engine.php';
require_once '../../global/landed-cost.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
$json = static function (int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        app_require_permission('purchases.view');
        $action = is_string($_GET['action'] ?? null) ? strtolower(trim($_GET['action'])) : 'list';
        if ($action === 'receipts') {
            $rows = $pdo->query("SELECT receipt.id,receipt.number,receipt.receipt_date,CASE WHEN receipt.base_document_type='ORDER' THEN purchase_order.number ELSE purchase.number END AS purchase_number,COALESCE(NULLIF(receipt.provider_name,''),provider.business_name) AS provider_name,receipt.currency
                FROM tbl_goods_receipt receipt LEFT JOIN tbl_purchase purchase ON purchase.id=receipt.purchase_id
                LEFT JOIN tbl_order purchase_order ON purchase_order.id=receipt.purchase_order_id
                JOIN tbl_provider provider ON provider.id=receipt.provider_id
                WHERE receipt.status='Registrado' ORDER BY receipt.id DESC LIMIT 200")->fetchAll();
            $json(200, ['receipts'=>$rows]);
        }
        if ($action === 'receipt') {
            $id = filter_var($_GET['receipt_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('Recepción inválida.');
            $json(200, app_landed_cost_receipt($pdo, $id));
        }
        if ($action === 'detail') {
            $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('Selecciona un costo de entrega válido.');
            $json(200, app_landed_cost_snapshot($pdo, $id));
        }
        $rows = $pdo->query("SELECT cost.id,cost.number,cost.cost_date,cost.concept,cost.allocation_method,cost.currency,cost.total_cost,cost.status,receipt.number AS receipt_number,provider.business_name AS provider_name
            FROM tbl_landed_cost cost JOIN tbl_goods_receipt receipt ON receipt.id=cost.goods_receipt_id
            JOIN tbl_provider provider ON provider.id=cost.provider_id ORDER BY cost.id DESC")->fetchAll();
        $json(200, ['costs'=>$rows]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        $json(405, ['error'=>'Método no permitido.']);
    }
    app_require_permission('purchases.manage');
    $action = $_POST['action'] ?? 'create';
    if (!is_string($action)) throw new InvalidArgumentException('Acción de costo de entrega inválida.');
    $action = strtolower(trim($action));
    $userId = (int) $_SESSION['loggedInUser']['USERID'];
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
    if ($action === 'create') {
        $replay = app_document_request_start($pdo, 'landed_cost_create', $_POST, $userId);
        if ($replay !== null) {
            $pdo->commit();
            $json(201, $replay);
        }
        $fields = $_POST;
        if (is_string($fields['allocation_method'] ?? null)) $fields['allocation_method'] = strtoupper(trim($fields['allocation_method']));
        $errors = app_validate_fields($fields, [
            'goods_receipt_id' => ['label'=>'Recepción de mercancías','required'=>true,'customValidator'=>static fn ($id) => filter_var($id, FILTER_VALIDATE_INT) > 0],
            'concept' => ['label'=>'Concepto','required'=>true,'maxLength'=>100],
            'allocation_method' => ['label'=>'Distribución','required'=>true,'validValues'=>['VALUE','QUANTITY']],
            'cost_date' => ['label'=>'Fecha','required'=>true,'customValidator'=>static fn ($date) => app_valid_date($date) ?: 'Indica una fecha válida.'],
            'total_cost' => ['label'=>'Importe','required'=>true,'customValidator'=>static function ($value) {
                $amount = filter_var($value, FILTER_VALIDATE_FLOAT);
                return ($amount !== false && $amount >= 0.01 && $amount <= 999999999999.99 && abs($amount - round($amount, 2)) <= 0.000001)
                    ?: 'Indica un importe positivo con hasta dos decimales.';
            }],
            'notes' => ['label'=>'Observaciones'],
        ]);
        if ($errors) throw new AppValidationException($errors);
        $receiptId = (int) $fields['goods_receipt_id'];
        $amount = (float) $fields['total_cost'];
        $result = app_create_landed_cost($pdo, $receiptId, (string) ($_POST['concept'] ?? ''),
            (string) ($_POST['allocation_method'] ?? ''), $amount, (string) ($_POST['cost_date'] ?? ''),
            (string) ($_POST['notes'] ?? ''), $userId);
        $response = ['message'=>'Costo de entrega distribuido correctamente.', 'cost'=>$result];
        app_document_request_finish($pdo, 'landed_cost_create', $_POST, $userId, 'landed_cost', $result['id'], $response);
        $pdo->commit();
        $json(201, $response);
    }
    if ($action === 'cancel') {
        $id = filter_var($_POST['landed_cost_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new InvalidArgumentException('Selecciona un costo de entrega válido.');
        $reason = $_POST['reason'] ?? '';
        if (!is_string($reason)) throw new InvalidArgumentException('Indica un motivo de anulación válido.');
        $result = app_cancel_landed_cost($pdo, $id, $reason, $userId);
        $pdo->commit();
        $json(200, ['message'=>$result['already_cancelled'] ? 'El costo ya estaba anulado.' : 'Costo de entrega anulado y valoración revertida.']);
    }
    throw new InvalidArgumentException('Acción de costo de entrega inválida.');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $known = $error instanceof DomainException || $error instanceof InvalidArgumentException;
    if (!$known) error_log('Landed cost: ' . $error->getMessage());
    $status = $error->getCode() === 409 ? 409 : ($known ? 422 : 500);
    $message = $known ? $error->getMessage() : 'No se pudo procesar el costo de entrega.';
    $body = ['error'=>$message,'message'=>$message];
    if ($error instanceof AppValidationException) $body['errors'] = $error->errors;
    $json($status, $body);
}
