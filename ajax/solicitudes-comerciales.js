document.addEventListener('DOMContentLoaded', () => {
  const root=document.getElementById('sales-cycle');
  if (!root) return;
  const byId=id=>document.getElementById(id), endpoint=root.dataset.base+'/modules/ventas/solicitudes-comerciales.php';
  const message=byId('cycle-message'), detail=byId('cycle-detail'), attempts=new Map();
  let current=null, sequence=0, quoteSequence=0, busy=false;
  const notify=(text,error=false)=>{message.textContent=text;message.classList.toggle('text-danger',error);};
  const element=(tag,text)=>{const node=document.createElement(tag);node.textContent=text;return node;};
  async function request(url,options={}) {
    const response=await fetch(url,options), data=await response.json();
    if (!response.ok || data.error) throw new Error(data.message || 'No se pudo completar la consulta.');
    return data;
  }
  function asDateTime(value) {
    if (!value) return '';
    return value.replace('T',' ')+(value.length===16?':00':'');
  }
  async function loadList() {
    const data=await request(endpoint,{headers:{Accept:'application/json'}}), list=byId('cycle-list').tBodies[0];
    list.replaceChildren();
    for (const item of data.requests) {
      const row=list.insertRow();
      const received = String(item.received_at || '').split(' ');
      for (const value of ['#'+item.id,appuSalesUI.dateLabel(received[0])+' '+(received[1]||''),item.external_reference||'—',item.customer_id||'—']) {
        row.insertCell().textContent=value;
      }
      const open=item.status==='OPEN';
      row.insertCell().appendChild(appuSalesUI.node('span','badge badge-'+(open?'info':'secondary'),open?'Abierta':'Anulada'));
      const button=appuSalesUI.node('button','btn btn-sm btn-outline-primary','Abrir');
      button.addEventListener('click',()=>load(item.id));
      row.insertCell().appendChild(button);
    }
    if (!data.requests.length) {
      const empty=list.insertRow().insertCell();
      empty.colSpan=6;
      empty.textContent='No hay solicitudes registradas.';
    }
  }
  async function load(id) {
    const seq=++sequence;++quoteSequence;detail.hidden=true;current=null;notify('Consultando solicitud…');
    try {
      const data=await request(endpoint+'?id='+encodeURIComponent(id),{headers:{Accept:'application/json'}});
      if (seq!==sequence) return false;
      const item=data.request;current={id:Number(item.id),revision:Number(item.revision)};
      if (byId('cycle-link')) {byId('cycle-link').reset();const quote=byId('cycle-quote');quote.replaceChildren(element('option','Seleccionar'));quote.firstChild.value='';byId('cycle-quote-message').textContent='';}
      if (byId('cycle-cancel')) byId('cycle-cancel').reset();
      byId('cycle-id').value=String(item.id);byId('cycle-title').textContent='Solicitud #'+item.id;
      byId('cycle-summary').textContent='Recepción: '+item.received_at+' · '+(item.status==='OPEN'?'Abierta':'Anulada')+' · Referencia: '+(item.external_reference || 'Sin referencia')+' · Cliente ID: '+(item.customer_id || 'Sin asignar');
      const links=byId('cycle-links');links.replaceChildren();
      for (const link of data.quotations) {
        const li=element('li',link.number+' · emisión declarada: '+link.issued_at+' · '+(link.status==='ACTIVE'?'Vinculada':'Retirada'));
        if (link.status==='ACTIVE' && item.status==='OPEN' && byId('cycle-actions')) {
          const button=element('button','Retirar vínculo');button.type='button';button.className='btn btn-link btn-sm';
          button.addEventListener('click',()=>{const reason=window.prompt('Motivo del retiro (opcional):','');if (reason!==null) save('remove',new URLSearchParams({quotation_id:String(link.quotation_id),reason}),'remove-'+link.quotation_id);});
          li.append(' ',button);
        }
        links.append(li);
      }
      if (!data.quotations.length) links.append(element('li','Sin cotizaciones vinculadas.'));
      const events=byId('cycle-events');events.replaceChildren();
      const names={CREATED:'Solicitud registrada',QUOTE_LINKED:'Cotización vinculada',QUOTE_REMOVED:'Vínculo retirado',CANCELLED:'Solicitud anulada'};
      for (const event of data.events) events.append(element('li',(names[event.event_type] || 'Evento')+' · '+event.created_at+(event.quotation_id?' · cotización ID '+event.quotation_id:'')+(event.issued_at?' · emisión '+event.issued_at:'')+(event.reason?' · '+event.reason:'')));
      const actions=byId('cycle-actions');if (actions) actions.hidden=item.status!=='OPEN';
      detail.hidden=false;notify('Solicitud consultada.');return true;
    } catch (error) {if (seq===sequence) notify(error.message,true);return false;}
  }
  async function save(action,data,attemptId) {
    if (busy) return;
    data.set('action',action);
    if (action!=='create') {if (!current) return;data.set('id',String(current.id));data.set('revision',String(current.revision));}
    for (const key of ['received_at','issued_at']) if (data.has(key)) data.set(key,asDateTime(data.get(key)));
    const payload=data.toString();let attempt=attempts.get(attemptId);
    if (!attempt || attempt.payload!==payload) {
      const bytes=crypto.getRandomValues(new Uint8Array(16));attempt={payload,key:Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('')};attempts.set(attemptId,attempt);
    }
    data.set('request_key',attempt.key);busy=true;
    const controls=Array.from(root.querySelectorAll('button,input,select')).filter(control=>!control.disabled);controls.forEach(control=>control.disabled=true);
    notify('Guardando…');
    try {
      const result=await request(endpoint,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},body:data.toString()});
      attempts.delete(attemptId);
      if (action==='create') byId('cycle-create').reset();
      if (!await load(result.request_id)) notify('La operación se guardó, pero no pudo consultarse la solicitud #'+result.request_id+'.',true);
      try { await loadList(); } catch (_) { notify('La operación se guardó, pero no se pudo actualizar la lista. Consulta la solicitud #'+result.request_id+'.',true); }
    } catch (error) {notify((error.message || 'No se pudo guardar.')+' Si se interrumpió la respuesta, reintenta sin cambiar los datos.',true);}
    finally {controls.forEach(control=>control.disabled=false);busy=false;}
  }
  byId('cycle-search').addEventListener('submit',event=>{event.preventDefault();load(byId('cycle-id').value);});
  const create=byId('cycle-create'), link=byId('cycle-link'), cancel=byId('cycle-cancel');
  if (create) create.addEventListener('submit',event=>{event.preventDefault();save('create',new URLSearchParams(new FormData(create)),'create');});
  if (link) {
    link.addEventListener('submit',event=>{event.preventDefault();save('link',new URLSearchParams(new FormData(link)),'link');});
    const search=byId('cycle-quote-query'), select=byId('cycle-quote'), button=byId('cycle-quote-search'), searchMessage=byId('cycle-quote-message');
    search.addEventListener('input',()=>{++quoteSequence;select.replaceChildren(element('option','Seleccionar'));select.firstChild.value='';});
    search.addEventListener('keydown',event=>{if (event.key==='Enter') {event.preventDefault();button.click();}});
    button.addEventListener('click',async()=>{
      const text=search.value.trim();if (text.length<2) {searchMessage.textContent='Ingresa al menos dos caracteres.';return;}
      const seq=++quoteSequence;searchMessage.textContent='Buscando…';
      try {
        const data=await request(endpoint+'?mode=quotations&q='+encodeURIComponent(text),{headers:{Accept:'application/json'}});
        if (seq!==quoteSequence) return;
        select.replaceChildren(element('option','Seleccionar'));select.firstChild.value='';
        for (const quote of data.quotations) {const option=element('option',quote.number+' · '+quote.date+' · '+quote.name);option.value=String(quote.id);select.append(option);}
        searchMessage.textContent=data.quotations.length?'Selecciona una cotización.':'No se encontraron cotizaciones.';
      } catch (error) {if (seq===quoteSequence) searchMessage.textContent=error.message;}
    });
  }
  if (cancel) cancel.addEventListener('submit',event=>{event.preventDefault();if (window.confirm('¿Anular esta solicitud comercial?')) save('cancel',new URLSearchParams(new FormData(cancel)),'cancel');});
  const requestedId=new URLSearchParams(window.location.search).get('id');
  if (requestedId && /^[1-9][0-9]{0,9}$/.test(requestedId)) load(requestedId);
  loadList().catch(error=>notify(error.message,true));
});
