<div class="content-wrapper" id="physical-count" data-base="<?= e($functions->direct_sistema()) ?>">
    <div class="content-header">
        <div class="container-fluid">
            <h1 class="h4">Conteos físicos de inventario</h1>
        </div>
    </div>
    <section class="content">
        <div class="container-fluid">
            <p id="physical-count-status" role="status" aria-live="polite"></p>
            <?php if (app_can('inventory.manage')): ?>
                <details class="card">
                    <summary class="card-header">Abrir conteo</summary>
                    <div class="card-body">
                        <form id="physical-count-create">
                            <div class="form-row">
                                <div class="col-md form-group">
                                    <label for="physical-count-warehouse">Almacén</label>
                                    <select id="physical-count-warehouse" name="warehouse_id" class="form-control" required></select>
                                </div>
                                <div class="col-md form-group">
                                    <label for="physical-count-product-search">Buscar artículo por SKU o nombre</label>
                                    <input id="physical-count-product-search" class="form-control" type="search" maxlength="100">
                                </div>
                                <div class="col-md form-group">
                                    <label for="physical-count-product">Artículo</label>
                                    <select id="physical-count-product" name="product_id" class="form-control"></select>
                                </div>
                                <div class="col-md form-group">
                                    <label for="physical-count-tolerance">Tolerancia en unidades</label>
                                    <input id="physical-count-tolerance" name="tolerance_qty" type="number" step="0.001" min="0" value="0" class="form-control" required>
                                </div>
                            </div>
                            <label for="physical-count-notes">Observación</label>
                            <input id="physical-count-notes" name="notes" maxlength="500" class="form-control mb-2">
                            <button type="submit" class="btn btn-primary">Fijar corte y abrir conteo</button>
                        </form>
                    </div>
                </details>
            <?php endif; ?>
            <div class="card">
                <div class="card-body">
                    <label for="physical-count-session">Sesión de conteo</label>
                    <select id="physical-count-session" class="form-control"></select>
                </div>
            </div>
            <section id="physical-count-detail" class="card" hidden>
                <header class="card-header d-flex flex-wrap justify-content-between">
                    <h2 class="h6 mb-1" id="physical-count-heading"></h2>
                    <?php if (app_can('inventory.manage')): ?>
                        <div>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-count-action="review" hidden>Marcar revisado</button>
                            <button type="button" class="btn btn-sm btn-primary" data-count-action="close" hidden>Cerrar</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-count-action="cancel" hidden>Cancelar conteo</button>
                        </div>
                    <?php endif; ?>
                </header>
                <p class="px-3 pt-2 mb-1" id="physical-count-context"></p>
                <?php if (app_can('inventory.manage')): ?>
                    <form id="physical-count-record" class="card-body" hidden>
                        <h3 class="h6" id="physical-count-line-title"></h3>
                        <div class="form-row align-items-end">
                            <div class="col-md-3 form-group">
                                <label for="physical-count-qty">Cantidad contada</label>
                                <input type="number" min="0" step="0.001" id="physical-count-qty" class="form-control" required>
                            </div>
                            <div class="col-md form-group">
                                <label for="physical-count-line-note">Observación de la línea</label>
                                <input id="physical-count-line-note" maxlength="500" class="form-control">
                            </div>
                            <div class="col-md-auto form-group">
                                <button type="submit" class="btn btn-primary">Guardar cantidad</button>
                                <button type="button" id="physical-count-dismiss" class="btn btn-light">Volver</button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead><tr><th scope="col">Artículo</th><th scope="col">Lote</th><th scope="col">Unidad</th>
                            <th scope="col">Al corte</th><th scope="col">Contado</th><th scope="col">Captura</th></tr></thead>
                        <tbody id="physical-count-lines"></tbody>
                    </table>
                </div>
            </section>
        </div>
    </section>
    <?php if (app_can('reports.view')): ?>
        <nav class="container-fluid px-3 py-3 border-top" aria-label="Reportes relacionados">
            <a class="btn btn-sm btn-outline-primary" href="<?= e($functions->direct_paginas() . 'reportes/analisis?report=R10') ?>"><i class="fas fa-chart-bar mr-2" aria-hidden="true"></i>Ver exactitud de conteos</a>
        </nav>
    <?php endif; ?>
</div>
