<?php
require_once __DIR__ . '/document-flow-query.php';

/** R22 foundation: callers must authorize, validate document access and own the transaction. */
function app_incident_taxonomy(): array
{
    return [
        'LOGISTICA' => [
            'stages' => ['PREPARACION', 'DESPACHO', 'TRANSPORTE', 'ENTREGA', 'OTRA'],
            'types' => ['RETRASO', 'DANO', 'FALTANTE', 'DOCUMENTACION', 'OTRA'],
        ],
        'VENTAS' => [
            'stages' => ['SOLICITUD', 'COTIZACION', 'ORDEN', 'ENTREGA', 'OTRA'],
            'types' => ['RETRASO', 'INFORMACION', 'DOCUMENTACION', 'OTRA'],
        ],
    ];
}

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

/** A reference is valid only for a known document type visible to this user. */
function app_incident_document_access(?string $type): void
{
    if ($type === null) return;
    $catalog=app_document_flow_catalog();
    if (!isset($catalog[$type]) || !app_can($catalog[$type]['permission'])) {
        throw new DomainException('No tienes acceso al documento vinculado.',403);
    }
}

/** Batch existence checks by authorized type. A missing row does not imply why it is missing. */
function app_incident_document_presence(PDO $pdo, array $references): array
{
    $catalog=app_document_flow_catalog();$groups=[];$found=[];$unavailable=[];
    foreach ($references as $reference) {
        $type=$reference['document_type']??null;$id=(int)($reference['document_id']??0);
        if ($type===null) continue;
        app_incident_document_access($type);
        if ($id<1 || !isset($catalog[$type])) throw new InvalidArgumentException('Referencia documental inválida.');
        $groups[$type][$id]=$id;
    }
    if (!$groups) return ['found'=>[],'unavailable'=>[]];
    $tables=array_values(array_unique(array_map(static fn($type)=>$catalog[$type]['table'],array_keys($groups))));
    $q=$pdo->prepare('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('.implode(',',array_fill(0,count($tables),'?')).')');
    $q->execute($tables);$available=array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN),true);
    foreach ($groups as $type=>$ids) {
        $table=$catalog[$type]['table'];
        if (!isset($available[$table])) { $unavailable[$type]=true; continue; }
        foreach (array_chunk(array_values($ids),500) as $chunk) {
            $q=$pdo->prepare('SELECT id FROM '.$table.' WHERE id IN ('.implode(',',array_fill(0,count($chunk),'?')).')');
            $q->execute($chunk);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) $found[$type][(int)$id]=true;
        }
    }
    return ['found'=>$found,'unavailable'=>$unavailable];
}

/** Lookup metadata is a fixed adapter for the physical document catalog, never request SQL. */
function app_incident_search_documents(PDO $pdo, mixed $type, mixed $term): array
{
    $fields = [
        'quotation'=>['number','date'], 'sales_order'=>['number','issue_date'],
        'remission_guide'=>['number','issue_date'], 'invoice'=>['series','date'],
        'receipt'=>['series','date'], 'credit_note'=>['series','date'],
        'purchase_request'=>['number','issue_date'], 'order'=>['number','issue_date'],
        'purchase'=>['number','issue_date'], 'goods_receipt'=>['number','receipt_date'],
        'incoming_payment'=>['payment_number','payment_date'], 'outgoing_payment'=>['payment_number','payment_date'],
        'landed_cost'=>['number','cost_date'],
    ];
    if (!is_string($type) || !isset($fields[$type],app_document_flow_catalog()[$type])) throw new InvalidArgumentException('Selecciona un tipo documental válido.');
    app_incident_document_access($type);
    if (!is_string($term) || !mb_check_encoding($term,'UTF-8') || mb_strlen(trim($term))<2 || mb_strlen($term)>50 || preg_match('/[[:cntrl:]]/',$term)) throw new InvalidArgumentException('Busca con 2 a 50 caracteres.');
    [$numberField,$dateField]=$fields[$type];
    $number=$numberField==='series' ? "CONCAT_WS('-',NULLIF(series,''),number)" : $numberField;
    $table=app_document_flow_catalog()[$type]['table'];
    $q=$pdo->prepare("SELECT id,$number AS document_number,$dateField AS document_date FROM $table WHERE LOCATE(?, $number)>0 ORDER BY $dateField DESC,id DESC LIMIT 20");
    $q->execute([trim($term)]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function app_incident_validate_document(PDO $pdo, mixed $type, mixed $id): array
{
    if ($type === '' || $type === null) $type=null;
    if ($id === '' || $id === null) $id=null;
    if (($type === null) !== ($id === null)) throw new InvalidArgumentException('El documento requiere tipo e ID.');
    if ($type === null) return [null,null];
    if (!is_string($type) || !isset(app_document_flow_catalog()[$type])) throw new InvalidArgumentException('El tipo de documento no es compatible.');
    app_incident_document_access($type);
    $id=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    if (!$id) throw new InvalidArgumentException('El ID del documento es inválido.');
    $table=app_document_flow_catalog()[$type]['table'];
    $q=$pdo->prepare('SELECT id FROM '.$table.' WHERE id=?');$q->execute([$id]);
    if (!$q->fetchColumn()) throw new DomainException('El documento seleccionado no existe.',404);
    return [$type,(int)$id];
}

/** Reference changes preserve both endpoints in a versioned audit event. */
function app_incident_change_reference(PDO $pdo, int $id, int $revision, mixed $type, mixed $documentId, string $reason, int $actor): void
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    $reason=app_incident_text($reason,5);
    $q=$pdo->prepare('SELECT status,revision,document_type,document_id FROM tbl_process_incident WHERE id=? FOR UPDATE');
    $q->execute([$id]);$current=$q->fetch(PDO::FETCH_ASSOC);
    if (!$current) throw new DomainException('La incidencia no existe.',404);
    if ((int)$current['revision']!==$revision) throw new DomainException('La incidencia cambió; vuelve a consultar.',409);
    if ($current['status']==='CANCELLED') throw new DomainException('No se puede modificar una incidencia anulada.',409);
    app_incident_document_access($current['document_type']);
    [$newType,$newId]=app_incident_validate_document($pdo,$type,$documentId);
    $oldId=$current['document_id']===null ? null : (int)$current['document_id'];
    if ($current['document_type']===$newType && $oldId===$newId) return;
    $next=$revision+1;
    $q=$pdo->prepare('UPDATE tbl_process_incident SET document_type=?,document_id=?,revision=? WHERE id=? AND revision=?');
    $q->execute([$newType,$newId,$next,$id,$revision]);
    if ($q->rowCount()!==1) throw new DomainException('La incidencia cambió; vuelve a consultar.',409);
    $q=$pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,note,previous_data,new_data,actor_id) VALUES(?,?,'REFERENCE_CHANGED',?,?,?,?,?,?)");
    $q->execute([$id,$next,$current['status'],$current['status'],$reason,json_encode(['document_type'=>$current['document_type'],'document_id'=>$oldId],JSON_THROW_ON_ERROR),json_encode(['document_type'=>$newType,'document_id'=>$newId],JSON_THROW_ON_ERROR),$actor]);
}

/** An event can outlive the user's permission to read either referenced document. */
function app_incident_redact_reference_events(array $events): array
{
    foreach ($events as &$event) {
        if (($event['event_type']??null)==='COST_CHANGED' && !app_can('reports.cost.view')) {
            $event['previous_data']=null; $event['new_data']=null; $event['note']=''; $event['cost_redacted']=true;
            continue;
        }
        if (($event['event_type']??null)!=='REFERENCE_CHANGED') continue;
        $visible=true;
        foreach (['previous_data','new_data'] as $field) {
            $value=json_decode((string)($event[$field]??''),true);
            if (!is_array($value) || !array_key_exists('document_type',$value) || !array_key_exists('document_id',$value)) { $visible=false; break; }
            $type=$value['document_type'];$id=$value['document_id'];
            if (($type===null && $id!==null) || ($type!==null && (!is_int($id) || $id<1))) { $visible=false; break; }
            if ($type!==null && (!is_string($type) || !isset(app_document_flow_catalog()[$type]) || !app_can(app_document_flow_catalog()[$type]['permission']))) { $visible=false; break; }
            $event[$field]=json_encode(['document_type'=>$type,'document_id'=>$id],JSON_THROW_ON_ERROR);
        }
        if (!$visible) { $event['previous_data']=null; $event['new_data']=null; $event['note']=''; $event['reference_redacted']=true; }
    }
    unset($event);
    return $events;
}

/** An absent measurement differs from zero; decimal input is never parsed as float. */
function app_incident_set_rework_cost(PDO $pdo, int $id, int $revision, mixed $amount, mixed $currency, int $actor): void
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    if (!app_can('reports.cost.view')) throw new DomainException('No tienes permiso para gestionar costos.',403);
    if ($amount==='' || $amount===null) $amount=null;
    if ($currency==='' || $currency===null) $currency=null;
    if (($amount===null)!==($currency===null)) throw new InvalidArgumentException('Indica tanto el costo como su moneda, o deja ambos vacíos.');
    if ($amount!==null) {
        if (!is_string($amount) || !preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D',$amount,$match)) throw new InvalidArgumentException('El costo debe ser un importe no negativo con hasta dos decimales.');
        if (!is_string($currency) || !in_array($currency,['PEN','USD','EUR'],true)) throw new InvalidArgumentException('Selecciona una moneda admitida.');
        $amount=(ltrim($match[1],'0') ?: '0').'.'.str_pad($match[2]??'',2,'0');
    }
    $q=$pdo->prepare('SELECT status,revision,rework_cost,rework_currency FROM tbl_process_incident WHERE id=? FOR UPDATE');
    $q->execute([$id]);$current=$q->fetch(PDO::FETCH_ASSOC);
    if (!$current) throw new DomainException('La incidencia no existe.',404);
    if ((int)$current['revision']!==$revision) throw new DomainException('La incidencia cambió; vuelve a consultar.',409);
    if ($current['status']==='CANCELLED') throw new DomainException('No se puede modificar una incidencia anulada.',409);
    if ($current['rework_cost']===$amount && $current['rework_currency']===$currency) return;
    $next=$revision+1;
    $q=$pdo->prepare('UPDATE tbl_process_incident SET rework_cost=?,rework_currency=?,revision=? WHERE id=? AND revision=?');
    $q->execute([$amount,$currency,$next,$id,$revision]);
    if ($q->rowCount()!==1) throw new DomainException('La incidencia cambió; vuelve a consultar.',409);
    $q=$pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,previous_data,new_data,actor_id) VALUES(?,?,'COST_CHANGED',?,?,?,?,?)");
    $q->execute([$id,$next,$current['status'],$current['status'],json_encode(['amount'=>$current['rework_cost'],'currency'=>$current['rework_currency']],JSON_THROW_ON_ERROR),json_encode(['amount'=>$amount,'currency'=>$currency],JSON_THROW_ON_ERROR),$actor]);
}

function app_incident_create(PDO $pdo, array $data, int $actor): int
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    $process = app_incident_code($data['process'] ?? null);
    $stage = app_incident_code($data['stage'] ?? null);
    $type = app_incident_code($data['type'] ?? null);
    $taxonomy = app_incident_taxonomy();
    if (!isset($taxonomy[$process]) || !in_array($stage, $taxonomy[$process]['stages'], true)
        || !in_array($type, $taxonomy[$process]['types'], true)) {
        throw new InvalidArgumentException('Selecciona una clasificación de incidencia válida.');
    }
    $symptom = app_incident_text($data['symptom'] ?? null, 5);
    $severity = $data['severity'] ?? null;
    if (!in_array($severity, ['LOW','MEDIUM','HIGH','CRITICAL'], true)) throw new InvalidArgumentException('La gravedad es inválida.');
    $occurred = $data['occurred_at'] ?? null;
    if (!is_string($occurred) || !($date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $occurred, new DateTimeZone('America/Lima'))) || $date->format('Y-m-d H:i:s') !== $occurred || $date > new DateTimeImmutable('now', new DateTimeZone('America/Lima'))) {
        throw new InvalidArgumentException('La fecha de ocurrencia debe ser válida y no futura.');
    }
    [$documentType,$documentId]=app_incident_validate_document($pdo,$data['document_type']??null,$data['document_id']??null);
    // Assignment is a separate audited action; creation never silently assigns a user.
    $responsible = null;
    $q = $pdo->prepare('INSERT INTO tbl_process_incident(process_code,stage_code,type_code,symptom,occurred_at,document_type,document_id,responsible_id,severity,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)');
    $q->execute([$process,$stage,$type,$symptom,$occurred,$documentType,$documentId,$responsible,$severity,$actor]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,new_status,actor_id) VALUES(?,1,'CREATED','OPEN',?)")->execute([$id,$actor]);
    return $id;
}

/** Reassignment is versioned and committed together with its audit event. */
function app_incident_assign(PDO $pdo, int $id, int $revision, ?int $responsible, int $actor): void
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    $q=$pdo->prepare('SELECT status,revision,responsible_id FROM tbl_process_incident WHERE id=? FOR UPDATE');
    $q->execute([$id]);$current=$q->fetch(PDO::FETCH_ASSOC);
    if (!$current) throw new DomainException('La incidencia no existe.',404);
    if ((int)$current['revision']!==$revision) throw new DomainException('La incidencia cambió; vuelve a consultar.',409);
    if ($current['status']==='CANCELLED') throw new DomainException('No se puede asignar una incidencia anulada.',409);
    $old=$current['responsible_id']===null ? null : (int)$current['responsible_id'];
    if ($old===$responsible) return;
    if ($responsible!==null) {
        if ($responsible<1) throw new InvalidArgumentException('El responsable es inválido.');
        $q=$pdo->prepare('SELECT u.id FROM tbl_user u JOIN tbl_employee e ON e.id=u.employee_id WHERE u.id=? AND u.active_status=1 AND e.active_status=1 FOR UPDATE');
        $q->execute([$responsible]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Selecciona un usuario y empleado activos.');
    }
    $next=$revision+1;
    $q=$pdo->prepare('UPDATE tbl_process_incident SET responsible_id=?,revision=? WHERE id=? AND revision=?');
    $q->execute([$responsible,$next,$id,$revision]);
    if ($q->rowCount()!==1) throw new DomainException('La incidencia cambió; vuelve a consultar.',409);
    $q=$pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,previous_data,new_data,actor_id) VALUES(?,?,'ASSIGNMENT_CHANGED',?,?,?,?,?)");
    $q->execute([$id,$next,$current['status'],$current['status'],json_encode(['responsible_id'=>$old],JSON_THROW_ON_ERROR),json_encode(['responsible_id'=>$responsible],JSON_THROW_ON_ERROR),$actor]);
}

/** Store distinct investigation elements; never infer that a suspected cause is confirmed. */
function app_incident_update_investigation(PDO $pdo, int $id, int $revision, array $input, int $actor): void
{
    if (!$pdo->inTransaction()) throw new LogicException('La incidencia requiere una transacción.');
    $new = [];
    foreach (['suspected_cause', 'confirmed_cause', 'corrective_action', 'evidence_description'] as $field) {
        $new[$field] = app_incident_text($input[$field] ?? '');
    }
    $minutes = $input['rework_minutes'] ?? null;
    if ($minutes === '') $minutes = null;
    if ($minutes !== null && (!is_int($minutes) || $minutes < 0 || $minutes > 10000000)) {
        throw new InvalidArgumentException('Los minutos de reproceso deben ser un entero no negativo.');
    }
    $new['rework_minutes'] = $minutes;
    $q = $pdo->prepare('SELECT status,revision,suspected_cause,confirmed_cause,corrective_action,evidence_description,rework_minutes FROM tbl_process_incident WHERE id=? FOR UPDATE');
    $q->execute([$id]);
    $current = $q->fetch(PDO::FETCH_ASSOC);
    if (!$current) throw new DomainException('La incidencia no existe.', 404);
    if ((int)$current['revision'] !== $revision) throw new DomainException('La incidencia cambió; vuelve a consultar.', 409);
    if ($current['status'] === 'CANCELLED') throw new DomainException('No se puede editar una incidencia anulada.', 409);
    $old = [];
    foreach (array_keys($new) as $field) $old[$field] = $current[$field];
    if ($old['rework_minutes'] !== null) $old['rework_minutes'] = (int)$old['rework_minutes'];
    if ($old === $new) return;
    $next = $revision + 1;
    $q = $pdo->prepare('UPDATE tbl_process_incident SET suspected_cause=?,confirmed_cause=?,corrective_action=?,evidence_description=?,rework_minutes=?,revision=? WHERE id=? AND revision=?');
    $q->execute([$new['suspected_cause'],$new['confirmed_cause'],$new['corrective_action'],$new['evidence_description'],$minutes,$next,$id,$revision]);
    if ($q->rowCount() !== 1) throw new DomainException('La incidencia cambió; vuelve a consultar.', 409);
    $q = $pdo->prepare("INSERT INTO tbl_process_incident_event(incident_id,revision,event_type,previous_status,new_status,previous_data,new_data,actor_id) VALUES(?,?,'INVESTIGATION_UPDATED',?,?,?,?,?)");
    $q->execute([$id,$next,$current['status'],$current['status'],json_encode($old,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($new,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$actor]);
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
