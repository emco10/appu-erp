const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');

(async () => {
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1', 'La prueba requiere un servidor QA local.');
  const browser = await chromium.launch();
  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({baseURL: baseURL.href, viewport: {width, height: 820}});
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      const response = await page.goto('/views/reportes/analisis');
      assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
      await page.getByRole('link', {name: /Disponibilidad por almac/}).last().click();
      await expect(page.getByRole('heading', {name: /Disponibilidad por almac/})).toBeVisible();
      const search = page.getByRole('searchbox', {name: 'SKU, nombre o marca'});
      await search.fill('APPU-QA-SIN-RESULTADOS');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.getByRole('status').filter({hasText: 'Sin registros para los filtros aplicados.'})).toBeVisible();
      await page.getByRole('button', {name: 'Limpiar', exact: true}).click();
      await expect(search).toHaveValue('');
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await page.close();
    }
  } finally {
    await browser.close();
  }
  console.log('PASS Chromium reporting catalog, filters, reset, empty state and responsive layout');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
