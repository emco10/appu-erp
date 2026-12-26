<div class="content-wrapper" id="guide-page" data-guide-page-view="LIST">
    <div class="content-header">
        <div class="container-fluid summary-heading">
            <h1 id="guide-title" tabindex="-1">Entregas y guías de remisión</h1>
            <div class="appu-list-toolbar order-list-tools">
                <?php if (app_can('logistics.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?php echo $functions->direct_paginas(); ?>logistica/gre">Gestionar GRE</a><?php endif; ?>
                <?php if (app_can('logistics.manage')): ?><button id="btn-new-remission-guide" type="button" class="btn btn-primary"><i class="fas fa-plus mr-1" aria-hidden="true"></i>Nueva guía</button><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="content sales-summary" id="guide-list">
        <div class="container-fluid appu-workspace-page">
            <section class="card" aria-label="Filtros de guías">
                <form id="guide-filters" class="card-body sales-filters">
                    <div><label for="guide-number-filter">N.° de guía</label><input class="form-control" id="guide-number-filter" name="number" placeholder="Serie o número"></div>
                    <div><label for="guide-destination-filter">Destino</label><input class="form-control" id="guide-destination-filter" name="destination" placeholder="Dirección de entrega"></div>
                    <div><label for="guide-status-filter">Estado</label><select class="form-control" id="guide-status-filter" name="status">
                        <option value="">Todos</option><option>Registrada</option><option value="En transito">En tránsito</option><option>Entregada</option><option>Anulada</option>
                    </select></div>
                    <div><label for="guide-from">Traslado desde</label><input type="date" class="form-control" id="guide-from" name="date_from"></div>
                    <div><label for="guide-to">Hasta</label><input type="date" class="form-control" id="guide-to" name="date_to"></div>
                    <div class="filter-actions"><button type="reset" class="btn btn-outline-secondary">Limpiar filtros</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-search mr-2" aria-hidden="true"></i>Buscar</button></div>
                </form>
            </section>
            <section class="card" aria-label="Guías registradas">
                <div class="card-body"><div class="table-responsive">
                    <table id="table-remission-guides" class="table table-hover" style="width:100%">
                        <thead><tr><th>ID</th><th>N.° de guía</th><th>Origen</th><th>Destino</th><th>Traslado</th><th>Transporte</th><th>Almacén</th><th>Estado</th><th>Acciones</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div></div>
            </section>
        </div>
    </div>
    <div class="content" id="guide-create-panel" hidden>
        <form id="remission-guide-form" class="appu-document-sheet" novalidate aria-labelledby="guide-title" data-document-mode="CREATE">
            <div class="appu-document-toolbar" role="group" aria-label="Acciones de la entrega">
                <span class="appu-document-toolbar__eyebrow">Crear</span>
                <div class="appu-document-toolbar__actions">
                    <button type="button" class="btn btn-light btn-sm js-guide-back"><i class="fas fa-list" aria-hidden="true"></i>Ver resumen</button>
                    <button id="guide-reset" type="button" class="btn btn-light btn-sm"><i class="fas fa-file" aria-hidden="true"></i>Nuevo</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save" aria-hidden="true"></i>Guardar y consultar</button>
                </div>
            </div>
            <section class="card appu-document-section" aria-labelledby="guide-data-title">
                <div class="card-header"><h2 class="card-title" id="guide-data-title">Datos del documento</h2></div>
                <div class="card-body">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="request_key">
                <div class="form-group"><label for="guide-series">Serie de la guía</label><select id="guide-series" name="guide_series" class="form-control"><option value="">Serie predeterminada</option></select><small class="form-text text-muted">Para emitir GRE selecciona una serie TXXX activa, configurada en Gestión. La serie interna conserva el flujo operativo.</small></div>
                <div class="alert alert-warning">Guardar la guía registra la entrega operativa. El envío GRE se solicita manualmente en Gestionar GRE y requiere serie electrónica T, datos SUNAT completos y habilitación del servidor.</div>
                <div class="form-row">
                    <div class="form-group col-md-8">
                        <label>Documento de origen</label>
                        <select id="guide-source" name="source_key" class="form-control select2" required><option value="">Cargando documentos...</option></select>
                        <input type="hidden" name="source_type">
                        <input type="hidden" name="source_id">
                    </div>
                    <div class="form-group col-md-4">
                        <label>Fecha de traslado</label>
                        <input type="date" name="transfer_date" class="form-control" value="<?php echo e(date('Y-m-d')); ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Almacén asociado</label>
                        <select name="warehouse_id" id="guide-warehouse" class="form-control" required>
                            <option value="1" selected>Almacén principal</option>
                        </select>
                        <small class="form-text text-muted">Se conserva como referencia logística del traslado.</small>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Motivo</label><select name="transfer_reason_code" class="form-control"><option value="VENTA">Venta</option><option value="TRASLADO_ENTRE_ALMACENES">Traslado entre almacenes</option><option value="DEVOLUCION">Devolucion</option><option value="OTROS">Otros</option></select></div>
                    <div class="form-group col-md-4"><label>Descripcion del motivo</label><input name="transfer_reason" class="form-control" value="Venta" maxlength="150"></div>
                    <div class="form-group col-md-4"><label>Modalidad de transporte</label><select name="transport_mode" class="form-control"><option value="PRIVADO">Privado</option><option value="PUBLICO">Publico</option></select></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Remitente / empresa</label><input name="sender_name" class="form-control" required maxlength="200"></div>
                    <div class="form-group col-md-4"><label>RUC remitente</label><input name="sender_ruc" class="form-control" maxlength="11"></div>
                    <div class="form-group col-md-4"><label>Direccion remitente</label><input name="sender_address" class="form-control" required maxlength="300"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Destinatario</label><input name="recipient_name" class="form-control" required maxlength="200"></div>
                    <div class="form-group col-md-4"><label>RUC / documento destinatario</label><input name="recipient_ruc" class="form-control" maxlength="11"></div>
                    <div class="form-group col-md-4"><label>Direccion destinatario</label><input name="recipient_address" class="form-control" required maxlength="300"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Punto de partida</label><input name="origin_address" class="form-control" required maxlength="300"></div>
                    <div class="form-group col-md-6"><label>Punto de llegada</label><input name="destination_address" class="form-control" required maxlength="300"></div>
                </div>
                </div>
            </section>
            <section class="card appu-document-section" aria-labelledby="guide-items-title">
                <div class="card-header"><h2 class="card-title" id="guide-items-title">Artículos</h2></div>
                <div class="table-responsive appu-document-grid-wrap" role="region" aria-label="Artículos por entregar" tabindex="0"><table id="guide-items" class="table table-hover appu-document-grid"><thead><tr><th>Código</th><th>Descripción</th><th>Solicitado</th><th>Entregado</th><th>Pendiente</th><th style="width:150px">Trasladar ahora</th><th>Proyecto</th><th>Centro de costo</th><th>Lote</th><th>Serie</th><th>Vencimiento</th></tr></thead><tbody><tr><td colspan="11" class="text-center text-muted">Selecciona un documento de origen.</td></tr></tbody></table></div>
            </section>
            <section class="card appu-document-section" aria-labelledby="guide-transport-title">
                <div class="card-header"><h2 class="card-title" id="guide-transport-title">Transporte y datos adicionales</h2></div>
                <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-3"><label>Ubigeo partida</label><input name="origin_ubigeo" class="form-control" maxlength="6"></div>
                    <div class="form-group col-md-3"><label>Ubigeo llegada</label><input name="destination_ubigeo" class="form-control" maxlength="6"></div>
                    <div class="form-group col-md-3"><label>Placa</label><input name="vehicle_plate" class="form-control" maxlength="20"></div>
                    <div class="form-group col-md-3"><label>Marca vehiculo</label><input name="vehicle_brand" class="form-control" maxlength="100"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-3"><label>RUC transportista</label><input name="carrier_ruc" class="form-control" maxlength="11"></div>
                    <div class="form-group col-md-3"><label>Transportista</label><input name="carrier_name" class="form-control" maxlength="200"></div>
                    <div class="form-group col-md-3"><label>Nombres del conductor</label><input name="driver_name" class="form-control" maxlength="200"></div>
                    <div class="form-group col-md-3"><label>Licencia</label><input name="driver_license" class="form-control" maxlength="30"></div>
                </div>
                <?php $guideCustomFields = $pdo->query("SELECT id,label,field_type,value_list_code,required_status FROM tbl_custom_field_definition WHERE entity='remission_guide' AND active_status=1 ORDER BY id")->fetchAll(); if ($guideCustomFields): ?><div class="card card-outline card-secondary mb-3"><div class="card-header"><strong>Campos adicionales</strong></div><div class="card-body"><div class="form-row"><?php foreach ($guideCustomFields as $customField): ?><div class="form-group col-md-4"><label><?php echo e($customField['label']); ?></label><?php if ($customField['field_type'] === 'select'): ?><select class="form-control" name="custom_field[<?php echo (int) $customField['id']; ?>]" <?php echo $customField['required_status'] ? 'required' : ''; ?>><option value="">Seleccione</option><?php $options = $pdo->prepare('SELECT label,value_code FROM tbl_app_value_option WHERE list_id=(SELECT id FROM tbl_app_value_list WHERE code=?) AND active_status=1 ORDER BY sort_order,label'); $options->execute([$customField['value_list_code']]); foreach ($options->fetchAll() as $option): ?><option value="<?php echo e($option['value_code']); ?>"><?php echo e($option['label']); ?></option><?php endforeach; ?></select><?php elseif ($customField['field_type'] === 'checkbox'): ?><div class="custom-control custom-checkbox"><input class="custom-control-input" id="guide-custom-<?php echo (int) $customField['id']; ?>" type="checkbox" value="1" name="custom_field[<?php echo (int) $customField['id']; ?>]"><label class="custom-control-label" for="guide-custom-<?php echo (int) $customField['id']; ?>">Sí / No</label></div><?php else: ?><input class="form-control" type="<?php echo $customField['field_type'] === 'number' ? 'number' : ($customField['field_type'] === 'date' ? 'date' : 'text'); ?>" name="custom_field[<?php echo (int) $customField['id']; ?>]" <?php echo $customField['required_status'] ? 'required' : ''; ?>><?php endif; ?></div><?php endforeach; ?></div></div></div><?php endif; ?>
                <div class="form-row">
                    <div class="form-group col-md-3"><label>Apellidos del conductor</label><input name="driver_last_name" class="form-control" maxlength="100"></div>
                    <div class="form-group col-md-3"><label>Documento del conductor</label><select name="driver_doc_type" class="form-control"><option value="">Sin indicar</option><option value="1">DNI</option><option value="4">Carné de extranjería</option><option value="7">Pasaporte</option></select><input name="driver_doc_number" class="form-control mt-1" maxlength="15" aria-label="Número de documento del conductor"></div>
                    <div class="form-group col-md-3"><label>Peso bruto total (para GRE)</label><input name="gross_weight" class="form-control" inputmode="decimal" placeholder="Peso real del traslado"></div>
                    <div class="form-group col-md-3"><label>Unidad del peso</label><select name="weight_unit" class="form-control"><option value="KGM">Kilogramos</option><option value="TNE">Toneladas</option></select></div>
                </div>
                <div class="form-group mb-0"><label>Observaciones</label><textarea name="notes" class="form-control" rows="2" maxlength="500"></textarea></div>
                <div id="guide-custom-fields"></div>
                </div>
            </section>
        </form>
    </div>
    <div class="content appu-document-sheet" id="guide-preview-panel" data-document-mode="VIEW" hidden>
        <div class="appu-document-toolbar" role="group" aria-label="Acciones de la entrega">
            <span class="appu-document-toolbar__eyebrow">Consulta</span>
            <div class="appu-document-toolbar__actions">
                <button type="button" class="btn btn-light btn-sm js-guide-back"><i class="fas fa-list" aria-hidden="true"></i>Ver resumen</button>
<span data-record-navigation="remission_guide" data-record-source="#guide-preview-panel"></span>
                <button type="button" id="guide-preview-print" class="btn btn-primary btn-sm">Imprimir</button>
            </div>
        </div>
        <section class="card appu-document-section" aria-labelledby="guide-preview-data-title">
            <div class="card-header"><h2 class="card-title" id="guide-preview-data-title">Datos del documento</h2></div>
            <div class="card-body" id="guide-preview-header" role="status"></div>
        </section>
        <section class="card appu-document-section" aria-labelledby="guide-preview-items-title">
            <div class="card-header"><h2 class="card-title" id="guide-preview-items-title">Artículos</h2></div>
            <div class="table-responsive appu-document-grid-wrap" role="region" aria-label="Artículos entregados" tabindex="0">
                <table class="table table-hover appu-document-grid">
                    <thead><tr><th scope="col">Código</th><th scope="col">Descripción</th><th scope="col">Unidad</th><th scope="col">Cantidad</th><th scope="col">Proyecto</th><th scope="col">Centro de costo</th><th scope="col">Lote</th><th scope="col">Serie</th><th scope="col">Vencimiento</th></tr></thead>
                    <tbody id="guide-preview-lines"></tbody>
                </table>
            </div>
        </section>
        <section class="card appu-document-section" id="guide-receipts" aria-labelledby="guide-receipts-title"
            data-can-manage="<?= app_can('logistics.manage') ? '1' : '0' ?>" data-today="<?= e(date('Y-m-d')) ?>" hidden>
            <div class="card-header"><h2 class="card-title" id="guide-receipts-title">Recepción declarada por el cliente</h2><button type="button" id="guide-receipts-refresh" class="btn btn-outline-secondary btn-sm float-right">Actualizar</button></div>
            <div class="card-body">
                <p class="text-muted">Registra lo informado por el cliente. Esta declaración no modifica inventario ni reemplaza una constancia independiente de recepción.</p>
                <p id="guide-receipts-status" role="status" aria-live="polite"></p>
                <form id="guide-receipts-form" novalidate hidden>
                    <div class="form-row">
                        <div class="form-group col-md-3"><label for="guide-receipts-date">Fecha de recepción</label><input class="form-control" id="guide-receipts-date" name="received_date" type="date" required></div>
                        <div class="form-group col-md-9"><label for="guide-receipts-note">Observación (opcional)</label><input class="form-control" id="guide-receipts-note" name="note" maxlength="500"></div>
                    </div>
                    <div class="table-responsive"><table class="table table-bordered"><thead><tr><th scope="col">Artículo</th><th scope="col">Guía</th><th scope="col">Recibido declarado</th><th scope="col">Pendiente de declarar</th><th scope="col">Recibido ahora</th></tr></thead><tbody id="guide-receipts-lines"></tbody></table></div>
                    <button type="submit" class="btn btn-primary">Registrar recepción</button>
                </form>
                <h3 class="h6 mt-3">Historial de declaraciones</h3>
                <div id="guide-receipts-history"></div>
            </div>
        </section>
    </div>
</div>
<script defer src="<?= e($functions->direct_sistema()) ?>/ajax/guide-receipts.js?v=<?= rawurlencode(substr(hash_file('sha256', dirname(__DIR__, 2).'/ajax/guide-receipts.js'),0,12)) ?>"></script>

<div class="modal fade" id="delivery-billing-modal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
    <form id="delivery-billing-form" class="modal-content" novalidate data-document-mode="CREATE">
      <input type="hidden" name="request_key">
      <div class="modal-header"><h5 class="modal-title">Copiar entrega a factura interna</h5><button type="button" class="close" data-bs-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
      <div class="modal-body">
        <div class="alert alert-info">La mercancía ya salió con la entrega. Esta factura crea la cuenta por cobrar y conserva las líneas de origen, sin descontar inventario nuevamente. Estado fiscal: no aplica.</div>
        <p id="delivery-billing-customer" class="font-weight-bold"></p>
        <div class="row">
          <div class="form-group col-md-3"><label for="delivery-billing-series">Serie</label><select id="delivery-billing-series" name="series" class="form-control"></select></div>
          <div class="form-group col-md-3"><label for="delivery-billing-date">Fecha documento</label><input id="delivery-billing-date" name="document_date" type="date" class="form-control"></div>
          <div class="form-group col-md-6"><label for="delivery-billing-reference">Referencia</label><input id="delivery-billing-reference" name="reference" maxlength="300" class="form-control"></div>
        </div>
        <div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Entrega</th><th>Artículo</th><th>Pendiente de facturar</th><th>Precio neto sin IGV</th><th>Facturar</th></tr></thead><tbody id="delivery-billing-lines"></tbody></table></div>
        <div id="delivery-billing-custom-fields"></div>
        <div id="delivery-billing-total" class="text-right font-weight-bold mb-3"></div>
        <div id="delivery-billing-result" role="status"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button><button type="submit" class="btn btn-primary">Crear factura</button></div>
    </form>
  </div>
</div>
