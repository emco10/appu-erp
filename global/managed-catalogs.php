<?php
require_once __DIR__ . '/validation.php';

// These native fields store a snapshot of the label. Custom fields store value_code.
const APP_EMPLOYEE_CATALOGS = [
    'CARGO_EMPLEADO' => ['empleado_cargo', 'job'],
    'ESTADO_CIVIL' => ['empleado_estado_civ', 'civil_status'],
    'GRADO_ESTUDIO' => ['empleado_grado_est', 'study_level'],
    'DOC_EMPLEADO' => ['empleado_tipodoc', 'id_doc_type'],
];

function app_catalog_native(string $code): bool
{
    return isset(APP_EMPLOYEE_CATALOGS[$code]) || $code === 'MEDIO_PAGO';
}

function app_catalog_limit(string $code): int
{
    return app_catalog_native($code) ? 50 : 120;
}

function app_catalog_labels(PDO $pdo, array $codes, bool $lock = false): array
{
    $result = array_fill_keys($codes, []);
    if (!$codes) return $result;
    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $query = $pdo->prepare("SELECT l.code, o.value_code, o.label
        FROM tbl_app_value_list l JOIN tbl_app_value_option o ON o.list_id=l.id
        WHERE l.code IN ($placeholders) AND l.active_status=1 AND o.active_status=1
        ORDER BY l.id, o.sort_order, o.label, o.id" . ($lock ? ' LOCK IN SHARE MODE' : ''));
    $query->execute($codes);
    foreach ($query as $row) $result[$row['code']][$row['value_code']] = $row['label'];
    return $result;
}

function app_catalog_options(array $catalogs, string $code, string $default = ''): void
{
    if ($default !== '' && !isset($catalogs[$code][$default])) {
        echo '<option value="" selected>Seleccione un medio activo</option>';
    }
    foreach ($catalogs[$code] as $key => $label) {
        $text = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<option value="' . $text . '"' . ($default === $key ? ' selected' : '') . '>' . $text . '</option>';
    }
}

function app_validate_employee_catalogs(PDO $pdo, array $input, array $current): void
{
    $catalogs = app_catalog_labels($pdo, array_keys(APP_EMPLOYEE_CATALOGS), true);
    $errors = [];
    foreach (APP_EMPLOYEE_CATALOGS as $code => [$field, $column]) {
        $value = $input[$field] ?? null;
        if (is_string($value) && ($value === '' || $value === ($current[$column] ?? null) || in_array($value, $catalogs[$code], true))) continue;
        $errors[] = app_field_error($field, 'INVALID_REFERENCE', 'Elige una opción activa o conserva el valor anterior. Actualiza la página si el catálogo cambió.');
    }
    if ($errors) throw new AppValidationException($errors);
}

// Lock the parent first so concurrent writes cannot create two equal options.
function app_save_catalog_option(PDO $pdo, array $input): void
{
    $listId = filter_var($input['list_id'] ?? '', FILTER_VALIDATE_INT);
    $id = filter_var(($input['option_id'] ?? '') === '' ? 0 : $input['option_id'], FILTER_VALIDATE_INT);
    $order = filter_var($input['sort_order'] ?? 0, FILTER_VALIDATE_INT);
    $label = is_string($input['label'] ?? null) ? trim($input['label']) : '';
    $key = is_string($input['value_code'] ?? null) ? strtoupper(trim($input['value_code'])) : '';
    if (!$listId || $listId < 1 || $id === false || $id < 0 || $order === false || $order < -2147483648 || $order > 2147483647) {
        throw new DomainException('Revisa el catálogo, la opción y el orden.');
    }
    $pdo->beginTransaction();
    $list = $pdo->prepare('SELECT code FROM tbl_app_value_list WHERE id=? AND active_status=1 FOR UPDATE');
    $list->execute([$listId]);
    $code = $list->fetchColumn();
    if (!$code) throw new DomainException('Selecciona un catálogo activo.');
    $limit = app_catalog_limit($code);
    if ($label === '' || mb_strlen($label) > $limit || preg_match('/[<>\p{C}]/u', $label)) {
        throw new DomainException("Escribe un nombre válido de hasta $limit caracteres.");
    }
    if (isset(APP_EMPLOYEE_CATALOGS[$code]) && preg_match('/[^\x20-\x7E\x{00A0}-\x{00FF}]/u', $label)) {
        throw new DomainException('Usa caracteres compatibles con la ficha del empleado.');
    }
    if (!$id && $key === '' && app_catalog_native($code)) $key = 'OP_' . strtoupper(bin2hex(random_bytes(8)));
    if (!preg_match('/^[A-Z][A-Z0-9_]{1,59}$/D', $key)) throw new DomainException('Revisa el código de la opción.');
    if ($id) {
        $check = $pdo->prepare('SELECT value_code FROM tbl_app_value_option WHERE list_id=? AND id=? FOR UPDATE');
        $check->execute([$listId, $id]);
        if ($check->fetchColumn() !== $key) throw new DomainException('Conserva el catálogo y el código de la opción.');
    }
    $duplicate = $pdo->prepare('SELECT id FROM tbl_app_value_option WHERE list_id=? AND id<>? AND (value_code=? OR label=?)');
    $duplicate->execute([$listId, $id, $key, $label]);
    if ($duplicate->fetchColumn()) throw new DomainException('Ese código o nombre ya existe. Revisa también las opciones inactivas.');
    if ($id) {
        $pdo->prepare('UPDATE tbl_app_value_option SET label=?, sort_order=? WHERE id=?')->execute([$label, $order, $id]);
    } else {
        $pdo->prepare('INSERT INTO tbl_app_value_option (list_id,value_code,label,sort_order) VALUES (?,?,?,?)')->execute([$listId, $key, $label, $order]);
    }
    $pdo->commit();
}

function app_toggle_catalog_option(PDO $pdo, array $input): void
{
    $id = filter_var($input['option_id'] ?? '', FILTER_VALIDATE_INT);
    $active = filter_var($input['active_status'] ?? '', FILTER_VALIDATE_INT);
    if (!$id || !in_array($active, [0,1], true)) throw new DomainException('Opción o estado inválido.');
    $pdo->beginTransaction();
    $query = $pdo->prepare('SELECT l.id, l.code FROM tbl_app_value_list l
        WHERE l.id=(SELECT list_id FROM tbl_app_value_option WHERE id=?) FOR UPDATE');
    $query->execute([$id]);
    $list = $query->fetch();
    if (!$list) throw new DomainException('La opción no existe.');
    if (!$active && $list['code'] === 'MEDIO_PAGO') {
        $others = $pdo->prepare('SELECT COUNT(*) FROM tbl_app_value_option WHERE list_id=? AND id<>? AND active_status=1');
        $others->execute([$list['id'], $id]);
        if (!$others->fetchColumn()) throw new DomainException('Debe quedar al menos un medio de pago activo.');
    }
    $pdo->prepare('UPDATE tbl_app_value_option SET active_status=? WHERE id=?')->execute([$active, $id]);
    $pdo->commit();
}
