<?php

/** All mutations require an authorized caller and one surrounding database transaction. */
function app_sales_cycle_guard(PDO $pdo, int $actor): void
{
    if (!$pdo->inTransaction()) throw new LogicException('La captura requiere una transacción.');
    if ($actor<1 || !app_can('sales.manage')) throw new DomainException('No tienes permiso para gestionar solicitudes comerciales.',403);
}

function app_sales_cycle_date(mixed $value): string
{
    $zone=new DateTimeZone('America/Lima');
    if (!is_string($value) || !($date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,$zone))
        || $date->format('Y-m-d H:i:s')!==$value || $value<'1000-01-01 00:00:00' || $date>new DateTimeImmutable('now',$zone)) {
        throw new InvalidArgumentException('La fecha y hora deben ser válidas y no futuras.');
    }
    return $value;
}

function app_sales_cycle_text(mixed $value, int $maximum): string
{
    if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$maximum || preg_match('/[\x00-\x1f\x7f]/',$value)) {
        throw new InvalidArgumentException('El texto contiene caracteres no admitidos o supera el límite.');
    }
    return trim($value);
}

function app_sales_cycle_lock(PDO $pdo, int $id, int $revision): array
{
    if ($id<1 || $revision<1) throw new InvalidArgumentException('Solicitud o revisión inválida.');
    $q=$pdo->prepare('SELECT id,received_at,customer_id,status,revision FROM tbl_sales_cycle_request WHERE id=? FOR UPDATE');
    $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DomainException('La solicitud no existe.',404);
    if ((int)$row['revision']!==$revision) throw new DomainException('La solicitud cambió; vuelve a consultarla.',409);
    if ($row['status']!=='OPEN') throw new DomainException('La solicitud está anulada.',409);
    return $row;
}

function app_sales_cycle_event(PDO $pdo, int $id, int $revision, string $type, ?int $quote, ?string $issued, string $reason, int $actor): void
{
    $q=$pdo->prepare('INSERT INTO tbl_sales_cycle_event(request_id,revision,event_type,quotation_id,issued_at,reason,actor_id) VALUES(?,?,?,?,?,?,?)');
    $q->execute([$id,$revision,$type,$quote,$issued,$reason,$actor]);
}

function app_sales_cycle_create(PDO $pdo, mixed $received, mixed $reference, ?int $customer, int $actor): int
{
    app_sales_cycle_guard($pdo,$actor);
    $received=app_sales_cycle_date($received);$reference=app_sales_cycle_text($reference,100);
    if ($customer!==null) {
        if ($customer<1) throw new InvalidArgumentException('Cliente inválido.');
        $q=$pdo->prepare('SELECT client_id FROM tbl_customer WHERE client_id=?');$q->execute([$customer]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('El cliente seleccionado no existe.');
    }
    $q=$pdo->prepare('INSERT INTO tbl_sales_cycle_request(received_at,external_reference,customer_id,created_by) VALUES(?,?,?,?)');
    $q->execute([$received,$reference,$customer,$actor]);$id=(int)$pdo->lastInsertId();
    app_sales_cycle_event($pdo,$id,1,'CREATED',null,null,'',$actor);
    return $id;
}

function app_sales_cycle_link_quote(PDO $pdo, int $id, int $revision, int $quote, mixed $issued, int $actor): void
{
    app_sales_cycle_guard($pdo,$actor);$request=app_sales_cycle_lock($pdo,$id,$revision);
    if ($quote<1) throw new InvalidArgumentException('Cotización inválida.');
    $issued=app_sales_cycle_date($issued);
    if ($issued<$request['received_at']) throw new InvalidArgumentException('La emisión no puede ser anterior a la recepción de la solicitud.');
    $q=$pdo->prepare('SELECT id,customer_id,date FROM tbl_quotation WHERE id=? FOR UPDATE');$q->execute([$quote]);$quotation=$q->fetch(PDO::FETCH_ASSOC);
    if (!$quotation) throw new InvalidArgumentException('La cotización seleccionada no existe.');
    if ($request['customer_id']!==null && (int)$request['customer_id']!==(int)$quotation['customer_id']) throw new InvalidArgumentException('El cliente de la cotización no coincide con el de la solicitud.');
    if (!is_string($quotation['date']) || substr($issued,0,10)!==substr($quotation['date'],0,10)) {
        throw new InvalidArgumentException('La fecha declarada debe coincidir con la fecha de emisión de la cotización.');
    }
    $q=$pdo->prepare('SELECT issued_at,status FROM tbl_sales_cycle_quotation WHERE request_id=? AND quotation_id=? FOR UPDATE');
    $q->execute([$id,$quote]);$old=$q->fetch(PDO::FETCH_ASSOC);
    if ($old && $old['status']==='ACTIVE') {
        if ($old['issued_at']===$issued) return;
        throw new DomainException('La cotización ya está vinculada con otra fecha; retira el vínculo antes de corregirlo.',409);
    }
    $q=$pdo->prepare("INSERT INTO tbl_sales_cycle_quotation(request_id,quotation_id,issued_at,status) VALUES(?,?,?,'ACTIVE')
        ON DUPLICATE KEY UPDATE issued_at=VALUES(issued_at),status='ACTIVE'");$q->execute([$id,$quote,$issued]);
    $pdo->prepare('UPDATE tbl_sales_cycle_request SET revision=? WHERE id=?')->execute([$revision+1,$id]);
    app_sales_cycle_event($pdo,$id,$revision+1,'QUOTE_LINKED',$quote,$issued,'',$actor);
}

function app_sales_cycle_remove_quote(PDO $pdo, int $id, int $revision, int $quote, mixed $reason, int $actor): void
{
    app_sales_cycle_guard($pdo,$actor);app_sales_cycle_lock($pdo,$id,$revision);
    $reason=app_sales_cycle_text($reason,500);
    $q=$pdo->prepare("SELECT issued_at FROM tbl_sales_cycle_quotation WHERE request_id=? AND quotation_id=? AND status='ACTIVE' FOR UPDATE");
    $q->execute([$id,$quote]);$issued=$q->fetchColumn();
    if ($issued===false) throw new DomainException('El vínculo activo no existe.',404);
    $pdo->prepare("UPDATE tbl_sales_cycle_quotation SET status='REMOVED' WHERE request_id=? AND quotation_id=?")->execute([$id,$quote]);
    $pdo->prepare('UPDATE tbl_sales_cycle_request SET revision=? WHERE id=?')->execute([$revision+1,$id]);
    app_sales_cycle_event($pdo,$id,$revision+1,'QUOTE_REMOVED',$quote,$issued,$reason,$actor);
}

function app_sales_cycle_cancel(PDO $pdo, int $id, int $revision, mixed $reason, int $actor): void
{
    app_sales_cycle_guard($pdo,$actor);app_sales_cycle_lock($pdo,$id,$revision);$reason=app_sales_cycle_text($reason,500);
    $pdo->prepare("UPDATE tbl_sales_cycle_request SET status='CANCELLED',revision=? WHERE id=?")->execute([$revision+1,$id]);
    app_sales_cycle_event($pdo,$id,$revision+1,'CANCELLED',null,null,$reason,$actor);
}
