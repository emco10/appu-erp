<?php

require_once __DIR__ . '/quality-rules.php';

function app_reporting_quality_tracking_available(PDO $pdo): bool
{
    return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name IN ('tbl_reporting_quality_case','tbl_reporting_quality_event','tbl_reporting_quality_snapshot')")->fetchColumn() === 3;
}

function app_reporting_quality_review_states(): array
{
    return ['OPEN'=>'Abierta', 'IN_REVIEW'=>'En revisión', 'REVIEWED'=>'Revisada'];
}

function app_reporting_quality_full_scope(string $rule): bool
{
    foreach (app_reporting_quality_scope_permissions($rule) as $permission) {
        if (!app_can($permission)) return false;
    }
    return true;
}

function app_reporting_quality_scope_permissions(string $rule): array
{
    return match ($rule) {
        'movement_reference' => ['sales.view','logistics.view','purchases.view'],
        'line_integrity', 'overapplied' => ['sales.view','logistics.view','purchases.view'],
        default => [],
    };
}

function app_reporting_quality_cases(PDO $pdo, string $rule, array $rows): array
{
    if (!$rows) {
        return [];
    }
    $params = [$rule];
    foreach ($rows as $row) {
        array_push($params, $row['entity_id'], $row['scope_id'] ?? 0);
    }
    $tuples = implode(',',array_fill(0,count($rows),'(?,?)'));
    $query = $pdo->prepare("SELECT entity_id,scope_id,first_detected_at,review_status,assigned_to,version
        FROM tbl_reporting_quality_case WHERE rule_code=? AND (entity_id,scope_id) IN ({$tuples})");
    $query->execute($params);
    $cases = [];
    foreach ($query->fetchAll() as $case) {
        $cases[$case['entity_id'].':'.$case['scope_id']] = $case;
    }
    return $cases;
}

function app_reporting_quality_observations(PDO $pdo, string $rule, ?string $from = null, ?string $to = null): array
{
    $dated=$from!==null && $to!==null;
    $query = $pdo->prepare('SELECT observation_date AS label,evaluated_rows,exception_rows AS value,captured_at
        FROM tbl_reporting_quality_snapshot WHERE rule_code=? AND definition_version=?'
        .($dated?' AND observation_date>=? AND observation_date<=? ORDER BY observation_date':' ORDER BY observation_date DESC LIMIT 90'));
    $query->execute($dated?[$rule,app_reporting_quality_rule_version($rule),$from,$to]:[$rule,app_reporting_quality_rule_version($rule)]);
    $rows=$query->fetchAll();
    return $dated?$rows:array_reverse($rows);
}

function app_reporting_quality_trend(PDO $pdo, string $rule): array
{
    $rows=app_reporting_quality_observations($pdo,$rule);
    foreach ($rows as &$row) unset($row['captured_at']);
    unset($row);
    return $rows;
}

function app_reporting_quality_capture(PDO $pdo, string $rule, int $actor): array
{
    [$cte,$dataset,$params] = app_reporting_quality_dataset($rule);
    if ($dataset === '') {
        throw new InvalidArgumentException('La regla no tiene un universo verificable.');
    }
    $stats = $pdo->prepare($cte . " SELECT COUNT(*) AS evaluated,COUNT(detail) AS exceptions FROM ({$dataset}) measurement");
    $stats->execute($params);
    $counts = $stats->fetch();
    if (!(int)$counts['evaluated']) {
        throw new InvalidArgumentException('No hay registros evaluables para guardar la observación.');
    }
    $date = (string)$pdo->query('SELECT CURRENT_DATE()')->fetchColumn();
    $insert = $pdo->prepare('INSERT INTO tbl_reporting_quality_snapshot
        (rule_code,definition_version,observation_date,evaluated_rows,exception_rows,created_by) VALUES(?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE observation_date=tbl_reporting_quality_snapshot.observation_date');
    $insert->execute([$rule,app_reporting_quality_rule_version($rule),$date,$counts['evaluated'],$counts['exceptions'],$actor]);
    if (!$insert->rowCount()) {
        return ['created'=>false,'message'=>'La observación de hoy ya está registrada.'];
    }
    if ((int)$counts['exceptions'] > 0) {
        // Plain reads share the aggregate's snapshot without locking transactional source records.
        $read = $pdo->prepare($cte . " SELECT entity_id,COALESCE(scope_id,0) AS case_scope FROM ({$dataset}) measurement
            WHERE detail IS NOT NULL AND (entity_id>? OR (entity_id=? AND COALESCE(scope_id,0)>?))
            ORDER BY entity_id,case_scope LIMIT 500");
        $lastId = $lastScope = 0;
        do {
            $read->execute([...$params,$lastId,$lastId,$lastScope]);
            $batch = $read->fetchAll();
            if (!$batch) {
                break;
            }
            $last = $batch[count($batch)-1];
            $lastId = $last['entity_id'];
            $lastScope = $last['case_scope'];
            $values = implode(',',array_fill(0,count($batch),'(?,?,?)'));
            $bindings = [];
            foreach ($batch as $row) {
                array_push($bindings,$rule,$row['entity_id'],$row['case_scope']);
            }
            $tracking = $pdo->prepare("INSERT INTO tbl_reporting_quality_case(rule_code,entity_id,scope_id) VALUES {$values}
                ON DUPLICATE KEY UPDATE first_detected_at=tbl_reporting_quality_case.first_detected_at");
            $tracking->execute($bindings);
        } while (count($batch) === 500);
    }
    return ['created'=>true,'message'=>'Observación de calidad registrada.'];
}

function app_reporting_quality_review(PDO $pdo, string $rule, array $input, int $actor): array
{
    $id = app_reporting_integer($input,'entity_id',0,PHP_INT_MAX);
    $scope = ($input['scope_id'] ?? '') === '0' ? 0 : app_reporting_integer($input,'scope_id',0,PHP_INT_MAX);
    $version = ($input['version'] ?? null) === '0'
        ? 0 : app_reporting_integer($input,'version',-1,2147483647);
    $assigned = app_reporting_integer($input,'assigned_to',0,2147483647) ?: null;
    $state = $input['review_status'] ?? '';
    if (!$id || $version < 0 || !is_string($state) || !isset(app_reporting_quality_review_states()[$state])) {
        throw new InvalidArgumentException('Selecciona una excepción vigente y un estado de revisión válido.');
    }
    if ($assigned !== null) {
        $user = $pdo->prepare('SELECT id FROM tbl_user WHERE id=? AND active_status=1');
        $user->execute([$assigned]);
        if (!$user->fetchColumn()) {
            throw new InvalidArgumentException('El usuario asignado debe estar activo.');
        }
    }
    [$cte,$dataset,$params] = app_reporting_quality_dataset($rule);
    if ($dataset === '') {
        throw new InvalidArgumentException('La regla no tiene un universo verificable.');
    }
    $check = $pdo->prepare($cte . " SELECT 1 FROM ({$dataset}) measurement
        WHERE detail IS NOT NULL AND entity_id=? AND COALESCE(scope_id,0)=? LIMIT 1");
    $check->execute([...$params,$id,$scope]);
    if (!$check->fetchColumn()) {
        throw new InvalidArgumentException('La excepción ya no está presente en la consulta. Actualiza el reporte.');
    }

    $keys = [$rule,$id,$scope];
    $pdo->prepare('INSERT INTO tbl_reporting_quality_case(rule_code,entity_id,scope_id) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE first_detected_at=tbl_reporting_quality_case.first_detected_at')->execute($keys);
    $query = $pdo->prepare('SELECT review_status,assigned_to,version FROM tbl_reporting_quality_case
        WHERE rule_code=? AND entity_id=? AND scope_id=? FOR UPDATE');
    $query->execute($keys);
    $case = $query->fetch();
    if ((int)$case['version'] !== $version) {
        throw new DomainException('La revisión cambió. Actualiza el reporte antes de guardar.',409);
    }
    if ($case['review_status'] === $state && ($case['assigned_to'] === null ? null : (int)$case['assigned_to']) === $assigned) {
        return ['message'=>'La revisión ya tiene esos valores.'];
    }
    $version++;
    $pdo->prepare('UPDATE tbl_reporting_quality_case SET review_status=?,assigned_to=?,version=?
        WHERE rule_code=? AND entity_id=? AND scope_id=?')->execute([$state,$assigned,$version,...$keys]);
    $pdo->prepare('INSERT INTO tbl_reporting_quality_event(rule_code,entity_id,scope_id,review_status,assigned_to,version,created_by)
        VALUES (?,?,?,?,?,?,?)')->execute([...$keys,$state,$assigned,$version,$actor]);
    return ['message'=>'Revisión de calidad guardada.'];
}
