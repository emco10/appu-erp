<style>
.appu-credit-note-list .table-responsive { overflow-x: auto; }
.appu-credit-note-list #table-facturas { min-width: 54rem; }
.appu-credit-note-list #table-facturas td { vertical-align: middle; }
.appu-credit-note-list #table-facturas td:nth-child(3) { min-width: 12rem; }
.appu-credit-note-list .appu-credit-note-actions { display: flex; flex-wrap: wrap; align-items: flex-start; min-width: 12rem; }
.appu-credit-note-list .appu-credit-note-more summary { cursor: pointer; list-style: none; }
.appu-credit-note-list .appu-credit-note-more summary::-webkit-details-marker { display: none; }
.appu-credit-note-list .appu-credit-note-menu { display: flex; flex-direction: column; gap: .25rem; padding-top: .25rem; }
.appu-credit-note-list .appu-credit-note-menu .btn { white-space: nowrap; text-align: left; }
</style>
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-0">
                <div class="col-md-12">
                    <h1 class="m-0"><i class="fas fa-file-invoice mr-2" aria-hidden="true"></i>Notas de crédito</h1>
                    <p class="text-muted mb-0">Consulta y administra las notas emitidas.</p>
                </div>
            </div>

        </div>
    </div>
    <div class="content">
        <div class="container-fluid">
            <div class="appu-workspace-page appu-credit-note-list">
                <div class="card card-primary">
                    <div class="card-header">
                        <div class="row justify-content-end">
                            <div class="col-md-4">
                                <a href="registro-nota-credito" class="btn btn-success btn-block"><i class="fa fa-plus fa-1x"></i> Nueva Nota de Crédito</a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="credit-filter-number">N.° de nota</label>
                                    <input id="credit-filter-number" type="text" name="factura_numero" class="form-control" placeholder="Serie o número">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="credit-filter-customer">Cliente</label>
                                    <input id="credit-filter-customer" type="text" name="factura_cliente" class="form-control" placeholder="Nombre de cliente">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="credit-filter-status">Estado</label>
                                    <select id="credit-filter-status" class="form-control select2" style="width: 100%;" name="factura_estado">
                                        <option value="" selected>(Todos)</option>
                                        <option value="1">Vigente</option>
                                        <option value="2">Anulado</option>
                                        <option value="3">Pendiente de pago</option>
                                        <option value="4">Cancelado</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <!--
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Vendedor</label>
                                    <select class="form-control select2" style="width: 100%;" name="factura_vendedor">
                                        <option value="">(Todos)</option>
                                    </select>
                                </div>
                            </div>
                            -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="credit-filter-from">Desde</label>
                                    <input id="credit-filter-from" type="date" name="factura_fecini" class="form-control">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="credit-filter-to">Hasta</label>
                                    <input id="credit-filter-to" type="date" name="factura_fecfin" class="form-control">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <button id="btn-reset" class="btn btn-primary btn-block">
                                    <i class="fa fa-broom fa-1x"></i>&nbsp;&nbsp;Limpiar filtros
                                </button>
                            </div>
                            <div class="col-md-8">
                                <button id="btn-buscar" class="btn btn-success btn-block" type="button">
                                   <i class="fa fa-search"></i>&nbsp;&nbsp;Buscar notas
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-body">
                        <h2 class="h5 mb-1">Notas registradas</h2>
                        <p class="text-muted mb-3">Abre una nota o consulta su historial. Las demás acciones están en “Más”.</p>
                        <div class="table-responsive">
                            <table id="table-facturas" class="table table-bordered table-hover" style="width: 100%">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>N.° de nota</th>
                                        <th>Emisión</th>
                                        <th>Cliente</th>
                                        <th>Total neto</th>
                                        <th>Estado comercial</th>
                                        <th>Estado SUNAT registrado</th>
                                        <th>Vendedor</th>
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
    </div>
</div>
