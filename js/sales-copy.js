(() => {
  'use strict';
  const dialog = document.getElementById('sales-copy-dialog');
  if (!dialog) return;
  const status = document.getElementById('sales-copy-status');
  const actions = dialog.querySelector('.sales-copy-actions');
  const preview = dialog.querySelector('iframe');
  const open = document.getElementById('sales-copy-open');
  const download = document.getElementById('sales-copy-download');
  const share = document.getElementById('sales-copy-share');
  const purchase = dialog.dataset.endpoint.endsWith('/consultar-pdf-compra.php');
  const fallback = 'Descarga el PDF y adjúntalo al correo o mensaje de WhatsApp.';
  let request, url, file;

  function clear() {
    request?.abort();
    preview.removeAttribute('src');
    preview.hidden = actions.hidden = share.hidden = true;
    open.removeAttribute('href');
    download.removeAttribute('href');
    if (url) URL.revokeObjectURL(url);
    file = url = null;
  }
  dialog.addEventListener('close', clear);
  document.getElementById('sales-copy-close').addEventListener('click', () => dialog.close());
  share.addEventListener('click', async () => {
    const current = file;
    if (!current) return;
    try {
      await navigator.share({files: [current], title: current.name});
    } catch (error) {
      if (current === file && error.name !== 'AbortError') status.textContent = fallback;
    }
  });
  async function show(type, id) {
    if (!/^[1-9]\d*$/.test(String(id))) return;
    clear();
    const source = new URL(dialog.dataset.endpoint, location.href);
    source.search = new URLSearchParams({type, id});
    const controller = new AbortController();
    request = controller;
    status.textContent = 'Preparando la versión guardada…';
    dialog.showModal();
    try {
      const response = await fetch(source, {cache: 'no-store', signal: controller.signal});
      if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/pdf')) {
        const error = response.status === 409 ? await response.text() :
          [401,403].includes(response.status) ? 'Revisa tu sesión y tus permisos para consultar el documento.' :
          'No se pudo preparar el PDF. Vuelve a consultar el documento.';
        if (!controller.signal.aborted) status.textContent = error;
        return;
      }
      const blob = await response.blob();
      if (controller.signal.aborted) return;
      const name = /filename="([a-zA-Z0-9_-]+\.pdf)"/.exec(response.headers.get('Content-Disposition') || '')?.[1] || 'Documento.pdf';
      url = URL.createObjectURL(blob);
      open.href = download.href = url;
      download.download = name;
      actions.hidden = false;
      if (navigator.pdfViewerEnabled !== false) {
        preview.src = url;
        preview.hidden = false;
      }
      if (typeof File === 'function' && navigator.share && navigator.canShare) {
        file = new File([blob], name, {type:'application/pdf'});
        share.hidden = !navigator.canShare({files:[file]});
      }
      status.textContent = name + ' · ' + (share.hidden ? fallback :
        'Revisa el destinatario y el importe. Elige Compartir archivo para seleccionar una aplicación o descarga el PDF.');
    } catch (error) {
      if (!controller.signal.aborted) status.textContent = url ? fallback : 'No se pudo cargar el PDF. Verifica tu conexión y vuelve a intentarlo.';
    }
  }
  function button(type, getId, compact) {
    const el = document.createElement('button');
    el.type = 'button';
    el.className = 'btn btn-sm btn-outline-primary appu-sales-copy';
    el.textContent = compact ? 'PDF' : purchase ? 'PDF para proveedor' : 'PDF para cliente';
    el.title = 'Revisar, descargar o compartir el PDF guardado';
    el.addEventListener('click', event => {
      event.stopPropagation();
      show(type, getId());
    });
    return el;
  }
  const purchaseForm = document.getElementById('FRM_INSERT_DETA_ORDCOMPRA');
  if (purchaseForm && purchase) {
    const el = button('purchase_order', () => purchaseForm.elements.orden_id.value, false);
    el.hidden = true;
    document.getElementById('btn-select-orden').closest('.row').after(el);
    el.classList.add('mt-2');
    purchaseForm.addEventListener('appu:document-loaded', () => {
      el.hidden = !Number(purchaseForm.elements.orden_id.value);
    });
    document.getElementById('btn-select-orden').addEventListener('click', () => { el.hidden = true; });
    new MutationObserver(() => {
      if (purchaseForm.dataset.documentMode === 'CREATE') el.hidden = true;
    }).observe(purchaseForm, {attributes:true, attributeFilter:['data-document-mode']});
  }
  const form = document.querySelector('#FRM_INSERT_COTIZACION, #sales-order-create-form');
  if (form) {
    const quote = form.id === 'FRM_INSERT_COTIZACION';
    const getId = () => quote ? form.elements.id_cotizacion.value : form.dataset.recordId;
    const el = button(quote ? 'quotation' : 'sales_order', getId, false);
    form.querySelector(quote ? '#quotation-edit' : '#sales-order-relations').before(el);
    const sync = () => {
      el.hidden = form.dataset.documentMode !== 'VIEW' || form.getAttribute('aria-busy') === 'true' || !Number(getId());
    };
    new MutationObserver(sync).observe(form, {attributes:true, attributeFilter:['aria-busy','data-document-mode','data-record-id']});
    sync();
  }

  const table = document.querySelector('#table-cotizaciones, #table-sales-orders, #table-ordenes');
  if (!table) return;
  const type = purchase ? 'purchase_order' : table.id === 'table-cotizaciones' ? 'quotation' : 'sales_order';
  const render = () => {
    if (!window.jQuery?.fn.dataTable?.isDataTable(table)) return;
    const dt = window.jQuery(table).DataTable();
    const pdf = table.closest('.dataTables_wrapper')?.querySelector('.buttons-pdf span');
    if (pdf) pdf.textContent = 'PDF del listado';
    dt.rows({page:'current'}).every(function () {
      const row = this.node();
      if (purchase && Number(this.data()[6]) !== 1) return;
      const id = Number(this.data()[0]);
      if (!row || !Number.isSafeInteger(id) || id < 1 || row.querySelector('.appu-sales-copy')) return;
      const cell = row.lastElementChild;
      (cell.querySelector('.btn-group') || cell).prepend(button(type, () => id, true));
    });
  };
  if (window.jQuery) window.jQuery(table).on('draw.dt init.dt', render);
  render();
})();
