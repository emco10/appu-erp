$(function () {
  const root = $('#appu-report');
  if (!root.length) return;

  const form = root.find('#appu-report-filters');
  const status = root.find('#appu-report-status');
  const results = root.find('#appu-report-results');
  const download = root.find('#appu-report-export');
  const previous = root.find('#appu-report-previous');
  const next = root.find('#appu-report-next');
  const endpoint = root.data('base') + '/modules/reportes/consulta.php';
  const report = root.data('report');
  let pending;
  let filters;
  let page = 1;

  function render(data) {
    const meta = data.meta;
    page = meta.page;
    const pages = Math.max(1, Math.ceil(meta.total_rows / meta.page_size));
    root.find('#appu-report-source').text(meta.source + ' · Corte ' + new Intl.DateTimeFormat('es-PE', {
      timeZone: meta.timezone, dateStyle: 'short', timeStyle: 'short'
    }).format(new Date(meta.data_as_of)) + ' (Lima)');
    status.toggleClass('text-danger', false).text(meta.state === 'NO_DATA' ? 'Sin registros para los filtros aplicados.' : '');

    const cards = root.find('#appu-report-kpis').empty();
    data.kpis.forEach(function (kpi) {
      const card = $('<div class="col-sm-6 col-xl-3 mb-2"><div class="card h-100 mb-0"><div class="card-body py-2"></div></div></div>');
      const label = kpi.position && !filters.position
        ? $('<button type="button" class="btn btn-link btn-sm p-0 d-block text-left">').text(kpi.label).on('click', function () {
          root.find('#appu-report-position-filter').val(kpi.position);
          form.trigger('submit');
        })
        : $('<div>').text(kpi.label);
      card.find('.card-body').append(label, $('<strong>').text(kpi.value === null ? 'N/D' : kpi.value + ' ' + kpi.unit));
      cards.append(card);
    });

    const header = $('<tr>');
    data.columns.forEach(column => header.append($('<th scope="col">').text(column.label)));
    root.find('thead').empty().append(header);
    const body = root.find('tbody').empty();
    data.rows.forEach(function (row) {
      const line = $('<tr>');
      data.columns.forEach(function (column) {
        const cell = $('<td>').toggleClass('text-right', Boolean(column.numeric));
        if (column.key === 'product_code') {
          $('<a>').attr('href', root.data('base') + '/views/productos/registro-producto?record_id=' + encodeURIComponent(row.product_id))
            .text(row[column.key]).appendTo(cell);
        } else {
          cell.text(row[column.key] ?? 'N/D');
        }
        line.append(cell);
      });
      body.append(line);
    });

    const chart = root.find('#appu-report-chart').empty().prop('hidden', !data.charts.length);
    data.charts.forEach(function (group) {
      const section = $('<div class="card-body py-2">').append($('<h2 class="h6">').text(group.title));
      const maximum = Math.max(1, ...group.series.map(point => Number(point.value)));
      group.series.forEach(function (point) {
        const item = $('<div class="d-flex align-items-center flex-wrap mb-1">');
        $('<button type="button" class="btn btn-link btn-sm pl-0">').text(point.label).appendTo(item).on('click', function () {
          root.find('#appu-report-warehouse_id-filter').val(String(point.warehouse_id));
          form.trigger('submit');
        });
        item.append($('<meter class="mr-2">').attr({max: maximum, value: point.value, 'aria-label': point.label}).text(point.value));
        item.append($('<span>').text(point.value + ' ' + group.unit));
        section.append(item);
      });
      chart.append(section);
    });

    const warnings = root.find('#appu-report-warnings').empty();
    data.warnings.forEach(warning => warnings.append($('<li>').text(warning)));
    root.find('#appu-report-position').text(page + ' de ' + pages + ' · ' + meta.total_rows + ' filas');
    previous.prop('disabled', page <= 1);
    next.prop('disabled', page >= pages);
    download.prop('hidden', meta.total_rows === 0 || meta.total_rows > 5000).attr('href',
      endpoint + '?' + $.param(Object.assign({}, filters, {report, format: 'csv'})));
    results.prop('hidden', false);
  }

  function load(requestedPage) {
    if (pending) pending.abort();
    root.attr('aria-busy', 'true');
    status.toggleClass('text-danger', false).text('Consultando…');
    results.prop('hidden', true);
    pending = $.getJSON(endpoint, Object.assign({}, filters, {report, page: requestedPage}))
      .done(render)
      .fail(function (xhr, reason) {
        if (reason === 'abort') return;
        status.addClass('text-danger').text(xhr.responseJSON?.message || 'No se pudo obtener el reporte. Reintenta la consulta.');
      })
      .always(function () {
        pending = null;
        root.attr('aria-busy', 'false');
      });
  }

  form.on('submit', function (event) {
    event.preventDefault();
    filters = Object.fromEntries(form.serializeArray().map(field => [field.name, field.value]));
    load(1);
  }).on('reset', function () {
    setTimeout(() => form.trigger('submit'), 0);
  });
  previous.on('click', () => load(page - 1));
  next.on('click', () => load(page + 1));
  form.trigger('submit');
});
