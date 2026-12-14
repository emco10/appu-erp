$(function () {
  const root = $('#appu-report');
  if (!root.length) return;

  const form = root.find('#appu-report-filters');
  const status = root.find('#appu-report-status');
  const results = root.find('#appu-report-results');
  const download = root.find('#appu-report-export');
  const exportFormat = root.find('#appu-report-export-format');
  const previous = root.find('#appu-report-previous');
  const next = root.find('#appu-report-next');
  const endpoint = root.data('base') + '/modules/reportes/consulta.php';
  const report = root.data('report');
  let pending;
  let filters;
  let page = 1;
  const review = root.find('#appu-quality-review');
  const capture = root.find('#appu-quality-capture');
  const trackingMessage = root.find('#appu-quality-message');
  let selectedCase;
  let qualityRule;
  let saving = false;

  function saveQuality(payload) {
    if (saving) return;
    saving = true;
    review.find(':submit').add(capture).prop('disabled', true);
    trackingMessage.removeClass('text-danger').text('Guardando…');
    $.ajax({
      url: root.data('base') + '/modules/reportes/seguimiento-calidad.php',
      method: 'POST', dataType: 'json',
      headers: {'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content')},
      data: Object.assign({rule: qualityRule}, payload)
    }).done(function (result) {
      trackingMessage.text(result.message);
      load(page);
    }).fail(function (xhr) {
      trackingMessage.addClass('text-danger').text(xhr.responseJSON?.message || 'No se pudo guardar el seguimiento.');
    }).always(function () {
      saving = false;
      review.find(':submit').add(capture).prop('disabled', false);
    });
  }

  capture.on('click', () => saveQuality({action: 'capture'}));
  root.find('#appu-quality-cancel').on('click', () => review.prop('hidden', true));
  review.on('submit', function (event) {
    event.preventDefault();
    if (!selectedCase) return;
    saveQuality({
      action: 'review', entity_id: selectedCase.entity_id, scope_id: selectedCase.scope_id ?? 0,
      version: selectedCase.review_fields.version, review_status: root.find('#appu-quality-state').val(),
      assigned_to: root.find('#appu-quality-assigned').val()
    });
  });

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
        if (series[index].break_before || (chart.observations && dates[index] - dates[index - 1] > 86400000)) {
          context.moveTo(x(index), y(value));
        } else {
          if (!chart.observations && !chart.continuous) context.lineTo(x(index), y(values[index - 1]));
          context.lineTo(x(index), y(value));
        }
      });
      context.stroke();
      context.fillStyle = '#164e76';
      if (chart.observations || chart.continuous || values.length === 1) {
        values.forEach((value, index) => context.fillRect(x(index) - 2, y(value) - 2, 4, 4));
      }
      context.fillText(series[0].label, 45, 140);
      if (series.length > 1) context.fillText(series.at(-1).label, 627, 140);
      context.fillText(String(low), 5, y(low));
      if (high !== low) context.fillText(String(high), 5, y(high));
    }
    const details = $('<details>').appendTo(section);
    details[0].appendChild($('<summary>').text('Valores por fecha (' + chart.unit + ')')[0]);
    const list = $('<ul class="mb-1">').appendTo(details);
    series.forEach(point => list.append($('<li>').text(point.label + ' · ' + point.value + ' ' + chart.unit
      + (point.evaluated_rows ? (point.numerator == null ? ' / ' + point.evaluated_rows + ' evaluados'
        : ' (' + point.numerator + ' de ' + point.evaluated_rows + ' elegibles)') : ''))));
  }

  function render(data) {
    const meta = data.meta;
    page = meta.page;
    qualityRule = meta.selected_rule;
    capture.prop('hidden', !data.tracking?.can_capture);
    const canReview = Boolean(data.tracking?.can_review);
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
      const label = kpi.filter
        ? $('<button type="button" class="btn btn-link btn-sm p-0 d-block text-left">').text(kpi.label).on('click', function () {
          Object.entries(kpi.filter).forEach(([name, value]) => form.find('[name]').filter(function () { return this.name === name; }).val(String(value)));
          form.trigger('submit');
        })
        : kpi.position && !filters.position
        ? $('<button type="button" class="btn btn-link btn-sm p-0 d-block text-left">').text(kpi.label).on('click', function () {
          root.find('#appu-report-position-filter').val(kpi.position);
          form.trigger('submit');
        })
        : $('<a class="d-block" href="#appu-report-table">').text(kpi.label);
      card.find('.card-body').append(label, $('<strong>').text(kpi.value === null ? 'N/D' : kpi.value + ' ' + kpi.unit));
      if (kpi.numerator !== null && kpi.numerator !== undefined && kpi.denominator !== null && kpi.denominator !== undefined) {
        card.find('.card-body').append($('<small class="d-block text-muted">').text(kpi.numerator + ' de ' + kpi.denominator));
      } else if (Number.isInteger(Number(kpi.sample_size)) && kpi.sample_size !== null && kpi.sample_size !== undefined) {
        card.find('.card-body').append($('<small class="d-block text-muted">').text('Muestra: ' + kpi.sample_size));
      }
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
    data.columns.forEach(column => header[0].appendChild($('<th scope="col">').text(column.label)[0]));
    if (data.can_cancel) header[0].appendChild($('<th scope="col">').text('Acción')[0]);
    if (canReview) header[0].appendChild($('<th scope="col">').text('Seguimiento')[0]);
    const grid = root.find('#appu-report-table');
    grid.find('thead').empty().append(header);
    const body = grid.find('tbody').empty();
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
        if (report === 'R01' && row.fiscal_status === 'Aceptado'
          && (column.key === 'fiscal_status' || (column.key === 'commercial_status' && row.commercial_status === 'Vigente'))) {
          cell.addClass('text-success appu-fiscal-accepted font-weight-bold');
        }
        line[0].appendChild(cell[0]);
      });
      if (data.can_cancel) {
        const action = $('<td>').appendTo(line);
        $('<button type="button" class="btn btn-sm btn-outline-danger">').text('Anular').appendTo(action).on('click', function () {
          const reason = window.prompt('Motivo de anulación, mínimo 5 caracteres');
          if (reason === null) return;
          if (reason.trim().length < 5) { status.addClass('text-danger').text('Indica un motivo de al menos 5 caracteres.'); return; }
          const button = $(this).prop('disabled', true);
          $.ajax({url: root.data('base') + '/modules/inventory/demand-observation.php', method: 'POST', dataType: 'json',
            headers: {'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content')},
            data: {action: 'cancel', id: row.id, reason}})
            .done(() => load(page))
            .fail(xhr => { button.prop('disabled', false); status.addClass('text-danger').text(xhr.responseJSON?.message || 'No se pudo anular.'); });
        });
      }
      if (canReview && row.review_fields) {
        const actions = $('<td>').appendTo(line);
        $('<button type="button" class="btn btn-sm btn-outline-secondary">').text('Revisar').appendTo(actions).on('click', function () {
          selectedCase = row;
          root.find('#appu-quality-review-title').text('Revisar ' + row.entity + ' #' + row.entity_id);
          const states = root.find('#appu-quality-state').empty();
          Object.entries(data.tracking.states).forEach(([code, label]) => states.append($('<option>').val(code).text(label)));
          states.val(row.review_fields.status);
          root.find('#appu-quality-assigned').val(row.assigned_to ?? '');
          review.prop('hidden', false);
          states.trigger('focus');
        });
      }
      body.append(line);
    });

    const chart = root.find('#appu-report-chart').empty().prop('hidden', !data.charts.length);
    data.charts.forEach(function (group) {
      const section = $('<div class="card-body py-2">');
      section[0].appendChild($('<h2 class="h6">').text(group.title)[0]);
      if (group.kind === 'line') {
        renderTrend(section, group);
        chart.append(section);
        return;
      }
      if (group.kind === 'stacked') {
        const colors = {'Sin salida':'bg-primary', 'Parcial':'bg-info', 'Completa':'bg-success',
          'Anulada':'bg-secondary', 'Sin evidencia suficiente':'bg-warning'};
        group.series.forEach(function (week) {
          const total = week.segments.reduce((sum, segment) => sum + Number(segment.value), 0);
          section[0].appendChild($('<h3 class="h6 mt-3">').text(week.label + ' · ' + total + ' ' + group.unit)[0]);
          const bar = $('<div class="progress mb-1" aria-hidden="true">').appendTo(section);
          week.segments.forEach(function (segment) {
            $('<div class="progress-bar">').addClass(colors[segment.label] || 'bg-secondary')
              .css('width', (100 * Number(segment.value) / total) + '%').appendTo(bar);
            $('<button type="button" class="btn btn-link btn-sm pl-0 mr-2">')
              .text(segment.label + ': ' + segment.value + ' ' + group.unit).appendTo(section).on('click', function () {
                Object.entries(segment.filter).forEach(([name, value]) => form.find('[name]').filter(function () { return this.name === name; }).val(String(value)));
                form.trigger('submit');
              });
          });
        });
        chart.append(section);
        return;
      }
      const maximum = group.maximum ?? Math.max(1, ...group.series.map(point => Number(point.value)));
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
          item[0].appendChild($('<span class="mr-2">').text(point.label)[0]);
        }
        item[0].appendChild($('<meter class="mr-2">').attr({max: maximum, value: point.value, 'aria-label': point.label}).text(point.value)[0]);
        item[0].appendChild($('<span>').text(point.value + ' ' + group.unit
          + (point.evaluated_rows ? (point.numerator == null ? ' / ' + point.evaluated_rows + ' evaluados'
            : ' (' + point.numerator + ' de ' + point.evaluated_rows + ' elegibles)') : ''))[0]);
        section[0].appendChild(item[0]);
      });
      chart.append(section);
    });

    const warnings = root.find('#appu-report-warnings').empty();
    data.warnings.forEach(warning => warnings.append($('<li>').text(warning)));
    root.find('#appu-report-position').text(page + ' de ' + pages + ' · ' + meta.total_rows + ' filas');
    previous.prop('disabled', page <= 1);
    next.prop('disabled', page >= pages);
    download.prop('hidden', meta.total_rows === 0 || meta.total_rows > 5000).attr('href',
      endpoint + '?' + $.param(Object.assign({}, filters, {report, format: exportFormat.val() || 'csv'})));
    results.prop('hidden', false);
  }

  function load(requestedPage) {
    if (pending) pending.abort();
    review.prop('hidden', true);
    capture.prop('hidden', true);
    selectedCase = null;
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
  exportFormat.on('change', function () {
    if (!filters || download.prop('hidden')) return;
    download.attr('href', endpoint + '?' + $.param(Object.assign({}, filters, {report, format: this.value})));
  });
  // Explicit report links may restore only this small, validated whitelist.
  const initialQuery = new URLSearchParams(window.location.search);
  let invalidLinkedFilter = false;
  if (initialQuery.get('linked') === '1') {
    const linkFields = {
      R01: ['date_from','date_to','currency','customer_id','product_id','warehouse_id'], R02: ['date_from','date_to','maturity'],
      R03: ['date_from','date_to','fulfillment','date_scope','product_id','warehouse_id'], R04: ['date_from','date_to'], R08: ['position'], R09: ['date_from','date_to','product_id','warehouse_id'],
      R10: ['date_from','date_to'], R11: ['date_from','date_to','product_id','warehouse_id'],
      R16: ['date_from','date_to','date_scope','product_id','purchase_state','currency'],
      R17: ['date_from','date_to','currency'], R19: ['date_from','date_to','currency'],
      R26: ['date_from','date_to','currency'], R27: ['date_from','date_to','currency'], R35: ['date_from','date_to'], R20: ['date_from','date_to'],
      R22: ['date_from','date_to'], R30: ['date_from','date_to'], R31: ['rule']
    };
    const allowed = linkFields[report] || [];
    if (initialQuery.getAll('linked').length !== 1 || !linkFields[report]
      || (['R01','R02','R03','R04','R09','R10','R11','R16','R17','R19','R26','R27','R35','R20','R22','R30'].includes(report) && (!initialQuery.has('date_from') || !initialQuery.has('date_to')))
      || Array.from(initialQuery.keys()).some(name => !['report','linked',...allowed].includes(name))) invalidLinkedFilter = true;
    allowed.forEach(name => {
      if (!initialQuery.has(name)) return;
      const values = initialQuery.getAll(name);
      const field = form.find('[name]').filter(function () { return this.name === name; });
      if (values.length !== 1 || field.length !== 1) { invalidLinkedFilter = true; return; }
      const value = values[0];
      if ((name === 'date_from' || name === 'date_to') && !/^\d{4}-\d{2}-\d{2}$/.test(value)) { invalidLinkedFilter = true; return; }
      if ((name === 'product_id' || name === 'warehouse_id' || name === 'customer_id') && (!/^[1-9]\d{0,9}$/.test(value) || Number(value)>2147483647)) { invalidLinkedFilter = true; return; }
      if (field.is('select') && !field.find('option').toArray().some(option => option.value === value)) { invalidLinkedFilter = true; return; }
      field.val(value);
      if (field.val() !== value) invalidLinkedFilter = true;
    });
  }
  if (invalidLinkedFilter) status.addClass('text-danger').text('El enlace contiene filtros inválidos. Corrige los filtros y consulta nuevamente.');
  else form.trigger('submit');
});
