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

  function renderTrend(section, chart) {
    const series = chart.series;
    const values = series.map(point => Number(point.value));
    const low = Math.min(0, ...values);
    const high = Math.max(0, ...values);
    const span = high - low || 1;
    const canvas = $('<canvas class="w-100" width="720" height="150" aria-hidden="true">').appendTo(section)[0];
    const context = canvas.getContext('2d');
    const dates = series.map(point => Date.parse(point.label));
    const duration = dates.at(-1) - dates[0] || 1;
    const x = index => 45 + (dates[index] - dates[0]) / duration * 640;
    const y = value => 120 - (value - low) / span * 100;
    if (context) {
      context.strokeStyle = '#d4dde2';
      context.beginPath();
      context.moveTo(45, y(0));
      context.lineTo(685, y(0));
      context.stroke();
      context.strokeStyle = '#164e76';
      context.lineWidth = 2;
      context.beginPath();
      context.moveTo(x(0), y(values[0]));
      values.slice(1).forEach((value, offset) => {
        const index = offset + 1;
        context.lineTo(x(index), y(values[index - 1]));
        context.lineTo(x(index), y(value));
      });
      context.stroke();
      context.fillStyle = '#164e76';
      if (values.length === 1) context.fillRect(x(0) - 2, y(values[0]) - 2, 4, 4);
      context.fillText(series[0].label, 45, 140);
      if (series.length > 1) context.fillText(series.at(-1).label, 627, 140);
      context.fillText(String(low), 5, y(low));
      if (high !== low) context.fillText(String(high), 5, y(high));
    }
    const details = $('<details>').append($('<summary>').text('Saldos por fecha (' + chart.unit + ')')).appendTo(section);
    const list = $('<ul class="mb-1">').appendTo(details);
    series.forEach(point => list.append($('<li>').text(point.label + ' · ' + point.value + ' ' + chart.unit)));
  }

  function render(data) {
    const meta = data.meta;
    page = meta.page;
    const pages = Math.max(1, Math.ceil(meta.total_rows / meta.page_size));
    root.find('#appu-report-source').text(meta.source + ' · Corte ' + new Intl.DateTimeFormat('es-PE', {
      timeZone: meta.timezone, dateStyle: 'short', timeStyle: 'short'
    }).format(new Date(meta.data_as_of)) + ' (Lima)');
    const stateMessages = {
      NO_DATA: 'Sin registros para los filtros aplicados.',
      PARTIAL_COVERAGE: 'Cobertura parcial. Revisa la definición y las limitaciones del reporte.',
      NOT_COMPUTABLE: 'Sin datos suficientes para calcular el resultado.'
    };
    status.removeClass('text-danger').text(stateMessages[meta.state] || '');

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

    const ruleSummary = root.find('#appu-report-rule-summary').empty().prop('hidden', !data.rule_summary?.length);
    if (data.rule_summary?.length) {
      const tableWrapper = $('<div class="table-responsive">').appendTo(ruleSummary);
      const summaryTable = $('<table class="table table-sm mb-0">').appendTo(tableWrapper);
      const heading = $('<tr>').appendTo($('<thead>').appendTo(summaryTable));
      ['Regla', 'Evaluados', 'Excepciones', 'Conformidad'].forEach(label => heading.append($('<th scope="col">').text(label)));
      const summaryBody = $('<tbody>').appendTo(summaryTable);
      data.rule_summary.forEach(rule => {
        const row = $('<tr>').appendTo(summaryBody);
        [rule.label, rule.universe, rule.universe ? rule.exceptions : 'N/D',
          rule.conformity === null ? 'N/D' : rule.conformity + ' %'].forEach(value => row.append($('<td>').text(value)));
      });
      if (meta.tested_rows && !meta.total_rows) status.text('La regla no detectó excepciones en los registros evaluados.');
    }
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
        } else if (typeof row[column.key + '_path'] === 'string' && row[column.key + '_path'].startsWith('/views/')) {
          $('<a>').attr('href', root.data('base') + row[column.key + '_path']).text(row[column.key]).appendTo(cell);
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
      if (group.kind === 'line') {
        renderTrend(section, group);
        chart.append(section);
        return;
      }
      const maximum = Math.max(1, ...group.series.map(point => Number(point.value)));
      group.series.forEach(function (point) {
        const item = $('<div class="d-flex align-items-center flex-wrap mb-1">');
        if (point.filter && Object.keys(point.filter).length) {
          $('<button type="button" class="btn btn-link btn-sm pl-0">').text(point.label).appendTo(item).on('click', function () {
            Object.entries(point.filter).forEach(function ([name, value]) {
              form.find('[name]').filter(function () { return this.name === name; }).val(String(value));
            });
            form.trigger('submit');
          });
        } else {
          item.append($('<span class="mr-2">').text(point.label));
        }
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
