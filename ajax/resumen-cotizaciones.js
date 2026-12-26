document.title = 'Resumen de ofertas de venta - APPU';
const offersUI = window.appuSalesUI;
const offerFields = document.querySelector('.sales-filters');
const offerError = document.querySelector('.summary-scope');
let offerRequest = 0;
const converting = new Set();

var tbl_cotizaciones = $('#table-cotizaciones').DataTable({
  columnDefs: [
    {targets:0,visible:false},
    {targets:[0,1,3],render:$.fn.dataTable.render.text()},
    {targets:1,className:'summary-number'},
    {targets:2,className:'summary-date',render:function(value,type) {
      if (type==='sort' || type==='type') return String(value).split('/').reverse().join('');
      return $.fn.dataTable.render.text().display(value);
    }},
    {targets:4,className:'summary-total',render:function(value,type,row) {
      if (type==='sort' || type==='type') return Number(value);
      const formatted = row.currency ? appuSalesUI.amount(value,row.currency) : value;
      return $.fn.dataTable.render.text().display(formatted);
    }},
    {targets:5,render:function(value,type) {return type==='display' ? appuStatusBadge(value) : value;}},
    {targets:6,searchable:false,orderable:false}
  ],
  dom:'Bfrtip',autoWidth:false,order:[[0,'desc']],
  buttons:window.appuSalesUI?.exportsFor([1,2,3,4,5]),
  infoCallback:window.appuSalesUI?.recordCount,
  language:{url:'../../plugins/datatables/Spanish.json',search:'Filtrar resultados',searchPlaceholder:'Texto en la tabla'}
});

function accionesCotizacion(row) {
  const id = Number(row.CODIGOID);
  if (!Number.isSafeInteger(id) || id < 1) return '';
  const group = offersUI.node('div','btn-group summary-actions');
  const open = offersUI.node('a','btn btn-sm btn-outline-primary','Abrir');
  open.href = 'registro-cotizacion?record_id=' + id;
  const history = offersUI.node('button','btn btn-sm btn-outline-secondary js-quotation-history','Historial');
  history.dataset.id = id;
  group.append(open,history);
  if (appuCan('sales.manage') && Number(row.ESTADO)===1 && !row.LINKED) {
    const copy = offersUI.node('button','btn btn-sm btn-outline-success js-copy-quotation-order','Copiar a orden');
    const cancel = offersUI.node('button','btn btn-sm btn-outline-danger js-quotation-cancel','Anular oferta');
    copy.dataset.id = cancel.dataset.id = id;
    group.appendChild(offersUI.moreActions(row.CODIGO,[copy,cancel]));
  }
  return group.outerHTML;
}

function loadOffers() {
  const field = name => offerFields.querySelector('[name="cotizacion_'+name+'"]').value.trim();
  const from = field('fecinic'), to = field('fecfin');
  if (from && to && from>to) return toastr.warning('La fecha inicial no puede ser posterior a la final.');
  const current = ++offerRequest;
  offerError.textContent = 'Consultando ofertas…';
  $('#btn-buscar').prop('disabled',true);
  $.post('../../modules/cotizaciones/filtrar-cotizaciones.php',{
    cotiz_nroo:field('numero'),cotiz_client:field('cliente'),cotiz_estado:field('estado'),cotiz_fini:from,cotiz_ffin:to
  },undefined,'json').done(function(rows) {
    if (current!==offerRequest) return;
    const data = rows.map(row=>({
      0:Number(row.CODIGOID),1:row.CODIGO,2:row.FECREG,3:row.CLIENTNAME,4:row.TOTAL_NET,
      5:Number(row.ESTADO)===1?'Vigente':'Anulada',6:accionesCotizacion(row),currency:row.CURRENCY,linked:row.LINKED
    }));
    tbl_cotizaciones.clear().rows.add(data).draw();
    offerError.textContent = '';
  }).fail(function(xhr) {
    if (current===offerRequest) offerError.textContent = xhr.responseJSON?.message || 'No se pudo consultar las ofertas. Intenta de nuevo.';
  }).always(function() {
    if (current===offerRequest) $('#btn-buscar').prop('disabled',false);
  });
}
$('#btn-buscar').on('click',loadOffers);
$('.sales-filters input').on('keydown',function(e) {
  if (e.key==='Enter') {e.preventDefault();loadOffers();}
});
$('#btn-reset').on('click',function(){
  offerFields.querySelectorAll('input,select').forEach(field=>{field.value='';});
  $('[name=cotizacion_estado]').trigger('change.select2');
  tbl_cotizaciones.search('').columns().search('');
  loadOffers();
});
$('input[name="cotizacion_numero"]').autocomplete({
    source: function(request, response) {
      $.getJSON("../../modules/cotizaciones/obtener-cotizaciones.php", { orden_cotizacion: $('input[name="cotizacion_numero"]').val() }, response);
    },
    select: function (event, ui) {
      $(this).val(ui.item.label);
    }
});

$('input[name="cotizacion_cliente"]').autocomplete({
    source: function(request, response) {
      $.getJSON("../../modules/clientes/obtener-clientes.php", {
        cotiz_nomcliente: $('input[name="cotizacion_cliente"]').val()
      }, response);
    },
    select: function (event, ui) {
      $(this).val(ui.item.label);
    }
});

function copiarCotizacionAOrden(quotationId) {
  if (!appuCan("sales.manage")) return toastr.error("No tienes permiso para crear órdenes de venta.");
  if (converting.has(quotationId)) return;
  converting.add(quotationId);
  $.ajax({
    url: "../../modules/ventas/ordenes.php",
    method: "POST",
    dataType: "json",
    data: { action: "convert_from_quotation", quotation_id: quotationId }
  }).done(function (response) {
    toastr.success(response.message || "Orden de venta creada desde la cotización.");
    location.href = "../../views/ventas/resumen-ordenes-venta?record_id=" + Number(response.order_id);
  }).fail(function (xhr) {
    var response = xhr && xhr.responseJSON || {};
    toastr.error(response.message || response.error || "No se pudo copiar la cotización a una orden de venta.");
  }).always(()=>converting.delete(quotationId));
}


function offerCommand(action,id) {
  const row = tbl_cotizaciones.rows().data().toArray().find(item=>Number(item[0])===id);
  if (!row) return;
  if (action==='edit') {location.href='registro-cotizacion?record_id='+id;return;}
  if (action==='history') return mostrarHistorialEstados('quotation',id);
  if (!appuCan('sales.manage') || row[5]!=='Vigente' || row.linked) return;
  const cancel = action==='delete';
  if (!cancel && action!=='sales_order') return;
  const label = cancel?'Anular oferta':'Copiar a orden';
  const dialog = {titleText:label+' · '+row[1],type:'warning',showCancelButton:true,confirmButtonText:label,cancelButtonText:'Volver'};
  if (cancel) {
    dialog.input='textarea';
    dialog.inputPlaceholder='Motivo obligatorio (mínimo 5 caracteres)';
    dialog.inputValidator=value=>String(value||'').trim().length<5?'Indica el motivo de la anulación.':undefined;
  } else dialog.text='Se creará una orden de venta con los artículos y condiciones de la oferta.';
  Swal.fire(dialog).then(function(result) {
    if (!result.value) return;
    if (!cancel) return copiarCotizacionAOrden(id);
    $.post('../../modules/cotizaciones/anular-cotizacion.php',{ID_COTIZ:id,reason:result.value.trim()})
      .done(function(response) {
        if (String(response).trim()!=='1') return toastr.error('No se confirmó la anulación.');
        toastr.success('Oferta anulada.');
        loadOffers();
      }).fail(xhr=>toastr.error(xhr.responseJSON?.message || 'No se pudo anular la oferta.'));
  });
}
$('#table-cotizaciones').on('click','.js-quotation-history,.js-quotation-cancel,.js-copy-quotation-order',function() {
  const action = this.classList.contains('js-quotation-history')?'history':this.classList.contains('js-quotation-cancel')?'delete':'sales_order';
  offerCommand(action,Number(this.dataset.id));
});
$("#table-cotizaciones").contextMenu({
  selector:'tbody tr',
  callback:function(key) {
    const row=tbl_cotizaciones.row(this).data();
    if (row) offerCommand(key,Number(row[0]));
  },
  items:{
    edit:{name:'Abrir',icon:'edit'},
    history:{name:'Historial',icon:'paste'},
    sales_order:{name:'Copiar a orden de venta',icon:'paste',visible:function(){const row=tbl_cotizaciones.row(this).data();return appuCan('sales.manage') && row && row[5]==='Vigente' && !row.linked;}},
    delete:{name:'Anular oferta',icon:'delete',visible:function(){const row=tbl_cotizaciones.row(this).data();return appuCan('sales.manage') && row && row[5]==='Vigente' && !row.linked;}},
    quit:{name:'Cerrar',icon:'quit'}
  }
});
loadOffers();
