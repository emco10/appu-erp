<div class="content-wrapper" id="sales-order-page" data-sales-order-view="list">
    <div class="content-header">
        <div class="container-fluid">
            <h1 id="sales-order-title" tabindex="-1">Órdenes de venta</h1>
        </div>
    </div>
    <div class="appu-document-toolbar appu-list-toolbar" role="group" aria-label="Acciones del listado">
        <div class="appu-document-toolbar__context">
            <span class="appu-document-toolbar__eyebrow">Consulta</span>
        </div>
        <div class="appu-document-toolbar__actions">
            <button id="btn-refresh-sales-orders" type="button" class="btn btn-light btn-sm"><i class="fas fa-sync-alt" aria-hidden="true"></i>Actualizar</button>
            <?php if (app_can('sales.manage')): ?>
                <button id="btn-new-sales-order" type="button" class="btn btn-primary btn-sm"><i class="fas fa-plus" aria-hidden="true"></i>Nuevo</button>
            <?php endif; ?>
        </div>
    </div>
    <div class="content" id="sales-order-list">
        <div class="container-fluid">
            <div class="card">
                <div class="card-body">
                    <form id="sales-order-search-form" data-document-mode="SEARCH" novalidate class="mb-3">
                      <div class="row">
                        <div class="form-group col-md-3"><label for="sales-order-search-text">Número, cliente, RUC o referencia</label><input id="sales-order-search-text" name="q" type="search" maxlength="120" class="form-control"></div>
                        <div class="form-group col-md-3">
                            <label for="sales-order-status-filter">Estado</label>
                            <select id="sales-order-status-filter" class="form-control">
                                <option value="">Todos</option>
                                <option value="Pendiente">Pendiente</option>
                                <option value="Confirmada">Confirmada</option>
                                <option value="Atendida">Atendida</option>
                                <option value="Anulada">Anulada</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2"><label>Desde</label><input name="date_from" type="date" class="form-control" aria-label="Fecha desde"></div>
                        <div class="form-group col-md-2"><label>Hasta</label><input name="date_to" type="date" class="form-control" aria-label="Fecha hasta"></div>
                        <div class="form-group col-md-2 align-self-end"><button type="submit" class="btn btn-primary">Buscar</button></div>
                      </div>
                      <details class="mb-2">
                        <summary>Más filtros</summary>
                      <div class="row">
                        <div class="form-group col-lg-3"><label for="sales-order-search-field">Campo personalizado</label><select id="sales-order-search-field" name="custom_field_id" class="form-control"><option value="">Sin filtro adicional</option></select></div>
                        <div class="form-group col-lg-3"><label for="sales-order-search-value">Valor exacto</label><input id="sales-order-search-value" name="custom_field_value" class="form-control"></div>
                        <div class="form-group col-lg-2"><label>Ordenar por</label><select name="sort" class="form-control" aria-label="Ordenar por"><option value="id">Registro</option><option value="date">Fecha</option><option value="number">Número</option><option value="customer">Cliente</option><option value="total">Importe</option></select></div>
                        <div class="form-group col-lg-2"><label>Dirección</label><select name="direction" class="form-control" aria-label="Dirección del orden"><option value="DESC">Descendente</option><option value="ASC">Ascendente</option></select></div>
                        <div class="form-group col-lg-2"><label>Registros por página</label><select name="per_page" class="form-control" aria-label="Registros por página"><option>25</option><option>50</option><option>100</option></select></div>
                      </div>
                      </details>
                      <button id="sales-order-search-clear" type="button" class="btn btn-light btn-sm">Limpiar filtros</button>
                    </form>
                    <div class="d-flex justify-content-between align-items-center mt-2"><small id="sales-order-page-info" role="status"></small><div><button type="button" id="sales-order-page-prev" class="btn btn-sm btn-light">Página anterior</button><button type="button" id="sales-order-page-next" class="btn btn-sm btn-light">Página siguiente</button></div></div>
                    <small class="text-muted">Las exportaciones incluyen los registros de la página actual.</small>
                    <div class="table-responsive">
                        <table id="table-sales-orders" data-document-mode="LIST" class="table table-bordered table-hover" style="width:100%">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nro. Orden</th>
                                    <th>Cotizacion</th>
                                    <th>Cliente</th>
                                    <th>Emision</th>
                                    <th>Entrega</th>
                                    <th>Total</th>
                                    <th>Estado comercial</th>
                                    <th>Entrega</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="content" id="sales-order-workspace" hidden>
        <form id="sales-order-create-form" class="appu-document-sheet" novalidate aria-labelledby="sales-order-title">
            <div class="appu-document-toolbar" role="group" aria-label="Acciones de la orden">
                <div class="appu-document-toolbar__context">
                    <span id="sales-order-mode" class="appu-document-toolbar__eyebrow" role="status"></span>
                    <span id="sales-order-identity" class="appu-document-toolbar__title"></span>
                </div>
                <div class="appu-document-toolbar__actions">
                    <button type="button" id="sales-order-back" class="btn btn-sm btn-light"><i class="fas fa-list" aria-hidden="true"></i>Volver al listado</button>
                    <button type="button" id="sales-order-new" class="btn btn-sm btn-light"><i class="fas fa-file" aria-hidden="true"></i>Nuevo</button>
<span data-record-navigation="sales_order" data-record-source="#sales-order-create-form"></span>
                    <a id="sales-order-relations" class="btn btn-sm btn-light" target="_blank" rel="noopener">Ver relaciones</a>
                    <a id="sales-order-copy-delivery" class="btn btn-sm btn-outline-primary"><i class="fas fa-copy" aria-hidden="true"></i>Copiar a guía de remisión</a>
                    <button type="button" id="sales-order-edit" class="btn btn-sm btn-primary">Editar</button>
                    <button type="button" id="sales-order-cancel-edit" class="btn btn-sm btn-light">Descartar cambios</button>
                    <button type="submit" name="save_behavior" value="new" class="btn btn-sm btn-light">Guardar y nuevo</button>
                    <button type="submit" name="save_behavior" value="view" class="btn btn-sm btn-primary"><i class="fas fa-save" aria-hidden="true"></i>Guardar y consultar</button>
                </div>
            </div>
            <section class="card appu-document-section" aria-labelledby="sales-order-data-title">
                <div class="card-header"><h2 class="card-title" id="sales-order-data-title">Datos del documento</h2></div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="sales-order-customer">Cliente</label>
                            <select id="sales-order-customer" name="customer_id" class="form-control" required><option value="">Seleccione un cliente</option></select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="sales-order-delivery-date">Fecha de entrega</label>
                            <input id="sales-order-delivery-date" type="date" name="delivery_date" class="form-control" required>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="sales-order-currency">Moneda</label>
                            <select id="sales-order-currency" name="currency" class="form-control"><option value="PEN">PEN</option><option value="USD">USD</option><option value="EUR">EUR</option></select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="sales-order-shipping-address">Dirección de entrega</label>
                            <select id="sales-order-shipping-address" name="shipping_address_id" class="form-control"><option value="">Dirección principal del cliente</option></select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="sales-order-warehouse">Almacén</label>
                            <select id="sales-order-warehouse" name="warehouse_id" class="form-control" required><option value="">Seleccione</option></select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="sales-order-reference">Referencia</label>
                            <input id="sales-order-reference" name="reference" class="form-control" maxlength="300">
                        </div>
                    </div>
                </div>
            </section>
            <section class="card appu-document-section" aria-labelledby="sales-order-items-title">
                <div class="card-header">
                    <h2 class="card-title" id="sales-order-items-title">Artículos</h2>
                    <button type="button" id="sales-order-add-line" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus mr-1" aria-hidden="true"></i>Agregar artículo</button>
                </div>
                <div class="table-responsive appu-document-grid-wrap" role="region" aria-labelledby="sales-order-items-title" tabindex="0">
                    <table class="table table-hover appu-document-grid">
                        <thead>
                            <tr>
                                <th scope="col" class="appu-line-article">Artículo</th>
                                <th scope="col" class="appu-line-description">Descripción</th>
                                <th scope="col" class="appu-line-number">Cantidad</th>
                                <th scope="col" class="appu-line-number">Precio sin IGV</th>
                                <th scope="col" class="appu-line-number">Desc. %</th>
                                <th scope="col" class="appu-line-number">Importe</th>
                                <th scope="col" class="appu-line-action">Acción</th>
                                <th scope="col" class="appu-line-dimension">Proyecto</th>
                                <th scope="col" class="appu-line-dimension">Centro de costo</th>
                                <th scope="col" class="appu-line-dimension">Lote</th>
                                <th scope="col" class="appu-line-dimension">Serie</th>
                                <th scope="col">Vencimiento</th>
                            </tr>
                        </thead>
                        <tbody id="sales-order-lines" data-field-path="details"></tbody>
                    </table>
                </div>
            </section>
            <section class="card appu-document-section" aria-labelledby="sales-order-summary-title">
                <div class="card-header"><h2 class="card-title" id="sales-order-summary-title">Totales y datos adicionales</h2></div>
                <div class="card-body appu-document-summary">
                    <div id="sales-order-custom-fields"></div>
                    <dl class="appu-amount">
                        <div><dt>Subtotal</dt><dd id="sales-order-subtotal">0.00</dd></div>
                        <div><dt>IGV 18 %</dt><dd id="sales-order-tax">0.00</dd></div>
                        <div><dt>Total</dt><dd id="sales-order-total">0.00</dd></div>
                    </dl>
                </div>
            </section>
        </form>
    </div>
</div>

<template id="sales-order-line-template">
    <tr class="sales-order-line">
        <td><select class="form-control form-control-sm sales-order-product" aria-label="Artículo"></select></td>
        <td class="sales-order-description appu-line-description"></td>
        <td><input class="form-control form-control-sm sales-order-quantity" aria-label="Cantidad" type="number" min="1" step="1" value="1"></td>
        <td><input class="form-control form-control-sm sales-order-price" aria-label="Precio sin IGV" type="number" min="0" step="0.01" value="0"></td>
        <td><input class="form-control form-control-sm sales-order-discount" aria-label="Descuento %" type="number" min="0" max="100" step="0.01" value="0"></td>
        <td class="sales-order-line-total appu-line-number">0.00</td>
        <td class="appu-line-action"><button type="button" class="btn btn-sm btn-outline-danger sales-order-remove" aria-label="Quitar artículo" title="Quitar artículo"><i class="fas fa-times" aria-hidden="true"></i></button></td>
        <td><input class="form-control form-control-sm sales-order-project" maxlength="50" aria-label="Proyecto"></td>
        <td><input class="form-control form-control-sm sales-order-cost-center" maxlength="50" aria-label="Centro de costo"></td>
        <td><input class="form-control form-control-sm sales-order-lot" maxlength="80" aria-label="Lote"></td>
        <td><input class="form-control form-control-sm sales-order-serial" maxlength="100" aria-label="Serie"></td>
        <td><input class="form-control form-control-sm sales-order-expiration" aria-label="Vencimiento" type="date"></td>
    </tr>
</template>
<?php require dirname(__DIR__).'/template/sales-copy.php'; ?>
