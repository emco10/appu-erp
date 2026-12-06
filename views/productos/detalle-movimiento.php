<?php
app_require_permission('inventory.view');
$movementId = filter_input(INPUT_GET, 'record_id', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$movement = null;
if ($movementId) {
    $query = $pdo->prepare('SELECT m.id,m.type,m.quantity,m.inventory_value_delta,m.observation,m.doc_reference,m.source_type,m.source_id,m.registration_date,
        p.code AS product_code,p.name AS product_name,w.name AS warehouse_name,u.username
        FROM tbl_warehouse_movement m JOIN tbl_product p ON p.id=m.product_id
        JOIN tbl_warehouse w ON w.id=m.warehouse_id LEFT JOIN tbl_user u ON u.id=m.user_id WHERE m.id=?');
    $query->execute([$movementId]);
    $movement = $query->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$movement) http_response_code(404);
$note = null;$returnId = null;
if ($movement && in_array($movement['source_type'], ['credit_note','credit_return_value_fix'], true) && (int)$movement['source_id']>0 && app_can('sales.view')) {
    $query=$pdo->prepare('SELECT id,series,number FROM tbl_credit_note WHERE id=?');
    $query->execute([(int)$movement['source_id']]);$note=$query->fetch(PDO::FETCH_ASSOC) ?: null;
}
if ($movement && (int)$movement['type']===8 && $movement['source_type']==='credit_return_value_fix' && preg_match('/^Regularizacion auditada de costo de devolucion #([1-9][0-9]*)$/D', (string)$movement['observation'], $match)) {
    $query=$pdo->prepare("SELECT original.id FROM tbl_warehouse_movement original JOIN tbl_warehouse_movement adjustment ON adjustment.id=?
        WHERE original.id=? AND original.source_type='credit_note' AND original.source_id=adjustment.source_id
        AND original.product_id=adjustment.product_id AND original.warehouse_id=adjustment.warehouse_id AND original.type=4");
    $query->execute([(int)$movement['id'], $match[1]]);$returnId=$query->fetchColumn() ?: null;
}
?>
<div class="content-wrapper"><div class="content-header"><div class="container-fluid">
    <h1 class="h4">Detalle de movimiento de inventario</h1>
</div></div><div class="content"><div class="container-fluid">
    <p><a href="historial-movimiento" class="btn btn-outline-secondary btn-sm">Volver al historial</a></p>
    <?php if (!$movement): ?>
        <div class="alert alert-warning" role="alert">No se encontró el movimiento solicitado.</div>
    <?php else: ?>
        <section class="card"><div class="card-header"><strong>Movimiento #<?= e($movement['id']) ?></strong></div><div class="card-body">
            <?php if ((int)$movement['type']===8 && $movement['source_type']==='credit_return_value_fix'): ?>
                <p class="text-muted">Regularización de valor registrada en el Kardex. Es un movimiento de ajuste; no se generó un documento independiente.</p>
            <?php endif; ?>
            <dl class="row mb-0">
                <?php if ((int)$movement['type']===8): ?><dt class="col-sm-3">Tipo</dt><dd class="col-sm-9">Ajuste de costo</dd><?php endif; ?>
                <dt class="col-sm-3">Fecha y hora</dt><dd class="col-sm-9"><?= e($movement['registration_date']) ?></dd>
                <dt class="col-sm-3">Artículo</dt><dd class="col-sm-9"><?= e($movement['product_code'].' · '.$movement['product_name']) ?></dd>
                <dt class="col-sm-3">Almacén</dt><dd class="col-sm-9"><?= e($movement['warehouse_name']) ?></dd>
                <dt class="col-sm-3">Cantidad</dt><dd class="col-sm-9"><?= e($movement['quantity']) ?></dd>
                <?php if (app_can('reports.cost.view')): ?>
                    <dt class="col-sm-3">Variación de valor</dt><dd class="col-sm-9"><?= e($movement['inventory_value_delta']) ?> <small class="text-muted">moneda base</small></dd>
                <?php endif; ?>
                <dt class="col-sm-3">Referencia registrada</dt><dd class="col-sm-9"><?= e($movement['doc_reference'] ?: 'Sin referencia') ?></dd>
                <dt class="col-sm-3">Observación</dt><dd class="col-sm-9"><?= e($movement['observation'] ?: 'Sin observación') ?></dd>
                <?php if (app_can('reports.audit.view')): ?><dt class="col-sm-3">Usuario</dt><dd class="col-sm-9"><?= e($movement['username'] ?: 'No disponible') ?></dd><?php endif; ?>
                <?php if ($returnId): ?><dt class="col-sm-3">Devolución relacionada</dt><dd class="col-sm-9"><a href="detalle-movimiento?record_id=<?= (int)$returnId ?>">Movimiento #<?= (int)$returnId ?></a></dd><?php endif; ?>
                <?php if ($note): ?><dt class="col-sm-3">Nota de crédito</dt><dd class="col-sm-9"><a href="../facturacion/registro-nota-credito?record_id=<?= (int)$note['id'] ?>"><?= e($note['series'].'-'.$note['number']) ?></a></dd><?php endif; ?>
            </dl>
        </div></section>
    <?php endif; ?>
</div></div></div>
