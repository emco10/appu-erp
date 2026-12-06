const assert = require('node:assert/strict');
const {chromium, expect} = require('@playwright/test');

(async () => {
  const base = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(base.hostname, '127.0.0.1');
  const browser = await chromium.launch();
  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({baseURL: base.href, viewport: {width, height: 820}});
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.route('**/modules/facturacion/filtrar-doc.php', route => route.fulfill({json: [{ID: 1, SERIES_NUMBER: 'FC01-0000001', DATE: '05/12/2026', CUSTOMER: 'CLIENTE CON NOMBRE COMERCIAL LARGO DE PRUEBA', TOTAL_NET: '34.50', STATUS_ID: 1, STATUS: 'Vigente', SELLER_NAME: 'Administrador'}]}));
      const response = await page.goto('/views/facturacion/resumen-notas-credito');
      assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
      const menu = page.locator('#table-facturas details');
      await expect(menu.locator('summary')).toBeVisible();
      await expect(menu).not.toHaveAttribute('open', '');
      await menu.locator('summary').click();
      await expect(menu.locator('[data-sales-status="2"]')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
      assert.deepEqual(errors, []);
      await page.close();
      console.log('PASS credit note browser ' + width);
    }
  } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
