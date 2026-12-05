const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {JSDOM}=require('jsdom');
const jquery=require('jquery');

test('Reporte apilado muestra datos como texto y filtra exactamente la semana y el estado',async()=>{
  const html=`<div id="appu-report" data-report="R03" data-base="">
    <form id="appu-report-filters"><input name="date_from" value="2026-11-01"><input name="date_to" value="2026-11-29">
      <select name="fulfillment"><option value="">Todos</option><option value="partial">Parcial</option></select></form>
    <div id="appu-report-status"></div><div id="appu-report-results"></div><div id="appu-report-source"></div>
    <div id="appu-report-kpis"></div><div id="appu-report-chart"></div><div id="appu-report-rule-summary"></div>
    <table id="appu-report-table"><thead></thead><tbody></tbody></table><ul id="appu-report-warnings"></ul>
    <div id="appu-report-position"></div><button id="appu-report-previous"></button><button id="appu-report-next"></button>
    <a id="appu-report-export"></a></div>`;
  const dom=new JSDOM(html,{url:'https://erp.test/',runScripts:'outside-only'}),w=dom.window,$=jquery(w),requests=[];
  w.$=w.jQuery=$;
  $.getJSON=(url,data)=>{const d=$.Deferred(),p=d.promise();p.abort=()=>d.reject({},'abort');requests.push({url,data,d});return p;};
  try {
    w.eval(fs.readFileSync(path.join(__dirname,'..','ajax','analisis.js'),'utf8'));
    await new Promise(resolve=>setTimeout(resolve,20));
    assert.equal(requests.length,1);
    requests[0].d.resolve({meta:{page:1,page_size:50,total_rows:2,source:'QA',data_as_of:'2026-11-29T12:00:00-05:00',timezone:'America/Lima',state:'PARTIAL_COVERAGE'},
      kpis:[],columns:[{key:'name',label:'<img src=x onerror=alert(1)>'}],rows:[{name:'<svg onload=alert(1)>'}],warnings:[],charts:[{kind:'stacked',title:'Cumplimiento por semana',unit:'órdenes',series:[
        {label:'2026-11-23 a 2026-11-29',segments:[{label:'Parcial',value:2,filter:{date_from:'2026-11-23',date_to:'2026-11-29',fulfillment:'partial'}}]},
        {label:'<img src=x onerror=alert(1)>',segments:[{label:'Anulada',value:1,filter:{date_from:'2026-11-01',date_to:'2026-11-07',fulfillment:''}}]}
      ]}]});
    assert.equal($('#appu-report-chart img').length,0);
    assert.equal($('#appu-report-table img,#appu-report-table svg,#appu-report-table [onerror],#appu-report-table [onload]').length,0);
    assert.match($('#appu-report-table').text(),/<svg onload=alert\(1\)>/);
    assert.match($('#appu-report-chart').text(),/Parcial: 2 órdenes/);
    $('#appu-report-chart button').filter((_,el)=>$(el).text().startsWith('Parcial:')).trigger('click');
    assert.equal(requests.length,2);
    assert.equal(requests[1].data.date_from,'2026-11-23');
    assert.equal(requests[1].data.date_to,'2026-11-29');
    assert.equal(requests[1].data.fulfillment,'partial');
    assert.equal(requests[1].data.page,1);
  } finally { dom.window.close(); }
});
