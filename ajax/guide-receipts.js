document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  const preview = document.getElementById('guide-preview-panel');
  const section = document.getElementById('guide-receipts');
  if (!preview || !section) return;
  const status = document.getElementById('guide-receipts-status');
  const form = document.getElementById('guide-receipts-form');
  const rows = document.getElementById('guide-receipts-lines');
  const history = document.getElementById('guide-receipts-history');
  const date = document.getElementById('guide-receipts-date');
  const note = document.getElementById('guide-receipts-note');
  const canManage = section.dataset.canManage === '1';
  const endpoint = '../../modules/logistica/recepciones-cliente.php';
  let current = '', epoch = 0, loadSequence = 0, busy = false, attempt = null;
  const cancelAttempts = new Map();

  function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text != null) node.textContent = String(text);
    if (className) node.className = className;
    return node;
  }
  function quantity(value) {
    const n = Number(value);
    return Number.isFinite(n) ? n : 0;
  }
  async function request(url, payload) {
    const options = {credentials:'same-origin',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest'}};
    if (payload) {
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8';
      options.headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
      options.body = new URLSearchParams(payload).toString();
    }
    const response = await fetch(url, options);
    let data;
    try { data = await response.json(); } catch (_) { throw new Error('El servidor devolvió una respuesta inválida.'); }
    if (!response.ok || data.error) throw new Error(data.message || 'No se pudo procesar la recepción.');
    return data;
  }
  function setBusy(value) {
    busy = value;
    section.setAttribute('aria-busy',String(value));
    section.querySelectorAll('button,input').forEach(function (control) {
      if (value) { control.dataset.receiptWasDisabled = control.disabled ? '1' : '0'; control.disabled = true; }
      else if (control.dataset.receiptWasDisabled != null) { control.disabled = control.dataset.receiptWasDisabled === '1'; delete control.dataset.receiptWasDisabled; }
    });
    preview.querySelectorAll('.appu-document-toolbar button').forEach(function (control) {
      if (value) { control.dataset.receiptWasDisabled = control.disabled ? '1' : '0'; control.disabled = true; }
      else if (control.dataset.receiptWasDisabled != null) { control.disabled = control.dataset.receiptWasDisabled === '1'; delete control.dataset.receiptWasDisabled; }
    });
  }
  function render(data) {
    rows.replaceChildren();history.replaceChildren();form.hidden = true;
    status.textContent='';
    const guide = data.guide || {};
    if (guide.source_type !== 'sales_order' || guide.status !== 'Entregada' || Number(guide.inventory_posted) !== 1) {
      status.textContent = 'Disponible para guías entregadas con salida física y origen directo en una orden de venta.';
      return;
    }
    date.value = section.dataset.today;date.max = section.dataset.today;date.min = guide.issue_date || '';
    note.value = '';
    let inconsistent = false;
    (data.lines || []).forEach(function (line) {
      const row = element('tr');
      const difference = Math.round((quantity(line.quantity) - quantity(line.received_qty)) * 1000) / 1000;
      if (difference < 0) inconsistent = true;
      const remaining = Math.max(0,difference);
      [String(line.item_code || '') + ' · ' + String(line.description || ''),line.quantity,line.received_qty,difference < 0 ? 'Inconsistente' : remaining.toFixed(3)].forEach(function (value) { row.append(element('td',value)); });
      const cell = element('td');
      if (canManage) {
        const input = element('input');input.type = 'number';input.min = '0';input.max = String(remaining);input.step = '0.001';input.className = 'form-control';
        input.dataset.lineId = String(line.id);input.setAttribute('aria-label','Recibido ahora: ' + (line.item_code || 'artículo'));input.disabled = remaining <= 0;cell.append(input);
      } else cell.textContent = 'Solo lectura';
      row.append(cell);rows.append(row);
    });
    if (inconsistent) status.textContent='Una cantidad declarada supera la guía. Revisa el historial antes de continuar.';
    form.hidden = !canManage;
    if (!(data.confirmations || []).length) history.append(element('p','Aún no hay declaraciones.','text-muted'));
    (data.confirmations || []).forEach(function (item) {
      const block=element('div',null,'border rounded p-2 mb-2');
      block.append(element('p',item.received_date + ' · ' + (item.status === 'ACTIVE' ? 'Activa' : 'Anulada'),'mb-1 font-weight-bold'));
      if (item.note) block.append(element('p',item.note,'mb-1'));
      if (item.cancellation_reason) block.append(element('p','Motivo de anulación: ' + item.cancellation_reason,'mb-1'));
      if (canManage && item.status === 'ACTIVE') {
        const label=element('label','Motivo de anulación');const input=element('input');
        input.id='guide-receipt-reason-'+String(item.id);input.className='form-control mb-1';input.maxLength=500;label.htmlFor=input.id;
        const button=element('button','Anular declaración','btn btn-outline-danger btn-sm');button.type='button';button.dataset.cancelId=String(item.id);
        block.append(label,input,button);
      }
      history.append(block);
    });
  }
  async function load(id, token, message) {
    const sequence=++loadSequence;
    status.textContent='Consultando recepciones…';
    try {
      const data=await request(endpoint+'?guide_id='+encodeURIComponent(id));
      if (token!==epoch || current!==id || sequence!==loadSequence) return;
      if (String(data.guide?.id)!==id || !Array.isArray(data.lines) || !Array.isArray(data.confirmations)) throw new Error('La respuesta no corresponde a la guía.');
      render(data);
      if (message && !form.hidden && !status.textContent) status.textContent=message;
    } catch (error) {
      if (token!==epoch || current!==id || sequence!==loadSequence) return;
      form.hidden=true;rows.replaceChildren();history.replaceChildren();status.textContent=error.message || 'No se pudieron consultar las recepciones.';
    }
  }
  function sync() {
    const id=preview.dataset.recordId || '';
    if (preview.hidden || preview.getAttribute('aria-busy')==='true' || !/^[1-9]\d*$/.test(id)) {
      if (current) { current='';epoch++;attempt=null;cancelAttempts.clear(); }
      section.hidden=true;return;
    }
    if (current===id) return;
    current=id;epoch++;attempt=null;cancelAttempts.clear();section.hidden=false;form.hidden=true;rows.replaceChildren();history.replaceChildren();
    load(id,epoch);
  }
  async function save(payload, key, token) {
    loadSequence++;setBusy(true);status.textContent='Guardando…';
    try {
      const data=await request(endpoint,Object.assign({},payload,{request_key:key}));
      if (token!==epoch) return;
      attempt=null;cancelAttempts.clear();await load(current,token,data.message || 'Operación registrada.');
    } catch (error) { if (token===epoch) status.textContent=error.message || 'No se pudo guardar.'; }
    finally { setBusy(false); }
  }
  form.addEventListener('submit', function (event) {
    event.preventDefault();if (!canManage || busy || !current) return;
    const items=[];
    for (const input of rows.querySelectorAll('input[data-line-id]')) {
      const value=input.value.trim();
      if (!value || Number(value)===0) continue;
      if (!/^\d{1,9}(?:\.\d{1,3})?$/.test(value) || Number(value)>Number(input.max)) { status.textContent='Revisa las cantidades: deben ser positivas y no superar el saldo de la guía.';input.focus();return; }
      items.push({guide_line_id:Number(input.dataset.lineId),quantity:value});
    }
    if (!date.value || !items.length) { status.textContent='Indica la fecha y al menos una cantidad recibida.';return; }
    const payload={action:'create',guide_id:current,received_date:date.value,note:note.value,lines:JSON.stringify(items)};
    const fingerprint=JSON.stringify(payload);
    if (!attempt || attempt.fingerprint!==fingerprint) attempt={fingerprint,key:window.appuRequestKey()};
    save(payload,attempt.key,epoch);
  });
  history.addEventListener('click', function (event) {
    const button=event.target.closest('button[data-cancel-id]');
    if (!button || !canManage || busy || !current) return;
    const id=button.dataset.cancelId;const reason=document.getElementById('guide-receipt-reason-'+id)?.value.trim() || '';
    if (reason.length<5) {status.textContent='Indica un motivo de anulación de al menos 5 caracteres.';return;}
    const payload={action:'cancel',confirmation_id:id,reason};const fingerprint=JSON.stringify(payload);
    let entry=cancelAttempts.get(id);
    if (!entry || entry.fingerprint!==fingerprint) {entry={fingerprint,key:window.appuRequestKey()};cancelAttempts.set(id,entry);}
    save(payload,entry.key,epoch);
  });
  document.getElementById('guide-receipts-refresh').addEventListener('click', async function () {
    if (busy || !current) return;
    setBusy(true);
    try { await load(current,epoch); } finally { setBusy(false); }
  });
  new MutationObserver(sync).observe(preview,{attributes:true,attributeFilter:['data-record-id','aria-busy','hidden']});
  sync();
});
