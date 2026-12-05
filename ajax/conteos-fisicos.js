$(function () {
  const root = $('#physical-count');
  if (!root.length) return;
  const base = root.data('base');
  const endpoint = base + '/modules/inventory/counts.php';
  const feedback = root.find('#physical-count-status');
  const create = root.find('#physical-count-create');
  const record = root.find('#physical-count-record');
  const picker = root.find('#physical-count-session');
  const detail = root.find('#physical-count-detail');
  const states = {IN_PROGRESS:'En curso', REVIEWED:'Revisado', CLOSED:'Cerrado', CANCELLED:'Cancelado'};
  let header;
  let selectedLine;
  let queryId = 0;
  let searchId = 0;
  let writePending = false;
  let createAttempt;

  function message(text, failed) {
    feedback.toggleClass('text-danger', Boolean(failed)).text(text || '');
  }

  function failure(xhr) {
    message(xhr.responseJSON?.message || 'No se pudo procesar el conteo.', true);
  }

  function fill(select, rows, placeholder, label) {
    const previous = select.val();
    select.empty().append($('<option value="">').text(placeholder));
    rows.forEach(row => select.append($('<option>').val(row.id).text(label(row))));
    if (previous && select.find('option').toArray().some(option => option.value === previous)) select.val(previous);
  }

  function catalog(q) {
    const token = ++searchId;
    $.getJSON(endpoint, {mode:'catalog', q}).done(function (data) {
      if (token !== searchId) return;
      fill(root.find('#physical-count-warehouse'),data.warehouses,'Seleccionar',row => row.code + ' · ' + row.name);
      const products = root.find('#physical-count-product');
      fill(products,data.products,'Posiciones registradas del almacén',row => row.code + ' · ' + row.name);
    }).fail(function (xhr) { if (token === searchId) failure(xhr); });
  }

  function load(id) {
    const token = ++queryId;
    header = null;
    selectedLine = null;
    detail.prop('hidden', true);
    record.prop('hidden', true);
    if (!id) return;
    $.getJSON(endpoint, {id}).done(function (data) {
      if (token !== queryId) return;
      header = data.header;
      picker.val(String(header.id));
      root.find('#physical-count-heading').text('#' + header.id + ' · ' + header.warehouse + ' · ' + states[header.status] + ' · Corte ' + header.cutoff_at);
      const info = ['Tolerancia: ' + header.tolerance_qty];
      if (header.reviewed_by) info.push('Revisado por #' + header.reviewed_by);
      if (header.finished_by) info.push('Finalizado por #' + header.finished_by);
      if (header.notes) info.push(header.notes);
      root.find('#physical-count-context').text(info.join(' · '));
      root.find('[data-count-action=review]').prop('hidden',header.status !== 'IN_PROGRESS');
      root.find('[data-count-action=close]').prop('hidden',header.status !== 'REVIEWED');
      root.find('[data-count-action=cancel]').prop('hidden',!['IN_PROGRESS','REVIEWED'].includes(header.status));
      const body = root.find('#physical-count-lines').empty();
      data.lines.forEach(function (line) {
        const tr = $('<tr>').appendTo(body);
        [line.product_code + ' · ' + line.product_name,line.lot_number || '—',line.unit,line.snapshot_qty,line.counted_qty ?? 'Pendiente']
          .forEach(value => tr.append($('<td>').text(value)));
        const action = $('<td>').appendTo(tr);
        if (record.length && header.status === 'IN_PROGRESS') {
          $('<button type="button" class="btn btn-sm btn-outline-primary">').text('Contar').appendTo(action).on('click', function () {
            selectedLine = line;
            root.find('#physical-count-line-title').text(line.product_code + (line.lot_number ? ' · ' + line.lot_number : ''));
            root.find('#physical-count-qty').val(line.counted_qty ?? '');
            root.find('#physical-count-line-note').val(line.count_note);
            record.prop('hidden', false);
            root.find('#physical-count-qty').trigger('focus');
          });
        } else {
          action.text(line.counted_at || '—');
        }
      });
      detail.prop('hidden',false);
    }).fail(function (xhr) { if (token === queryId) failure(xhr); });
  }

  function list(selected) {
    $.getJSON(endpoint).done(function (data) {
      fill(picker,data.counts,'Seleccionar',row => '#' + row.id + ' · ' + row.warehouse + ' · ' + states[row.status]);
      if (selected && !picker.find('option').toArray().some(option => option.value === String(selected))) {
        picker.append($('<option>').val(selected).text('#' + selected));
      }
      if (selected) load(selected);
    }).fail(failure);
  }

  function send(data, onSuccess) {
    if (writePending) return;
    writePending = true;
    root.find('button').prop('disabled',true);
    $.ajax({url:endpoint,method:'POST',dataType:'json',data,
      headers:{'X-CSRF-Token':$('meta[name="csrf-token"]').attr('content')}})
      .done(function (result) { message('Guardado.',false); onSuccess(result); })
      .fail(failure).always(function () { writePending=false;root.find('button').prop('disabled',false); });
  }

  let debounce;
  root.find('#physical-count-product-search').on('input',function () {
    clearTimeout(debounce);
    const q = this.value;
    debounce=setTimeout(() => catalog(q),250);
  });
  if (create.length) catalog('');
  create.on('submit',function (event) {
    event.preventDefault();
    if (root.find('#physical-count-product-search').val().trim() && !root.find('#physical-count-product').val()) {
      message('Selecciona el artículo encontrado o limpia la búsqueda para contar todas las posiciones.',true);
      return;
    }
    const data=create.serialize();
    // Keep the same key while retrying the same form after a network failure.
    if (!createAttempt || createAttempt.data !== data) {
      const key=Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2,'0')).join('');
      createAttempt={data,key};
    }
    send(data + '&action=create&request_key=' + createAttempt.key,function (result) {
      createAttempt=null;
      list(result.count_id);
    });
  });
  picker.on('change',function () { message('',false);load(this.value); });
  record.on('submit',function (event) {
    event.preventDefault();
    if (!header || !selectedLine) return;
    send({action:'record',count_id:header.id,line_id:selectedLine.id,version:selectedLine.version,
      counted_qty:root.find('#physical-count-qty').val(),note:root.find('#physical-count-line-note').val()},
      result => load(result.count_id));
  });
  root.find('#physical-count-dismiss').on('click',function () { selectedLine=null;record.prop('hidden',true); });
  root.find('[data-count-action]').on('click',function () {
    if (!header) return;
    const action=this.dataset.countAction;
    if (action === 'cancel' && !window.confirm('¿Cancelar esta sesión de conteo?')) return;
    send({action,count_id:header.id},result => list(result.count_id));
  });
  const requested = new URLSearchParams(location.search).get('id');
  list(/^\d+$/.test(requested || '') ? requested : null);
});
