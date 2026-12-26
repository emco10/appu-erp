const { chromium, expect } = require('@playwright/test');
const assert = require('node:assert/strict');
(async()=>{
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    const page=await browser.newPage({baseURL:baseURL.href,viewport:{width:1075,height:815}});
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    const row={id:22,number:'OV-0000022',quotation_number:'CT-000053',customer_name:'DISTRIBUIDORA DE ARTÍCULOS DE PRUEBA S.A.C.',issue_date:'2026-12-20',delivery_date:'2026-12-28',total_net:'4136.47',currency:'PEN',status:'Pendiente',delivery_status:'Pendiente'};
    const docs=[row,{...row,id:21,number:'OV-0000021',quotation_number:null,customer_name:'Comercial de prueba',status:'Atendida',delivery_status:'Completa',currency:'USD'}];
    await page.route('**/modules/ventas/ordenes.php*',async route=>{
      const params=new URL(route.request().url()).searchParams;
      if (!params.has('search')) return route.continue();
      const orders=docs.filter(o=>o.number.includes(params.get('order_number')||''));
      return route.fulfill({json:{orders,pagination:{page:1,pages:1,total:orders.length}}});
    });
    const route='/views/ventas/resumen-ordenes-venta';
    const response=await page.goto(route);
    assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
    const active=page.locator('#table-sales-orders tbody tr').first();
    await expect(active.locator('summary')).toBeVisible();
    await expect(active.locator('.appu-sales-copy')).toBeVisible();
    await expect(active.locator('.summary-total')).toHaveText('S/ 4,136.47');
    await expect(page.locator('#table-sales-orders tbody tr').last().locator('details')).toHaveCount(0);
    for(const width of [1075,390,1366,320]) {
      await page.setViewportSize({width,height:815});
      await page.waitForTimeout(480);
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width);
      assert.ok(await page.locator('#sales-order-list .summary-zone').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
      const boxes=await active.locator('.summary-actions > button, summary').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect()));
      assert.equal(boxes.length,4);
      assert.ok(boxes.every(b=>b.height<42 && b.width>=30 && b.right<=width && Math.abs(b.top-boxes[0].top)<2));
      await active.locator('summary').click();
      await expect(active.locator('.js-order-confirm')).toBeVisible();
      await page.keyboard.press('Escape');
      await expect(active.locator('details')).not.toHaveAttribute('open','');
    }
    const requests=[];
    await page.route('**/modules/ventas/ordenes.php', async route=>{
      if (route.request().method()!=='POST') return route.continue();
      requests.push(route.request().postData());
      await route.fulfill({json:{message:'OK'}});
    });
    await active.locator('summary').click();
    await active.locator('.js-order-confirm').click();
    await page.locator('.swal2-cancel').click();
    await active.locator('summary').click();
    await active.locator('.js-order-cancel').click();
    await page.locator('.swal2-textarea').fill('abc');
    await page.locator('.swal2-confirm').click();
    await expect(page.locator('.swal2-validation-message')).toBeVisible();
    await page.locator('.swal2-cancel').click();
    assert.deepEqual(requests,[]);
    await page.locator('#sales-order-number').fill('0022');
    await page.locator('#sales-order-search-form [type=submit]').click();
    await expect(page.locator('#sales-order-page-info')).toContainText('1 registro');
    await page.locator('#sales-order-search-clear').click();
    await expect(page.locator('#sales-order-page-info')).toContainText('2 registros');
    await page.evaluate(()=>{ window.appuCan=()=>false; });
    await page.locator('#btn-refresh-sales-orders').click();
    await expect(active.locator('details')).toHaveCount(0);
    await expect(active.locator('.js-order-view')).toBeVisible();
    await expect(active.locator('.js-order-history')).toBeVisible();
    await expect(page.locator('#m_registro_orden_venta')).toHaveAttribute('href',/resumen-ordenes-venta\?mode=create$/);
    await expect(page.locator('#m_resumen_orden_venta')).toHaveAttribute('href',/resumen-ordenes-venta$/);
    await page.goto(route+'?mode=create');
    await expect(page.locator('#sales-order-create-form')).toHaveAttribute('data-document-mode','CREATE');
    await page.locator('#sales-order-back').click();
    await expect(page.locator('#sales-order-list')).toBeVisible();
    await expect(page).toHaveURL(baseURL.origin+route);
    assert.deepEqual(errors,[]);
    console.log('PASS resumen de órdenes de venta');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
