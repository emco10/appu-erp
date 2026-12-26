<div class="content-wrapper sales-summary">
  <div class="content-header">
    <div class="container-fluid summary-heading">
      <h1 class="m-0">Resumen de ofertas de venta</h1>
      <?php if (app_can('sales.manage')): ?>
      <a href="registro-cotizacion?mode=create" class="btn btn-primary sales-create"><i class="fas fa-plus mr-2" aria-hidden="true"></i>Nueva oferta</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="content"><div class="container-fluid">
    <div class="appu-workspace-page">
      <section aria-label="Filtros" class="card">
        <div class="card-body sales-filters">
          <div><label for="quotation-filter-number">N.° de oferta</label>
            <input id="quotation-filter-number" name="cotizacion_numero" class="form-control" type="text" placeholder="Serie o número"></div>
          <div><label for="quotation-filter-customer">Cliente</label>
            <input id="quotation-filter-customer" name="cotizacion_cliente" class="form-control" type="text" placeholder="Nombre o razón social"></div>
          <div><label for="quotation-filter-status">Estado</label>
            <select id="quotation-filter-status" class="form-control" name="cotizacion_estado">
              <option value="">Todos</option><option value="1">Vigente</option><option value="2">Anulada</option>
            </select></div>
          <div><label for="quotation-filter-from">Emisión desde</label>
            <input id="quotation-filter-from" type="date" name="cotizacion_fecinic" class="form-control"></div>
          <div><label for="quotation-filter-to">Hasta</label>
            <input id="quotation-filter-to" type="date" name="cotizacion_fecfin" class="form-control"></div>
          <div class="filter-actions">
            <button id="btn-reset" class="btn btn-outline-secondary" type="button">Limpiar filtros</button>
            <button id="btn-buscar" class="btn btn-primary" type="button"><i class="fas fa-search mr-2" aria-hidden="true"></i>Buscar</button>
          </div>
        </div>
      </section>
      <section class="card" aria-label="Ofertas registradas">
        <div class="card-body">
          <div class="summary-scope text-muted small" role="status"></div>
          <div class="table-responsive">
            <table id="table-cotizaciones" class="table table-hover summary-table" style="width:100%" aria-label="Ofertas">
              <thead><tr>
                <th>ID</th><th>N.° de oferta</th><th>Emisión</th><th>Cliente</th><th>Total neto</th>
                <th>Estado</th><th>Acciones</th>
              </tr></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </section>
    </div>
  </div></div>
</div>
<?php require dirname(__DIR__).'/template/sales-copy.php'; ?>
