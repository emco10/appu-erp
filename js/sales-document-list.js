(function(global,$){
  'use strict';
  global.appuSalesDocumentList=function(options){
    var $table=$(options.table),epoch=0,records=[],pending=new Set(),canManage=appuCan('sales.manage');
    $(options.menu+','+options.parent).addClass('active');$(options.parent).parent().addClass('menu-open');$(document).prop('title',options.title+' - APPU');
    if(!canManage)$('.content a[href="'+options.route+'"]').hide();
    var $notice=$('<div role="status" class="text-muted mb-2 sales-list-loading d-none">Cargando documentos…</div>');$table.before($notice);
    var $error=$('<div role="alert" class="alert alert-danger d-none sales-list-error">');$table.before($error);
    var text=$.fn.dataTable.render.text();
    function state(row){return Number(row.STATUS_ID)||({Vigente:1,Anulado:2,'Pendiente de Pago':3,Cancelado:4})[row.STATUS]||0;}
    function actions(row){
      var $actions=$('<div>').addClass(options.compactActions?'appu-credit-note-actions':'d-flex flex-wrap').css('gap','.25rem');
      $('<a class="btn btn-sm btn-outline-primary">').attr('href',options.route+'?record_id='+encodeURIComponent(row.ID)).text('Abrir').appendTo($actions);
      $('<button type="button" class="btn btn-sm btn-outline-secondary" data-sales-history>').attr('data-sales-history',row.ID).text('Historial').appendTo($actions);
      if(canManage&&[1,3].includes(state(row))){
        var $target=$actions;
        if(options.compactActions){var $details=$('<details class="appu-credit-note-more">').appendTo($actions);$('<summary class="btn btn-sm btn-outline-secondary">').text('Más').appendTo($details);$target=$('<div class="appu-credit-note-menu">').appendTo($details);}
        [[2,'Anular'],[4,'Cancelar'],[state(row)===1?3:1,state(row)===1?'Pendiente de pago':'Vigente']].forEach(function(action){$('<button type="button" class="btn btn-sm">').addClass(action[0]===2||action[0]===4?'btn-outline-danger':'btn-outline-secondary').attr('data-sales-status',action[0]).attr('data-document-id',row.ID).prop('disabled',pending.has(Number(row.ID))).text(action[1]).appendTo($target);});
      }
      return options.compactActions?$actions.prop('outerHTML'):$actions.html();
    }
    var columns=[{data:'ID',visible:false},{data:'SERIES_NUMBER',render:text},{data:'DATE',render:function(value,type){if(options.type==='CREDIT_NOTE'&&(type==='sort'||type==='type')){var parts=String(value||'').split('/');return parts.length===3?parts[2]+parts[1]+parts[0]:'';}return text.display(value);}},{data:'CUSTOMER',render:text},{data:'TOTAL_NET',render:text},{data:'STATUS',render:function(value,type,row){if(type!=='display')return value;if(options.type==='CREDIT_NOTE' && value==='Vigente' && row.SUNAT_STATE==='accepted')return $('<span class="badge badge-light text-success appu-fiscal-accepted border">').text(value).prop('outerHTML');return appuStatusBadge(value);}}];
    if(options.type==='CREDIT_NOTE') columns.push({data:'SUNAT_LABEL',defaultContent:'No disponible',render:function(value,type,row){if(type!=='display')return value;var tone={accepted:'success',observed:'warning',rejected:'danger',voided:'secondary'}[row.SUNAT_STATE]||'secondary';return $('<span class="badge">').addClass('badge-'+tone).toggleClass('appu-sunat-accepted',tone==='success').text(value||'No disponible').prop('outerHTML');}});
    columns.push({data:'SELLER_NAME',defaultContent:'',render:text},{data:null,orderable:false,searchable:false,render:function(_value,type,row){return type==='display'?actions(row):'';}});
    var exportColumns=options.type==='CREDIT_NOTE'?[1,2,3,4,5,6,7]:[1,2,3,4,5,6];
    var dt=$table.DataTable({data:[],columns:columns,order:[[0,'desc']],dom:'Bfrtip',buttons:[{extend:'pdf',text:'Descargar PDF',exportOptions:{columns:exportColumns}},{extend:'csv',text:'Descargar CSV',exportOptions:{columns:exportColumns}},{extend:'excel',text:'Descargar Excel',exportOptions:{columns:exportColumns}},{extend:'print',text:'Imprimir',exportOptions:{columns:exportColumns}}],language:{url:'../../plugins/datatables/Spanish.json'}});
    function error(xhr,fallback){var response=xhr.responseJSON||{};return response.message||response.error||fallback;}
    function load(initial){var current=++epoch,from=$('[name=factura_fecini]').val(),to=$('[name=factura_fecfin]').val();if(from&&to&&from>to){toastr.warning('La fecha inicial no puede ser posterior a la final.');return;}$notice.removeClass('d-none');$error.addClass('d-none').empty();$table.attr('aria-busy','true');$('#btn-buscar').prop('disabled',true);
      $.ajax({url:'../../modules/facturacion/filtrar-doc.php',type:'POST',dataType:'json',data:{TIPO_DOC:options.type,defaultLoad:initial?1:0,fact_nroo:$('[name=factura_numero]').val()||'',fact_client:$('[name=factura_cliente]').val()||'',fact_fini:from||'',fact_ffin:to||'',fact_estado:$('[name=factura_estado]').val()||''}}).done(function(data){if(current!==epoch)return;records=Array.isArray(data)?data:[];dt.clear().rows.add(records).draw();}).fail(function(xhr){if(current!==epoch)return;$error.text(error(xhr,'No se pudo consultar el listado. Puedes reintentar.')).removeClass('d-none');}).always(function(){if(current===epoch){$notice.addClass('d-none');$table.attr('aria-busy','false');$('#btn-buscar').prop('disabled',false);}});
    }
    function change(id,newStatus){var row=records.find(function(item){return Number(item.ID)===Number(id);});if(!canManage||!row||![1,3].includes(state(row))||pending.has(Number(id)))return;pending.add(Number(id));$table.find('[data-document-id="'+id+'"]').prop('disabled',true);var isClosing=newStatus===2||newStatus===4;
      var dialog={title:(newStatus===2?'Anular ':newStatus===4?'Cancelar ':'Cambiar estado de ')+options.label+' '+row.SERIES_NUMBER,type:'warning',showCancelButton:true,confirmButtonText:'Confirmar',cancelButtonText:'Volver'};
      if(isClosing){if(options.type==='CREDIT_NOTE')dialog.text='El cierre puede revertir la devolución de inventario y actualizar el saldo del comprobante asociado. Este cambio no indica que SUNAT haya procesado la anulación.';dialog.input='textarea';dialog.inputPlaceholder='Motivo obligatorio (mínimo 5 caracteres)';dialog.inputValidator=function(value){if(String(value||'').trim().length<5)return 'Indica un motivo de al menos 5 caracteres.';};}
      Swal.fire(dialog).then(function(result){if(!result.value){pending.delete(Number(id));dt.rows().invalidate('data').draw(false);return;}
        $.ajax({url:'../../modules/facturacion/cambiar-estado-doc.php',type:'POST',data:{TIPO_DOC:options.type,ID_DOC:id,ESTADO_DOC:newStatus,COMENTARIO:isClosing?String(result.value).trim():''}}).done(function(response){if(String(response).trim()!=='1'){toastr.error('El documento no confirmó el cambio de estado.');return;}toastr.success('Estado actualizado correctamente.');load(false);}).fail(function(xhr){toastr.error(error(xhr,'No se pudo cambiar el estado del documento.'));}).always(function(){pending.delete(Number(id));dt.rows().invalidate('data').draw(false);});
      });
    }
    $('#btn-buscar').on('click.salesList',function(){load(false);});$('#btn-reset').on('click.salesList',function(event){event.preventDefault();$('[name=factura_numero],[name=factura_cliente],[name=factura_fecini],[name=factura_fecfin]').val('');$('[name=factura_estado]').val('').trigger('change.select2');load(false);});
    $table.on('click.salesList','[data-sales-status]',function(){change(Number($(this).attr('data-document-id')),Number($(this).attr('data-sales-status')));}).on('click.salesList','[data-sales-history]',function(){mostrarHistorialEstados(options.historyType,Number($(this).attr('data-sales-history')));});
    load(true);return{load:load,change:change};
  };
})(window,jQuery);
