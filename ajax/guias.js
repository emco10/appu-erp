$(function () {
  $("#m_logistica_guias").addClass("active");
  $(document).prop("title", "Entregas y guías de remisión - APPU");
  var guideEpoch = 0, guideSourceEpoch = 0, guideListEpoch = 0, guideViewEpoch = 0, guidePreview = null, guideSaving = false, guideLoading = false;
  var $guideForm = $('#remission-guide-form');
  var guideListTrigger = null;
  var guideState = appuDocumentState('LIST', function (mode) { $guideForm.attr('data-document-mode', mode); });
  function showGuidePanel(mode) {
    guideState.set(mode);
    $('#guide-page').attr('data-guide-page-view', mode);
    $('#guide-list').prop('hidden', mode !== 'LIST');
    $('#guide-create-panel').prop('hidden', mode !== 'CREATE');
    $('#guide-preview-panel').prop('hidden', mode !== 'VIEW');
    var $title = $('#guide-title').text(mode === 'LIST' ? 'Entregas y guías de remisión' : 'Entrega y guía de remisión');
    if (mode === 'LIST' && guideListTrigger && document.contains(guideListTrigger)) guideListTrigger.focus();
    else $title.trigger('focus');
    if (mode === 'LIST') guideListTrigger = null;
  }
  function guideError(xhr, fallback) { var response = xhr.responseJSON || {}; return response.message || (typeof response.error === 'string' ? response.error : fallback); }
  function guideBusy(busy) {
    guideSaving = busy; $guideForm.find('button,input,select').prop('disabled', busy);
    if (!busy) $guideForm.find('.js-guide-quantity').each(function () { $(this).prop('disabled', Number(this.max) <= 0); });
  }

  function loadGuideWarehouses() {
    var epoch = guideEpoch;
    var $select = $("#guide-warehouse");
    var selected = $select.data("pending-warehouse") || $select.val() || "1";
    $.getJSON("../../modules/inventory/warehouses.php").done(function (response) {
      if (epoch !== guideEpoch) return;
      $select.empty();
      var warehouses = (response.warehouses || []).filter(function (warehouse) { return Number(warehouse.active_status) === 1; });
      warehouses.forEach(function (warehouse) {
        $select[0].add(new Option(warehouse.code+' - '+warehouse.name, warehouse.id));
      });
      $select.val(String($select.data('pending-warehouse') || selected));
      if (!warehouses.length) {
        $select.append($("<option>").val("").text("No hay almacenes activos disponibles.").prop("selected", true));
        toastr.warning("Activa un almacén antes de registrar una guía de remisión.");
      }
    }).fail(function (xhr) {
      if (epoch !== guideEpoch) return;
      $select.empty().append($("<option>").val("").text("No se pudieron cargar los almacenes."));
      toastr.error(guideError(xhr, "No se pudieron cargar los almacenes. Verifica tu conexión y permisos."));
    });
  }

  var table = $("#table-remission-guides").DataTable({
    dom: "Bfrtip",
    order: [[0, "DESC"]],
    autoWidth:false,
    buttons:window.appuSalesUI?.exportsFor([1,2,3,4,5,6,7]),
    infoCallback:window.appuSalesUI?.recordCount,
    language: {url:'../../plugins/datatables/Spanish.json',search:'Filtrar resultados',searchPlaceholder:'Texto en la tabla'},
    columnDefs: [
      { targets: [0,1,2,3,5,6], render: $.fn.dataTable.render.text() },
      { targets: 4, render: function(value,type) {
        if (type==='sort' || type==='type') return value;
        const date = /^\d{4}-\d\d-\d\d/.test(value) ? appuSalesUI.dateLabel(value) : value;
        return $.fn.dataTable.render.text().display(date);
      }},
      { targets: 8, orderable:false, searchable:false },
      { targets: 7, render: function (data, type) { return type === "display" ? appuStatusBadge(data) : data; } }
    ]
  });
  table.columns([0]).visible(false);

  function guideActions(guide) {
    const id = Number(guide.id), ui = appuSalesUI;
    if (!Number.isSafeInteger(id) || id<1) return '';
    const group = ui.node('div','summary-actions');
    const open = ui.node('button','btn btn-sm btn-outline-primary js-guide-view','Abrir');
    open.dataset.id = id;
    function command(key,label,tone) {
      const button = ui.node('button','btn btn-sm btn-outline-'+tone,label);
      button.dataset.guideCommand = key;
      return button;
    }
    group.append(open,command('history','Historial','secondary'));
    const extra = [];
    if (appuCan('sales.view')) {
      const flow = ui.node('a','btn btn-sm btn-outline-secondary','Relaciones');
      flow.href = '../../views/ventas/flujo-comercial?type=remission_guide&id='+id;
      extra.push(flow);
    }
    if (appuCan('sales.manage') && guide.source_type==='sales_order' && Number(guide.inventory_posted)===1 && guide.status!=='Anulada' && Number(guide.unbilled_quantity)>0) {
      const bill = ui.node('button','btn btn-sm btn-outline-primary js-guide-invoice','Copiar a factura');
      bill.dataset.id = id;
      extra.push(bill);
    }
    if (appuCan('logistics.manage') && ['Registrada','En transito'].includes(guide.status)) {
      extra.push(command('advance',guide.status==='Registrada'?'Iniciar traslado':'Marcar entregada','primary'));
      extra.push(command('cancel','Anular guía','danger'));
    }
    if (extra.length) group.appendChild(ui.moreActions(guide.number,extra));
    return group.outerHTML;
  }
  let guides = [], filters = {};
  function showGuides() {
    const matches = (value,query) => !query || String(value||'').toLocaleLowerCase('es').includes(query.trim().toLocaleLowerCase('es'));
    const sourceNames = {invoice:'Factura',receipt:'Boleta',sales_order:'Orden de venta'};
    table.clear();
    guides.forEach(function(guide) {
      const date = String(guide.transfer_date||'').slice(0,10);
      if (!matches(guide.number,filters.number) || !matches(guide.destination_address,filters.destination) ||
          (filters.status && guide.status!==filters.status) || (filters.date_from && date<filters.date_from) ||
          (filters.date_to && date>filters.date_to)) return;
      table.rows.add([{
        0:guide.id, 1:guide.number, 2:(sourceNames[guide.source_type]||guide.source_type)+' #'+guide.source_id,
        3:guide.destination_address,4:date,5:guide.transport_mode+(guide.vehicle_plate?' / '+guide.vehicle_plate:''),
        6:guide.warehouse_code || guide.warehouse_name || '-',7:guide.status,8:guideActions(guide)
      }]);
    });
    table.draw();
  }
  $('#guide-filters').on('submit',function(event) {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(this));
    if (data.date_from && data.date_to && data.date_from>data.date_to) return toastr.warning('Revisa las fechas del traslado.');
    filters = data;
    showGuides();
  }).on('reset',function() {
    filters = {};
    table.search('').columns().search('');
    showGuides();
  });
  function loadGuides() {
    var request = ++guideListEpoch;
    $.getJSON("../../modules/logistica/guias.php").done(function (response) {
      if (request !== guideListEpoch) return;
      guides = response.guides || [];
      showGuides();
      var requested = new URLSearchParams(window.location.search).get('record_id');
      if (!window.appuGuideRecordHandled && requested && /^[1-9][0-9]*$/.test(requested)) { window.appuGuideRecordHandled = true; readGuide(Number(requested)); }
    }).fail(function (xhr) {
      if (request !== guideListEpoch) return;
      guides = [];
      table.clear().draw();
      toastr.error(guideError(xhr, "No se pudieron cargar las guías. Verifica tu conexión y permisos."));
    });
  }

  function loadSources() {
    var epoch = guideEpoch;
    $.getJSON("../../modules/logistica/guias.php", { action: "sources" }).done(function (response) {
      if (epoch !== guideEpoch) return;
      var sources = response.sources || [];
      var $series = $('#guide-series').empty().append($('<option>').val('').text('Serie predeterminada'));
      (response.guide_series || []).forEach(function (item) { $('<option>').val(item.series).text(item.series + (/^T[A-Z0-9]{3}$/.test(item.series) ? ' · GRE' : ' · Operativa')).appendTo($series); });
      appuRenderCustomFields($('#guide-custom-fields'), response.custom_fields, response.custom_values, 'guide-custom-');
      var options = [{ id: "", text: sources.length ? "Seleccione factura, boleta u orden confirmada" : "No hay documentos confirmados disponibles para generar una guía." }];
      sources.forEach(function (source) {
        options.push({ id: source.source_type + ":" + source.id, text: source.source_type + " " + source.document_number + " - " + source.customer_name });
      });
      $("#guide-source").empty().select2({ data: options, width: "100%" });
      var params = new URLSearchParams(window.location.search), type = params.get('source_type'), id = Number(params.get('source_id'));
      if (!window.appuGuideSourceHandled && ['sales_order','invoice','receipt'].includes(type) && id > 0) {
        window.appuGuideSourceHandled = true; var key = type + ':' + id;
        if (!$('#guide-source option').filter(function () { return this.value === key; }).length) document.getElementById('guide-source').add(new Option(type+' #'+id,key));
        $('#guide-source').val(key).trigger('change');
      }
    }).fail(function (xhr) {
      if (epoch !== guideEpoch) return;
      $("#guide-source").empty().select2({ data: [{ id: "", text: "No se pudieron cargar los documentos de origen." }], width: "100%" });
      toastr.error(guideError(xhr, "No se pudieron cargar los documentos de origen. Verifica tu conexión y permisos."));
    });
  }

  function resetGuideForm() {
    guideEpoch++; guideSourceEpoch++; guideLoading = false; guideBusy(false);
    var form = $("#remission-guide-form")[0];
    form.reset();
    $guideForm.find('[name=request_key]').val(appuRequestKey());
    $('#guide-warehouse').removeData('pending-warehouse');
    $('#guide-custom-fields').empty();
    appuClearValidation($guideForm); guideState.set('CREATE');
    $("#guide-source").val("").trigger("change");
    $("#remission-guide-form [name='source_type'], #remission-guide-form [name='source_id']").val("");
    $("#guide-items tbody").html('<tr><td colspan="11" class="text-center text-muted">Selecciona un documento de origen.</td></tr>');
    showGuidePanel('CREATE');
    appuMarkSaved();
  }

  function escapeHtml(value) {
    return String(value == null ? "" : value).replace(/[&<>"']/g, function (character) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" }[character];
    });
  }

  function printGuide(guide, details) {
    var popup = window.open("", "_blank", "width=950,height=750");
    if (!popup) { toastr.error("Permite ventanas emergentes para imprimir la guia."); return; }
    var rows = (details || []).map(function (detail) {
      return "<tr><td>" + escapeHtml(detail.item_code) + "</td><td>" + escapeHtml(detail.description) + "</td><td>" + escapeHtml(detail.unit_code) + "</td><td>" + escapeHtml(detail.quantity) + "</td><td>" + escapeHtml(detail.project_code||'-') + "</td><td>" + escapeHtml(detail.cost_center_code||'-') + "</td><td>" + escapeHtml(detail.lot_number||'-') + "</td><td>" + escapeHtml(detail.serial_number||'-') + "</td><td>" + escapeHtml(detail.expiration_date||'-') + "</td></tr>";
    }).join("");
    var html = "<!doctype html><html lang='es'><head><meta charset='utf-8'><title>" + escapeHtml(guide.number) + "</title><style>body{font:13px Arial;margin:35px;color:#222}h1{font-size:22px}h2{font-size:15px;border-bottom:1px solid #777;padding-bottom:5px;margin-top:24px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}.box{border:1px solid #aaa;padding:10px}table{width:100%;border-collapse:collapse;margin-top:10px}th,td{border:1px solid #aaa;padding:7px;text-align:left}th{background:#eee}.notice{background:#fff3cd;border:1px solid #e0b84c;padding:10px;font-weight:bold}</style></head><body>";
    html += "<h1>Guia de Remision " + escapeHtml(guide.number) + "</h1><div class='notice'>Documento operativo. No es una GRE electronica ni se envia a SUNAT.</div>";
    html += "<div class='grid'><div class='box'><b>Origen</b><br>" + escapeHtml(guide.origin_address) + "<br>Ubigeo: " + escapeHtml(guide.origin_ubigeo) + "</div><div class='box'><b>Destino</b><br>" + escapeHtml(guide.destination_address) + "<br>Ubigeo: " + escapeHtml(guide.destination_ubigeo) + "</div></div>";
    html += "<h2>Datos del traslado</h2><div class='grid'><div>Motivo: " + escapeHtml(guide.transfer_reason) + "</div><div>Modalidad: " + escapeHtml(guide.transport_mode) + "</div><div>Almacén: " + escapeHtml(guide.warehouse_code || guide.warehouse_name || "-") + "</div><div>Fecha: " + escapeHtml(guide.transfer_date) + "</div><div>Estado: " + escapeHtml(guide.status) + "</div><div>Remitente: " + escapeHtml(guide.sender_name) + "</div><div>Destinatario: " + escapeHtml(guide.recipient_name) + "</div><div>Vehiculo: " + escapeHtml(guide.vehicle_plate || "-") + "</div><div>Conductor: " + escapeHtml(guide.driver_name || "-") + "</div></div>";
    html += "<h2>Bienes trasladados</h2><table><thead><tr><th>Código</th><th>Descripción</th><th>Unidad</th><th>Cantidad</th><th>Proyecto</th><th>Centro costo</th><th>Lote</th><th>Serie</th><th>Vencimiento</th></tr></thead><tbody>" + rows + "</tbody></table><p>Origen del documento: " + escapeHtml(guide.source_type) + " #" + escapeHtml(guide.source_id) + "</p><script>window.onload=function(){window.print()}<\/script></body></html>";
    popup.document.open(); popup.document.write(html); popup.document.close();
  }

  function readGuide(id) {
    var request = ++guideViewEpoch, panel = document.getElementById('guide-preview-panel');
    panel.setAttribute('aria-busy', 'true');
    if (!guidePreview) {
      $('#guide-preview-header').text('Cargando entrega…');
      $('#guide-preview-lines').empty();
    }
    $('#guide-preview-print').prop('disabled', true);
    showGuidePanel('VIEW');

    function failed(xhr) {
      var message = guideError(xhr, 'No se pudo consultar la entrega.');
      if (guidePreview) toastr.error(message);
      else $('#guide-preview-header').text(message);
    }

    $.getJSON('../../modules/logistica/guias.php', { action: 'detail', guide_id: id }).done(function (data) {
      if (request !== guideViewEpoch) return;
      if (String(data.guide?.id) !== String(id) || !Array.isArray(data.details)) return failed({});
      guidePreview = data;
      panel.dataset.recordId = String(data.guide.id);
      var guide = data.guide, $header = $('#guide-preview-header').empty();
      $('#guide-preview-lines').empty();
      [['Número', guide.number], ['Documento origen', guide.source_number], ['Estado', guide.status], ['Fecha de traslado', guide.transfer_date], ['Destinatario', guide.recipient_name], ['Destino', guide.destination_address], ['Inventario', Number(guide.inventory_posted) ? (guide.status === 'Anulada' ? 'Salida física revertida' : 'Salida física registrada') : 'Sin otra salida física']].forEach(function (entry) {
        const line=document.createElement('p');
        line.className='mb-1';
        const label=document.createElement('strong');
        label.textContent=entry[0]+': ';
        line.append(label,entry[1] || '');
        $header[0].appendChild(line);
      });
      (data.details || []).forEach(function (line) { var $row = $('<tr>').appendTo($('#guide-preview-lines')); [line.item_code,line.description,line.unit_code,line.quantity,line.project_code||'-',line.cost_center_code||'-',line.lot_number||'-',line.serial_number||'-',line.expiration_date||'-'].forEach(function (value) { $('<td>').text(value).appendTo($row); }); });
    }).fail(function (xhr) {
      if (request === guideViewEpoch) failed(xhr);
    }).always(function () {
      if (request !== guideViewEpoch) return;
      panel.setAttribute('aria-busy', 'false');
      $('#guide-preview-print').prop('disabled', !guidePreview);
    });
  }

  $('#guide-preview-panel [data-record-navigation]').on('appu:record-navigate', function (event) {
    event.preventDefault();
    if (!guideSaving) readGuide(event.originalEvent.detail);
  });

  $("#btn-new-remission-guide, #guide-reset").on("click", function () {
    if (guideSaving || !appuCan('logistics.manage')) return;
    if (this.id === 'btn-new-remission-guide') guideListTrigger = this;
    appuConfirmDiscard(function () {
      guideViewEpoch++;
      resetGuideForm();
      loadSources();
      loadGuideWarehouses();
    });
  });

  $("#guide-source").on("change", function () {
    var sourceEpoch = ++guideSourceEpoch, epoch = guideEpoch;
    var $select = $(this), value = $select.val() || '';
    var parts = value.split(":");
    var $type = $guideForm.find('[name=source_type]'), $id = $guideForm.find('[name=source_id]');
    var previous = $id.val() ? $type.val() + ':' + $id.val() : '';
    if (parts.length !== 2) {
      $guideForm.find('[name=source_type],[name=source_id],[name=recipient_name],[name=recipient_ruc],[name=recipient_address],[name=destination_address]').val('');
      $('#guide-items tbody').empty();
      guideLoading = false;
      $guideForm.find('[type=submit]').prop('disabled', false);
      return;
    }
    function showLookupFailure(xhr) {
      if (epoch !== guideEpoch || sourceEpoch !== guideSourceEpoch) return;
      $select.val(previous).trigger('change.select2');
      appuShowValidation($guideForm, { message: guideError(xhr, 'No se pudo cargar el origen. Vuelve a intentarlo.') });
    }
    guideLoading = true; $guideForm.find('[type=submit]').prop('disabled', true);
    $.getJSON("../../modules/logistica/guias.php", { action: "source", source_type: parts[0], source_id: parts[1] }).done(function (response) {
      if (epoch !== guideEpoch || sourceEpoch !== guideSourceEpoch) return;
      var source = response?.source;
      if (!source || !Array.isArray(response.details)) { showLookupFailure({}); return; }
      appuClearValidation($guideForm);
      $type.val(parts[0]); $id.val(parts[1]);
      $("#remission-guide-form [name='recipient_name']").val(source.customer_name || "");
      $("#remission-guide-form [name='recipient_ruc']").val(source.ruc || "");
      $("#remission-guide-form [name='recipient_address']").val(source.shipping_address || source.address || "");
      $("#remission-guide-form [name='destination_address']").val(source.shipping_address || source.address || "");
      $("#guide-warehouse").data("pending-warehouse", source.warehouse_id || 1).val(source.warehouse_id || 1);
      var $body = $("#guide-items tbody").empty();
      (response.details || []).forEach(function (detail) {
        var pending = Number(detail.pending_quantity || 0);
        var $row = $("<tr>").appendTo($body);
        $("<td>").text(detail.item_code || "").appendTo($row);
        $("<td>").text(detail.description || "").appendTo($row);
        $("<td class='text-right'>").text(detail.ordered_quantity || detail.quantity || 0).appendTo($row);
        $("<td class='text-right'>").text(detail.delivered_quantity || 0).appendTo($row);
        $("<td class='text-right font-weight-bold'>").text(pending).appendTo($row);
        var $cell = $("<td>").appendTo($row);
        $("<input>").attr({ type: "number", min: 0, max: pending, step: parts[0] === 'sales_order' ? '1' : '0.001', "data-source-detail-id": detail.source_detail_id, 'data-field-path': 'lines[' + detail.source_detail_id + '].quantity', 'aria-label': 'Cantidad a entregar', class: "form-control form-control-sm js-guide-quantity" }).val(0).prop("disabled", pending <= 0).appendTo($cell);
        $("<input>").attr({maxlength:50,class:"form-control form-control-sm js-guide-project"}).val(detail.project_code||"").appendTo($("<td>").appendTo($row));
        $("<input>").attr({maxlength:50,class:"form-control form-control-sm js-guide-cost-center"}).val(detail.cost_center_code||"").appendTo($("<td>").appendTo($row));
        $("<input>").attr({maxlength:80,class:"form-control form-control-sm js-guide-lot"}).val(detail.lot_number||"").appendTo($("<td>").appendTo($row));
        $("<input>").attr({maxlength:100,class:"form-control form-control-sm js-guide-serial"}).val(detail.serial_number||"").appendTo($("<td>").appendTo($row));
        $("<input>").attr({type:"date",class:"form-control form-control-sm js-guide-expiration"}).val(detail.expiration_date||"").appendTo($("<td>").appendTo($row));
      });
      if (!(response.details || []).length) $body.html('<tr><td colspan="11" class="text-center text-muted">No hay productos disponibles.</td></tr>');
    }).fail(showLookupFailure).always(function () { if (epoch === guideEpoch && sourceEpoch === guideSourceEpoch) { guideLoading = false; $guideForm.find('[type=submit]').prop('disabled', false); } });
  });

  $("#remission-guide-form").on("submit", function (event) {
    event.preventDefault();
    if (guideSaving || guideLoading || guideState.get() !== 'CREATE' || !appuCan('logistics.manage')) return;
    var items = [];
    $(".js-guide-quantity:not(:disabled)").each(function () {
      var quantity = Number($(this).val() || 0);
      if (quantity !== 0 || String(this.value).trim() === '') { var $row=$(this).closest('tr'); items.push({ source_detail_id: Number($(this).data("source-detail-id")), quantity: this.value, project_code:$row.find('.js-guide-project').val(), cost_center_code:$row.find('.js-guide-cost-center').val(), lot_number:$row.find('.js-guide-lot').val(), serial_number:$row.find('.js-guide-serial').val(), expiration_date:$row.find('.js-guide-expiration').val() }); }
    });
    var data = $(this).serializeArray();
    data.push({ name: "items", value: JSON.stringify(items) });
    appuClearValidation($guideForm); guideBusy(true);
    $.ajax({ url: "../../modules/logistica/guias.php", method: "POST", dataType: "json", data: data })
      .done(function (response) {
        if (response?.error || !/^[1-9]\d*$/.test(String(response?.guide_id))) {
          guideBusy(false);
          appuShowValidation($guideForm, { message: 'No se pudo confirmar la entrega. Reintenta con los mismos datos.' });
          return;
        }
        toastr.success(response.message || "Guia registrada.");
        guideBusy(false);
        guideEpoch++;
        guideSourceEpoch++;
        appuMarkSaved();
        readGuide(response.guide_id);
        loadGuides();
      }).fail(function (xhr) {
        guideBusy(false); appuShowRequestError($guideForm, xhr, 'No se pudo confirmar la entrega. Reintenta con los mismos datos.');
      });
  });

  function changeGuideStatus(key,row) {
      if (!appuCan('logistics.manage') || !['Registrada','En transito'].includes(row[7])) return;
      if (key === "cancel") {
        if (!window.confirm("¿Anular esta guía? Sus cantidades volverán a estar pendientes.")) return;
        var cancellationReason = window.prompt("Motivo de anulación de la guía (obligatorio):", "");
        if (cancellationReason === null || cancellationReason.trim().length < 5) { toastr.warning("Indica un motivo de al menos 5 caracteres."); return; }
        $.ajax({ url: "../../modules/logistica/guias.php", method: "POST", dataType: "json", data: { action: "cancel", guide_id: row[0], cancellation_reason: cancellationReason.trim() } })
          .done(function (response) { toastr.success(response.message); loadGuides(); })
          .fail(function (xhr) { toastr.error(guideError(xhr, "No se pudo anular la guía.")); });
        return;
      }
      if (key !== "advance") return;
      var nextStatus = row[7] === "Registrada" ? "En transito" : "Entregada";
      if (!window.confirm('¿Cambiar el estado de la guía '+row[1]+' a '+nextStatus+'?')) return;
      $.ajax({ url: "../../modules/logistica/guias.php", method: "POST", dataType: "json", data: { action: "advance" , guide_id: row[0], status: nextStatus } })
        .done(function (response) { toastr.success(response.message); loadGuides(); })
        .fail(function (xhr) { toastr.error(guideError(xhr, "No se pudo actualizar la guía.")); });
  }
  $('#table-remission-guides').on('click','[data-guide-command]',function() {
    const row = table.row(this.closest('tr')).data();
    if (!row) return;
    if (this.dataset.guideCommand === 'history') return mostrarHistorialEstados('remission_guide',row[0]);
    changeGuideStatus(this.dataset.guideCommand,row);
  });
  $("#table-remission-guides").contextMenu({
    selector: "tbody tr",
    callback: function (key) {
      var row = table.row(this).data();
      if (!row) return;
      if (key === "history") {
        mostrarHistorialEstados("remission_guide", row[0]);
        return;
      }
      if (key === "view") {
        $.getJSON("../../modules/logistica/guias.php", { action: "detail", guide_id: row[0] }).done(function (response) { printGuide(response.guide, response.details); });
        return;
      }
      changeGuideStatus(key,row);
    },
    items: {
      history: { name: "Ver historial", icon: "paste" },
      view: { name: "Ver / imprimir guia", icon: "edit" },
      advance: { name: "Avanzar estado", icon: "paste", visible: function () { var row = table.row(this).data(); return appuCan("logistics.manage") && row && row[7] !== "Entregada" && row[7] !== "Anulada"; } },
      cancel: { name: "Anular guia", icon: "delete", visible: function () { var row = table.row(this).data(); return appuCan("logistics.manage") && row && (row[7] === "Registrada" || row[7] === "En transito"); } },
      quit: { name: "Cerrar", icon: "quit" }
    }
  });

  loadGuides();
  $(document).on('appu:delivery-billed', loadGuides);
  $(document).on('click', '.js-guide-view', function () {
    guideListTrigger = this;
    readGuide(Number($(this).data('id')));
  });
  $('#guide-preview-print').on('click', function () { if (guidePreview && !$('#guide-preview-panel').is('[aria-busy=true]')) printGuide(guidePreview.guide, guidePreview.details); });
  $guideForm.on('input change', 'input,select', function (event) { if (!event.isTrigger && guideState.get() === 'CREATE') appuMarkDirty(); });
  $('.js-guide-back').on('click', function () {
    if (guideSaving) return;
    appuConfirmDiscard(function () {
      guideEpoch++;
      guideSourceEpoch++;
      guideViewEpoch++;
      guidePreview = null;
      $('#guide-preview-panel').removeAttr('data-record-id').attr('aria-busy', 'false');
      showGuidePanel('LIST');
    });
  });
  if (new URLSearchParams(window.location.search).get('source_id')) $('#btn-new-remission-guide').trigger('click');
});
