var orderListTitle = 'Resumen de órdenes de venta';
document.title = orderListTitle + ' - APPU';
function orderListDate(value) {
  return /^\d{4}-\d{2}-\d{2}/.test(value) ? value.slice(0,10).split('-').reverse().join('/') : '—';
}
function orderListTotal(order) {
  var unit = {PEN:'S/',USD:'US$',EUR:'€'}[order.currency] || order.currency || '';
  return appuEscapeHtml(unit + ' ' + Number(order.total_net || 0).toLocaleString('es-PE',{minimumFractionDigits:2,maximumFractionDigits:2}));
}
function orderListActions(order) {
  var id = Number(order.id);
  if (!Number.isSafeInteger(id) || id < 1) return '';
  var group = document.createElement('div');
  group.className = 'btn-group summary-actions';
  function action(label, name, color) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-outline-' + color + ' js-order-' + name;
    button.dataset.id = id;
    button.dataset.number = order.number;
    button.textContent = label;
    return button;
  }
  group.append(action('Abrir','view','primary'),action('Historial','history','secondary'));
  if (appuCan('sales.manage') && ['Pendiente','Confirmada'].includes(order.status)) {
    var details = document.createElement('details'), toggle = document.createElement('summary'), menu = document.createElement('div');
    toggle.className = 'btn btn-sm btn-outline-secondary';
    toggle.textContent = 'Más';
    toggle.setAttribute('aria-label','Más acciones de ' + order.number);
    menu.className = 'appu-credit-note-menu';
    if (order.status === 'Pendiente') menu.appendChild(action('Confirmar orden','confirm','success'));
    var cancel = action('Anular orden','cancel','danger');
    menu.appendChild(cancel);
    details.append(toggle,menu);
    group.appendChild(details);
  }
  return group.outerHTML;
}

var tbl_sales_orders = $("#table-sales-orders").DataTable({
  dom: "Bt", paging:false, info:false, ordering:false, searching:false, autoWidth:false,
  columnDefs: [
    {targets:[0,2,8],visible:false},
    {targets:1,className:'summary-number',render:function(value,type,row) {
      return type === 'display' && row[2] !== '-' ? value + '<small class="d-block text-muted">Oferta ' + row[2] + '</small>' : value;
    }},
    {targets:4,className:'summary-date'},
    {targets:5,className:'summary-date',render:function(value,type,row) {
      return type === 'display' ? value + '<div>' + row[8] + '</div>' : value;
    }},
    {targets:6,className:'summary-total'}
  ],
  buttons: ['pdf','csv','excel','print'].map(function(extend,i) {
    return {extend:extend,text:['PDF del listado','CSV','Excel','Imprimir'][i],
      exportOptions:{columns:[1,2,3,4,5,6,7,8],orthogonal:'export'}};
  }),
  language: { url: "../../plugins/datatables/Spanish.json" }
});

var salesOrderCatalog = { products: [] }, salesOrderPriceFactor = 1;
var salesOrderPage = 1, salesOrderPages = 1, salesOrderListEpoch = 0;
var salesOrderCurrent = null, salesOrderEpoch = 0, salesOrderSaving = false;
var salesOrderLoading = false, salesOrderRequestKey = '';
var $salesOrderForm = $('#sales-order-create-form');
var salesOrderListTrigger = null;
var salesOrderState = appuDocumentState('LIST', function (mode) {
  $salesOrderForm.attr('data-document-mode', mode);
  $('#sales-order-mode').text({ CREATE: 'Crear', VIEW: 'Consulta', EDIT: 'Editar' }[mode] || mode);
  var editable = mode === 'CREATE' || mode === 'EDIT';
  $salesOrderForm.find('input,select').prop('disabled', !editable);
  $('#sales-order-add-line,.sales-order-remove').toggle(editable);
  $salesOrderForm.find('[type=submit]').toggle(editable);
  $('#sales-order-edit').toggle(mode === 'VIEW' && appuCan('sales.manage') && salesOrderCurrent && salesOrderCurrent.order.status === 'Pendiente' && !salesOrderCurrent.order.quotation_id);
  $('#sales-order-cancel-edit').toggle(mode === 'EDIT');
  $('#sales-order-new').toggle(appuCan('sales.manage'));
  $('#sales-order-relations').toggle(mode === 'VIEW' && !!salesOrderCurrent);
  $('#sales-order-copy-delivery').toggle(mode === 'VIEW' && appuCan('logistics.manage') && !!salesOrderCurrent && salesOrderCurrent.order.status === 'Confirmada' && salesOrderCurrent.order.domain_status !== 'CLOSED');
});
function salesOrderBusy(busy, submitting) {
  salesOrderSaving = busy && !!submitting;
  salesOrderLoading = busy && !submitting;
  $salesOrderForm.attr('aria-busy', String(busy));
  $salesOrderForm.find('input,select').prop('disabled', busy || !['CREATE', 'EDIT'].includes(salesOrderState.get()));
  $salesOrderForm.find('button').not('.appu-record-navigation button').prop('disabled', busy);
  $('#sales-order-back').prop('disabled', salesOrderSaving);
}
function salesOrderShowDocument() {
  var $page = $('#sales-order-page');
  $('#m_registro_orden_venta').toggleClass('active', salesOrderState.get() === 'CREATE');
  $('#m_resumen_orden_venta').toggleClass('active', salesOrderState.get() !== 'CREATE');
  if ($page.attr('data-sales-order-view') === 'document') return;
  $page.attr('data-sales-order-view', 'document');
  $('#sales-order-list').prop('hidden', true);
  $('#sales-order-workspace').prop('hidden', false);
  $('#sales-order-title').text('Orden de venta').trigger('focus');
  document.title = 'Orden de venta - APPU';
}
function salesOrderReturnToList() {
  if (salesOrderSaving) return;
  appuConfirmDiscard(function () {
    salesOrderEpoch++;
    salesOrderState.set('LIST');
    salesOrderBusy(false);
    $('#sales-order-page').attr('data-sales-order-view', 'list');
    $('#sales-order-workspace').prop('hidden', true);
    $('#sales-order-list').prop('hidden', false);
    var $title = $('#sales-order-title').text(orderListTitle);
    document.title = orderListTitle + ' - APPU';
    $('#m_registro_orden_venta').removeClass('active');
    $('#m_resumen_orden_venta').addClass('active');
    var url = new URL(location.href);
    url.searchParams.delete('record_id');
    url.searchParams.delete('mode');
    history.replaceState(history.state, '', url);
    if (salesOrderListTrigger && document.contains(salesOrderListTrigger)) salesOrderListTrigger.focus();
    else $title.trigger('focus');
    salesOrderListTrigger = null;
  });
}
function salesOrderPathFields() {
  $('.sales-order-line').each(function (index) {
    $(this).find('.sales-order-product').attr('data-field-path', 'details[' + index + '].product_id');
    $(this).find('.sales-order-quantity').attr('data-field-path', 'details[' + index + '].quantity');
    $(this).find('.sales-order-price').attr('data-field-path', 'details[' + index + '].unit_price');
    $(this).find('.sales-order-discount').attr('data-field-path', 'details[' + index + '].discount_rate');
    $(this).find('.sales-order-project').attr('data-field-path', 'details[' + index + '].project_code');
    $(this).find('.sales-order-cost-center').attr('data-field-path', 'details[' + index + '].cost_center_code');
    $(this).find('.sales-order-lot').attr('data-field-path', 'details[' + index + '].lot_number');
    $(this).find('.sales-order-serial').attr('data-field-path', 'details[' + index + '].serial_number');
    $(this).find('.sales-order-expiration').attr('data-field-path', 'details[' + index + '].expiration_date');
  });
}
function addSalesOrderLine(detail) {
  var template = document.getElementById('sales-order-line-template');
  var $line = $(template.content.firstElementChild.cloneNode(true));
  var $select = $line.find('select').append($('<option>').val('').text('Seleccione artículo'));
  (salesOrderCatalog.products || []).forEach(function (p) { $select.append($('<option>').val(p.id).text(p.code + ' - ' + p.name).attr('data-price', p.unit_price)); });
  if (detail && !$select.find('option').filter(function () { return String(this.value) === String(detail.item_id); }).length) $select.append($('<option>').val(detail.item_id).text(detail.item_code + ' - ' + detail.item_name + ' (inactivo)'));
  document.getElementById('sales-order-lines').appendChild($line[0]);
  var $description = $line.find('.sales-order-description');
  var $productName = $('<span>').text(detail?.item_name || '').appendTo($description);
  if (detail && detail.open_quantity != null) $('<small class="d-block text-muted">').text('Atendida: ' + (detail.processed_quantity || 0) + ' · Pendiente: ' + detail.open_quantity).appendTo($description);
  $select.select2({ width: '100%' });
  if (detail) { $select.val(String(detail.item_id)).trigger('change.select2'); $line.find('.sales-order-quantity').val(detail.item_quantity); $line.find('.sales-order-price').val(detail.item_unit_price); $line.find('.sales-order-discount').val(detail.item_discount_rate || 0); $line.find('.sales-order-project').val(detail.project_code || ''); $line.find('.sales-order-cost-center').val(detail.cost_center_code || ''); $line.find('.sales-order-lot').val(detail.lot_number || ''); $line.find('.sales-order-serial').val(detail.serial_number || ''); $line.find('.sales-order-expiration').val(detail.expiration_date || ''); }
  $select.on('change', function () {
    var product = (salesOrderCatalog.products || []).find(function (row) { return String(row.id) === String($select.val()); });
    $productName.text(product?.name || (detail && String(detail.item_id) === String($select.val()) ? detail.item_name : ''));
    $line.find('.sales-order-price').val((Number($select.find('option:selected').attr('data-price') || 0) * salesOrderPriceFactor).toFixed(2));
    recalcSalesOrderTotal();
  });
  $line.find('input').on('input', recalcSalesOrderTotal);
  $line.find('.sales-order-remove').on('click', function () {
    $select.select2('destroy');
    $line.remove();
    salesOrderPathFields();
    recalcSalesOrderTotal();
    appuMarkDirty();
    $('#sales-order-add-line').trigger('focus');
  });
  salesOrderPathFields(); recalcSalesOrderTotal();
  return $line;
}
function recalcSalesOrderTotal() {
  var subtotal = 0;
  $('.sales-order-line').each(function () {
    var $line = $(this);
    var gross = Number($line.find('.sales-order-quantity').val() || 0) * Number($line.find('.sales-order-price').val() || 0);
    var discount = Math.min(100, Math.max(0, Number($line.find('.sales-order-discount').val() || 0)));
    var amount = Math.round(gross * (1 - discount / 100) * 100) / 100;
    subtotal += amount;
    $line.find('.sales-order-line-total').text(amount.toFixed(2));
  });
  var tax = Math.round(subtotal * 18) / 100;
  $('#sales-order-subtotal').text(subtotal.toFixed(2));
  $('#sales-order-tax').text(tax.toFixed(2));
  $('#sales-order-total').text((subtotal + tax).toFixed(2));
}
function renderSalesOrderCustomFields(values) {
  appuRenderCustomFields($('#sales-order-custom-fields'), salesOrderCatalog.custom_fields, values, 'sales-order-custom-');
}
function salesOrderOption($select, value, label) {
  if (value && !$select.find('option').filter(function () { return String(this.value) === String(value); }).length) $select.append($('<option>').val(value).text(label + ' (inactivo)'));
  $select.val(String(value || '')).trigger('change.select2');
}
function salesOrderFill(snapshot) {
  salesOrderCurrent = snapshot;
  $salesOrderForm.attr('data-record-id', snapshot.order.id);
  salesOrderRequestKey = '';
  var order = snapshot.order;
  salesOrderOption($('#sales-order-customer'), order.customer_id, order.customer_name);
  salesOrderOption($('#sales-order-warehouse'), order.warehouse_id, 'Almacén ' + order.warehouse_id);
  $salesOrderForm.find('[name=delivery_date]').val(order.delivery_date);
  $salesOrderForm.find('[name=currency]').val(order.currency);
  $salesOrderForm.find('[name=reference]').val(order.reference);
  $('#sales-order-shipping-address').empty().append($('<option>').val(order.shipping_address_id || '').text(order.shipping_address || 'Dirección principal del cliente'));
  $('#sales-order-lines .select2-hidden-accessible').select2('destroy');
  $('#sales-order-lines').empty();
  snapshot.details.forEach(addSalesOrderLine);
  recalcSalesOrderTotal();
  renderSalesOrderCustomFields(snapshot.custom_fields);
  $('#sales-order-identity').text(order.number + ' · ' + order.status);
  $('#sales-order-relations').attr('href', '../../views/ventas/flujo-comercial?type=sales_order&id=' + order.id);
  $('#sales-order-copy-delivery').attr('href', '../../views/logistica/guias?source_type=sales_order&source_id=' + order.id);
  appuClearValidation($salesOrderForm); appuMarkSaved();
}
function openSalesOrder(id) {
  if (salesOrderSaving) return;
  var hadChanges = window.appuFormDirty;
  appuConfirmDiscard(async function () {
    if (hadChanges) appuMarkDirty();
    var epoch = ++salesOrderEpoch;
    salesOrderBusy(true);
    try {
      const catalog = await $.getJSON('../../modules/ventas/ordenes.php', { catalog: 1 });
      if (epoch !== salesOrderEpoch) return;
      const snapshot = await $.getJSON('../../modules/ventas/ordenes.php', { view_id: id });
      if (epoch !== salesOrderEpoch) return;
      if (Number(snapshot?.order?.id) !== Number(id) || !Array.isArray(snapshot.details)) throw new Error('Respuesta de orden inválida');
      setSalesOrderCatalog(catalog);
      salesOrderFill(snapshot); salesOrderState.set('VIEW'); salesOrderShowDocument();
    } catch (error) {
      if (epoch === salesOrderEpoch) toastr.error(error?.responseJSON?.message || 'No se pudo consultar la orden. Vuelve a intentarlo.');
    } finally {
      if (epoch === salesOrderEpoch) salesOrderBusy(false);
    }
  });
}
function setSalesOrderCatalog(catalog) {
  salesOrderCatalog = catalog;
  [[$('#sales-order-customer'), catalog.customers, function (c) { return (c.ruc || '') + ' - ' + c.business_name; }], [$('#sales-order-warehouse'), catalog.warehouses, function (w) { return w.code + ' - ' + w.name; }]].forEach(function (entry) {
    var $select = entry[0].empty().append($('<option>').val('').text('Seleccione'));
    (entry[1] || []).forEach(function (row) { $select.append($('<option>').val(row.id).text(entry[2](row))); });
    if (!$select.hasClass('select2-hidden-accessible')) $select.select2({ width: '100%' });
    $select.val('').trigger('change.select2');
  });
}
function newSalesOrder() {
  if (salesOrderSaving || !appuCan('sales.manage')) return;
  appuConfirmDiscard(function () {
    var epoch = ++salesOrderEpoch;
    salesOrderCurrent = null; salesOrderPriceFactor = 1;
    $salesOrderForm.removeAttr('data-record-id');
    salesOrderRequestKey = '';
    $salesOrderForm[0].reset(); appuClearValidation($salesOrderForm);
    $('#sales-order-lines .select2-hidden-accessible').select2('destroy');
    $('#sales-order-lines,#sales-order-custom-fields').empty();
    $('#sales-order-customer,#sales-order-warehouse').val('').trigger('change.select2');
    $('#sales-order-shipping-address').html('<option value="">Dirección principal del cliente</option>');
    recalcSalesOrderTotal(); $('#sales-order-identity').text('');
    var today = new Date(); today.setMinutes(today.getMinutes() - today.getTimezoneOffset());
    $salesOrderForm.find('[name=delivery_date]').val(today.toISOString().slice(0, 10));
    salesOrderState.set('CREATE'); salesOrderBusy(true); salesOrderShowDocument(); appuMarkSaved();
    $.getJSON('../../modules/ventas/ordenes.php', { catalog: 1 }).done(function (catalog) {
      if (epoch !== salesOrderEpoch) return;
      setSalesOrderCatalog(catalog); renderSalesOrderCustomFields({}); addSalesOrderLine();
    }).fail(function () { if (epoch === salesOrderEpoch) appuShowValidation($salesOrderForm, { message: 'No se pudo cargar el catálogo. Pulsa Nuevo para reintentar.' }); })
      .always(function () { if (epoch === salesOrderEpoch) salesOrderBusy(false); });
  });
}
$('#btn-new-sales-order').on('click', function () { salesOrderListTrigger = this; newSalesOrder(); });
$('#sales-order-new').on('click', newSalesOrder);
$('#sales-order-back').on('click', salesOrderReturnToList);
var orderQuery = new URLSearchParams(location.search);
if (orderQuery.get('mode') === 'create' && !orderQuery.has('record_id') && appuCan('sales.manage')) {
  $('#btn-new-sales-order').trigger('click');
}
$('#sales-order-add-line').on('click', function () {
  var $line = addSalesOrderLine();
  $line.find('.select2-selection').trigger('focus');
  appuMarkDirty();
});
$('#sales-order-edit').on('click', function () {
  if (salesOrderLoading || salesOrderSaving || !appuCan('sales.manage') || salesOrderState.get() !== 'VIEW' ||
    salesOrderCurrent?.order.status !== 'Pendiente' || salesOrderCurrent?.order.quotation_id) return;
  salesOrderEpoch++;
  salesOrderState.set('EDIT');
  $salesOrderForm.find('[name=reference]').trigger('focus');
});
$('#sales-order-cancel-edit').on('click', function () {
  if (salesOrderState.get() === 'EDIT' && !salesOrderLoading) openSalesOrder(salesOrderCurrent.order.id);
});
$salesOrderForm.on('input change', 'input,select', function () { if (['CREATE', 'EDIT'].includes(salesOrderState.get())) appuMarkDirty(); });
$('#sales-order-customer').on('change', function () {
  var customerId = Number($(this).val()), customer = (salesOrderCatalog.customers || []).find(function (item) { return Number(item.id) === customerId; });
  var epoch = salesOrderEpoch;
  salesOrderPriceFactor = Math.max(.0001, Number(customer && customer.price_factor || 1));
  if (customer) $salesOrderForm.find('[name=currency]').val(customer.default_currency || 'PEN');
  var $select = $('#sales-order-shipping-address').html('<option value="">Dirección principal del cliente</option>');
  if (customer) $.getJSON('../../modules/clientes/listar-direcciones.php', { customer_id: customerId }).done(function (response) {
    if (epoch !== salesOrderEpoch || Number($('#sales-order-customer').val()) !== customerId || !['CREATE', 'EDIT'].includes(salesOrderState.get())) return;
    var preferred = '';
    (response.addresses || []).forEach(function (address) { $select.append($('<option>').val(address.id).text(address.address_name + ' · ' + address.address_line)); if (address.address_type === 'shipping' && Number(address.is_default) === 1) preferred = address.id; });
    $select.val(String(preferred));
  }).fail(function () { if (epoch === salesOrderEpoch) toastr.error('No se pudieron cargar las direcciones del cliente.'); });
  $('.sales-order-product').trigger('change');
});
$salesOrderForm.on('submit', function (event) {
  event.preventDefault();
  if (salesOrderSaving || salesOrderLoading || !appuCan('sales.manage') || !['CREATE', 'EDIT'].includes(salesOrderState.get())) return;
  var mode = salesOrderState.get(), behavior = event.originalEvent && event.originalEvent.submitter ? event.originalEvent.submitter.value : 'view';
  var details = [];
  $('.sales-order-line').each(function () { details.push({ product_id: $(this).find('.sales-order-product').val(), quantity: $(this).find('.sales-order-quantity').val(), unit_price: $(this).find('.sales-order-price').val(), discount_rate: $(this).find('.sales-order-discount').val(), project_code: $(this).find('.sales-order-project').val(), cost_center_code: $(this).find('.sales-order-cost-center').val(), lot_number: $(this).find('.sales-order-lot').val(), serial_number: $(this).find('.sales-order-serial').val(), expiration_date: $(this).find('.sales-order-expiration').val() }); });
  var data = $salesOrderForm.serializeArray();
  salesOrderRequestKey ||= appuRequestKey();
  data.push({ name: 'action', value: mode === 'EDIT' ? 'update' : 'create_direct' }, { name: 'details', value: JSON.stringify(details) }, { name: 'request_key', value: salesOrderRequestKey });
  if (mode === 'EDIT') data.push({ name: 'order_id', value: salesOrderCurrent.order.id }, { name: 'version', value: salesOrderCurrent.version });
  salesOrderBusy(true, true); appuClearValidation($salesOrderForm);
  $.ajax({ url: '../../modules/ventas/ordenes.php', method: 'POST', dataType: 'json', data: data }).done(function (response) {
    if (response?.error !== false || !/^[1-9]\d*$/.test(String(response.order_id))) {
      salesOrderBusy(false);
      appuShowValidation($salesOrderForm, { message: 'No se pudo confirmar el guardado. Reintenta con los mismos datos.' });
      return;
    }
    appuMarkSaved(); toastr.success(response.message);
    salesOrderCurrent = null;
    salesOrderRequestKey = '';
    salesOrderState.set('VIEW');
    $('#sales-order-identity').text(response.number + ' · Guardada');
    salesOrderBusy(false); listarOrdenesVenta();
    if (behavior === 'new') newSalesOrder(); else openSalesOrder(response.order_id);
  }).fail(function (xhr) {
    salesOrderBusy(false);
    appuShowRequestError($salesOrderForm, xhr, 'No se pudo confirmar el guardado. Reintenta con los mismos datos.');
  });
});
$(document).on('click', '.js-order-view', function () {
  salesOrderListTrigger = this;
  openSalesOrder(Number($(this).data('id')));
});

function listarOrdenesVenta() {
  var epoch = ++salesOrderListEpoch;
  var filters = $('#sales-order-search-form').serializeArray();
  filters.push({ name: 'search', value: '1' }, { name: 'page', value: salesOrderPage }, { name: 'status', value: $('#sales-order-status-filter').val() || '' });
  $.getJSON("../../modules/ventas/ordenes.php", filters)
    .done(function (response) {
      if (epoch !== salesOrderListEpoch) return;
      var pagination = response.pagination || { page: 1, pages: 1, total: (response.orders || []).length };
      salesOrderPage = pagination.page;
      salesOrderPages = pagination.pages;
      $('#sales-order-page-info').text('Página ' + pagination.page + ' de ' + Math.max(1, pagination.pages) + ' · ' + pagination.total + (pagination.total === 1 ? ' registro' : ' registros'));
      $('#sales-order-page-prev').prop('disabled', pagination.page <= 1);
      $('#sales-order-page-next').prop('disabled', pagination.page >= pagination.pages);
      appuClearValidation($('#sales-order-search-form'));
      tbl_sales_orders.clear();
      (response.orders || []).forEach(function (order) {
        if (!Number.isSafeInteger(Number(order.id)) || Number(order.id) < 1) return;
        tbl_sales_orders.rows.add([{
          0: Number(order.id),
          1: appuEscapeHtml(order.number),
          2: appuEscapeHtml(order.quotation_number || "-"),
          3: appuEscapeHtml(order.customer_name),
          4: orderListDate(order.issue_date),
          5: orderListDate(order.delivery_date),
          6: orderListTotal(order),
          7: appuStatusBadge(order.status),
          8: appuStatusBadge(order.delivery_status || "Pendiente"),
          9: orderListActions(order)
        }]);
      });
      tbl_sales_orders.draw();
      var requestedId = !window.appuRequestedRecordHandled && new URLSearchParams(window.location.search).get("record_id");
      if (requestedId) {
        var target = tbl_sales_orders.rows().indexes().filter(function (index) { return String(tbl_sales_orders.row(index).data()[0]) === String(requestedId); });
        window.appuRequestedRecordHandled = true;
        openSalesOrder(Number(requestedId));
        if (target.length) {
          var node = tbl_sales_orders.row(target[0]).node();
          node.classList.add("table-primary");
          node.scrollIntoView({ behavior: "smooth", block: "center" });
        }
      }
    }).fail(function (xhr) { if (epoch !== salesOrderListEpoch) return; appuShowValidation($('#sales-order-search-form'), xhr.responseJSON || { message: 'No se pudo cargar el listado de órdenes. Usa Actualizar para reintentar.' }); });
}

listarOrdenesVenta();
$('#sales-order-workspace [data-record-navigation]').on('appu:record-navigate', function (event) {
  event.preventDefault();
  openSalesOrder(event.originalEvent.detail);
});
$("#btn-refresh-sales-orders").on("click", listarOrdenesVenta);
$("#sales-order-status-filter").on("change", function () { salesOrderPage = 1; listarOrdenesVenta(); });
$('#sales-order-search-form select[name=sort],#sales-order-search-form select[name=direction],#sales-order-search-form select[name=per_page]').on('change', function () { salesOrderPage = 1; listarOrdenesVenta(); });
$('#sales-order-search-form').on('submit', function (event) { event.preventDefault(); salesOrderPage = 1; $('#table-sales-orders').attr('data-document-mode', 'SEARCH'); listarOrdenesVenta(); });
$('#sales-order-search-clear').on('click', function () { $('#sales-order-search-form')[0].reset(); $('#sales-order-status-filter').val(''); $('#sales-order-search-field').trigger('change'); salesOrderPage = 1; $('#table-sales-orders').attr('data-document-mode', 'LIST'); listarOrdenesVenta(); });
$('#sales-order-page-prev').on('click', function () { if (salesOrderPage > 1) { salesOrderPage--; listarOrdenesVenta(); } });
$('#sales-order-page-next').on('click', function () { if (salesOrderPage < salesOrderPages) { salesOrderPage++; listarOrdenesVenta(); } });
var salesOrderSearchFields = [];
$.getJSON('../../modules/ventas/ordenes.php', { catalog: 1 }).done(function (data) {
  salesOrderSearchFields = (data.custom_fields || []).filter(function (field) { return Number(field.searchable) === 1; });
  salesOrderSearchFields.forEach(function (field) { document.getElementById('sales-order-search-field').add(new Option(field.label,field.id)); });
}).fail(function () { toastr.error('No se pudieron cargar los campos de búsqueda. Actualiza la página para reintentar.'); });
$('#sales-order-search-field').on('change', function () {
  var field = salesOrderSearchFields.find(function (item) { return String(item.id) === String($('#sales-order-search-field').val()); });
  var $old = $('#sales-order-search-value'), $new;
  if (field && (field.field_type === 'select' || field.field_type === 'checkbox')) {
    $new = $('<select>');
    var options = field.field_type === 'checkbox' ? [{ value_code: '1', label: 'Sí' }, { value_code: '0', label: 'No' }] : field.options;
    (options || []).forEach(function (option) { $new[0].add(new Option(option.label,option.value_code)); });
  } else $new = $('<input>').attr('type', field && field.field_type === 'date' ? 'date' : 'text');
  $new.attr({ id: 'sales-order-search-value', name: 'custom_field_value', class: 'form-control' }).prop('disabled', !field); $old[0].replaceWith($new[0]);
});
$('#sales-order-search-field').trigger('change');

$("#table-sales-orders").contextMenu({
  selector: "tbody tr",
  callback: function (key) {
    var row = tbl_sales_orders.row(this).data();
    if (!row) return;

    if (key === "history") {
      mostrarHistorialEstados("sales_order", row[0]);
      return;
    }

    if (key === "confirm" || key === "cancel") {
      var selector = key === "confirm" ? ".js-order-confirm" : ".js-order-cancel";
      tbl_sales_orders.row(this).node()?.querySelector(selector)?.click();
    }
  },
  items: {
    history: { name: "Ver historial", icon: "paste" },
    confirm: { name: "Confirmar", icon: "paste", visible: function () { var row = tbl_sales_orders.row(this).data(); return appuCan("sales.manage") && row && String(row[7]).toLowerCase().indexOf("pendiente") !== -1; } },
    cancel: { name: "Anular", icon: "delete", visible: function () { var row = tbl_sales_orders.row(this).data(); return appuCan("sales.manage") && row && String(row[7]).toLowerCase().indexOf("anulada") === -1 && String(row[7]).toLowerCase().indexOf("atendida") === -1; } },
    quit: { name: "Cerrar", icon: "quit" }
  }
});

function submitSalesOrderStatus(requestData) {
    $.ajax({
      url: "../../modules/ventas/ordenes.php",
      method: "POST",
      dataType: "json",
      data: requestData
    }).done(function (response) {
      toastr.success(response.message || "Orden actualizada.");
      listarOrdenesVenta();
    }).fail(function (xhr) {
      toastr.error(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "No se pudo actualizar la orden.");
    });
}

$(document).on("click", ".js-order-history", function () { mostrarHistorialEstados("sales_order", Number($(this).data("id"))); });
$(document).on('click', '.js-order-confirm,.js-order-cancel', function () {
  if (!appuCan('sales.manage')) return;
  var id = Number(this.dataset.id);
  var cancel = this.classList.contains('js-order-cancel');
  var verb = cancel ? 'Anular' : 'Confirmar';
  var request = {action: cancel ? 'cancel' : 'confirm', order_id:id};
  var dialog = {titleText:verb + ' orden ' + this.dataset.number, type:'warning',
    showCancelButton:true, confirmButtonText:verb + ' orden', cancelButtonText:'Volver'};
  if (cancel) {
    dialog.input = 'textarea';
    dialog.inputPlaceholder = 'Motivo de anulación (mínimo 5 caracteres)';
    dialog.inputAttributes = {maxlength:500, 'aria-label':'Motivo de anulación'};
    dialog.confirmButtonColor = '#b42318';
    dialog.inputValidator = function(value) {
      if (String(value || '').trim().length < 5) return 'Indica un motivo de al menos 5 caracteres.';
    };
  }
  function submit(value) {
    if (cancel) {
      var reason = String(value || '').trim();
      if (reason.length < 5) return toastr.warning('Indica un motivo de al menos 5 caracteres.');
      request.cancel_reason = reason;
    }
    submitSalesOrderStatus(request);
  }
  if (window.Swal) {
    Swal.fire(dialog).then(function(result) { if (result && result.value) submit(result.value); });
  } else if (window.confirm(dialog.titleText + '?')) {
    var reason = cancel ? window.prompt('Motivo de anulación') : '';
    if (reason !== null) submit(reason);
  }
});
