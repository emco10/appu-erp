$(function(){
 "use strict";$("#m_transferencias").addClass("active");var catalog={warehouses:[],products:[],lots:[]};
 const endpoint = '../../modules/inventory/transfers.php';
 const form = document.getElementById('transfer-form');
 const view = document.getElementById('transfer-view');
 let reading = false, current = null;

 function openTransfer(id) {
  if (reading || $(form).data('submitting')) return;
  const dirty = window.appuFormDirty;
  appuConfirmDiscard(function () {
   if (dirty) appuMarkDirty();
   reading = true;
   form.inert = true;
   form.setAttribute('aria-busy', 'true');
   $('#transfer-new').prop('disabled', true);
   $.getJSON(endpoint, {action:'detail', id}).done(function (response) {
    const transfer = response.transfer;
    if (String(transfer?.id) !== String(id) || !Array.isArray(response.lines)) {
     toastr.error('La transferencia solicitada no está disponible.');
     return;
    }
    const body = document.getElementById('transfer-view-lines');
    body.replaceChildren();
    response.lines.forEach(function (line) {
     const row = body.insertRow();
     [line.code, line.name, line.origin, line.destination, line.lot_number, line.quantity, line.unit_cost, line.inventory_value].forEach(value => {
      row.insertCell().textContent = value ?? '—';
     });
    });
    $('#transfer-view-title').text('Transferencia ' + transfer.number);
    $('#transfer-view-status').text(transfer.status);
    $('#transfer-view-date').text(transfer.transfer_date);
    $('#transfer-view-document-date').text(transfer.document_date || transfer.transfer_date);
    $('#transfer-view-comments').text(transfer.comments || '—');
    current = String(transfer.id);
    form.dataset.recordId = current;
    form.hidden = true;
    view.hidden = false;
    appuMarkSaved();
   }).fail(function (xhr) {
    toastr.error(xhr.responseJSON?.error || 'No se pudo consultar la transferencia. Reintenta.');
   }).always(function () {
    reading = false;
    form.inert = false;
    form.setAttribute('aria-busy', 'false');
    $('#transfer-new').prop('disabled', false);
   });
  });
 }
 $('[data-record-navigation="stock_transfer"]').on('appu:record-navigate', function (event) {
  event.preventDefault();
  openTransfer(event.originalEvent.detail);
 });
 $('#transfer-table').on('click', '.js-transfer-view', function () { openTransfer($(this).data('id')); });
 $('#transfer-new').on('click', function () {
  if (reading || $(form).data('submitting')) return;
  appuConfirmDiscard(function () {
   current = null;
   delete form.dataset.recordId;
   view.hidden = true;
   form.hidden = false;
   form.reset();
   $('#transfer-view-title').text('Nueva transferencia');
   $('#transfer-view-status').text('Crear');
   $('#transfer-lines tbody').empty();
   addLine();
  });
 });
 $(form).on('input change', ':input:not([type=hidden])', function (event) {
  if (!event.isTrigger && !form.hidden) appuMarkDirty();
 });
 function esc(v){return appuEscapeHtml(String(v==null?"":v));}
 function options(rows,label){return '<option value="">Seleccione</option>'+rows.map(function(row){return '<option value="'+row.id+'">'+esc(label(row))+'</option>';}).join("");}
 function warehouseOptions(){return options(catalog.warehouses,function(row){return row.code+" - "+row.name;});}
 function productOptions(){return options(catalog.products,function(row){return row.code+" - "+row.name;});}
 function refreshSummary(){var rows=$("#transfer-lines tbody tr");var quantity=0;rows.each(function(){quantity+=Number($(this).find(".js-quantity").val()||0);});$("#transfer-summary").text(rows.length+" línea(s) · "+quantity.toFixed(3)+" unidades");}
 function refreshLots($row){var product=Number($row.find(".js-product").val()||0),warehouse=Number($row.find(".js-from").val()||0),$lot=$row.find(".js-lot").empty().append('<option value="">Sin lote / no aplica</option>'),available=0;catalog.lots.filter(function(lot){return Number(lot.product_id)===product&&Number(lot.warehouse_id)===warehouse&&Number(lot.quantity)-Number(lot.reserved_quantity)>0;}).forEach(function(lot){var free=Number(lot.quantity)-Number(lot.reserved_quantity);available+=free;$('<option>').val(lot.id).text(lot.lot_number+' · disponible '+free+(lot.expiration_date?' · vence '+lot.expiration_date:'')).appendTo($lot);});if(!available){var stock=catalog.stocks||[];var found=stock.find(function(row){return Number(row.product_id)===product&&Number(row.warehouse_id)===warehouse;});available=found?Number(found.quantity)-Number(found.reserved_quantity):0;}$row.find(".js-available").text(available.toFixed(3));}
 function addLine(values){values=values||{};var html='<tr><td><select class="form-control js-product" required>'+productOptions()+'</select></td><td><select class="form-control js-from" required>'+warehouseOptions()+'</select></td><td><select class="form-control js-to" required>'+warehouseOptions()+'</select></td><td><select class="form-control js-lot"><option value="">Sin lote / no aplica</option></select></td><td class="text-right js-available">0.000</td><td><input type="number" class="form-control js-quantity" min="0.001" step="0.001" required></td><td><button type="button" class="btn btn-sm btn-outline-danger js-remove"><i class="fas fa-times"></i></button></td></tr>';var $row=$(html).appendTo("#transfer-lines tbody");$row.find(".js-product").val(values.product_id||"");$row.find(".js-from").val(values.from_warehouse_id||$("#transfer-default-from").val()||"");$row.find(".js-to").val(values.to_warehouse_id||$("#transfer-default-to").val()||"");$row.find(".js-quantity").val(values.quantity||"");refreshLots($row);refreshSummary();}
 function renderTransfers(rows){var $body=$("#transfer-table tbody").empty();(rows||[]).forEach(function(row){var $actions=$("<td class='text-right'>");$("<button type='button' class='btn btn-sm btn-outline-secondary js-transfer-view mr-1'>Abrir</button>").data("id",row.transfer_id).appendTo($actions);if(appuCan("inventory.manage")&&row.status!=="Anulada")$("<button type='button' class='btn btn-sm btn-outline-danger js-cancel'>Anular</button>").data("id",row.transfer_id).appendTo($actions);$("<tr>").append($("<td>").text(row.number)).append($("<td>").text(row.transfer_date)).append($("<td>").text(row.document_date||row.transfer_date)).append($("<td>").text(row.from_warehouse+" → "+row.to_warehouse)).append($("<td class='text-right'>").text(row.line_count)).append($("<td class='text-right'>").text(Number(row.total_quantity||0).toFixed(3))).append($("<td>").text(row.status)).append($actions).appendTo($body);});}
 function load(){return $.getJSON("../../modules/inventory/transfers.php").done(function(response){catalog=response;var wh=warehouseOptions();$("#transfer-default-from,#transfer-default-to").html(wh);renderTransfers(response.transfers);if(!$("#transfer-lines tbody tr").length)addLine();}).fail(function(xhr){toastr.error((xhr.responseJSON||{}).error||"No se pudieron cargar las transferencias.");});}
 $("#transfer-add-line").on("click",function(){addLine();});$("#transfer-lines").on("change",".js-product,.js-from",function(){refreshLots($(this).closest("tr"));}).on("input",".js-quantity",refreshSummary).on("click",".js-remove",function(){if($("#transfer-lines tbody tr").length>1){$(this).closest("tr").remove();appuMarkDirty();}refreshSummary();});
 $("#transfer-default-from").on("change",function(){var value=this.value;$("#transfer-lines .js-from").each(function(){if(!this.value)$(this).val(value).trigger("change");});});$("#transfer-default-to").on("change",function(){var value=this.value;$("#transfer-lines .js-to").each(function(){if(!this.value)$(this).val(value);});});
 $("#transfer-form").on("submit",function(event){event.preventDefault();if(reading||form.hidden||!appuCan("inventory.manage"))return;var lines=[];$("#transfer-lines tbody tr").each(function(){var $row=$(this);lines.push({product_id:$row.find(".js-product").val(),from_warehouse_id:$row.find(".js-from").val(),to_warehouse_id:$row.find(".js-to").val(),lot_id:$row.find(".js-lot").val(),quantity:$row.find(".js-quantity").val()});});$("#transfer-lines-json").val(JSON.stringify(lines));var $form=$(this);if($form.data("submitting"))return;const payload=$form.serialize();let savedId=null;form.inert=true;$form.attr("aria-busy","true").data("submitting",true);$.post(endpoint,payload).done(function(response){savedId=response.transfer_id;toastr.success(response.message+" "+response.reference);appuMarkSaved();form.reset();form.hidden=true;$("#transfer-lines tbody").empty();$("#transfer-view-title").text("Transferencia "+response.reference);$("#transfer-view-status").text("Registrada");load();}).fail(function(xhr){toastr.error((xhr.responseJSON||{}).error||"No se pudo registrar la transferencia.");}).always(function(){form.inert=false;$form.attr("aria-busy","false").data("submitting",false);if(savedId)openTransfer(savedId);});});
 $("#transfer-table").on("click",".js-cancel",function(){var id=$(this).data("id");if(!confirm("¿Anular la transferencia completa y revertir todas sus líneas?"))return;var reason=prompt("Motivo de anulación (mínimo 5 caracteres):","");if(reason===null||reason.trim().length<5){toastr.warning("Indica un motivo válido.");return;}$.post("../../modules/inventory/transfers.php",{action:"cancel",transfer_id:id,cancellation_reason:reason.trim()}).done(function(response){toastr.success(response.message);load();if(current===String(id))openTransfer(id);}).fail(function(xhr){toastr.error((xhr.responseJSON||{}).error||"No se pudo anular.");});});
 if(!appuCan("inventory.manage"))form.hidden=true;
 load();
 const requested=new URLSearchParams(location.search).get("record_id");
 if(/^[1-9]\d*$/.test(requested||""))openTransfer(requested);
});
