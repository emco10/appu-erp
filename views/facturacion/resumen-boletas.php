<div class="content-wrapper sales-summary">
  <div class="content-header">
    <div class="container-fluid summary-heading">
      <h1 class="m-0">Resumen de boletas</h1>
      <a href="registro-boleta" class="btn btn-primary sales-create"><i class="fas fa-plus mr-2" aria-hidden="true"></i>Nueva boleta</a>
    </div>
  </div>
  <div class="content"><div class="container-fluid">
    <div class="appu-workspace-page">
      <section aria-label="Filtros" class="card">
        <div class="card-body sales-filters">
          <div><label for="receipt-filter-number">N.° de boleta</label>
            <input id="receipt-filter-number" name="factura_numero" class="form-control" type="text" placeholder="Serie o número"></div>
          <div><label for="receipt-filter-customer">Cliente</label>
            <input id="receipt-filter-customer" name="factura_cliente" class="form-control" type="text" placeholder="Nombre o razón social"></div>
          <div><label for="receipt-filter-status">Estado</label>
            <select id="receipt-filter-status" class="form-control" name="factura_estado">
              <option value="">Todos</option><option value="1">Vigente</option><option value="2">Anulado</option>
              <option value="3">Pendiente de pago</option><option value="4">Cancelado</option>
            </select></div>
          <div><label for="receipt-filter-from">Emisión desde</label>
            <input id="receipt-filter-from" type="date" name="factura_fecini" class="form-control"></div>
          <div><label for="receipt-filter-to">Hasta</label>
            <input id="receipt-filter-to" type="date" name="factura_fecfin" class="form-control"></div>
          <div class="filter-actions">
            <button id="btn-reset" class="btn btn-outline-secondary" type="button">Limpiar filtros</button>
            <button id="btn-buscar" class="btn btn-primary" type="button"><i class="fas fa-search mr-2" aria-hidden="true"></i>Buscar</button>
          </div>
        </div>
      </section>
      <section class="card" aria-label="Boletas registradas">
        <div class="card-body">
          <div class="summary-scope text-muted small" role="status"></div>
          <div class="table-responsive">
            <table id="table-boletas" class="table table-hover summary-table" style="width:100%" aria-label="Boletas">
              <thead><tr>
                <th>ID</th><th>N.° de boleta</th><th>Emisión</th><th>Cliente</th><th>Total neto</th>
                <th>Estado</th><th>Vendedor</th><th>Acciones</th>
              </tr></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </section>
    </div>
  </div></div>
</div>
