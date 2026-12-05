const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {JSDOM}=require('jsdom');

test('Recepción presenta texto seguro, conserva la clave al reintentar y anula con motivo',async()=>{
  const html=`<meta name="csrf-token" content="qa-csrf"><div id="guide-preview-panel" hidden aria-busy="false">
    <div class="appu-document-toolbar"><button>Volver</button></div>
    <section id="guide-receipts" data-can-manage="1" data-today="2026-11-29" hidden>
      <button id="guide-receipts-refresh">Actualizar</button><p id="guide-receipts-status"></p>
      <form id="guide-receipts-form" hidden><input id="guide-receipts-date"><input id="guide-receipts-note">
        <table><tbody id="guide-receipts-lines"></tbody></table><button type="submit">Registrar</button></form>
      <div id="guide-receipts-history"></div></section></div>`;
  const dom=new JSDOM(html,{url:'https://erp.test/views/logistica/guias',runScripts:'outside-only'}),w=dom.window,requests=[];
  const hostile='<img src=x onerror=alert(1)>';let posts=0, key=0;
  const fixture={guide:{id:7,status:'Entregada',source_type:'sales_order',inventory_posted:1,issue_date:'2026-11-28'},
    lines:[{id:9,item_code:'SKU',description:hostile,quantity:'10.000',received_qty:'0.000'}],
    confirmations:[{id:11,received_date:'2026-11-29',status:'ACTIVE',note:hostile}]};
  w.appuRequestKey=()=>('qa_key_'+String(++key).padStart(16,'0'));
  w.fetch=async(url,options)=>{
    requests.push({url,options});
    if (options.method==='POST') {
      posts++;
      return posts===1?{ok:false,json:async()=>({error:true,message:'Fallo temporal'})}:{ok:true,json:async()=>({message:'Guardado'})};
    }
    return {ok:true,json:async()=>structuredClone(fixture)};
  };
  const tick=()=>new Promise(resolve=>setTimeout(resolve,25));
  try {
    await tick();w.eval(fs.readFileSync(path.join(__dirname,'..','ajax','guide-receipts.js'),'utf8'));
    w.document.dispatchEvent(new w.Event('DOMContentLoaded'));
    const preview=w.document.getElementById('guide-preview-panel');preview.dataset.recordId='7';preview.hidden=false;
    await tick();
    assert.equal(w.document.querySelector('#guide-receipts').hidden,false);
    assert.equal(w.document.querySelectorAll('#guide-receipts img,#guide-receipts [onerror]').length,0);
    assert.match(w.document.querySelector('#guide-receipts-history').textContent,/<img/);
    assert.match(w.document.querySelector('#guide-receipts-lines').textContent,/<img/);
    const input=w.document.querySelector('#guide-receipts-lines input');input.value='4';
    const form=w.document.getElementById('guide-receipts-form');form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
    await tick();assert.match(w.document.getElementById('guide-receipts-status').textContent,/Fallo temporal/);
    form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await tick();
    const sent=requests.filter(x=>x.options.method==='POST');assert.equal(sent.length,2);
    const first=new URLSearchParams(sent[0].options.body),second=new URLSearchParams(sent[1].options.body);
    assert.equal(first.get('request_key'),second.get('request_key'));
    assert.equal(sent[0].options.headers['X-CSRF-Token'],'qa-csrf');
    w.document.getElementById('guide-receipt-reason-11').value='Corrección válida';
    w.document.querySelector('[data-cancel-id="11"]').click();await tick();
    const cancel=new URLSearchParams(requests.filter(x=>x.options.method==='POST').at(-1).options.body);
    assert.equal(cancel.get('action'),'cancel');assert.equal(cancel.get('reason'),'Corrección válida');
  } finally { dom.window.close(); }
});

test('Consulta de recepción ignora respuestas anteriores y mantiene el modo de solo lectura',async()=>{
  const html=`<div id="guide-preview-panel" hidden aria-busy="false"><div class="appu-document-toolbar"></div>
    <section id="guide-receipts" data-can-manage="0" data-today="2026-11-29" hidden><button id="guide-receipts-refresh"></button>
      <p id="guide-receipts-status"></p><form id="guide-receipts-form" hidden><input id="guide-receipts-date"><input id="guide-receipts-note">
      <table><tbody id="guide-receipts-lines"></tbody></table></form><div id="guide-receipts-history"></div></section></div>`;
  const dom=new JSDOM(html,{url:'https://erp.test/views/logistica/guias',runScripts:'outside-only'}),w=dom.window,pending=[];
  w.fetch=url=>new Promise(resolve=>pending.push({url,resolve}));
  const tick=()=>new Promise(resolve=>setTimeout(resolve,25));
  const response=(id,note)=>({ok:true,json:async()=>({guide:{id,status:'Entregada',source_type:'sales_order',inventory_posted:1,issue_date:'2026-11-28'},
    lines:[],confirmations:[{id,received_date:'2026-11-29',status:'ACTIVE',note}]})});
  try {
    await tick();w.eval(fs.readFileSync(path.join(__dirname,'..','ajax','guide-receipts.js'),'utf8'));w.document.dispatchEvent(new w.Event('DOMContentLoaded'));
    const preview=w.document.getElementById('guide-preview-panel');preview.dataset.recordId='1';preview.hidden=false;await tick();
    preview.dataset.recordId='2';await tick();assert.equal(pending.length,2);
    pending[1].resolve(response(2,'Guía nueva'));await tick();pending[0].resolve(response(1,'Guía antigua'));await tick();
    assert.match(w.document.getElementById('guide-receipts-history').textContent,/Guía nueva/);
    assert.doesNotMatch(w.document.getElementById('guide-receipts-history').textContent,/Guía antigua/);
    assert.equal(w.document.getElementById('guide-receipts-form').hidden,true);
    assert.equal(w.document.querySelectorAll('[data-cancel-id]').length,0);
  } finally {dom.window.close();}
});
