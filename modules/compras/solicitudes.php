<?php
require '../../global/connection.php';
require_once '../../global/document-history.php';
require_once '../../global/master-data-validation.php';
require_once '../../global/document-numbering.php';
require_once '../../global/commercial-line-dimensions.php';
require_once '../../global/document-engine.php';

header('Content-Type: application/json; charset=utf-8');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$json = static function (int $status, array $payload): void { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE); exit; };

function purchase_request_snapshot(PDO $pdo, int $id, bool $lock = false): ?array
{
    $header = $pdo->prepare('SELECT * FROM tbl_purchase_request WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
    $header->execute([$id]);
    $request = $header->fetch();
    if (!$request) return null;

    $lines = $pdo->prepare('SELECT request_detail.*, product.unit_value AS unit_value FROM tbl_purchase_request_detail request_detail LEFT JOIN tbl_product product ON product.id=request_detail.product_id WHERE request_detail.request_id=? ORDER BY request_detail.id');
    $lines->execute([$id]);
    $details = $lines->fetchAll();
    $fields = $pdo->prepare("SELECT field_definition_id,field_value FROM tbl_custom_field_value WHERE entity='purchase_request' AND record_id=? ORDER BY field_definition_id");
    $fields->execute([$id]);
    $customValues = $fields->fetchAll(PDO::FETCH_KEY_PAIR);

    $storedDetails = $details;
    foreach ($storedDetails as &$detail) unset($detail['unit_value']);
    unset($detail);
    $request['version'] = hash('sha256', json_encode([$request,$storedDetails,$customValues], JSON_THROW_ON_ERROR));
    $request['details'] = $details;
    $request['custom_fields'] = $customValues;
    return $request;
}

if ($method === 'GET') {
    app_require_permission('purchases.view');
    if (isset($_GET['employees'])) {
        $employees = $pdo->query("SELECT id, CONCAT_WS(' ', name, last_name_1, last_name_2) AS text FROM tbl_employee WHERE active_status = 1 ORDER BY name, last_name_1")->fetchAll();
        array_unshift($employees, ['id' => '', 'text' => 'Seleccione un empleado']);
        $json(200, ['employees' => $employees]);
    }
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id !== false && $id !== null && $id > 0) {
        try {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $pdo->beginTransaction();
            $request = purchase_request_snapshot($pdo, $id);
            if ($request) {
                $employee = $pdo->prepare("SELECT CONCAT_WS(' ',name,last_name_1,last_name_2) FROM tbl_employee WHERE id=?");
                $employee->execute([$request['requester_id']]);
                $request['requester_name'] = (string)$employee->fetchColumn();
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('APPU purchase request detail: '.$error->getMessage());
            $json(500, ['error'=>'No se pudo consultar la solicitud de compra.']);
        }
        if (!$request) $json(404, ['error' => 'Solicitud no encontrada.']);
        $json(200, ['request' => $request]);
    }
    $status = trim((string)($_GET['status'] ?? ''));
    $where = $status !== '' ? ' WHERE request.status = :status' : '';
    $statement = $pdo->prepare("SELECT request.id, request.number, request.status, request.issue_date, request.required_date, request.currency, request.total_estimate, request.observation, CONCAT_WS(' ', employee.name, employee.last_name_1, employee.last_name_2) AS requester_name FROM tbl_purchase_request request LEFT JOIN tbl_employee employee ON employee.id = request.requester_id{$where} ORDER BY request.id DESC");
    if ($status !== '') $statement->bindValue(':status', $status);
    $statement->execute();
    $json(200, ['requests' => $statement->fetchAll()]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    $json(405, ['error'=>'Método no permitido.']);
}
app_require_permission('purchases.manage');
$action = strtolower(trim((string)($_POST['action'] ?? 'save')));
try {
    if ($action === 'cancel') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $cancellationReason = trim((string) ($_POST['reason'] ?? ''));
        if ($id === false || $id < 1) throw new InvalidArgumentException('Solicitud inválida.');
        if (mb_strlen($cancellationReason) < 5 || mb_strlen($cancellationReason) > 500) throw new InvalidArgumentException('Indica un motivo de cancelacion de al menos 5 caracteres.');
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT number,status FROM tbl_purchase_request WHERE id = ? FOR UPDATE');
        $statement->execute([$id]);
        $request = $statement->fetch();
        if (!$request) throw new RuntimeException('Solicitud no encontrada.');
        if ($request['status'] === 'Convertida') {
            throw new DomainException('La solicitud ya fue convertida en una orden de compra y no se puede cancelar desde aquí.');
        }
        if ($request['status'] !== 'Cancelada') {
            $pdo->prepare("UPDATE tbl_purchase_request SET status = 'Cancelada', last_update = NOW() WHERE id = ?")->execute([$id]);
            app_record_document_status($pdo, 'purchase_request', (int)$id, (string)$request['number'], (string)$request['status'], 'Cancelada', 'Cancelacion', (int)$_SESSION['loggedInUser']['USERID'], $cancellationReason);
        }
        $pdo->commit();
        $json(200, ['message' => 'Solicitud cancelada correctamente.']);
    }

    $userId = (int) $_SESSION['loggedInUser']['USERID'];
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
    $replay = app_document_request_start($pdo, 'purchase_request_save', $_POST, $userId);
    if ($replay !== null) {
        $pdo->commit();
        $json(200, $replay);
    }
    $inputId = $_POST['id'] ?? '';
    $id = $inputId === '' ? null : filter_var($inputId, FILTER_VALIDATE_INT);
    if ($inputId !== '' && (!$id || $id < 1)) throw new InvalidArgumentException('Solicitud inválida.');
    $requesterId = filter_var($_POST['requester_id'] ?? 0, FILTER_VALIDATE_INT);
    $issueDate = trim((string)($_POST['issue_date'] ?? date('Y-m-d')));
    $requiredDate = trim((string)($_POST['required_date'] ?? $issueDate));
    $currency = trim((string)($_POST['currency'] ?? 'PEN')) ?: 'PEN';
    $observation = trim((string)($_POST['observation'] ?? ''));
    $details = json_decode((string)($_POST['details'] ?? ''), true);
    if (!is_array($details) || $details === []) throw new InvalidArgumentException('Agrega al menos un artículo a la solicitud.');
    $issueObject=DateTimeImmutable::createFromFormat('!Y-m-d',$issueDate);$requiredObject=DateTimeImmutable::createFromFormat('!Y-m-d',$requiredDate);
    if(!$issueObject||$issueObject->format('Y-m-d')!==$issueDate||!$requiredObject||$requiredObject->format('Y-m-d')!==$requiredDate)throw new InvalidArgumentException('Las fechas de la solicitud no son validas.');
    if($requiredObject<$issueObject)throw new InvalidArgumentException('La fecha requerida no puede ser anterior a la fecha de solicitud.');
    $currency=strtoupper($currency);if(!in_array($currency,['PEN','USD'],true))throw new InvalidArgumentException('La moneda seleccionada no es valida.');
    if ($requesterId === false || $requesterId < 1) throw new InvalidArgumentException('Selecciona un solicitante válido.');
    $requesterStatement = $pdo->prepare('SELECT id FROM tbl_employee WHERE id = ? AND active_status=1 LIMIT 1');
    $requesterStatement->execute([$requesterId]);
    if (!$requesterStatement->fetchColumn()) throw new InvalidArgumentException('El solicitante seleccionado no existe.');
    $normalized = [];
    $total = 0.0;
    $seenProducts=[];$productStatement=$pdo->prepare('SELECT code,name,description FROM tbl_product WHERE id=? AND active_status=1');
    foreach ($details as $detail) {
        $productId = filter_var($detail['product_id'] ?? 0, FILTER_VALIDATE_INT); $productId = $productId === false ? 0 : $productId;
        $quantity = filter_var($detail['quantity'] ?? null, FILTER_VALIDATE_INT);
        $price = filter_var($detail['estimated_unit_price'] ?? 0, FILTER_VALIDATE_FLOAT); $price = $price === false ? 0 : $price;
        $discount = filter_var(($detail['discount_rate'] ?? '') === '' ? 0 : $detail['discount_rate'], FILTER_VALIDATE_FLOAT);
        $name = trim((string)($detail['item_name'] ?? ''));
        if ($productId < 1 || $name === '' || $quantity === false || $quantity <= 0 || $price < 0 || $discount === false || $discount < 0 || $discount > 100) throw new InvalidArgumentException('Detalle de solicitud inválido.');
        if(isset($seenProducts[$productId]))throw new InvalidArgumentException('No repitas un articulo; consolida la cantidad en una sola linea.');$seenProducts[$productId]=true;
        app_validate_product_reference($pdo, $productId);$productStatement->execute([$productId]);$product=$productStatement->fetch();
        $dimensions=app_commercial_line_dimensions($detail,'Línea de solicitud');
        $line = round($quantity * $price * (1-(float)$discount/100),2); $total += $line;
        $normalized[] = [$productId, (string)$product['code'], (string)$product['name'], (string)$product['description'], $quantity, $price, (float)$discount, $line, $dimensions['project_code'], $dimensions['cost_center_code'], $dimensions['lot_number'], $dimensions['serial_number'], $dimensions['expiration_date']];
    }
    if ($id === null) {
        $number = app_next_document_number($pdo, 'PURCHASE_REQUEST', 'SC');
        $statement = $pdo->prepare("INSERT INTO tbl_purchase_request (number,status,requester_id,issue_date,required_date,currency,observation,total_estimate,created_by) VALUES (?, 'Pendiente', ?, ?, ?, ?, ?, ?, ?)");
        $statement->execute([$number, $requesterId ?: 0, $issueDate, $requiredDate, $currency, $observation, $total, (int)$_SESSION['loggedInUser']['USERID']]);
        $id = (int)$pdo->lastInsertId();
        $previous = '';
    } else {
        $existing = purchase_request_snapshot($pdo, $id, true);
        if (!$existing) throw new DomainException('Solicitud no encontrada.');
        $version = $_POST['version'] ?? '';
        if (!is_string($version) || !hash_equals($existing['version'], $version)) {
            throw new DomainException('La solicitud cambió desde que la abriste. Consulta la versión actual antes de guardar.', 409);
        }
        if ($existing['status'] !== 'Pendiente') throw new DomainException('Solo se pueden editar solicitudes pendientes.', 409);
        $number = $existing['number']; $previous = $existing['status'];
        $pdo->prepare('UPDATE tbl_purchase_request SET requester_id=?,issue_date=?,required_date=?,currency=?,observation=?,total_estimate=?,last_update=NOW() WHERE id=?')->execute([$requesterId ?: 0, $issueDate, $requiredDate, $currency, $observation, $total, $id]);
        $pdo->prepare('DELETE FROM tbl_purchase_request_detail WHERE request_id = ?')->execute([$id]);
    }
    $insert = $pdo->prepare('INSERT INTO tbl_purchase_request_detail (request_id,product_id,item_code,item_name,description,quantity,estimated_unit_price,discount_rate,line_total,project_code,cost_center_code,lot_number,serial_number,expiration_date) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($normalized as $row) $insert->execute(array_merge([$id], $row));
    app_save_custom_fields($pdo, 'purchase_request', (int) $id, is_array($_POST['custom_field'] ?? null) ? $_POST['custom_field'] : []);
    if ($previous === '') app_record_document_status($pdo, 'purchase_request', (int)$id, $number, '', 'Pendiente', 'Creacion', (int)$_SESSION['loggedInUser']['USERID'], 'Solicitud creada.');
    $result = ['id' => $id, 'number' => $number, 'message' => 'Solicitud de compra guardada correctamente.'];
    app_document_request_finish($pdo, 'purchase_request_save', $_POST, $userId, 'purchase_request', (int) $id, $result);
    $pdo->commit();
    $json(200, $result);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('APPU purchase request error: ' . $exception->getMessage());
    $message = $exception instanceof DomainException || $exception instanceof InvalidArgumentException || $exception instanceof AppValidationException
        ? $exception->getMessage()
        : 'No se pudo procesar la solicitud de compra.';
    $json($exception->getCode() === 409 ? 409 : 422, ['error' => $message]);
}
