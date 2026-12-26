const assert = require('node:assert/strict');
const {chromium,expect} = require('@playwright/test');
const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
assert.equal(baseURL.hostname,'127.0.0.1');
const docs = [
  {ID:2,SERIES_NUMBER:'FQA-0000002',DATE:'31/12/2025',CUSTOMER:'DISTRIBUIDORA DE ARTÍCULOS DE PRUEBA S.A.C.',TOTAL_NET:'4136.47',CURRENCY:'PEN',STATUS_ID:1,STATUS:'Vigente',SELLER_NAME:'Equipo de ventas'},
  {ID:1,SERIES_NUMBER:'FQA-0000001',DATE:'01/01/2026',CUSTOMER:'Operaciones',TOTAL_NET:'30.00',CURRENCY:'USD',STATUS_ID:2,STATUS:'Anulado',SELLER_NAME:'Equipo de ventas'}
];
(async()=>{
  const browser=await chromium.launch();
  try {
    const page=await browser.newPage({baseURL:baseURL.href,viewport:{width:1075,height:800}});
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/modules/facturacion/filtrar-doc.php',route=>route.fulfill({json:docs}));
    for (const name of ['facturas','boletas','notas-credito']) {
      const response=await page.goto('/views/facturacion/resumen-'+name);
      assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
      const active=page.locator('tbody tr').filter({hasText:'FQA-0000002'}).first();
      await expect(active.locator('summary')).toBeVisible();
      await expect(active.locator('.summary-total')).toHaveText('S/ 4,136.47');
      await expect(page.locator('tbody tr').filter({hasText:'FQA-0000001'}).locator('details')).toHaveCount(0);
      if(name==='boletas') await expect(page.locator('thead')).not.toContainText('Factura');
      for (const width of [1366,1075,390]) {
        await page.setViewportSize({width,height:800});
        await page.waitForTimeout(420);
        await expect(active.locator('[data-sales-status="2"]')).not.toBeVisible();
        if (width>=992) {
          const bounds=await page.locator('.sales-summary').boundingBox();
          const sidebar=await page.locator('.main-sidebar').boundingBox();
          assert.ok(bounds.x>=sidebar.x+sidebar.width-1,'El menú se superpone en '+width);
        }
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width);
        assert.ok(await page.locator('.summary-zone').evaluate(el=>el.scrollWidth<=el.clientWidth+1),name+' tabla '+width);
        const buttons=await active.locator('.summary-actions > a, .summary-actions > button, summary').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().top));
        assert.ok(Math.max(...buttons)-Math.min(...buttons)<2,'Acciones apiladas');
        await active.locator('summary').click();
        await expect(active.locator('[data-sales-status="2"]')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(active.locator('details')).not.toHaveAttribute('open','');
      }
      await page.locator('.summary-sort').selectOption('2-desc');
      await expect(page.locator('tbody tr').first()).toContainText('FQA-0000001');
      await page.locator('.dataTables_filter input').fill('Operaciones');
      await expect(page.locator('.summary-table tbody tr')).toHaveCount(1);
      await page.locator('#btn-reset').click();
      await expect(page.locator('.dataTables_filter input')).toHaveValue('');
      await expect(page.locator('.summary-table tbody tr')).toHaveCount(2);
    }
    for (const route of ['compras/recepciones','productos/conteos-fisicos','logistica/gre']) {
      await page.goto('/views/'+route);
      await page.locator('.summary-access button').click();
      await expect(page.locator('dialog.summary-picker')).toBeVisible();
      await page.keyboard.press('Escape');
    }
    for (const [form,summary] of [
      ['facturacion/registro-factura','resumen-facturas'],['facturacion/registro-boleta','resumen-boletas'],
      ['facturacion/registro-nota-credito','resumen-notas-credito'],['cotizacion/registro-cotizacion','resumen-cotizaciones'],
      ['compras/compra-interna','resumen-compras'],['ordenes/orden-de-compra','resumen-ordenes?tipo=COMPRA'],
      ['ordenes/orden-de-servicio','resumen-ordenes?tipo=SERVICIO'],['productos/registro-producto','listado-producto']
    ]) {
      await page.goto('/views/'+form);
      const link=page.locator('.summary-access a');
      await expect(link).toHaveAttribute('href',summary);
      const target=new URL(summary,page.url());
      await link.click();
      await expect(page).toHaveURL(target.href);
      await page.waitForLoadState('load');
      await expect(page.locator('table.summary-table').first(),form).toBeVisible({timeout:12000});
      if (target.search) await expect(page.locator('[name=ordenes_tipo]')).toHaveValue(target.searchParams.get('tipo'));
    }
    assert.deepEqual(errors,[]);
    console.log('PASS resúmenes en escritorio, barra lateral, móvil, filtros y consulta de registros');
  } finally { await browser.close(); }
})().catch(error=>{ console.error(error); process.exitCode=1; });
