(() => {
  'use strict';
  const el = id => document.getElementById(id);
  const form = el('stock-query-form');
  if (!form) return;
  el('m_stock_almacen')?.classList.add('active');
  const state = el('stock-state'), days = el('stock-days'), status = el('stock-query-status');
  const exportButton = el('stock-query-export');
  const pageSize = 25;
  const quantity = new Intl.NumberFormat('es-PE', {maximumFractionDigits:6});
  const date = value => value ? value.slice(0,10).split('-').reverse().join('/') : 'Sin vencimiento';
  let snapshot, request, page = 1;
  const product = row => row.product_code + ' · ' + row.product_name;
  const warehouse = row => row.warehouse_code + ' · ' + row.warehouse_name;
  const expired = row => row.days_left !== null && Number(row.days_left) < 0;
  const soon = row => row.days_left !== null && Number(row.days_left) >= 0 && Number(row.days_left) <= 30;
  function cell(tr, value, classes = '') {
    const td = tr.insertCell();
    td.className = classes;
    td.textContent = value;
    if (tr.closest('#stock-query-table')) td.dataset.label = el('stock-query-table').tHead.rows[0].cells[td.cellIndex]?.textContent || '';
    return td;
  }
  function fill(select, items) {
    const selected = select.value;
    select.replaceChildren(new Option('Todos',''));
    for (const item of items) select.add(new Option(item.code + ' · ' + item.name, item.id));
    if (selected) select.value = selected;
  }
  function body(id, empty) {
    const table = el(id);
    const tbody = table.tBodies[0];
    tbody.replaceChildren();
    if (empty) cell(tbody.insertRow(), empty, 'text-muted text-center').colSpan = table.tHead.rows[0].cells.length;
    return tbody;
  }
  function showPage() {
    if (!snapshot) return;
    const {rows, today, cost, kardex} = snapshot;
    const start = (page - 1) * pageSize;
    const tbody = body('stock-query-table', rows.length ? '' : 'No se encontraron existencias. Prueba con otros filtros.');
    for (const row of rows.slice(start, start + pageSize)) {
      const tr = tbody.insertRow();
      cell(tr, product(row));
      cell(tr, warehouse(row));
      cell(tr, row.lot_number || 'Sin lote');
      const due = date(row.expiration_date);
      cell(tr, expired(row) ? 'Vencido · ' + due : soon(row) ? (Number(row.days_left) ? 'Por vencer · ' : 'Vence hoy · ') + due : due,
        expired(row) ? 'text-danger font-weight-bold' : soon(row) ? 'font-weight-bold' : '');
      cell(tr, quantity.format(row.quantity), 'text-right');
      cell(tr, quantity.format(row.reserved_quantity), 'text-right');
      cell(tr, quantity.format(row.available_quantity), 'text-right font-weight-bold' + (row.available_quantity <= 0 || expired(row) ? ' text-danger' : ''));
      if (cost) {
        cell(tr, row.average_unit_cost == null ? '—' : Number(row.average_unit_cost).toFixed(4), 'text-right');
        cell(tr, row.inventory_value == null ? '—' : Number(row.inventory_value).toFixed(2), 'text-right');
      }
      if (kardex) {
        const from = new Date(today + 'T00:00:00Z');
        from.setUTCDate(from.getUTCDate() - 29);
        const link = document.createElement('a');
        link.textContent = 'Kardex';
        link.title = 'Movimientos del artículo en este almacén durante los últimos 30 días';
        link.href = '../reportes/analisis?' + new URLSearchParams({report:'R09',linked:'1',date_from:from.toISOString().slice(0,10),
          date_to:today,product_id:row.product_id,warehouse_id:row.warehouse_id});
        cell(tr,'').append(link);
      }
    }
    el('stock-pages').hidden = rows.length <= pageSize;
    el('stock-prev').disabled = page === 1;
    el('stock-next-page').disabled = start + pageSize >= rows.length;
    el('stock-page').textContent = page + ' de ' + Math.ceil(rows.length / pageSize);
    tbody.closest('.table-responsive').scrollTop = 0;
  }
  function show(data) {
    snapshot = data;
    page = 1;
    const rows = data.rows;
    document.querySelectorAll('[data-stock]').forEach(button => {
      const selected = state.value === button.dataset.stock && (state.value === 'expiring' ? days.value === '30' : !days.value);
      button.setAttribute('aria-pressed', String(selected));
    });
    fill(el('stock-warehouse'),data.warehouses);
    fill(el('stock-product'),data.products);
    el('stock-articles').textContent = new Set(rows.map(row => row.product_id)).size;
    el('stock-empty').textContent = rows.filter(row => row.available_quantity <= 0).length;
    el('stock-expired').textContent = rows.filter(expired).length;
    el('stock-next').textContent = rows.filter(soon).length;
    showPage();
    const trace = body('stock-lot-consumption-table', data.lot_consumptions.length ? '' : 'Sin salidas trazadas para este artículo y almacén.');
    for (const row of data.lot_consumptions) {
      const tr = trace.insertRow();
      [row.registration_date,row.source_type + ' #' + row.source_id,warehouse(row),product(row),row.lot_number,date(row.expiration_date)].forEach(v=>cell(tr,v));
      cell(tr,quantity.format(row.quantity),'text-right');
    }
    status.textContent = rows.length + (rows.length === 1 ? ' fila' : ' filas') + ' · Corte al ' + date(data.today) + ' (Lima)';
    if (exportButton) exportButton.disabled = !data.export || !rows.length;
    el('stock-results').hidden = false;
  }
  function clear() {
    request?.abort();
    snapshot = null;
    el('stock-results').hidden = true;
    if (exportButton) exportButton.disabled = true;
    status.textContent = 'Pulsa Consultar para aplicar los cambios.';
  }
  async function load() {
    clear();
    const controller = new AbortController();
    request = controller;
    status.textContent = 'Consultando existencias…';
    const query = new URLSearchParams(new FormData(form));
    try {
      const response = await fetch('../../modules/inventory/stock-query.php?' + query, {signal:controller.signal,cache:'no-store'});
      if (!response.ok) throw new Error();
      const data = await response.json();
      if (!controller.signal.aborted) show(data);
    } catch (error) {
      if (!controller.signal.aborted) {
        clear();
        status.textContent = 'No se pudo consultar el stock. Verifica los filtros y vuelve a intentarlo.';
      }
    }
  }
  function syncDays() {
    days.disabled = state.value === 'expired';
    if (days.disabled) days.value = '';
    if (state.value === 'expiring' && !days.value) days.value = '30';
  }
  form.addEventListener('submit', event => { event.preventDefault(); syncDays(); load(); });
  form.addEventListener('input',clear);
  form.addEventListener('change',clear);
  state.addEventListener('change',syncDays);
  form.addEventListener('reset', () => setTimeout(() => { syncDays(); load(); },0));
  document.querySelectorAll('[data-stock]').forEach(button => button.addEventListener('click', () => {
    state.value = button.dataset.stock;
    days.value = '';
    syncDays();
    load();
  }));
  el('stock-prev').addEventListener('click', () => { page--; showPage(); });
  el('stock-next-page').addEventListener('click', () => { page++; showPage(); });
  exportButton?.addEventListener('click', () => {
    if (!snapshot?.export || !snapshot.rows.length) return;
    const headings = ['Artículo','Almacén','Lote','Vencimiento','Stock','Reservado','Disponible'];
    if (snapshot.cost) headings.push('Costo promedio','Valor inventario');
    const rows = snapshot.rows.map(row => {
      const fields = [product(row),warehouse(row),row.lot_number,row.expiration_date,row.quantity,row.reserved_quantity,row.available_quantity];
      if (snapshot.cost) fields.push(row.average_unit_cost,row.inventory_value);
      return fields;
    });
    const quote = value => {
      const s = String(value ?? '');
      return '"' + (/^\s*[=+\-@]/.test(s) ? "'" : '') + s.replace(/"/g,'""') + '"';
    };
    const csv = [headings,...rows].map(row => row.map(quote).join(';')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(['\ufeff',csv],{type:'text/csv;charset=utf-8'}));
    link.download = 'existencias-almacen.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href),1000);
  });
  const initial = new URLSearchParams(location.search);
  if (initial.get('state') === 'expiring') state.value = 'expiring';
  syncDays();
  load();
})();
