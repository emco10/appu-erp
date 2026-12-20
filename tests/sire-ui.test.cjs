const { test } = require('node:test');
const assert = require('node:assert/strict');
const { setup } = require('./ui-harness.cjs');

async function create(settings = {}) {
  return setup('views/gestion/sire.php', ['ajax/sire.js'], '', settings);
}

test('SIRE conserva comillas de una respuesta como datos sin inyectar atributos en los botones',async()=>{
  const t=await create();try{
    const payload='123456789012" autofocus onfocus="window.__xss=1';
    t.$('#sire-tickets').trigger('click');
    t.requests.at(-1).deferred.resolve({data:{tickets:[{ticket:payload,period:t.$('#sire-period').val().replace('-',''),can_download:true,status:'completed',status_description:'Terminado',files:[{name:'file.zip'}]}],pagination:{total:1}}});
    const button=t.$('[data-sire-download]');
    assert.equal(button.attr('data-ticket'),payload);
    assert.equal(button.attr('data-period'),t.$('#sire-period').val().replace('-',''));
    assert.equal(t.$('#sire-ticket-table [onfocus],#sire-ticket-table [autofocus]').length,0);
    assert.equal(t.window.__xss,undefined);
  }finally{t.dom.window.close();}
});

test('SIRE no consulta al abrir ni al cambiar libro/período; consulta solo al pulsar un botón', async () => {
  const t = await create();
  try {
    assert.equal(t.requests.length, 0);
    t.$('#sire-book').val('140000').trigger('change');
    t.$('#sire-period').val('2026-10').trigger('change');
    assert.equal(t.requests.length, 0);
    t.$('#sire-periods').trigger('click');
    t.$('#sire-periods').trigger('click');
    assert.equal(t.requests.length, 1);
    assert.equal(t.requests[0].method, 'GET');
    assert.equal(t.requests[0].data.book, '140000');
    t.requests[0].deferred.resolve({ data: { periods: [{ period: '202610', status_description: '<img src=x onerror=alert(1)>' }] } });
    assert.equal(t.$('#sire-period-list img').length, 0);
    assert.match(t.$('#sire-period-list').text(), /<img/);
    await t.flush();
    assert.equal(t.requests.length, 1);
  } finally { t.dom.window.close(); }
});

test('SIRE exporta manualmente una sola vez por clic y conserva el ticket sin consultar automáticamente', async () => {
  const t = await create();
  try {
    t.$('#sire-period').val('2026-10');
    t.$('#sire-export').trigger('click');
    t.$('#sire-export').trigger('click');
    assert.equal(t.requests.length, 1);
    assert.equal(t.requests[0].method, 'POST');
    assert.equal(t.requests[0].data.period, '202610');
    t.requests[0].deferred.resolve({ data: { ticket: '20260300000131' } });
    assert.equal(t.$('#sire-ticket').val(), '20260300000131');
    assert.match(t.$('#sire-status').text(), /Consultar tickets/);
    await t.flush();
    assert.equal(t.requests.length, 1);
    assert.equal(t.$('#sire-export').prop('disabled'), false);
  } finally { t.dom.window.close(); }
});

test('SIRE de consulta oculta y bloquea exportación; conserva datos cuando el API está pendiente de configurar', async () => {
  const t = await create({ can: permission => permission === 'management.view' });
  try {
    assert.equal(t.$('#sire-export').css('display'), 'none');
    t.$('#sire-export').trigger('click');
    assert.equal(t.requests.length, 0);
    t.$('#sire-period').val('2026-10');
    t.$('#sire-ticket').val('20260300000131');
    t.$('#sire-proposal').trigger('click');
    t.requests[0].deferred.reject({ status: 503, responseJSON: { message: 'SIRE pendiente de configurar.' } });
    assert.equal(t.$('#sire-ticket').val(), '20260300000131');
    assert.equal(t.$('#sire-period').val(), '2026-10');
    assert.match(t.$('#sire-status').text(), /pendiente de configurar/);
    assert.equal(t.$('#sire-proposal').prop('disabled'), false);
    assert.equal(t.requests.length, 1);
  } finally { t.dom.window.close(); }
});

test('SIRE pagina la propuesta por acción manual y representa datos como texto', async () => {
  const t = await create();
  try {
    t.$('#sire-proposal').trigger('click');
    assert.equal(t.requests.length, 0);
    t.$('#sire-ticket').val('20260300000131');
    t.$('#sire-period').val('2026-10');
    t.$('#sire-proposal').trigger('click');
    t.requests[0].deferred.resolve({ data: { pagination: { total: 70 }, columns: ['RUC', '<script>x</script>'], records: [['20600000001', '<img src=x>']] } });
    assert.equal(t.$('#sire-proposal-table script,#sire-proposal-table img').length, 0);
    assert.match(t.$('#sire-proposal-table tbody').text(), /<img src=x>/);
    assert.equal(t.$('#sire-proposal-next').prop('disabled'), false);
    assert.equal(t.requests.length, 1);
    t.$('#sire-proposal-next').trigger('click');
    assert.equal(t.requests.length, 2);
    assert.equal(t.requests[1].data.page, 2);
    assert.equal(t.requests[1].data.per_page, 50);
  } finally { t.dom.window.close(); }
});

test('SIRE descarta respuestas tardías después de cambiar el libro', async () => {
  const t = await create();
  try {
    t.$('#sire-ticket').val('20260300000131');
    t.$('#sire-period').val('2026-10');
    t.$('#sire-proposal').trigger('click');
    t.$('#sire-book').val('140000').trigger('change');
    t.requests[0].deferred.resolve({ data: { pagination: { total: 1 }, columns: ['OLD BOOK'], records: [['old value']] } });
    assert.equal(t.$('#sire-proposal-table').text().trim(), '');
    assert.equal(t.$('#sire-ticket').val(), '');
    assert.equal(t.requests.length, 1);
  } finally { t.dom.window.close(); }
});

test('SIRE seleccionar un ticket no dispara descargas ni nuevas consultas', async () => {
  const t = await create();
  try {
    t.$('#sire-period').val('2026-10');
    t.$('#sire-filters').trigger('submit');
    t.requests[0].deferred.resolve({ data: { pagination: { total: 1 }, tickets: [{ ticket: '20260300000131', period: '202610', process_code: '10', can_preview: true, can_download: true, status: 'completed', status_description: 'Terminado', files: [{ name: 'proposal.zip' }] }] } });
    t.$('[data-sire-use]').trigger('click');
    assert.equal(t.$('#sire-ticket').val(), '20260300000131');
    assert.equal(t.requests.length, 1);
    assert.match(t.$('#sire-status').text(), /Ticket seleccionado/);
  } finally { t.dom.window.close(); }
});

test('SIRE muestra un fallo de descarga sin perder el formulario y sin reintentar automáticamente', async () => {
  let downloads = 0;
  const t = await create({ beforeScripts: window => {
    window.fetch = async () => { downloads++; return { ok: false, json: async () => ({ message: 'El ticket todavía está en proceso.' }) }; };
  } });
  try {
    t.$('#sire-period').val('2026-10');
    t.$('#sire-ticket').val('20260300000131');
    t.$('#sire-download').trigger('click');
    await t.flush();
    assert.equal(downloads, 1);
    assert.match(t.$('#sire-status').text(), /todavía está en proceso/);
    assert.equal(t.$('#sire-ticket').val(), '20260300000131');
    assert.equal(t.$('#sire-download').prop('disabled'), false);
    assert.equal(t.requests.length, 0);
  } finally { t.dom.window.close(); }
});

test('SIRE separa las propuestas de aceptaciones, registros, archivos ocultos y procesos pendientes', async () => {
  const t = await create();
  try {
    t.$('#sire-period').val('2026-10');
    t.$('#sire-tickets').trigger('click');
    const base = { period: '202610', status: 'completed', process_code: '10', can_download: true, can_preview: true, files: [{ name: 'a.zip' }] };
    const tickets = [
      { ...base, ticket: '20260300000131', process_label: 'Exportación de propuesta' },
      { ...base, ticket: '20260300000132', process_code: '2', process_label: 'Aceptación de propuesta', files: [], can_preview: false, can_download: false },
      { ...base, ticket: '20260300000133', process_code: '5', files: [{ name: 'part1.zip' }, { name: 'part2.zip' }], can_preview: false },
      { ...base, ticket: '20260300000134', status: 'processing' },
      { ...base, ticket: '20260300000135', status: 'failed' },
      { ...base, ticket: '20260300000136', can_download: false }
    ];
    t.requests[0].deferred.resolve({ data: { tickets, pagination: { total: 6 } } });
    const rows = t.$('#sire-ticket-table tbody tr');
    assert.equal(rows.length, 6);
    assert.equal(rows.find('[data-sire-use]').length, 1);
    assert.equal(rows.find('[data-sire-download]').length, 3);
    assert.match(rows.eq(1).text(), /Aceptación de propuesta.*Sin ZIP/);
    assert.equal(rows.eq(1).find('button').length, 0);
    assert.equal(rows.eq(2).find('[data-sire-download="1"]').attr('title'), 'part2.zip');
    for (const row of tickets.slice(1)) {
      t.$('#sire-ticket').val(row.ticket).trigger('input');
      assert.equal(t.$('#sire-download').prop('disabled'), true);
      assert.equal(t.$('#sire-proposal').prop('disabled'), true);
    }
    rows.eq(0).find('[data-sire-use]').trigger('click');
    assert.equal(t.$('#sire-download').prop('disabled'), false);
    t.$('#sire-proposal').trigger('click');
    t.requests[1].deferred.resolve({data:{records:[['dato']], columns:['campo'], pagination:{ total:1 }}});
    assert.match(t.$('#sire-proposal-table').text(), /dato/);
    t.$('#sire-ticket').val(tickets[1].ticket).trigger('input');
    assert.equal(t.$('#sire-proposal-table').text(), '');
    assert.equal(t.requests.length, 2);
  } finally { t.dom.window.close(); }
});

test('SIRE descarta el ZIP si se cambia de período durante la descarga', async () => {
  let resolveFile, created = false;
  const t = await create({ beforeScripts: window => {
    window.fetch = async () => ({ ok: true, blob: () => new Promise(resolve => { resolveFile = resolve; }) });
    window.URL.createObjectURL = () => { created = true; };
  } });
  try {
    t.$('#sire-period').val('2026-10');
    t.$('#sire-ticket').val('20260300000131');
    t.$('#sire-download').trigger('click');
    await t.flush();
    t.$('#sire-period').val('2026-11').trigger('change');
    resolveFile({});
    await t.flush();
    assert.equal(created, false);
    assert.match(t.$('#sire-status').text(), /Selección actualizada/);
  } finally { t.dom.window.close(); }
});

test('RCE diferencia el CSV anterior, la solicitud nueva y la propuesta TXT sin otro envío', async () => {
  const t = await create();
  try {
    const base = { book:'080000', period:'202610', process_code:'10', status:'completed', can_download:true };
    const old = { ...base, ticket:'20260300000130', files:[{name:'old.zip',format:'CSV'}], can_preview:false };
    const fresh = { ...base, ticket:'20260300000131', files:[{name:'new.zip',format:'TXT'}], can_preview:true };
    t.$('#sire-period').val('2026-10');
    t.$('#sire-tickets').trigger('click');
    t.requests[0].deferred.resolve({data:{book:base.book,tickets:[old]}});
    const text = () => t.$('#sire-ticket-table tbody').text();
    assert.match(text(),/CSV · Solo descarga/);
    t.$('#sire-export').trigger('click');
    assert.equal(t.requests[1].data.book,base.book);
    t.requests[1].deferred.resolve({data:{book:base.book,period:base.period,ticket:fresh.ticket}});
    assert.ok(!text().includes(old.ticket) && text().includes(fresh.ticket));
    assert.equal(t.$('#sire-download').prop('disabled'),true);
    assert.equal(t.requests.length,2);
    for (const rows of [[old],[fresh,old]]) {
      t.$('#sire-tickets').trigger('click');
      t.requests.at(-1).deferred.resolve({data:{book:base.book,tickets:rows}});
      assert.equal(t.$('#sire-proposal').prop('disabled'),rows.length===1);
    }
    assert.match(text(),/Solicitado ahora/);
    assert.match(text(),/RCE · 10\/2026/);
    t.$('#sire-proposal').trigger('click');
    assert.equal(t.requests.at(-1).data.ticket,fresh.ticket);
    t.requests.at(-1).deferred.resolve({data:{...fresh,columns:['Periodo'],records:[['202610']],pagination:{total:1}}});
    assert.match(t.$('#sire-source').text(),/RCE.*20260300000131/);
    t.$('#sire-book').val('140000').trigger('change');
    assert.equal(text()+t.$('#sire-source,#sire-context,#sire-proposal-table').text(),'');
    assert.equal(t.requests.filter(r=>r.method==='POST').length,1);
  } finally { t.dom.window.close(); }
});

test('SIRE rechaza filas, propuestas y respuestas de otro contexto y rotula los ZIP conjuntos', async () => {
  const t = await create();
  try {
    t.$('#sire-period').val('2026-10');
    const row = { book:'080000',period:'202610',ticket:'20260200000130',status:'completed',can_download:true,
      process_code:'5',files:[{name:'a.zip',label:'RCE 8.4'},{name:'b.zip',label:'RCE 8.5 · No domiciliados'}] };
    for (const wrong of [{book:'140000'},{period:'202609'},{period:'" onfocus="bad'}]) {
      t.$('#sire-tickets').trigger('click');
      t.requests.at(-1).deferred.resolve({data:{book:row.book,tickets:[{...row,...wrong}]}});
      assert.match(t.$('#sire-status').text(),/no coincide/);
      assert.equal(t.$('#sire-ticket-table tbody button').length,0);
    }
    t.$('#sire-tickets').trigger('click');
    t.requests.at(-1).deferred.resolve({data:{book:row.book,tickets:[row]}});
    assert.match(t.$('[data-sire-download="1"]').text(),/RCE 8.5/);
    t.$('#sire-ticket').val('20260300000132').trigger('input');
    for (const wrong of [{book:'140000'},{period:'202612'},{ticket:'20260300000133'}]) {
      t.$('#sire-proposal').trigger('click');
      t.requests.at(-1).deferred.resolve({data:{...wrong,columns:['Registro'],records:[['inconsistente']]}});
      assert.equal(t.$('#sire-proposal-table').text(),'');
      assert.match(t.$('#sire-status').text(),/no coincide/);
    }
  } finally { t.dom.window.close(); }
});
