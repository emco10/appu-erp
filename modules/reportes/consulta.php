<?php

require '../../global/connection.php';
require_once '../../global/reporting/query.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => true, 'message' => 'Método no permitido.']);
    return;
}

$code = $_GET['report'] ?? '';
$report = is_string($code) ? (app_reporting_catalog()[$code] ?? null) : null;

try {
    if (!$report) {
        throw new InvalidArgumentException('Selecciona un reporte disponible.');
    }
    app_require_permission($report['permission']);
    foreach ($report['additional_permissions'] ?? [] as $permission) {
        app_require_permission($permission);
    }
    $format = $_GET['format'] ?? 'json';
    if (!in_array($format, ['json', 'csv', 'xlsx', 'pdf'], true)) {
        throw new InvalidArgumentException('Formato de descarga inválido.');
    }
    if ($format !== 'json') {
        app_require_permission('reports.export');
    }
    $filters = app_reporting_filters($_GET, $report);
    $result = app_reporting_run($pdo, $code, $report, $filters, $format !== 'json');
    if ($format !== 'json') {
        $exporters = [
            'csv' => ['text/csv; charset=utf-8', 'csv', 'app_reporting_export_csv'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsx', 'app_reporting_export_xlsx'],
            'pdf' => ['application/pdf', 'pdf', 'app_reporting_export_pdf'],
        ];
        [$contentType, $extension, $exporter] = $exporters[$format];
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="APPU-' . $code . '.' . $extension . '"');
        $exporter($result);
        return;
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (AppReportingPermissionException $exception) {
    http_response_code(403);
    echo json_encode(['error' => true, 'message' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    echo json_encode(['error' => true, 'message' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    error_log('APPU reporting: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => true, 'message' => 'No se pudo obtener el reporte. Reintenta la consulta.'], JSON_UNESCAPED_UNICODE);
}
