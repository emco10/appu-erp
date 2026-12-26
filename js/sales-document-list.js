(function (global, $) {
  'use strict';
  function node(tag, className, value) {
    const el = document.createElement(tag);
    el.className = className;
    el.textContent = value || '';
    if (tag === 'button') el.type = 'button';
    return el;
  }
  // Only presentation is shared. Each controller owns its transitions and permissions.
  function amount(value,currency) {
    const unit = {PEN:'S/',MN:'S/',USD:'US$',ME:'US$',EUR:'€'}[currency] || currency || '';
    return (unit + ' ' + Number(value).toLocaleString('es-PE',{minimumFractionDigits:2,maximumFractionDigits:2})).trim();
  }
  function dateLabel(value) {
    return /^\d{4}-\d{2}-\d{2}/.test(value) ? value.slice(0,10).split('-').reverse().join('/') : '—';
  }
  function moreActions(number,items) {
    const more = node('details','appu-credit-note-more');
    const toggle = node('summary','btn btn-sm btn-outline-secondary','Más');
    toggle.setAttribute('aria-label','Más acciones de ' + number);
    const menu = node('div','appu-credit-note-menu');
    menu.append(...items);
    more.append(toggle,menu);
    return more;
  }
  function exportsFor(columns) {
    return ['pdf','csv','excel','print'].map((extend,i) => ({
      extend,text:['PDF del listado','CSV','Excel','Imprimir'][i],exportOptions:{columns,orthogonal:'export'}
    }));
  }
  function recordCount(_settings,start,end,_max,total) {
    return total === 1 ? '1 registro' : total ? start+'–'+end+' de '+total+' registros' : 'Sin registros';
  }
  global.appuSalesUI = Object.freeze({node,amount,dateLabel,moreActions,exportsFor,recordCount});

  global.appuSalesDocumentList = function (options) {
    const $table = $('.sales-summary .summary-table');
    const table = $table[0];
    if ($table.length !== 1 || !table.matches(options.table)) return;
    const canManage = appuCan('sales.manage'), pending = new Set();
    const credit = options.type === 'CREDIT_NOTE';
    let epoch = 0, records = [];
    const text = $.fn.dataTable.render.text();
    const field = name => document.getElementsByName('factura_' + name)[0];
    document.querySelector(options.menu)?.classList.add('active');
    const parent = document.querySelector(options.parent);
    parent?.classList.add('active');
    parent?.parentElement.classList.add('menu-open');
    document.title = options.title + ' - APPU';
    if (!canManage) document.querySelector('.sales-create')?.remove();

    const notice = node('div','text-muted mb-2 sales-list-loading d-none','Cargando documentos…');
    const errorBox = node('div','alert alert-danger d-none sales-list-error');
    notice.setAttribute('role','status');
    errorBox.setAttribute('role','alert');
    table.before(notice,errorBox);

    function state(row) {
      return Number(row.STATUS_ID) || ({Vigente:1,Anulado:2,'Pendiente de Pago':3,Cancelado:4})[row.STATUS] || 0;
    }
    function transitions(row) {
      if (!canManage || ![1,3].includes(state(row))) return [];
      return [state(row) === 1 ? [3,'Marcar pendiente de pago'] : [1,'Marcar vigente'],
        [2,'Anular documento'],[4,'Cancelar documento']];
    }
    function actions(row) {
      const id = Number(row.ID);
      if (!Number.isSafeInteger(id) || id < 1) return '';
      const box = node('div','appu-credit-note-actions summary-actions');
      const open = node('a','btn btn-sm btn-outline-primary','Abrir');
      open.href = options.route + '?record_id=' + id;
      const history = node('button','btn btn-sm btn-outline-secondary','Historial');
      history.dataset.salesHistory = id;
      box.append(open,history);
      const choices = transitions(row);
      if (choices.length) {
        const items = choices.map(([status,label]) => {
          const action = node('button','btn btn-sm ' + (status === 2 || status === 4 ? 'btn-outline-danger' : 'btn-outline-secondary'),label);
          action.dataset.salesStatus = status;
          action.dataset.documentId = id;
          action.disabled = pending.has(id);
          return action;
        });
        box.appendChild(moreActions(row.SERIES_NUMBER,items));
      }
      return box.outerHTML;
    }
    function money(value,type,row) {
      if (type === 'type' || type === 'sort') return Number(value);
      return text.display(amount(value,row.CURRENCY));
    }
    function date(value,type) {
      if (type !== 'sort' && type !== 'type') return text.display(value);
      const parts = String(value || '').split('/');
      return parts.length === 3 ? parts.reverse().join('') : '';
    }
    const columns = [
      {data:'ID',visible:false},
      {data:'SERIES_NUMBER',render:text,className:'summary-number'},
      {data:'DATE',render:date,className:'summary-date'},
      {data:'CUSTOMER',render:text},
      {data:'TOTAL_NET',render:money,className:'summary-total'},
      {data:'STATUS',render:function(value,type,row) {
        if (type !== 'display') return value;
        if (credit && value === 'Vigente' && row.SUNAT_STATE === 'accepted') return node('span','badge badge-light text-success appu-fiscal-accepted border',value).outerHTML;
        return appuStatusBadge(value);
      }}
    ];
    if (credit) columns.push({data:'SUNAT_LABEL',defaultContent:'No disponible',render:function(value,type,row) {
      if (type !== 'display') return value;
      const tone = {accepted:'success',observed:'warning',rejected:'danger',voided:'secondary'}[row.SUNAT_STATE] || 'secondary';
      return node('span','badge badge-' + tone + (tone === 'success' ? ' appu-sunat-accepted' : ''),value || 'No disponible').outerHTML;
    }});
    columns.push({data:'SELLER_NAME',defaultContent:'',render:text},
      {data:null,orderable:false,searchable:false,render:(_v,type,row) => type === 'display' ? actions(row) : ''});
    const exportColumns = credit ? [1,2,3,4,5,6,7] : [1,2,3,4,5,6];
    const dt = $table.DataTable({
      data:[],columns,autoWidth:false,order:[[0,'desc']],dom:'Bfrtip',
      buttons:exportsFor(exportColumns),
      infoCallback:recordCount,
      language:{url:'../../plugins/datatables/Spanish.json',search:'Filtrar resultados',searchPlaceholder:'Texto en la tabla'}
    });
    function error(xhr,fallback) {
      const response = xhr.responseJSON || {};
      return response.message || response.error || fallback;
    }
    function load(initial) {
      const from = field('fecini').value, to = field('fecfin').value;
      if (from && to && from > to) {
        toastr.warning('La fecha inicial no puede ser posterior a la final.');
        field('fecini').focus();
        return;
      }
      const current = ++epoch;
      notice.classList.remove('d-none');
      errorBox.classList.add('d-none');
      table.setAttribute('aria-busy','true');
      $('#btn-buscar').prop('disabled',true);
      $.ajax({url:'../../modules/facturacion/filtrar-doc.php',type:'POST',dataType:'json',data:{
        TIPO_DOC:options.type,defaultLoad:initial?1:0,fact_nroo:field('numero').value.trim(),
        fact_client:field('cliente').value.trim(),fact_fini:from,fact_ffin:to,fact_estado:field('estado').value
      }}).done(function(data) {
        if (current !== epoch) return;
        records = Array.isArray(data) ? data : [];
        dt.clear().rows.add(records).draw();
        $('.summary-scope').text(initial && records.length === 50 ? 'Últimos 50 registros. Usa Buscar para consultar el resto.' : '');
      }).fail(function(xhr) {
        if (current !== epoch) return;
        errorBox.textContent = error(xhr,'No se pudo consultar el listado. Puedes reintentar.');
        errorBox.classList.remove('d-none');
      }).always(function() {
        if (current !== epoch) return;
        notice.classList.add('d-none');
        table.setAttribute('aria-busy','false');
        $('#btn-buscar').prop('disabled',false);
      });
    }
    function unlock(id) {
      pending.delete(id);
      dt.rows().invalidate('data').draw(false);
    }
    function change(id,newStatus) {
      id = Number(id);
      const row = records.find(item => Number(item.ID) === id);
      if (!row || pending.has(id) || !transitions(row).some(([value]) => value === newStatus)) return;
      pending.add(id);
      table.querySelectorAll('[data-document-id]').forEach(button => {
        if (Number(button.dataset.documentId) === id) button.disabled = true;
      });
      const closing = newStatus === 2 || newStatus === 4;
      const verb = {1:'Marcar vigente',2:'Anular',3:'Marcar pendiente de pago',4:'Cancelar'}[newStatus];
      const dialog = {titleText:verb + ' · ' + row.SERIES_NUMBER,type:'warning',showCancelButton:true,confirmButtonText:verb,cancelButtonText:'Volver'};
      if (closing) {
        dialog.text = credit ? 'El cierre puede revertir la devolución de inventario y actualizar el saldo del comprobante asociado. Este cambio no indica que SUNAT haya procesado la anulación.'
          : 'El documento quedará cerrado en el ERP. Esta acción puede modificar inventario y saldos. No tramita una baja ante SUNAT.';
        dialog.input = 'textarea';
        dialog.inputPlaceholder = 'Motivo obligatorio (mínimo 5 caracteres)';
        dialog.inputValidator = function(value) {
          if (String(value || '').trim().length < 5) return 'Indica un motivo de al menos 5 caracteres.';
        };
      } else dialog.text = 'Solo cambia el estado comercial. Los cobros se registran en Finanzas.';
      Swal.fire(dialog).then(function(result) {
        if (!result.value) { unlock(id); return; }
        $.ajax({url:'../../modules/facturacion/cambiar-estado-doc.php',type:'POST',data:{
          TIPO_DOC:options.type,ID_DOC:id,ESTADO_DOC:newStatus,COMENTARIO:closing?String(result.value).trim():''
        }}).done(function(response) {
          if (String(response).trim() !== '1') { toastr.error('El documento no confirmó el cambio de estado.'); return; }
          toastr.success('Estado actualizado correctamente.');
          load(false);
        }).fail(xhr => toastr.error(error(xhr,'No se pudo cambiar el estado del documento.'))).always(() => unlock(id));
      });
    }
    $('#btn-buscar').on('click.salesList',() => load(false));
    $('#btn-reset').on('click.salesList',function(event) {
      event.preventDefault();
      ['numero','cliente','fecini','fecfin'].forEach(name => { field(name).value = ''; });
      $('[name=factura_estado]').val('').trigger('change.select2');
      dt.search('').columns().search('');
      load(false);
    });
    $('.sales-filters input').on('keydown',function(event) {
      if (event.key === 'Enter') { event.preventDefault(); $('#btn-buscar').trigger('click'); }
    });
    $table.on('click.salesList','[data-sales-status]',function() {
      change(this.dataset.documentId,Number(this.dataset.salesStatus));
    }).on('click.salesList','[data-sales-history]',function() {
      mostrarHistorialEstados(options.historyType,Number(this.dataset.salesHistory));
    });
    load(true);
    return {load,change};
  };
})(window,jQuery);
