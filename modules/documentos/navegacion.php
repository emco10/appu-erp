<?php
declare(strict_types=1);

require __DIR__ . '/../../global/connection.php';
require_once __DIR__ . '/../../global/document-flow-query.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

function app_navigation_response(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    app_navigation_response(405, ['message' => 'La navegación solo admite consultas.']);
}

$type = $_GET['type'] ?? '';
if (!is_string($type)) {
    app_navigation_response(422, ['message' => 'Selecciona un tipo de documento válido.']);
}

$catalog = app_document_flow_catalog();
$catalog['service_order'] = $catalog['order'];
$catalog['inventory_entry'] = ['table' => 'tbl_inventory_document', 'permission' => 'inventory.view'];
$catalog['inventory_issue'] = $catalog['inventory_entry'];
$catalog['stock_transfer'] = ['table' => 'tbl_inventory_transfer', 'permission' => 'inventory.view'];
if (!isset($catalog[$type])) {
    app_navigation_response(422, ['message' => 'Selecciona un tipo de documento válido.']);
}
$source = $catalog[$type];
app_require_permission($source['permission']);

$raw = $_GET['id'] ?? null;
$id = $raw === null ? 0 : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    app_navigation_response(422, ['message' => 'Selecciona un documento válido.']);
}

$from = match ($type) {
    'quotation' => $catalog['quotation']['table'],
    'sales_order' => $catalog['sales_order']['table'],
    'remission_guide' => $catalog['remission_guide']['table'],
    'invoice' => $catalog['invoice']['table'],
    'receipt' => $catalog['receipt']['table'],
    'credit_note' => $catalog['credit_note']['table'],
    'purchase_request' => $catalog['purchase_request']['table'],
    'order' => 'tbl_order WHERE type = 1',
    'service_order' => 'tbl_order WHERE type = 2',
    'purchase' => $catalog['purchase']['table'],
    'goods_receipt' => $catalog['goods_receipt']['table'],
    'landed_cost' => $catalog['landed_cost']['table'],
    'inventory_entry' => "tbl_inventory_document WHERE document_type = 'ENTRY'",
    'inventory_issue' => "tbl_inventory_document WHERE document_type = 'ISSUE'",
    'stock_transfer' => 'tbl_inventory_transfer',
    'incoming_payment' => $catalog['incoming_payment']['table'],
    'outgoing_payment' => $catalog['outgoing_payment']['table'],
};

try {
    // The table and scope come exclusively from server-owned document definitions.
    // All positions come from a single statement and the same database snapshot.
    $query = $pdo->prepare(
        "SELECT MAX(id) AS first_id, MIN(id) AS last_id,
            MIN(CASE WHEN id > ? THEN id END) AS previous_id,
            MAX(CASE WHEN id < ? THEN id END) AS next_id,
            COUNT(*) AS total, COUNT(CASE WHEN id >= ? THEN 1 END) AS position,
            COUNT(CASE WHEN id = ? THEN 1 END) AS current_found
         FROM {$from}"
    );
    $query->execute([$id, $id, $id, $id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if ($id && !(int) $row['current_found']) {
        app_navigation_response(404, ['message' => 'El documento no pertenece a esta consulta.']);
    }
    app_navigation_response(200, [
        'id' => $id ? (string) $id : null,
        'position' => $id ? (int) $row['position'] : 0,
        'total' => (int) $row['total'],
        'first' => isset($row['first_id']) ? (string) $row['first_id'] : null,
        'prev' => $id && isset($row['previous_id']) ? (string) $row['previous_id'] : null,
        'next' => $id
            ? (isset($row['next_id']) ? (string) $row['next_id'] : null)
            : (isset($row['first_id']) ? (string) $row['first_id'] : null),
        'last' => isset($row['last_id']) ? (string) $row['last_id'] : null,
    ]);
} catch (Throwable $exception) {
    error_log('APPU document navigation failed for ' . $type);
    app_navigation_response(500, ['message' => 'No se pudo cargar la navegación. Reintenta la consulta.']);
}
