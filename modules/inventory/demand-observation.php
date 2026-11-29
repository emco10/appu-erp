<?php

require '../../global/connection.php';
require_once '../../global/demand-observation.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
app_require_permission('inventory.manage');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error'=>true,'message'=>'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    return;
}

try {
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
    $record = app_record_demand_observation($pdo, $_POST, (int)$_SESSION['loggedInUser']['USERID']);
    $pdo->commit();
    echo json_encode([
        'id'=>(int)$record['id'],
        'requested_qty'=>$record['requested_qty'],
        'available_qty'=>$record['available_qty'],
        'shortage_qty'=>$record['shortage_qty'],
        'created_at'=>$record['created_at'],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($error instanceof InvalidArgumentException) {
        http_response_code(422);
        $message=$error->getMessage();
    } elseif ($error instanceof DomainException && in_array($error->getCode(),[403,409],true)) {
        http_response_code($error->getCode());
        $message=$error->getMessage();
    } else {
        error_log('APPU demand observation: '.$error->getMessage());
        http_response_code(500);
        $message='No se pudo registrar la demanda. Intenta nuevamente.';
    }
    echo json_encode(['error'=>true,'message'=>$message], JSON_UNESCAPED_UNICODE);
}
