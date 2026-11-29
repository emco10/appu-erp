$(function () {
  const root = $('#demand-observation');
  const form = root.find('#demand-form');
  if (!form.length) return;
  const base = root.data('base');
  const status = root.find('#demand-status');
  let sequence = 0;
  let timer;
  let attempt;
  let pending = false;

  function fill(selector, rows, label) {
    const select = root.find(selector);
    const previous = select.val();
    select.empty().append($('<option value="">').text('Seleccionar'));
    rows.forEach(row => select.append($('<option>').val(row.id).text(label(row))));
    if (previous && select.find('option').toArray().some(option => option.value === previous)) select.val(previous);
  }

  function catalog(q) {
    const current = ++sequence;
    $.getJSON(base + '/modules/inventory/counts.php', {mode: 'catalog', q}).done(function (data) {
      if (current !== sequence) return;
      fill('#demand-product', data.products, row => row.code + ' · ' + row.name);
      fill('#demand-warehouse', data.warehouses, row => row.code + ' · ' + row.name);
    }).fail(function () {
      if (current === sequence) status.addClass('text-danger').text('No se pudieron cargar los artículos y almacenes.');
    });
  }

  root.find('#demand-search').on('input', function () {
    const search = this.value;
    clearTimeout(timer);
    timer = setTimeout(() => catalog(search), 250);
  });
  form.on('submit', function (event) {
    event.preventDefault();
    if (pending) return;
    const payload = form.serialize();
    if (!attempt || attempt.payload !== payload) {
      attempt = {payload, key: Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('')};
    }
    pending = true;
    form.find(':submit').prop('disabled', true);
    status.removeClass('text-danger').text('Registrando evaluación…');
    $.ajax({
      url: base + '/modules/inventory/demand-observation.php',
      method: 'POST',
      dataType: 'json',
      headers: {'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content')},
      data: payload + '&request_key=' + attempt.key
    }).done(function (result) {
      status.text('Evaluación #' + result.id + ' guardada. Disponible: ' + result.available_qty + '. Faltante: ' + result.shortage_qty + '.');
      attempt = null;
      form[0].reset();
    }).fail(function (xhr) {
      status.addClass('text-danger').text(xhr.responseJSON?.message || 'No se pudo registrar. Reintenta con los mismos datos.');
    }).always(function () {
      pending = false;
      form.find(':submit').prop('disabled', false);
    });
  });
  catalog('');
});
