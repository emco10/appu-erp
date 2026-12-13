<div class="content-wrapper appu-stock">
  <div class="content-header"><div class="container-fluid">
    <h1 class="m-0">Stock por almacén y lote</h1>
    <p class="text-muted mb-0">El disponible es el stock físico menos las reservas. Revisa el vencimiento antes de ofrecer un lote.</p>
  </div></div>
  <section class="content"><div class="container-fluid">
    <div class="card card-outline card-primary">
      <div class="card-body">
        <form id="stock-query-form" class="form-row align-items-end appu-list-toolbar">
          <div class="form-group col-lg-3 col-sm-6">
            <label for="stock-warehouse">Almacén</label>
            <select id="stock-warehouse" name="warehouse_id" class="form-control"><option value="">Todos</option></select>
          </div>
          <div class="form-group col-lg-3 col-sm-6">
            <label for="stock-product">Artículo</label>
            <select id="stock-product" name="product_id" class="form-control"><option value="">Todos</option></select>
          </div>
          <div class="form-group col-lg-2 col-6">
            <label for="stock-state">Estado</label>
            <select id="stock-state" name="state" class="form-control">
              <option value="">Todos</option><option value="available">Con disponible</option>
              <option value="unavailable">Sin disponible</option><option value="reserved">Con reservas</option>
              <option value="expired">Vencidos</option><option value="expiring">Por vencer con saldo</option>
            </select>
          </div>
          <div class="form-group col-lg-2 col-6">
            <label for="stock-days">Vence en días</label>
            <input id="stock-days" name="expiring_days" type="number" min="0" max="3650" class="form-control" placeholder="Opcional">
          </div>
          <div class="form-group col-lg-2 d-flex">
            <button class="btn btn-primary flex-grow-1" type="submit">Consultar</button>
            <button class="btn btn-light ml-1" type="reset">Limpiar</button>
          </div>
        </form>
        <div class="stock-shortcuts" role="group" aria-label="Consultas rápidas">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-stock="unavailable">Sin disponible</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-stock="reserved">Con reservas</button>
          <button type="button" class="btn btn-sm btn-outline-danger" data-stock="expired">Vencidos</button>
          <button type="button" class="btn btn-sm btn-outline-primary" data-stock="expiring">Por vencer en 30 días</button>
        </div>
      </div>
    </div>
    <p id="stock-query-status" role="status" aria-live="polite"></p>
    <div id="stock-results" hidden>
      <div class="stock-totals mb-3">
        <div>Artículos distintos<strong id="stock-articles"></strong></div>
        <div>Filas sin disponible<strong id="stock-empty"></strong></div>
        <div>Lotes vencidos<strong id="stock-expired"></strong></div>
        <div>Vencen en 30 días<strong id="stock-next"></strong></div>
      </div>
      <div class="card">
        <div class="card-header d-flex align-items-center flex-wrap">
          <h2 class="card-title">Existencias</h2>
          <?php if (app_can('reports.export')): ?>
            <button type="button" id="stock-query-export" class="btn btn-sm btn-outline-primary ml-auto" disabled>Exportar CSV</button>
          <?php endif ?>
        </div>
        <div class="table-responsive">
          <table id="stock-query-table" class="table table-hover table-sm mb-0">
            <thead><tr><th>Artículo</th><th>Almacén</th><th>Lote</th><th>Vencimiento</th>
              <th class="text-right">Físico</th><th class="text-right">Reservado</th><th class="text-right">Disponible</th>
              <?php if (app_can('reports.cost.view')): ?><th class="text-right">Costo promedio</th><th class="text-right">Valor inventario</th><?php endif ?>
              <?php if (app_can('reports.view')): ?><th>Movimientos</th><?php endif ?>
            </tr></thead><tbody></tbody>
          </table>
        </div>
        <div class="card-footer align-items-center justify-content-end" id="stock-pages" hidden>
          <button class="btn btn-sm btn-light" id="stock-prev" type="button">Anterior</button>
          <span class="mx-3" id="stock-page"></span>
          <button class="btn btn-sm btn-light" id="stock-next-page" type="button">Siguiente</button>
        </div>
      </div>
      <details class="card">
        <summary class="card-header font-weight-bold">Últimas salidas trazadas por lote</summary>
        <p class="mx-3 mt-2 text-muted">Hasta 200 salidas del artículo y almacén consultados. El historial incluye todos los estados y vencimientos de lote.</p>
        <div class="table-responsive">
          <table id="stock-lot-consumption-table" class="table table-sm mb-0">
            <thead><tr><th>Fecha</th><th>Documento</th><th>Almacén</th><th>Artículo</th><th>Lote</th><th>Vencimiento</th><th class="text-right">Cantidad</th></tr></thead><tbody></tbody>
          </table>
        </div>
      </details>
    </div>
  </div></section>
</div>
