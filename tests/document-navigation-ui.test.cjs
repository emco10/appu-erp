const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { JSDOM } = require('jsdom');
const source = readFileSync(require('node:path').join(__dirname, '../js/document-navigation.js'), 'utf8');

function setup() {
  const dom = new JSDOM('<form><input id="id" type="hidden" value="20"></form><div id="nav"></div>', {
    url: 'http://localhost/views/ordenes/orden-de-servicio', runScripts: 'outside-only'
  });
  const { window } = dom;
  const { document } = window;
  const host = document.getElementById('nav');
  const id = document.getElementById('id');
  const calls = [];
  window.fetch = (url, options) => new Promise(resolve => calls.push({ url, options, resolve }));
  window.eval(source);
  window.appuMountDocumentNavigation(host, 'service_order', id);
  return { dom, window, calls, id, host, arrow: direction => host.querySelector('[data-record-direction="' + direction + '"]') };
}

const tick = () => new Promise(resolve => setImmediate(resolve));
function resolve(call, id, navigation = {}, ok = true) {
  call.resolve({ ok, json: () => Promise.resolve({ id, total: 3, position: 2, first: '30', prev: '30', next: '10', last: '10', ...navigation }) });
  return tick();
}

test('Las flechas siguen el documento cargado y respetan extremos, cargas y respuestas tardías', async () => {
  const t = setup();
  try {
    const opened = [];
    t.host.addEventListener('appu:record-navigate', event => { event.preventDefault(); opened.push(event.detail); });
    assert.equal(t.calls[0].url.searchParams.get('type'), 'service_order');
    assert.equal(t.calls[0].url.searchParams.get('id'), '20');
    await resolve(t.calls[0], '20');
    assert.equal(t.host.querySelector('[role=status]').textContent, '2 de 3');
    t.arrow('next').click();
    assert.deepEqual(opened, ['10']);
    t.id.closest('form').setAttribute('aria-busy', 'true');
    await tick();
    assert.equal(t.arrow('next').disabled, true);
    t.id.value = '15';
    await tick();
    t.id.value = '10';
    t.id.closest('form').setAttribute('aria-busy', 'false');
    await tick();
    assert.equal(t.calls[1].options.signal.aborted, true);
    await resolve(t.calls[2], '10', { position: 3, prev: '20', next: null });
    await resolve(t.calls[1], '15');
    assert.equal(t.host.querySelector('[role=status]').textContent, '3 de 3');
    assert.equal(t.arrow('next').disabled, true);
    assert.equal(t.arrow('last').disabled, true);
    t.arrow('prev').click();
    assert.deepEqual(opened, ['10', '20']);
  } finally { t.dom.window.close(); }
});

test('Al fallar la consulta las flechas quedan deshabilitadas y aparece una acción de reintento', async () => {
  const t = setup();
  try {
    await resolve(t.calls[0], '99');
    assert.equal(t.arrow('first').disabled, true);
    const retry = t.host.querySelector('[aria-label="Reintentar navegación"]');
    assert.equal(retry.hidden, false);
    retry.click();
    await resolve(t.calls[1], '20');
    assert.equal(retry.hidden, true);
    assert.equal(t.arrow('first').disabled, false);
  } finally { t.dom.window.close(); }
});
