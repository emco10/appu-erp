<?php
require '../../global/connection.php';
require_once '../../global/document-numbering.php';
require_once '../../global/validation.php';
header('Content-Type: application/json; charset=utf-8');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
app_require_permission($method === 'GET' ? 'management.view' : 'management.manage');
try {
    if ($method === 'GET') {
        $rows = $pdo->query('SELECT id,document_type,series,series_year,next_number,number_padding,sunat_enabled,active_status
            FROM tbl_document_series ORDER BY document_type,series_year DESC,sunat_enabled DESC,series')->fetchAll();
        echo json_encode(['series'=>$rows, 'year'=>app_series_year(), 'prefixes'=>APP_ANNUAL_PREFIXES], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($method !== 'POST') { http_response_code(405); exit; }
    $action = $_POST['action'] ?? 'update';
    $pdo->beginTransaction();
    if ($action === 'plan') {
        $year = filter_var($_POST['year'] ?? null, FILTER_VALIDATE_INT);
        $items = $_POST['prefixes'] ?? [];
        if (!$year || !is_array($items)) throw new DomainException('Revisa el año y el formato.');
        app_series_plan($pdo, $year, $items);
        $message = 'Se habilitó la numeración del período seleccionado.';
    } elseif ($action === 'create') {
        [$next, $digits, $active] = app_series_numbers($_POST);
        $type = strtoupper(trim((string)($_POST['document_type'] ?? '')));
        $series = strtoupper(trim((string)($_POST['series'] ?? '')));
        $sunat = (int)($_POST['sunat_enabled'] ?? 0) === 1 ? 1 : 0;
        $formats = ['INVOICE'=>'/^F[A-Z0-9]{3}$/D', 'RECEIPT'=>'/^B[A-Z0-9]{3}$/D', 'CREDIT_NOTE'=>'/^[FB][A-Z0-9]{3}$/D', 'REMISSION_GUIDE'=>'/^T[A-Z0-9]{3}$/D'];
        if ((!isset(APP_ANNUAL_PREFIXES[$type]) && !isset($formats[$type])) || !preg_match('/^[A-Z0-9-]{1,10}$/D', $series)) {
            throw new DomainException('Revisa el tipo y el código de serie.');
        }
        if ($sunat && (!isset($formats[$type]) || !preg_match($formats[$type], $series))) {
            throw new DomainException('La serie no cumple el formato electrónico del documento.');
        }
        app_series_validate_size($type, $series, $next, $digits);
        app_check_shared_series($pdo, $type, $series);
        $statement = $pdo->prepare('INSERT INTO tbl_document_series (document_type,series,next_number,number_padding,sunat_enabled,active_status) VALUES (?,?,?,?,?,?)');
        $statement->execute([$type, $series, $next, $digits, $sunat, $active]);
        $message = 'Serie continua creada.';
    } elseif ($action === 'update') {
        [$next, $digits, $active] = app_series_numbers($_POST);
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new DomainException('Serie inválida.');
        $statement = $pdo->prepare('SELECT * FROM tbl_document_series WHERE id=? FOR UPDATE');
        $statement->execute([$id]);
        $row = $statement->fetch();
        if (!$row) throw new DomainException('La serie no existe.');
        if ($next < (int)$row['next_number']) throw new DomainException('El siguiente número no puede retroceder. Actualiza las series.');
        if (isset($_POST['original_next']) && (int)$_POST['original_next'] !== (int)$row['next_number']) {
            throw new DomainException('El correlativo cambió mientras editabas. Actualiza antes de guardar.', 409);
        }
        $code = $row['series'];
        if ($row['series_year'] !== null) {
            $year = (int)$row['series_year'];
            if ($year < app_series_year()) throw new DomainException('No se puede cambiar una serie de un año cerrado.');
            app_series_check_year($year, $next, $digits);
            if (isset($_POST['prefix'])) {
                $code = app_series_code(strtoupper(trim((string)$_POST['prefix'])), $year);
                if ($code !== $row['series']) {
                    if ((int)$row['next_number'] !== app_series_first_number($year) || app_series_last_number($pdo, $row['document_type'], $row['series']) > 0) {
                        throw new DomainException('La serie ya tiene documentos y su código no se puede cambiar.');
                    }
                    app_check_shared_series($pdo, $row['document_type'], $code);
                }
            }
        }
        app_series_validate_size($row['document_type'], $code, $next, $digits);
        $statement = $pdo->prepare('UPDATE tbl_document_series SET series=?,next_number=?,number_padding=?,active_status=? WHERE id=?');
        $statement->execute([$code,$next,$digits,$active,$id]);
        $message = 'Serie actualizada.';
    } else {
        throw new DomainException('Acción no válida.');
    }
    $pdo->commit();
    echo json_encode(['message'=>$message], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
        $error = new DomainException('Ya existe una serie con ese código o para ese tipo y año. Actualiza la lista. No se aplicaron cambios.', 409);
    }
    app_api_error($error, 'No se pudo guardar la numeración. Comprueba la configuración de series.');
}
