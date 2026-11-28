(function () {
  const endpoint = '../../modules/compras/costos-entrega.php';
  const form = document.getElementById('landed-cost-form');
  const receiptSelect = form.elements.goods_receipt_id;
  const previewBody = document.querySelector('#landed-cost-preview tbody');
  const listBody = document.querySelector('#landed-cost-list tbody');
  let receiptDetails = [], receiptEpoch = 0, costEpoch = 0, listEpoch = 0, costCurrency = '', requestKey = '';
  let saving = false, loadingReceipt = false, loadingCost = false, current = null;
  const pendingCancellations = new Set();

  function showError(xhr, fallback) {
    appuShowRequestError(form, xhr, fallback);
  }

  function money(value, currency) {
    return (currency || 'PEN') + ' ' + Number(value || 0).toFixed(2);
  }

  function allocate(total, weights) {
    const cents = Math.round(total * 100);
    const denominator = weights.reduce((sum, value) => sum + value, 0);
    if (!(denominator > 0)) return weights.map(() => 0);
    let assigned = 0;
    const shares = weights.map(function (weight, index) {
      const exact = cents * weight / denominator;
      const whole = Math.floor(exact);
      assigned += whole;
      return {index, cents: whole, remainder: exact - whole};
    });
    shares.slice().sort((a, b) => b.remainder - a.remainder || a.index - b.index).forEach(function (share) {
      if (assigned < cents) {
        share.cents++;
        assigned++;
      }
    });
    return shares.map(share => share.cents / 100);
  }

  function lock() {
    const editable = !current && appuCan('purchases.manage');
    const busy = saving || loadingCost;
    form.dataset.documentMode = current ? 'VIEW' : 'CREATE';
    form.inert = busy;
    form.setAttribute('aria-busy', String(busy || loadingReceipt));
    $(form).find('input, select, textarea').prop('disabled', !editable);
    $(form).find('[type=submit]').toggle(editable).prop('disabled', !editable || busy || loadingReceipt || !receiptDetails.length);
    $('#landed-cost-new').toggleClass('d-none', !appuCan('purchases.manage')).prop('disabled', busy);
    $('#landed-cost-reopen').toggleClass('d-none', !current).prop('disabled', busy);
  }

  function loadReceipts() {
    $.getJSON(endpoint, {action:'receipts'}).done(function (response) {
      const selected = receiptSelect.selectedOptions[0];
      const options = (response.receipts || []).map(row =>
        new Option([row.number, row.purchase_number, row.provider_name].filter(Boolean).join(' | '), row.id));
      receiptSelect.replaceChildren(new Option('Seleccione una recepción', ''), ...options);
      if (selected && selected.value) {
        if (current && !options.some(option => option.value === selected.value)) receiptSelect.add(selected);
        receiptSelect.value = selected.value;
        if (!receiptSelect.value) receiptSelect.dispatchEvent(new Event('change'));
      }
    }).fail(xhr => showError(xhr, 'No se pudieron cargar las recepciones.'));
  }

  function emptyTable(body, columns, message) {
    const cell = body.insertRow().insertCell();
    cell.colSpan = columns;
    cell.className = 'text-center text-muted';
    cell.textContent = message;
  }

  function renderDetails(lines, amounts, currency, empty) {
    previewBody.replaceChildren();
    lines.forEach(function (line, index) {
      const row = previewBody.insertRow();
      const values = [line.code, line.name, Number(line.quantity).toFixed(3),
        Number(line.base_value).toFixed(2), Number(amounts[index]).toFixed(2)];
      values.forEach(function (value, column) {
        const cell = row.insertCell();
        if (column >= 2) cell.className = 'text-right';
        cell.textContent = value;
      });
    });
    if (!lines.length) emptyTable(previewBody, 5, empty);
    const total = amounts.reduce((sum, value) => sum + Number(value), 0);
    $('#landed-cost-preview-total').text(money(total, currency));
  }

  function preview() {
    if (current) return;
    const total = Number(form.elements.total_cost.value);
    const amount = Number.isFinite(total) && total > 0 ? total : 0;
    const field = form.elements.allocation_method.value === 'VALUE' ? 'base_value' : 'quantity';
    const amounts = allocate(amount, receiptDetails.map(line => Number(line[field] || 0)));
    renderDetails(receiptDetails, amounts, costCurrency, loadingReceipt ? 'Cargando recepción…' : 'Selecciona una recepción.');
  }

  $(receiptSelect).on('change', function () {
    if (current || saving || loadingCost) return;
    const id = this.value;
    const epoch = ++receiptEpoch;
    receiptDetails = [];
    costCurrency = '';
    $('#landed-cost-currency').val('');
    loadingReceipt = Boolean(id);
    preview();
    lock();
    if (!id) return;
    $.getJSON(endpoint, {action:'receipt', receipt_id:id}).done(function (response) {
      if (epoch !== receiptEpoch) return;
      receiptDetails = response.details || [];
      costCurrency = response.receipt.cost_currency || response.receipt.valuation_currency || '';
      $('#landed-cost-currency').val(costCurrency);
    }).fail(function (xhr) {
      if (epoch === receiptEpoch) showError(xhr, 'No se pudo cargar la recepción.');
    }).always(function () {
      if (epoch !== receiptEpoch) return;
      loadingReceipt = false;
      preview();
      lock();
    });
  });

  function showCost(cost, lines) {
    current = cost;
    if (cost.number) form.dataset.recordId = String(cost.id);
    ++receiptEpoch;
    loadingReceipt = false;
    if (cost.goods_receipt_id) {
      const id = String(cost.goods_receipt_id);
      const label = [cost.receipt_number, cost.provider_name].filter(Boolean).join(' | ');
      const existing = Array.from(receiptSelect.options).find(option => option.value === id);
      if (existing) existing.text = label;
      else receiptSelect.add(new Option(label, id));
      receiptSelect.value = id;
    }
    for (const name of ['concept', 'allocation_method', 'cost_date', 'total_cost', 'notes']) {
      if (cost[name] != null) form.elements[name].value = cost[name];
    }
    $('#landed-cost-currency').val(cost.currency || '');
    $('#landed-cost-title').text(cost.number ? 'Costo de entrega ' + cost.number : 'Costo de entrega');
    $('#landed-cost-status').text(cost.status || '');
    $('#landed-cost-cancellation').text(cost.cancellation_reason ? 'Motivo de anulación: ' + cost.cancellation_reason : '').toggleClass('d-none', !cost.cancellation_reason);
    renderDetails(lines, lines.map(line => line.allocated_cost), cost.currency, 'Consulta el costo para cargar el reparto registrado.');
    if (!lines.length) $('#landed-cost-preview-total').text('—');
    window.history.replaceState(null, '', appuDocumentRecordUrl(cost.id));
    appuMarkSaved();
    lock();
  }

  function openCost(id, restoreDirty = false) {
    if (saving || !/^[1-9]\d*$/.test(String(id))) return;
    const epoch = ++costEpoch;
    loadingCost = true;
    lock();
    appuClearValidation(form);
    function failed(xhr) {
      if (restoreDirty && !current) window.appuMarkDirty();
      showError(xhr, 'No se pudo consultar el costo de entrega. Intenta abrirlo de nuevo.');
    }
    $.getJSON(endpoint, {action:'detail', id}).done(function (response) {
      if (epoch !== costEpoch) return;
      if (String(response.cost?.id) !== String(id) || !Array.isArray(response.details)) return failed({status:500});
      showCost(response.cost, response.details);
    }).fail(function (xhr) {
      if (epoch === costEpoch) failed(xhr);
    }).always(function () {
      if (epoch !== costEpoch) return;
      loadingCost = false;
      lock();
      if (current && String(current.id) === String(id)) document.getElementById('landed-cost-title').focus();
    });
  }

  function actionButton(text, action, id) {
    const control = document.createElement('button');
    control.type = 'button';
    control.className = 'btn btn-sm btn-outline-secondary mr-1';
    control.textContent = text;
    control.dataset.costAction = action;
    control.dataset.id = id;
    return control;
  }

  function loadCosts() {
    const epoch = ++listEpoch;
    $('#landed-cost-list').attr('aria-busy', 'true');
    $.getJSON(endpoint).done(function (response) {
      if (epoch !== listEpoch) return;
      listBody.replaceChildren();
      const rows = response.costs || [];
      rows.forEach(function (cost) {
        const row = listBody.insertRow();
        [cost.number, cost.cost_date, cost.receipt_number, cost.provider_name, cost.concept,
          cost.allocation_method === 'VALUE' ? 'Por valor' : 'Por cantidad', money(cost.total_cost, cost.currency),
          cost.status].forEach(value => { row.insertCell().textContent = value; });
        const actions = row.insertCell();
        actions.append(actionButton('Abrir', 'open', cost.id));
        if (cost.status === 'Registrado' && appuCan('purchases.manage')) {
          actions.append(actionButton('Anular', 'cancel', cost.id));
        }
        const link = document.createElement('a');
        link.className = 'btn btn-sm btn-outline-secondary';
        link.href = '../trazabilidad/flujo?type=landed_cost&id=' + encodeURIComponent(cost.id);
        link.textContent = 'Relaciones';
        actions.append(link);
      });
      if (!rows.length) emptyTable(listBody, 9, 'No hay costos de entrega registrados.');
      filterCosts();
    }).fail(function (xhr) {
      if (epoch === listEpoch) showError(xhr, 'No se pudieron cargar los costos de entrega.');
    }).always(function () {
      if (epoch === listEpoch) $('#landed-cost-list').attr('aria-busy', 'false');
    });
  }

  function filterCosts() {
    const term = document.getElementById('landed-cost-search').value.trim().toLocaleLowerCase('es');
    for (const row of listBody.rows) {
      if (row.cells.length > 1) row.hidden = !row.textContent.toLocaleLowerCase('es').includes(term);
    }
  }

  $(form).on('submit', function (event) {
    event.preventDefault();
    if (current || saving || loadingCost || loadingReceipt || !appuCan('purchases.manage')) return;
    if (!receiptDetails.length) return toastr.warning('Selecciona una recepción con artículos.');
    const data = $(form).serializeArray();
    requestKey ||= appuRequestKey();
    data.push({name:'action', value:'create'}, {name:'request_key', value:requestKey});
    appuClearValidation(form);
    saving = true;
    lock();
    let confirmed = false;
    $.post(endpoint, $.param(data), null, 'json').done(function (response) {
      if (!/^[1-9]\d*$/.test(String(response?.cost?.id))) {
        toastr.error('No se pudo confirmar el registro. Reintenta con los mismos datos.');
        return;
      }
      confirmed = true;
      showCost({...response.cost, status:'Registrado', currency:costCurrency}, []);
      toastr.success(response.message);
    }).fail(xhr => showError(xhr, 'No se pudo registrar el costo. Reintenta con los mismos datos.'))
      .always(function () {
        saving = false;
        lock();
        if (confirmed) {
          openCost(current.id);
          loadCosts();
        }
      });
  });

  $(form).on('input change', ':input', function (event) {
    if (!current && !saving && !event.isTrigger) window.appuMarkDirty();
  });
  $('[name="total_cost"],[name="allocation_method"]').on('input change', preview);
  $('#landed-cost-reopen').on('click', function () {
    if (current) openCost(current.id);
  });
  function newCost() {
    current = null;
    delete form.dataset.recordId;
    requestKey = '';
    costCurrency = '';
    receiptDetails = [];
    ++receiptEpoch;
    loadingReceipt = false;
    form.reset();
    receiptSelect.value = '';
    $('#landed-cost-title').text('Nuevo costo de entrega');
    $('#landed-cost-status').text('Crear');
    $('#landed-cost-currency').val('');
    $('#landed-cost-cancellation').empty().addClass('d-none');
    appuClearValidation(form);
    const url = new URL(appuNewDocumentUrl());
    url.searchParams.delete('record_id');
    window.history.replaceState(null, '', url.href);
    loadReceipts();
    preview();
    lock();
    appuMarkSaved();
    receiptSelect.focus();
  }
  $('#landed-cost-new').on('click', function () {
    if (saving || loadingCost || !appuCan('purchases.manage')) return;
    appuConfirmDiscard(newCost);
  });
  $('#landed-cost-find').on('click', function () { document.getElementById('landed-cost-search').focus(); });
  $('#landed-cost-search').on('input', filterCosts);

  $(listBody).on('click', '[data-cost-action]', function () {
    const {id, costAction} = this.dataset;
    if (saving || !/^[1-9]\d*$/.test(id)) return;
    if (costAction === 'open') {
      const restoreDirty = Boolean(window.appuFormDirty);
      return appuConfirmDiscard(() => openCost(id, restoreDirty));
    }
    if (!appuCan('purchases.manage') || pendingCancellations.has(id)) return;
    const reason = window.prompt('Motivo de anulación', '');
    if (reason === null) return;
    if (reason.trim().length < 5) return toastr.warning('Indica un motivo de al menos 5 caracteres.');
    const button = this;
    pendingCancellations.add(id);
    button.disabled = true;
    $.post(endpoint, {action:'cancel', landed_cost_id:id, reason:reason.trim()}).done(function (response) {
      toastr.success(response.message);
      if (String(current?.id) === id) {
        current.status = 'Anulado';
        $('#landed-cost-status').text(current.status);
        openCost(id);
      }
      loadCosts();
    }).fail(xhr => showError(xhr, 'No se pudo anular.')).always(function () {
      pendingCancellations.delete(id);
      button.disabled = false;
    });
  });

  form.querySelector('[data-record-navigation]').addEventListener('appu:record-navigate', function (event) {
    event.preventDefault();
    if (saving || loadingCost) return;
    const hadChanges = window.appuFormDirty;
    appuConfirmDiscard(() => openCost(event.detail, hadChanges));
  });

  $('#landed-cost-refresh').on('click', loadCosts);
  const id = new URLSearchParams(window.location.search).get('record_id');
  if (/^[1-9]\d*$/.test(id || '')) {
    showCost({id}, []);
    openCost(id);
  } else {
    loadReceipts();
    preview();
    lock();
  }
  loadCosts();
})();
