const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');

(async function () {
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1');
  const browser = await chromium.launch();
  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({ baseURL: baseURL.href, viewport: { width, height: 820 } });
      let release;
      let intercepted;
      const waiting = new Promise(resolve => { intercepted = resolve; });
      const blocked = new Promise(resolve => { release = resolve; });
      await page.route('**/modules/inventory/documents.php?action=master*', async route => {
        intercepted();
        await blocked;
        await route.continue();
      });
      const response = await page.goto('/views/productos/entrada-inventario', { waitUntil: 'domcontentloaded' });
      assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
      await waiting;
      await expect(page.locator('#appu-startup-status')).toHaveText('Cargando pantalla…');
      await expect(page.locator('#inventory-document-form')).toBeHidden();
      release();
      await expect(page.locator('#inventory-document-form')).toBeVisible();
      await expect(page.locator('#appu-startup-panel')).toBeHidden();

      await page.route('**/ajax/actualizar-stock.js*', route => route.abort(), { times: 1 });
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('#appu-startup-retry')).toBeVisible();
      await expect(page.locator('#inventory-document-form')).toBeHidden();
      await Promise.all([
        page.waitForEvent('domcontentloaded'),
        page.locator('#appu-startup-retry').click()
      ]);
      await expect(page.locator('#inventory-document-form')).toBeVisible();
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);

      await page.route('**/modules/inventory/documents.php?action=master*', route => route.fulfill({
        status: 503, json: { error: 'Catálogo no disponible' }
      }), { times: 1 });
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('#appu-startup-status')).toContainText('No se pudieron cargar los datos');
      await expect(page.locator('#appu-startup-retry')).toBeVisible();
      await expect(page.locator('#inventory-document-form')).toBeHidden();

      await page.route('**/modules/gestion/configuracion.php', route => route.fulfill({
        status: 503, json: { error: 'Configuración no disponible' }
      }), { times: 1 });
      await page.goto('/views/gestion/index', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#management-load-status')).toContainText('No se pudo actualizar datos generales');
      await expect(page.locator('#management-refresh')).toBeEnabled();
      await expect(page.locator('#appu-startup-panel')).toBeHidden();
      await page.close();
    }
    console.log('PASS Chromium carga real, catálogo lento, fallo de script y recuperación a 1366/390 px');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
