$(function(){
  "use strict";
  $("#m_panel_sunat").addClass("active");
  var labels={invoice:"Factura",receipt:"Boleta","credit-note":"Nota de crédito"};
  var states={accepted:["Aceptado","success"],observed:["Objetado","warning"],rejected:["Rechazado","danger"],pending:["Pendiente","info"],technical_error:["Error técnico","danger"],internal:["Serie interna","secondary"]};
  const ui = appuSalesUI;
  function iso(date){return date.getFullYear()+"-"+String(date.getMonth()+1).padStart(2,"0")+"-"+String(date.getDate()).padStart(2,"0");}
  var today=new Date(),from=new Date(today);from.setDate(today.getDate()-29);$('input[name="date_from"]').val(iso(from));$('input[name="date_to"]').val(iso(today));
  function fileButtons(d){
    var base="../../modules/sunat/artefacto.php?source_type="+encodeURIComponent(d.source_type)+"&source_id="+Number(d.source_id)+"&kind=";
    var pdf="../../modules/facturacion/pdf-documento.php?type="+encodeURIComponent(d.source_type)+"&id="+Number(d.source_id);
    const group=ui.node('div','summary-actions');
    function link(text,url) {
      const a=ui.node('a','btn btn-sm btn-outline-primary',text);
      a.target='_blank'; a.rel='noopener'; a.href=url;
      return a;
    }
    group.append(link('Ver PDF',pdf));
    const extra=[];
    if (d.xml_path) extra.push(link('Ver XML',base+'xml'),link('Descargar XML',base+'xml&download=1'));
    if (d.cdr_path) extra.push(link('Ver CDR',base+'cdr'),link('Descargar CDR',base+'cdr&download=1'));
    if (extra.length) group.append(ui.moreActions(d.series+'-'+d.number,extra));
    return group;
  }
  let revision=0;
  function load(retry){
    const current=++revision;
    var query=$("#sunat-filters").serialize();
    $.getJSON("../../modules/sunat/panel.php?"+query).done(function(data){
      if (current!==revision) return;
      var cards=[["accepted","Aceptados","check-circle","success"],["observed","Objetados","exclamation-triangle","warning"],["rejected","Rechazados","times-circle","danger"],["pending","Pendientes","clock","info"],["technical_error","Errores técnicos","tools","danger"],["internal","Series internas","folder","secondary"]];
      document.getElementById('sunat-summary').replaceChildren(...cards.map(([key,label,icon,tone])=>{
        const col=ui.node('div','col-6 col-md-4 col-xl-2');
        const card=ui.node('div','card card-outline card-'+tone);
        const body=ui.node('div','card-body');
        body.append(ui.node('strong','d-block h4 mb-1',String(Number(data.summary[key]||0))),ui.node('span','small',label));
        card.appendChild(body);
        col.appendChild(card);
        return col;
      }));
      const documents=document.querySelector('#sunat-documents tbody');
      documents.replaceChildren();
      for (const d of data.documents || []) {
        const [state,tone]=states[d.effective_status] || [d.effective_status,'secondary'];
        const row=documents.insertRow();
        row.insertCell().append(ui.node('strong','d-block',labels[d.source_type]||d.source_type),d.series+'-'+d.number);
        row.insertCell().append(String(d.customer_name||'—'));
        row.insertCell().append(ui.amount(d.total_net,d.currency));
        row.insertCell().appendChild(ui.node('span','badge badge-'+tone,state));
        row.insertCell().appendChild(ui.node('small','',(d.sunat_code||'')+' '+(d.sunat_description||'')));
        row.insertCell().textContent=ui.dateLabel(d.document_date);
        row.insertCell().appendChild(fileButtons(d));
      }
      if (!documents.rows.length) {
        const empty=documents.insertRow().insertCell();
        empty.colSpan=7;
        empty.textContent='No hay documentos para los filtros seleccionados.';
      }
      const series=document.querySelector('#sunat-series tbody');
      series.replaceChildren();
      for (const item of data.series || []) {
        const row=series.insertRow();
        row.insertCell().textContent=labels[String(item.document_type).toLowerCase().replace('_','-')]||item.document_type;
        row.insertCell().appendChild(ui.node('strong','',item.series));
        row.insertCell().textContent=Number(item.next_number);
        const electronic=Number(item.sunat_enabled),active=Number(item.active_status);
        row.insertCell().appendChild(ui.node('span','badge badge-'+(electronic?'primary':'secondary'),electronic?'SUNAT':'Interna'));
        row.insertCell().appendChild(ui.node('span','badge badge-'+(active?'success':'secondary'),active?'Activa':'Inactiva'));
      }
    }).fail(function(xhr){
      if(current!==revision) return;
      if(!retry&&xhr.status>=500){window.setTimeout(function(){if (current===revision) load(true);},400);return;}
      if(xhr.status===401){window.location.href="../../";return;}
      var response=xhr.responseJSON||{},message=response.message||response.error;
      toastr.error(message||("No se pudo cargar el panel SUNAT (HTTP "+(xhr.status||"sin conexion")+")."));
    });
  }
  $('#sunat-filters').on('submit',function(event){event.preventDefault();load();}).on('reset',function() {
    setTimeout(function(){
      $('#sunat-from').val(iso(from));
      $('#sunat-to').val(iso(today));
      $('#sunat-type,#sunat-state').trigger('change.select2');
      load();
    },0);
  });
  $('#sunat-refresh').on('click',()=>load());
  load();
});
