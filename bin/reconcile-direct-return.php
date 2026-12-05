<?php
// Explicit CLI only. Default is a transactional dry run; never exposed as an ERP endpoint.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once __DIR__ . '/../global/connection.php';
require_once __DIR__ . '/../modules/inventory/stock.php';
$options = getopt('', ['movement:', 'actor:', 'apply']);
$movementId = filter_var($options['movement'] ?? null, FILTER_VALIDATE_INT);
$actorId = filter_var($options['actor'] ?? null, FILTER_VALIDATE_INT);
if (!$movementId || !$actorId || $movementId < 1 || $actorId < 1) {
    fwrite(STDERR, "Usage: php bin/reconcile-direct-return.php --movement=ID --actor=ADMIN_ID [--apply]\n"); exit(2);
}
try {
    $pdo->beginTransaction();
    $actor = $pdo->prepare("SELECT u.id FROM tbl_user u JOIN tbl_role r ON r.id=u.role_id WHERE u.id=? AND u.active_status=1 AND r.code='admin'");
    $actor->execute([$actorId]);
    if (!$actor->fetchColumn()) throw new DomainException('El actor debe ser un administrador activo.');
    $q=$pdo->prepare('SELECT * FROM tbl_warehouse_movement WHERE id=? FOR UPDATE');
    $q->execute([$movementId]);$movement=$q->fetch();
    if (!$movement || (int)$movement['type']!==STOCK_MOVEMENT_CUSTOMER_RETURN || $movement['source_type']!=='credit_note'
        || (float)$movement['quantity']<=0 || (float)$movement['inventory_value_delta']!=0.0) throw new DomainException('El movimiento no es una devolución sin valor.');
    $q=$pdo->prepare('SELECT id FROM tbl_product WHERE id=? FOR UPDATE');$q->execute([$movement['product_id']]);
    if (!$q->fetchColumn()) throw new DomainException('Artículo inexistente.');
    $q=$pdo->prepare('SELECT quantity,inventory_value FROM tbl_warehouse_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE');
    $q->execute([$movement['product_id'],$movement['warehouse_id']]);$stock=$q->fetch();
    $q=$pdo->prepare('SELECT id,status,reason,referenced_doc_id,referenced_doc_type_id,warehouse_id FROM tbl_credit_note WHERE id=? FOR UPDATE');
    $q->execute([$movement['source_id']]);$note=$q->fetch();
    if (!$stock || !$note || in_array((int)$note['status'],[2,4],true) || !warehouse_credit_note_returns_stock((string)$note['reason'])
        || (int)$note['warehouse_id']!==(int)$movement['warehouse_id'] || !in_array((int)$note['referenced_doc_type_id'],[1,2],true)) throw new DomainException('La nota o el almacén no tienen una referencia vigente verificable.');
    $q=$pdo->prepare('SELECT item_quantity FROM tbl_credit_note_detail WHERE credit_note_id=? AND item_id=?');
    $q->execute([$note['id'],$movement['product_id']]);$lines=$q->fetchAll();
    if (count($lines)!==1 || abs((float)$lines[0]['item_quantity']-(float)$movement['quantity'])>0.000001) throw new DomainException('La línea de devolución es ambigua.');
    $q=$pdo->prepare("SELECT COUNT(*) FROM tbl_warehouse_movement WHERE source_type='credit_note' AND source_id=? AND product_id=? AND warehouse_id=?");
    $q->execute([$note['id'],$movement['product_id'],$movement['warehouse_id']]);
    if ((int)$q->fetchColumn()!==1) throw new DomainException('La devolución tiene varios movimientos y requiere revisión específica.');
    $sourceTable=(int)$note['referenced_doc_type_id']===1?'tbl_invoice':'tbl_receipt';
    $q=$pdo->prepare("SELECT status,warehouse_id FROM {$sourceTable} WHERE id=? FOR UPDATE");
    $q->execute([$note['referenced_doc_id']]);$source=$q->fetch();
    if (!$source || in_array((int)$source['status'],[2,4],true) || (int)$source['warehouse_id']!==(int)$movement['warehouse_id']) throw new DomainException('El documento original no está vigente o corresponde a otro almacén.');
    $q=$pdo->prepare('SELECT MAX(id) AS last_id,SUM(quantity) AS quantity,SUM(inventory_value_delta) AS value FROM tbl_warehouse_movement WHERE product_id=? AND warehouse_id=?');
    $q->execute([$movement['product_id'],$movement['warehouse_id']]);$ledger=$q->fetch();
    if ((int)$ledger['last_id']!==$movementId || abs((float)$ledger['quantity']-(float)$stock['quantity'])>0.0001
        || abs((float)$ledger['value']-(float)$stock['inventory_value'])>0.0001) throw new DomainException('El saldo no concilia o existen movimientos posteriores; se requiere revisión específica.');
    $value=warehouse_direct_return_value($pdo,(int)$note['referenced_doc_type_id']===1?'invoice':'receipt',(int)$note['referenced_doc_id'],(int)$movement['product_id'],(int)$movement['warehouse_id'],(float)$movement['quantity']);
    if ($value===null || $value<=0) throw new DomainException('No se pudo comprobar el costo de salida original.');
    if (array_key_exists('apply',$options)) {
        warehouse_apply_value_adjustment($pdo,(int)$movement['product_id'],(int)$movement['warehouse_id'],$value,$actorId,
            'Regularizacion auditada de costo de devolucion #'.$movementId,'credit_return_value_fix',(int)$note['id'],'NC-'.$note['id']);
        $pdo->commit();$mode='APPLIED';
    } else { $pdo->rollBack();$mode='DRY_RUN'; }
    echo json_encode(['mode'=>$mode,'movement_id'=>$movementId,'product_id'=>(int)$movement['product_id'],
        'warehouse_id'=>(int)$movement['warehouse_id'],'note_id'=>(int)$note['id'],'value_adjustment'=>$value],JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR,'No se realizó la regularización: '.$e->getMessage().PHP_EOL);exit(1);
}
