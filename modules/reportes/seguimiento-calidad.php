<?php

require '../../global/connection.php';
require_once '../../global/reporting/query.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error'=>true,'message'=>'Método no permitido.'],JSON_UNESCAPED_UNICODE);
    return;
}
app_require_permission('reports.view');
app_require_permission('reports.audit.view');
app_require_permission('reports.audit.manage');
try {
    $rule = $_POST['rule'] ?? '';
    $config = is_string($rule) ? (app_reporting_quality_rules()[$rule] ?? null) : null;
    if (!$config) {
        throw new InvalidArgumentException('Selecciona una regla disponible.');
    }
    app_require_permission($config['permission']);
    $action = $_POST['action'] ?? '';
    if (!in_array($action,['capture','review'],true)) {
        throw new InvalidArgumentException('Selecciona una acción de calidad válida.');
    }
    if (!app_reporting_quality_tracking_available($pdo)) {
        http_response_code(503);
        echo json_encode(['error'=>true,'message'=>'El seguimiento de calidad no está disponible en este entorno.'],JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($action === 'capture' && !app_reporting_quality_full_scope($rule)) {
        throw new AppReportingPermissionException('La observación requiere acceso a todas las fuentes de la regla.');
    }
    $actor = (int)$_SESSION['loggedInUser']['USERID'];
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    $result = $action === 'capture'
        ? app_reporting_quality_capture($pdo,$rule,$actor)
        : app_reporting_quality_review($pdo,$rule,$_POST,$actor);
    $pdo->commit();
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    [$status,$message] = match (true) {
        $exception instanceof AppReportingPermissionException => [403,$exception->getMessage()],
        $exception instanceof InvalidArgumentException => [422,$exception->getMessage()],
        $exception instanceof DomainException && $exception->getCode() === 409 => [409,$exception->getMessage()],
        default => [500,'No se pudo guardar el seguimiento de calidad.'],
    };
    if ($status === 500) {
        error_log('APPU quality tracking: '.$exception->getMessage());
    }
    http_response_code($status);
    echo json_encode(['error'=>true,'message'=>$message],JSON_UNESCAPED_UNICODE);
}
