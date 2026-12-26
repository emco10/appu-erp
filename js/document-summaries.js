(() => {
  'use strict';
  const page = (location.pathname.split('/').filter(Boolean).pop() || '').replace(/\.php$/, '');
  const root = document.querySelector('.content-wrapper:not(#appu-startup-panel)');
  if (!root) return;
  const node = (tag, cls, text) => {
    const el = document.createElement(tag);
    el.className = cls;
    if (text) el.textContent = text;
    if (tag === 'button') el.type = 'button';
    return el;
  };
  const go = (text, action) => {
    const btn = node('button','btn btn-sm btn-outline-primary summary-jump',text);
    btn.addEventListener('click',action);
    return btn;
  };
  function mount(control) {
    const heading = root.querySelector('.content-header .summary-heading') || root.querySelector('.content-header .container-fluid') || root.querySelector('.content-header') || root;
    const nav = node('div','summary-access');
    nav.appendChild(control);
    if (heading === root) root.prepend(nav);
    else heading.appendChild(nav);
  }
  const separate = {
    'registro-cotizacion':'resumen-cotizaciones',
    'registro-factura':'resumen-facturas',
    'registro-boleta':'resumen-boletas',
    'registro-nota-credito':'resumen-notas-credito',
    'compra-interna':'resumen-compras',
    'orden-de-compra':'resumen-ordenes?tipo=COMPRA',
    'orden-de-servicio':'resumen-ordenes?tipo=SERVICIO',
    'registro-producto':'listado-producto',
    'editar-producto':'listado-producto',
    'mantenimiento-producto':'listado-producto'
  };
  if (Object.hasOwn(separate,page)) {
    const link = node('a','btn btn-sm btn-outline-primary summary-jump','Ver resumen');
    link.href = separate[page];
    mount(link);
    return;
  }
  const pickers = {
    'recepciones':['goods-receipt-list','Recepciones de proveedor','btn-select-goods-receipt'],
    'conteos-fisicos':['physical-count-session','Conteos físicos'],
    'gre':['gre-guide','Guías electrónicas']
  };
  // Reuse the authorized record selector. Opening a record follows the original form's event path.
  if (Object.hasOwn(pickers,page)) {
    const [id,title,openId] = pickers[page];
    const picker = document.getElementById(id);
    if (!picker) return;
    const dialog = node('dialog','summary-picker');
    dialog.setAttribute('aria-label',title);
    const head = node('div','summary-heading');
    head.append(node('h2','h5 mb-0','Resumen de ' + title.toLowerCase()),go('Cerrar',() => dialog.close()));
    const search = node('input','form-control my-3');
    search.type = 'search';
    search.placeholder = 'Filtrar registros';
    search.setAttribute('aria-label',search.placeholder);
    const list = node('ul','list-unstyled mb-0');
    const status = node('p','text-muted small');
    status.setAttribute('role','status');
    const render = () => {
      const rows = Array.from(picker.options).filter(o => o.value && !o.disabled);
      const filter = search.value.trim().toLocaleLowerCase('es');
      list.replaceChildren();
      rows.filter(o => o.text.toLocaleLowerCase('es').includes(filter)).forEach(option => {
        const item = node('li','summary-choice');
        const open = go('Abrir',() => {
          if (picker.disabled || !picker.contains(option)) return;
          dialog.close();
          picker.value = option.value;
          picker.dispatchEvent(new Event('change',{bubbles:true}));
          if (openId) document.getElementById(openId).click();
        });
        open.disabled = picker.disabled;
        item.append(node('span','',option.text),open);
        list.appendChild(item);
      });
      status.textContent = rows.length ? list.childElementCount + ' de ' + rows.length + ' registros' : 'Sin registros disponibles.';
    };
    search.addEventListener('input',render);
    dialog.append(head,search,status,list);
    document.body.appendChild(dialog);
    new MutationObserver(() => { if (dialog.open) render(); }).observe(picker,{childList:true,attributes:true,attributeFilter:['disabled']});
    mount(go('Ver resumen',() => { search.value=''; render(); dialog.showModal(); search.focus(); }));
    return;
  }

  const tables = {
    'resumen-facturas':'table-facturas','resumen-boletas':'table-boletas','resumen-notas-credito':'table-facturas',
    'resumen-ordenes-venta':'table-sales-orders','resumen-cotizaciones':'table-cotizaciones',
    'resumen-compras':'table-ordenes','resumen-ordenes':'table-ordenes',
    'solicitudes':'purchase-request-table','costos-entrega':'landed-cost-list',
    'guias':'table-remission-guides','transferencias':'transfer-table',
    'cuentas-por-cobrar':'finance-table','cuentas-por-pagar':'finance-table','cuentas':'finance-table',
    'listado-producto':'table-productos','registro-cliente':'table-clientes','registro-proveedor':'table-proveedores',
    'registro-usuario':'table-usuarios','registro-empleado':'table-empleados','almacenes':'warehouse-table',
    'actualizar-stock':'inventory-document-list','entrada-inventario':'inventory-document-list',
    'ingreso-almacen':'inventory-document-list','salida-inventario':'inventory-document-list',
    'solicitudes-comerciales':'cycle-list','panel-sunat':'sunat-documents'
  };
  if (!Object.hasOwn(tables,page)) return;
  const table = document.getElementById(tables[page]);
  if (!table) return;
  const embedded = !page.startsWith('resumen-') && !['guias','listado-producto','panel-sunat'].includes(page);
  function makeResponsive(table) {
    table.classList.add('summary-table');
    if (table.tagName !== 'TABLE') return;
    const zone = table.closest('.table-responsive') || table.parentElement;
    zone.classList.add('summary-zone');
    function labelRows() {
      const addLinks = ['resumen-ordenes','resumen-compras'].includes(page)
        && window.jQuery.fn.dataTable.isDataTable(table);
      const dt = addLinks ? window.jQuery(table).DataTable() : null;
      const labels = Array.from(table.tHead?.rows[0]?.cells || [], cell => cell.textContent.trim());
      for (const row of table.tBodies[0]?.rows || []) {
        if (row.cells.length !== labels.length) continue;
        Array.from(row.cells).forEach((cell,i) => { cell.dataset.summaryLabel = labels[i]; });
        if (!dt || row.querySelector('.summary-open')) continue;
        const record = dt.row(row).data();
        const id = Number(record?.[0]);
        if (!Number.isSafeInteger(id) || id < 1) continue;
        const route = page === 'resumen-compras' ? 'compra-interna'
          : Number(record[6]) === 1 ? 'orden-de-compra' : Number(record[6]) === 2 ? 'orden-de-servicio' : '';
        if (!route) continue;
        const link = node('a','btn btn-sm btn-outline-primary summary-open','Abrir');
        link.href = route + '?record_id=' + id;
        const last = row.lastElementChild;
        (last.querySelector('.btn-group') || last).prepend(link);
      }
    }
    labelRows();
    if (table.tBodies[0]) new MutationObserver(labelRows).observe(table.tBodies[0],{childList:true});
    window.jQuery(table).on('draw.dt column-visibility.dt',labelRows);
  }
  makeResponsive(table);
  if (page==='panel-sunat') makeResponsive(document.getElementById('sunat-series'));
  const zone = table.closest('.table-responsive') || table.parentElement;
  if (page === 'resumen-ordenes') {
    const type = new URLSearchParams(location.search).get('tipo');
    if (['COMPRA','SERVICIO'].includes(type)) {
      const select = root.querySelector('[name=ordenes_tipo]');
      const $ = window.jQuery;
      $(function() {
        $(select).val(type).trigger('change');
        const dt = $(table).DataTable();
        dt.column(6).search('^' + (type === 'COMPRA' ? '1' : '2') + '$',true,false).draw();
        $(select).on('change.summary',() => dt.column(6).search('').draw());
        $('#btn-reset').on('click.summary',() => dt.column(6).search('').draw());
      });
    }
  }
  if (embedded) {
    const inventory = table.id === 'inventory-document-list';
    const searchable = ['transfer-table','landed-cost-list','purchase-request-table','cycle-list','warehouse-table'].includes(table.id);
    if (searchable) {
      const filter = node('input','form-control summary-filter mb-2');
      filter.type = 'search';
      filter.placeholder = 'Filtrar registros';
      filter.setAttribute('aria-label','Filtrar registros del resumen');
      const body = table.tBodies?.[0] || table;
      const apply = () => {
        const q = filter.value.trim().toLocaleLowerCase('es');
        Array.from(body.children).forEach(row => row.classList.toggle('summary-filtered',!!q && !row.textContent.toLocaleLowerCase('es').includes(q)));
      };
      filter.addEventListener('input',apply);
      new MutationObserver(apply).observe(body,{childList:true});
      (body === table ? table : zone).before(filter);
    }
    mount(go('Ver resumen',() => {
      if (inventory) {
        const panel = document.getElementById('inventory-document-browser');
        if (panel.classList.contains('d-none')) document.getElementById('inventory-document-search').click();
        if (!panel.classList.contains('d-none')) panel.scrollIntoView({block:'start'});
        return;
      }
      const target = table.closest('.card') || zone;
      target.scrollIntoView({block:'start'});
      const input = target.querySelector('.summary-filter,.dataTables_filter input');
      if (input) input.focus({preventScroll:true});
      else { table.tabIndex = -1; table.focus({preventScroll:true}); }
    }));
  }
  if (root.classList.contains('sales-summary')) {
    const sort = node('select','form-control summary-sort mb-2');
    sort.setAttribute('aria-label','Ordenar resultados');
    [['Más recientes',0,'desc'],['Emisión más reciente',2,'desc'],['Emisión más antigua',2,'asc'],['Mayor importe',4,'desc'],['Menor importe',4,'asc'],['Cliente A–Z',3,'asc']].forEach(([title,col,dir]) => {
      sort.add(new Option(title,col + '-' + dir));
    });
    sort.addEventListener('change',() => {
      const [col,dir] = sort.value.split('-');
      window.jQuery(table).DataTable().order([Number(col),dir]).draw();
    });
    zone.prepend(sort);
  }
  if (table.closest('.sales-summary')) {
    const close = except => table.querySelectorAll('details[open]').forEach(menu => { if (menu !== except) menu.open = false; });
    document.addEventListener('click',event => close(event.target.closest('details')));
    table.addEventListener('keydown',event => {
      if (event.key === 'Escape') { const menu = event.target.closest('details'); close(); menu?.querySelector('summary').focus(); }
    });
  }
})();
