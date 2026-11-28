<div class="content-wrapper"><div class="content-header"><div class="container-fluid"><h1 class="m-0 text-dark"><i class="fas fa-truck-loading"></i> Costos de entrega</h1><p class="text-muted mb-0">Distribuye flete, seguro y otros gastos sobre mercancía recibida.</p></div></div>
<section class="content"><div class="container-fluid"><form id="landed-cost-form" class="appu-document-sheet" aria-labelledby="landed-cost-title" novalidate>
<div class="appu-document-toolbar appu-list-toolbar" role="group" aria-label="Acciones del costo de entrega">
    <div class="appu-document-toolbar__context">
        <span class="appu-document-toolbar__eyebrow" id="landed-cost-status" role="status">Crear</span>
        <h2 class="appu-document-toolbar__title m-0" id="landed-cost-title" tabindex="-1">Nuevo costo de entrega</h2>
    </div>
    <div class="appu-document-toolbar__actions">
        <button class="btn btn-light btn-sm" type="button" id="landed-cost-find"><i class="fas fa-search" aria-hidden="true"></i>Buscar</button>
        <button class="btn btn-light btn-sm" type="button" id="landed-cost-new"><i class="fas fa-file" aria-hidden="true"></i>Nuevo</button>
<span data-record-navigation="landed_cost" data-record-source="#landed-cost-form"></span>
        <button class="btn btn-light btn-sm d-none" type="button" id="landed-cost-reopen"><i class="fas fa-sync-alt" aria-hidden="true"></i>Actualizar consulta</button>
        <button class="btn btn-primary btn-sm" type="submit" disabled><i class="fas fa-save" aria-hidden="true"></i>Guardar y consultar</button>
    </div>
</div>
<section class="card appu-document-section"><div class="card-header"><h2 class="card-title">Datos del documento</h2></div><div class="card-body"><div class="form-row">
<div class="form-group col-lg-5"><label>Recepción de mercancías</label><select name="goods_receipt_id" class="form-control" required><option value="">Seleccione una recepción</option></select></div>
<div class="form-group col-lg-3"><label>Concepto</label><input name="concept" class="form-control" maxlength="100" placeholder="Flete, seguro, aduana..." required></div>
<div class="form-group col-lg-2"><label>Distribución</label><select name="allocation_method" class="form-control" required><option value="VALUE">Por valor</option><option value="QUANTITY">Por cantidad</option></select></div>
<div class="form-group col-lg-2"><label>Fecha</label><input type="date" name="cost_date" value="<?php echo date('Y-m-d'); ?>" class="form-control" required></div></div>
<div class="form-row"><div class="form-group col-md-3"><label>Importe total en moneda base</label><input type="number" name="total_cost" min="0.01" step="0.01" class="form-control" required></div><div class="form-group col-md-3"><label>Moneda del costo</label><input id="landed-cost-currency" class="form-control" readonly><small class="form-text text-muted">El importe se registra en la moneda de valorización del inventario.</small></div><div class="form-group col-md-6"><label>Observaciones</label><input name="notes" maxlength="500" class="form-control"></div></div>
</div></section><section class="card appu-document-section"><div class="card-header"><h2 class="card-title">Distribución del costo</h2></div><div class="table-responsive appu-document-grid-wrap" role="region" aria-label="Distribución del costo por artículo" tabindex="0"><table class="table table-hover appu-document-grid" id="landed-cost-preview"><thead><tr><th>Código</th><th>Artículo</th><th class="text-right">Cantidad</th><th class="text-right">Valor base</th><th class="text-right">Costo asignado</th></tr></thead><tbody><tr><td colspan="5" class="text-center text-muted">Selecciona una recepción.</td></tr></tbody><tfoot><tr><th colspan="4" class="text-right">Total distribuido</th><th id="landed-cost-preview-total" class="text-right">0.00</th></tr></tfoot></table></div>
<p class="card-footer mb-0 d-none" id="landed-cost-cancellation"></p></section></form>
<div class="card"><div class="card-header"><h3 class="card-title">Costos registrados</h3><button id="landed-cost-refresh" type="button" class="btn btn-sm btn-outline-secondary float-right"><i class="fas fa-sync" aria-hidden="true"></i> Actualizar</button></div>
<div class="card-body">
<label for="landed-cost-search">Número, proveedor o recepción</label>
<input id="landed-cost-search" type="search" class="form-control mb-3">
<div class="table-responsive"><table class="table table-bordered table-hover" id="landed-cost-list"><thead><tr><th>Número</th><th>Fecha</th><th>Recepción</th><th>Proveedor</th><th>Concepto</th><th>Método</th><th>Total</th><th>Estado</th><th>Acciones</th></tr></thead><tbody></tbody></table></div></div></div>
</div></section></div>
