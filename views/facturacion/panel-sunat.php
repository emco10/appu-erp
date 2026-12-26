<div class="content-wrapper" id="sales-sunat">
  <div class="content-header"><div class="container-fluid summary-heading">
    <h1>Panel SUNAT</h1>
    <div class="appu-list-toolbar"><button id="sunat-refresh" type="button" class="btn btn-outline-secondary btn-sm"><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i>Actualizar</button></div>
  </div></div>
  <div class="content sales-summary"><div class="container-fluid appu-workspace-page">
    <section class="card" aria-label="Filtros de comprobantes"><div class="card-body">
      <form id="sunat-filters" class="sales-filters">
        <div><label for="sunat-type">Documento</label><select id="sunat-type" class="form-control" name="document_type">
          <option value="">Todos</option><option value="invoice">Facturas</option><option value="receipt">Boletas</option><option value="credit-note">Notas de crédito</option>
        </select></div>
        <div><label for="sunat-state">Estado</label><select id="sunat-state" class="form-control" name="status">
          <option value="">Todos</option><option value="accepted">Aceptados</option><option value="observed">Objetados</option>
          <option value="rejected">Rechazados</option><option value="pending">Pendientes</option><option value="technical_error">Error técnico</option><option value="internal">Serie interna</option>
        </select></div>
        <div><label for="sunat-from">Emisión desde</label><input id="sunat-from" class="form-control" type="date" name="date_from"></div>
        <div><label for="sunat-to">Hasta</label><input id="sunat-to" class="form-control" type="date" name="date_to"></div>
        <div class="filter-actions"><button class="btn btn-outline-secondary" type="reset">Limpiar filtros</button>
          <button class="btn btn-primary" type="submit"><i class="fas fa-search mr-2" aria-hidden="true"></i>Buscar</button></div>
      </form>
      <small class="text-muted">Por defecto se muestran los últimos 30 días. La consulta incluye hasta 1000 comprobantes.</small>
    </div></section>
<div class="row" id="sunat-summary"></div>
<div class="card"><div class="card-header d-flex justify-content-between"><h3 class="card-title">Documentos de venta</h3></div><div class="card-body"><div class="table-responsive"><table id="sunat-documents" class="table table-sm table-hover"><thead><tr><th>Documento</th><th>Cliente</th><th>Total</th><th>Estado</th><th>Respuesta</th><th>Fecha</th><th>Archivos</th></tr></thead><tbody></tbody></table></div></div></div>
<div class="card"><div class="card-header"><h3 class="card-title">Series electrónicas e internas</h3></div><div class="card-body"><p class="text-muted">Una serie interna nunca se envía a SUNAT. Las series SUNAT deben respetar el formato fiscal.</p><div class="table-responsive"><table id="sunat-series" class="table table-sm"><thead><tr><th>Tipo</th><th>Serie</th><th>Siguiente</th><th>Destino</th><th>Estado</th></tr></thead><tbody></tbody></table></div></div></div>
</div></div></div>
