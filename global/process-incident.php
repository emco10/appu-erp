<?php

/** R22 foundation: callers must authorize, validate document access and own the transaction. */
function app_incident_code(mixed $value): string
{
    if (!is_string($value) || !preg_match('/^[A-Z][A-Z0-9_]{1,31}$/D', $value)) {
        throw new InvalidArgumentException('La clasificación de la incidencia es inválida.');
    }
    return $value;
}

function app_incident_text(mixed $value, int $minimum = 0): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen(trim($value)) < $minimum || mb_strlen($value) > 500 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
        throw new InvalidArgumentException('El texto de la incidencia es inválido.');
    }
    return trim($value);
}

function app_incident_create(PDO $pdo, array $data, int $actor): int
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    $process = app_incident_code($data['process'] ?? null);
    $stage = app_incident_code($data['stage'] ?? null);
    $type = app_incident_code($data['type'] ?? null);
    $symptom = app_incident_text($data['symptom'] ?? null, 5);
    $severity = $data['severity'] ?? null;
    if (!in_array($severity, ['LOW','MEDIUM','HIGH','CRITICAL'], true)) throw new InvalidArgumentException('La gravedad es inválida.');
    $occurred = $data['occurred_at'] ?? null;
    if (!is_string($occurred) || !($date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $occurred, new DateTimeZone('America/Lima'))) || $date->format('Y-m-d H:i:s') !== $occurred || $date > new DateTimeImmutable('now', new DateTimeZone('America/Lima'))) {
        throw new InvalidArgumentException('La fecha de ocurrencia debe ser válida y no futura.');
    }
    $documentType = $data['document_type'] ?? null;
    $documentId = $data['document_id'] ?? null;
    if (($documentType === null) !== ($documentId === null)) throw new InvalidArgumentException('El documento requiere tipo e ID.');
    if ($documentType !== null) {
        $documentType = app_incident_code($documentType);
        if (!is_int($documentId) || $documentId < 1 || $documentId > 2147483647) throw new InvalidArgumentException('El ID del documento es inválido.');
    }
    $responsible = $data['responsible_id'] ?? null;
    if ($responsible !== null && (!is_int($responsible) || $responsible < 1)) throw new InvalidArgumentException('El responsable es inválido.');
    $q = $pdo->prepare('INSERT INTO tbl_process_incident(process_code,stage_code,type_code,symptom,occurred_at,document_type,document_id,responsible_id,severity,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)');
    $q->execute([$process,$stage,$type,$symptom,$occurred,$documentType,$documentId,$responsible,$severity,$actor]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,new_status,actor_id) VALUES(?,1,'CREATED','OPEN',?)")->execute([$id,$actor]);
    return $id;
}

function app_incident_change_status(PDO $pdo, int $id, int $revision, string $status, string $note, int $actor): void
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    $note = app_incident_text($note, 5);
    $q = $pdo->prepare('SELECT status,revision FROM tbl_process_incident WHERE id=? FOR UPDATE');
    $q->execute([$id]); $current = $q->fetch(PDO::FETCH_ASSOC);
    if (!$current) throw new DomainException('La incidencia no existe.', 404);
    if ((int)$current['revision'] !== $revision) throw new DomainException('La incidencia cambió; vuelve a consultar.', 409);
    $transitions = ['OPEN'=>['IN_PROGRESS','RESOLVED','CANCELLED'], 'IN_PROGRESS'=>['OPEN','RESOLVED','CANCELLED'], 'RESOLVED'=>['OPEN'], 'CANCELLED'=>[]];
    if (!in_array($status, $transitions[$current['status']] ?? [], true)) throw new DomainException('La transición de estado no está permitida.', 409);
    $next = $revision + 1;
    $q = $pdo->prepare("UPDATE tbl_process_incident SET status=?, resolved_at=IF(?='RESOLVED',NOW(),NULL), revision=? WHERE id=? AND revision=?");
    $q->execute([$status,$status,$next,$id,$revision]);
    if ($q->rowCount() !== 1) throw new DomainException('La incidencia cambió; vuelve a consultar.', 409);
    $pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,note,actor_id) VALUES(?,?,'STATUS_CHANGED',?,?,?,?)")
        ->execute([$id,$next,$current['status'],$status,$note,$actor]);
}
