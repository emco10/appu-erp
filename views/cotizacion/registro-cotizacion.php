<?php
require_once dirname(__DIR__, 2) . '/global/connection.php';
require_once dirname(__DIR__, 2) . '/global/quotation-document.php';
$quotationCustomFields = app_quotation_custom_fields($pdo);
?>
<div class="content-wrapper sales-editor">
    <div class="content-header">
        <div class="container-fluid summary-heading">
            <h1 id="quotation-title">Oferta de venta</h1>
        </div>
    </div>
    <div class="content">
        <div class="container-fluid">
                <form id="FRM_INSERT_COTIZACION" class="appu-document-sheet" aria-labelledby="quotation-title" data-document-mode="LIST" method="post" action="<?php echo $functions->direct_sistema(); ?>/modules/cotizaciones/insert-update-cotizacion.php" enctype="multipart/form-data">
                    <input type="hidden" name="id_cotizacion">
                    <input type="hidden" name="version">
                    <div class="card appu-document-section appu-document-lookup">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-7">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <div class="form-group">
                                                <select class="form-control select2" name="cotizacion_listado" aria-label="Ofertas existentes">
                                                    <option value="">No se han encontrado cotizaciones</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <button type="button" id="btn-select-cotizacion" class="btn btn-outline-primary">Consultar oferta</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-5 d-flex flex-wrap align-items-start justify-content-lg-end">
                                    <span id="quotation-mode" class="badge badge-secondary m-2" role="status">Consulta</span>
                                    <button type="button" id="quotation-edit" class="btn btn-outline-primary btn-sm mr-2" hidden>Editar</button>
                                    <button type="button" id="quotation-discard" class="btn btn-outline-secondary btn-sm" hidden>Descartar cambios</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <fieldset id="quotation-fields" class="border-0 p-0 m-0" aria-label="Datos de la oferta" disabled>
                    <section class="card appu-document-section" aria-labelledby="quotation-data-title">
                        <div class="card-header"><h2 class="card-title" id="quotation-data-title">Datos del documento</h2></div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>RUC</label>
                                        <input type="text" maxlength="11" class="form-control" name="cotizacion_cliruc" placeholder="RUC" required>
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <div class="form-group">
                                        <label>Razón Social / Nombre</label>
                                        <div class="input-group"><input type="text" name="cotizacion_valcliente" class="form-control" placeholder="Buscar por razón social, nombre comercial o RUC" required><div class="input-group-append"><button type="button" id="btn-choose-customer" class="btn btn-outline-primary" title="Elegir cliente de la lista"><i class="fas fa-list"></i></button><button type="button" id="btn-new-customer" class="btn btn-outline-primary" title="Registrar nuevo cliente"><i class="fas fa-user-plus"></i></button></div></div>
                                    </div>
                                    <input type="hidden" name="cotizacion_cliente">
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Fecha de emisión</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="far fa-calendar-alt"></i>
                                                </span>
                                            </div>
                                            <input type="date" class="form-control" placeholder="Fecha de cotización" name="cotizacion_fecha" value="<?php echo date("Y-m-d"); ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4"><div class="form-group"><label>Dirección fiscal</label><select class="form-control" name="cotizacion_direccion_fiscal_id"><option value="">Dirección principal</option></select></div></div>
                                <div class="col-md-4"><div class="form-group"><label>Dirección de entrega</label><select class="form-control" name="cotizacion_direccion_entrega_id"><option value="">Dirección principal</option></select></div></div>
                                <div class="col-md-4"><div class="form-group"><label>Domicilio fiscal seleccionado</label><input type="text" class="form-control" name="cotizacion_clidirecc" placeholder="Dirección" readonly required></div></div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Referencia</label>
                                        <input type="text" class="form-control" name="cotizacion_clirefer" placeholder="Referencia">
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Forma de Pago</label>
                                        <select name="cotizacion_formpagotext" class="form-control" required>
                                            <option value="">Seleccione</option>
                                            <option value="0">Contado</option>
                                            <option value="15">15 días</option>
                                            <option value="30">30 días</option>
                                            <option value="45">45 días</option>
                                            <option value="60">60 días</option>
                                            <option value="Otro">Especificar</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3" id="div_diaspago">
                                    <div class="form-group">
                                        <label>Días de Pago</label>
                                        <input type="number" min="0" max="365" step="1" class="form-control" name="cotizacion_formpago" placeholder="Número de días">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Fecha de Entrega</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="far fa-calendar-alt"></i>
                                                </span>
                                            </div>
                                            <input type="date" class="form-control" name="cotizacion_fecentrega" value="<?php echo date('Y-m-d'); ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label>Almacén de referencia</label>
                                    <select name="cotizacion_almacen_id" class="form-control" required>
                                        <option value="1" selected>Almacén principal</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label>Moneda</label>
                                    <select name="cotizacion_tipmon" class="form-control select2" required>
                                        <option value="" selected>Seleccione moneda</option>
                                        <option value="MN">Moneda Nacional</option>
                                        <option value="ME">Moneda Extranjera</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-3">
                                    <label for="quotation-number">Número de oferta</label>
                                    <input id="quotation-number" type="text" class="form-control" name="cotizacion_nro" readonly>
                                </div>
                                <div class="form-group col-md-3">
                                    <label for="quotation-status">Estado</label>
                                    <select id="quotation-status" class="form-control" name="cotizacion_estado" disabled>
                                        <option value="1" selected>Vigente</option>
                                        <option value="2">Anulada</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-6">
                                    <label for="quotation-seller">Vendedor</label>
                                    <input type="hidden" name="cotizacion_usuarioid">
                                    <select id="quotation-seller" class="select2 form-control" name="cotizacion_usuario"></select>
                                </div>
                            </div>
                        </div>
                    </section>
                    <section class="card appu-document-section" aria-labelledby="quotation-items-title">
                        <div class="card-header">
                            <h2 class="card-title" id="quotation-items-title">Artículos</h2>
                            <button type="button" id="btn-add-prodtocotiz" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus mr-1" aria-hidden="true"></i>Agregar artículo</button>
                        </div>
                        <div class="card-body" id="quotation-line-editor">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="quotation-article">Artículo</label>
                                        <div class="input-group">
                                            <select id="quotation-article" class="form-control select2" name="cotizacion_producto">
                                                <option value="" selected>Seleccione un artículo</option>
                                            </select>
                                            <div class="input-group-append"><button type="button" id="btn-new-product" class="btn btn-outline-primary" aria-label="Registrar nuevo artículo" title="Registrar nuevo artículo"><i class="fas fa-plus" aria-hidden="true"></i></button></div>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="cotizacion_nameprod">
                                <div class="form-group col-md-4 col-lg-2">
                                    <label for="quotation-quantity">Cantidad</label>
                                    <input id="quotation-quantity" aria-describedby="quotation-availability" type="number" min="1" step="1" max="2147483647" class="form-control" name="cotizacion_prodcant">
                                </div>
                                <div class="form-group col-md-4 col-lg-2">
                                    <label for="quotation-price">Precio sin IGV</label>
                                    <input id="quotation-price" type="number" min="0" max="999999999.99" step="0.01" class="form-control" name="cotizacion_prodprecio" value="0.00">
                                </div>
                                <div class="form-group col-md-4 col-lg-2">
                                    <label for="quotation-line-discount">Desc. %</label>
                                    <input id="quotation-line-discount" type="number" min="0" max="100" step="0.01" value="0" class="form-control" name="cotizacion_proddescuento">
                                </div>
                            </div>
                            <input type="hidden" name="cotizacion_proddesc">
                            <p id="quotation-availability" class="small text-muted" role="status">Puedes cotizar sin stock. La oferta no reserva inventario.</p>
                            <details>
                                <summary>Datos de la línea</summary>
                                <div class="form-row mt-2">
                                    <div class="form-group col-lg"><label for="quotation-project">Proyecto</label><input id="quotation-project" type="text" maxlength="50" class="form-control" name="cotizacion_prodproyecto"></div>
                                    <div class="form-group col-lg"><label for="quotation-cost-center">Centro de costo</label><input id="quotation-cost-center" type="text" maxlength="50" class="form-control" name="cotizacion_prodcentrocosto"></div>
                                    <div class="form-group col-lg"><label for="quotation-lot">Lote</label><input id="quotation-lot" type="text" maxlength="80" class="form-control" name="cotizacion_prodlote"></div>
                                    <div class="form-group col-lg"><label for="quotation-serial">Serie</label><input id="quotation-serial" type="text" maxlength="100" class="form-control" name="cotizacion_prodserie"></div>
                                    <div class="form-group col-lg"><label for="quotation-expiration">Vencimiento</label><input id="quotation-expiration" type="date" class="form-control" name="cotizacion_prodvencimiento"></div>
                                </div>
                            </details>
                        </div>
                            <div class="table-responsive appu-document-grid-wrap" role="region" aria-labelledby="quotation-items-title" tabindex="0">
                                <table id="table-productscotiz" class="table table-hover appu-document-grid">
                                    <thead>
                                        <tr>
                                            <th scope="col">ID</th>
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
                                    <tbody></tbody>
                                </table>
                            </div>
                    </section>
                    <section class="card appu-document-section" aria-labelledby="quotation-summary-title">
                        <div class="card-header"><h2 class="card-title" id="quotation-summary-title">Totales y datos adicionales</h2></div>
                        <div class="card-body appu-document-summary">
                            <div id="quotation-custom-fields-section" hidden>
                                <div id="quotation-custom-fields" data-definitions="<?php echo e(json_encode($quotationCustomFields, JSON_THROW_ON_ERROR)); ?>"></div>
                            </div>
                            <dl class="appu-amount">
                                <div><dt><label for="quotation-discount">Descuento %</label></dt><dd><input id="quotation-discount" type="number" name="cotizacion_porcdesc" min="0" max="100" step="0.01" value="0" class="form-control form-control-sm"></dd></div>
                                <div><dt><label for="quotation-discount-value">Importe del descuento</label></dt><dd><input id="quotation-discount-value" type="text" name="cotizacion_cantdesc" class="form-control form-control-sm" readonly></dd></div>
                                <div><dt><label for="quotation-subtotal">Subtotal gravado</label></dt><dd><input id="quotation-subtotal" type="number" name="cotizacion_opergrab" min="0" step="0.1" class="form-control form-control-sm" readonly></dd></div>
                                <div><dt><label for="quotation-tax">IGV 18 %</label></dt><dd><input id="quotation-tax" type="number" name="cotizacion_igv" min="0" step="0.1" class="form-control form-control-sm" readonly></dd></div>
                                <div><dt><label for="quotation-total">Total</label></dt><dd><input id="quotation-total" type="text" name="cotizacion_total" class="form-control form-control-sm" required readonly></dd></div>
                            </dl>
                        </div>
                    </section>
                    </fieldset>
                    <button type="submit" id="btn-save-cotizprod" hidden disabled>Guardar oferta</button>
                    <button type="button" id="btn-anular-cotizprod" hidden disabled>Anular oferta</button>
                </form>
        </div>
    </div>
</div>

<div class="modal fade" id="customer-list-modal" tabindex="-1" role="dialog" aria-hidden="true"><div class="modal-dialog" role="document"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Elegir cliente de la lista</h5><button type="button" class="close" data-bs-dismiss="modal"><span>&times;</span></button></div><div class="modal-body"><label>Buscar por nombre, nombre comercial o RUC</label><select id="customer-list-select" class="form-control" style="width:100%"></select></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="button" id="btn-use-customer" class="btn btn-primary">Usar cliente</button></div></div></div></div>
<?php require dirname(__DIR__).'/template/sales-copy.php'; ?>
