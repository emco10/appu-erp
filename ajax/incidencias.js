document.addEventListener('DOMContentLoaded', () => {
  const root = document.getElementById('incident-workspace');
  if (!root) return;
  const byId = id => document.getElementById(id);
  const endpoint = root.dataset.base + '/modules/logistica/incidencias.php';
  const message = byId('incident-message');
  const detail = byId('incident-detail');
  const taxonomy = JSON.parse(root.dataset.taxonomy);
  const labels = {OPEN:'Abierta',IN_PROGRESS:'En curso',RESOLVED:'Resuelta',CANCELLED:'Anulada'};
  let current = null, readSequence = 0, assigneeSequence = 0, documentSequence = 0, busy = false;
  const attempts = new Map();
  const notify = (text, error = false) => { message.textContent = text; message.classList.toggle('text-danger', error); };
  const pretty = code => ({LOGISTICA:'Logística',DANO:'Daño',DOCUMENTACION:'Documentación',INFORMACION:'Información',PREPARACION:'Preparación',COTIZACION:'Cotización',ORDEN:'Orden',OTRA:'Otra'}[code] || code.replace(/_/g,' ').toLowerCase());
  function options(id, values) {
    const select = byId(id); select.replaceChildren();
    const first = document.createElement('option'); first.value=''; first.textContent='Seleccionar'; select.append(first);
    values.forEach(value => { const option=document.createElement('option'); option.value=value; option.textContent=pretty(value); select.append(option); });
  }
  function setupDocumentSearch(prefix) {
    const typeControl=byId(prefix+'-type'), search=byId(prefix+'-search'), button=byId(prefix+'-search-button'), status=byId(prefix+'-search-message'), select=byId(prefix+'-id');
    if (!typeControl) return;
    typeControl.addEventListener('change',()=>{
      ++documentSequence; select.replaceChildren();
      const empty=document.createElement('option'); empty.value=''; empty.textContent='Seleccionar documento'; select.append(empty); status.textContent='';
    });
    search.addEventListener('input',()=>{++documentSequence;});
    search.addEventListener('keydown',event=>{if (event.key==='Enter') {event.preventDefault();button.click();}});
    button.addEventListener('click',async()=>{
      const type=typeControl.value, query=search.value.trim();
      if (!type || query.length<2) {status.textContent='Selecciona el tipo e ingresa al menos dos caracteres.';return;}
      const seq=++documentSequence; status.textContent='Buscando documentos…';
      try {
        const data=await request(endpoint+'?mode=documents&type='+encodeURIComponent(type)+'&q='+encodeURIComponent(query),{method:'GET',headers:{'Accept':'application/json'}});
        if (seq!==documentSequence || type!==typeControl.value) return;
        const previous=select.value, keep=Array.from(select.options).find(option=>option.value===previous);
        select.replaceChildren(); const empty=document.createElement('option');empty.value='';empty.textContent='Seleccionar documento';select.append(empty);
        if (previous && keep) select.append(keep);
        for (const documentRow of data.documents) {
          if (String(documentRow.id)===previous) continue;
          const option=document.createElement('option');option.value=String(documentRow.id);option.textContent=documentRow.document_number+' · '+documentRow.document_date+' · ID '+documentRow.id;select.append(option);
        }
        select.value=previous; status.textContent=data.documents.length ? 'Selecciona el documento encontrado.' : 'No se encontraron documentos.';
      } catch (error) {if (seq===documentSequence) status.textContent=error.message || 'No se pudo buscar documentos.';}
    });
  }
  const process = byId('incident-process');
  if (process) {
    process.addEventListener('change', () => {
      const selected = taxonomy[process.value] || {stages:[],types:[]};
      options('incident-stage',selected.stages); options('incident-type',selected.types);
    });
    byId('incident-occurred').value=root.dataset.now;
    setupDocumentSearch('incident-document'); setupDocumentSearch('incident-reference-document');
    byId('incident-reference-mode').addEventListener('change',()=>{
      ++documentSequence; byId('incident-reference-picker').hidden=byId('incident-reference-mode').value!=='replace';
    });
  }
  async function request(url, options) {
    const response = await fetch(url, options);
    const data = await response.json();
    if (!response.ok || data.error) throw new Error(data.message || 'No se pudo completar la solicitud.');
    return data;
  }
  async function load(id) {
    const seq=++readSequence; ++assigneeSequence; ++documentSequence;
    detail.hidden=true; current=null; notify('Consultando incidencia…');
    try {
      const data=await request(endpoint+'?id='+encodeURIComponent(id), {method:'GET',headers:{'Accept':'application/json'}});
      if (seq!==readSequence) return;
      const incident=data.incident; current={id:Number(incident.id),revision:Number(incident.revision)};
      byId('incident-heading').textContent='Incidencia #'+incident.id;
      byId('incident-summary').textContent=[pretty(incident.process_code),pretty(incident.stage_code),pretty(incident.type_code),labels[incident.status] || incident.status,incident.occurred_at].join(' · ');
      byId('incident-symptom-display').textContent='Síntoma: '+incident.symptom;
      byId('incident-responsible-display').textContent='Responsable: '+(incident.responsible_name || (incident.responsible_id ? 'usuario #'+incident.responsible_id : 'Sin asignar'));
      const documentPanel=byId('incident-document'), documentLink=byId('incident-document-link');
      documentPanel.hidden=!incident.document_type;
      if (incident.document_type) {
        documentLink.textContent=(incident.document_label || 'Documento')+' #'+incident.document_id+(incident.document_state==='MISSING' ? ' (no encontrado)' : incident.document_state==='UNKNOWN' ? ' (no verificable)' : '');
        if (incident.document_state==='PRESENT') documentLink.href=root.dataset.base+'/views/trazabilidad/flujo?type='+encodeURIComponent(incident.document_type)+'&id='+encodeURIComponent(incident.document_id);
        else documentLink.removeAttribute('href');
      }
      const investigation=byId('incident-investigation');
      if (investigation) {
        for (const key of ['suspected_cause','confirmed_cause','corrective_action','evidence_description','rework_minutes']) investigation.elements[key].value=incident[key] ?? '';
        investigation.hidden=incident.status==='CANCELLED';
        const costForm=byId('incident-cost');
        if (costForm) { costForm.hidden=incident.status==='CANCELLED'; costForm.elements.amount.value=incident.rework_cost ?? ''; costForm.elements.currency.value=incident.rework_currency ?? ''; }
        byId('incident-reference-panel').hidden=incident.status==='CANCELLED';
        byId('incident-reference').reset(); byId('incident-reference-picker').hidden=true;
        byId('incident-reference-document-type').dispatchEvent(new Event('change'));
        byId('incident-assignment').hidden=incident.status==='CANCELLED';
        const responsible=byId('incident-responsible'); responsible.replaceChildren();
        const unassigned=document.createElement('option'); unassigned.value=''; unassigned.textContent='Sin asignar'; responsible.append(unassigned);
        if (incident.responsible_id) { const selected=document.createElement('option'); selected.value=String(incident.responsible_id); selected.textContent=incident.responsible_name || ('Usuario #'+incident.responsible_id+' (asignado)'); responsible.append(selected); responsible.value=selected.value; }
        byId('incident-assignee-search').value=''; byId('incident-assignee-message').textContent='';
        byId('incident-change-status').hidden=incident.status==='CANCELLED';
        byId('incident-change-status').reset();
        const transitions={OPEN:['IN_PROGRESS','RESOLVED','CANCELLED'],IN_PROGRESS:['OPEN','RESOLVED','CANCELLED'],RESOLVED:['OPEN'],CANCELLED:[]};
        const statusSelect=byId('incident-new-status'); statusSelect.replaceChildren();
        const placeholder=document.createElement('option'); placeholder.value=''; placeholder.textContent='Seleccionar'; statusSelect.append(placeholder);
        for (const status of transitions[incident.status] || []) { const option=document.createElement('option'); option.value=status; option.textContent=labels[status]; statusSelect.append(option); }
      } else {
        byId('incident-investigation-readonly').textContent=['Causa sospechada: '+(incident.suspected_cause||'Sin registrar'), 'Causa confirmada: '+(incident.confirmed_cause||'Sin registrar'), 'Acción: '+(incident.corrective_action||'Sin registrar'), 'Evidencia: '+(incident.evidence_description||'Sin registrar'), 'Minutos de reproceso: '+(incident.rework_minutes ?? 'Sin medir')].join(' · ');
        const costDisplay=byId('incident-cost-readonly');
        if (costDisplay) costDisplay.textContent='Costo medido: '+(incident.rework_cost===null || incident.rework_cost===undefined ? 'Sin medir' : incident.rework_cost+' '+incident.rework_currency);
      }
      const events=byId('incident-events'); events.replaceChildren();
      for (const event of data.events) {
        const row=document.createElement('li');
        let assignment='';
        if (event.event_type==='ASSIGNMENT_CHANGED') {
          try { const before=JSON.parse(event.previous_data),after=JSON.parse(event.new_data); assignment='Responsable: '+(before.responsible_id ?? 'Sin asignar')+' → '+(after.responsible_id ?? 'Sin asignar'); } catch { assignment='Cambio de responsable registrado'; }
        }
        if (event.event_type==='REFERENCE_CHANGED') {
          assignment='Cambio de referencia con acceso restringido';
          if (!event.reference_redacted) {
            try {
              const before=JSON.parse(event.previous_data),after=JSON.parse(event.new_data);
              const reference=value=>value.document_type ? value.document_type+' #'+value.document_id : 'Sin vínculo';
              assignment='Documento: '+reference(before)+' → '+reference(after);
            } catch { assignment='Cambio de referencia no verificable'; }
          }
        }
        if (event.event_type==='COST_CHANGED') {
          assignment=event.cost_redacted ? 'Costo con acceso restringido' : 'Costo medido actualizado';
        }
        row.textContent=[event.created_at, event.event_type, assignment || (event.previous_status ? (labels[event.previous_status]||event.previous_status)+' → '+(labels[event.new_status]||event.new_status) : (labels[event.new_status]||event.new_status)), event.actor_id ? 'Usuario #'+event.actor_id : '', event.note || ''].filter(Boolean).join(' · ');
        events.append(row);
      }
      detail.hidden=false; notify('Incidencia consultada.'); return true;
    } catch (error) { if (seq===readSequence) notify(error.message || 'No se pudo consultar.',true); return false; }
  }
  async function submit(form, action) {
    if (busy) return;
    ++assigneeSequence; ++documentSequence;
    const data=new URLSearchParams(new FormData(form)); data.set('action',action);
    if (action==='reference') {
      const mode=byId('incident-reference-mode').value;
      if (mode==='remove') { data.set('document_type',''); data.set('document_id',''); }
      else if (mode!=='replace' || !data.get('document_type') || !data.get('document_id')) { notify('Selecciona la acción y el nuevo documento.',true); return; }
    }
    if (action==='create') data.set('occurred_at',data.get('occurred_at').replace('T',' ').replace(/^(\d{4}-\d\d-\d\d \d\d:\d\d)$/, '$1:00'));
    else {
      if (!current) return;
      data.set('id',String(current.id)); data.set('revision',String(current.revision));
    }
    const payload=data.toString(); let attempt=attempts.get(form);
    if (!attempt || attempt.payload!==payload) {
      const bytes=crypto.getRandomValues(new Uint8Array(16));
      attempt={payload,key:Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('')}; attempts.set(form,attempt);
    }
    data.set('request_key',attempt.key); busy=true;
    const controls=Array.from(root.querySelectorAll('button,input,select')).filter(control=>!control.disabled);
    controls.forEach(control=>control.disabled=true);
    notify('Guardando…');
    try {
      const result=await request(endpoint,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},body:data.toString()});
      attempts.delete(form);
      if (action==='create') { form.reset(); process.dispatchEvent(new Event('change')); byId('incident-document-type').dispatchEvent(new Event('change')); byId('incident-occurred').value=root.dataset.now; byId('incident-id').value=result.incident_id; }
      if (!await load(result.incident_id)) notify('La incidencia #'+result.incident_id+' se guardó, pero no pudo consultarse. Vuelve a buscarla.',true);
    } catch (error) { notify((error.message || 'No se pudo guardar.')+' Si la respuesta se interrumpió, reintenta sin modificar los datos.',true); }
    finally { busy=false; controls.forEach(control=>control.disabled=false); }
  }
  byId('incident-find').addEventListener('submit',event=>{event.preventDefault(); if (!busy) load(byId('incident-id').value);});
  const assigneeSearch=byId('incident-assignee-search-button');
  if (assigneeSearch) byId('incident-assignee-search').addEventListener('input',()=>{++assigneeSequence;});
  if (assigneeSearch) byId('incident-assignee-search').addEventListener('keydown',event=>{ if (event.key==='Enter') { event.preventDefault(); assigneeSearch.click(); } });
  if (assigneeSearch) assigneeSearch.addEventListener('click',async()=>{
    const search=byId('incident-assignee-search').value.trim(), status=byId('incident-assignee-message');
    if (search.length<2) { status.textContent='Ingresa al menos dos caracteres.'; return; }
    const seq=++assigneeSequence, incidentId=current?.id; status.textContent='Buscando usuarios…';
    try {
      const data=await request(endpoint+'?mode=assignees&q='+encodeURIComponent(search),{method:'GET',headers:{'Accept':'application/json'}});
      if (seq!==assigneeSequence || incidentId!==current?.id) return;
      const select=byId('incident-responsible'), selected=select.value;
      const keep=Array.from(select.options).find(option=>option.value===selected);
      select.replaceChildren(); const empty=document.createElement('option'); empty.value=''; empty.textContent='Sin asignar'; select.append(empty);
      if (selected && keep) select.append(keep);
      for (const user of data.users) {
        if (String(user.id)===selected) { if (keep) keep.textContent=user.name+' (@'+user.username+')'; continue; }
        const option=document.createElement('option'); option.value=String(user.id); option.textContent=user.name+' (@'+user.username+')'; select.append(option);
      }
      select.value=selected; status.textContent=data.users.length ? 'Selecciona un usuario de los resultados.' : 'No se encontraron usuarios activos.';
    } catch (error) { if (seq===assigneeSequence) status.textContent=error.message || 'No se pudo buscar usuarios.'; }
  });
  for (const [id,action] of [['incident-create','create'],['incident-investigation','investigation'],['incident-change-status','status'],['incident-assignment','assignment'],['incident-reference','reference'],['incident-cost','cost']]) {
    const form=byId(id); if (form) form.addEventListener('submit',event=>{event.preventDefault();submit(form,action);});
  }
  const initialId=new URLSearchParams(window.location.search).get('id');
  if (initialId && /^[1-9]\d{0,9}$/.test(initialId) && Number(initialId)<=2147483647) { byId('incident-id').value=initialId; load(initialId); }
});
