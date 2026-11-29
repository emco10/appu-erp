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
      await page.goto('/views/reportes/analisis?report=R02');
      await expect(page.getByRole('heading', {name: 'Cotizaciones y conversión', exact: true})).toBeVisible();
      await page.getByLabel('Ventana desde la emisión').selectOption('7');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      await expect(page.getByLabel('Clasificación')).toBeVisible();
      await page.getByLabel('Nivel de detalle').selectOption('line');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.getByRole('columnheader', {name: 'Evidencia de línea'})).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await page.goto('/views/reportes/analisis?report=R03');
      await expect(page.getByRole('heading', {name: 'Seguimiento de órdenes de venta', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await page.goto('/views/reportes/analisis?report=R09');
      await expect(page.getByRole('heading', {name: /Kardex por almac/})).toBeVisible();
      const from = page.getByLabel('Desde', {exact: true});
      const to = page.getByLabel('Hasta', {exact: true});
      await expect(from).toHaveValue(/^\d{4}-\d{2}-\d{2}$/);
      await from.fill('2026-02-02');
      await to.fill('2026-02-01');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-status')).toContainText(/fecha inicial/);
      await page.getByRole('button', {name: 'Limpiar', exact: true}).click();
      await expect(from).not.toHaveValue('2026-02-02');
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await page.goto('/views/reportes/analisis?report=R30');
      await expect(page.getByRole('heading', {name: 'Trazabilidad documental', exact: true})).toBeVisible();
      const level = page.locator('select[name="grain"]');
      await level.selectOption('line');
      const lines = page.waitForResponse(response => {
        const url = new URL(response.url());
        return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('grain') === 'line';
      });
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      const responseLines = await lines;
      assert.equal(responseLines.status(), 200);
      await expect(page.getByRole('columnheader', {name: 'Aplicación', exact: true})).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await page.goto('/views/reportes/analisis?report=R31');
      await expect(page.getByRole('heading', {name: 'Calidad e integridad', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-rule-summary').getByRole('columnheader', {name:'Evaluados'})).toBeVisible();
      await page.locator('select[name="rule"]').selectOption('overapplied');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-status')).toContainText('Sin datos suficientes');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await page.goto('/views/productos/evaluar-demanda');
      await expect(page.locator('#demand-form')).toBeVisible();
      await expect(page.locator('#demand-product option').nth(1)).toBeAttached();
      await page.goto('/views/reportes/analisis?report=R11');
      await expect(page.getByRole('heading', {name: 'Demanda no atendida', exact: true})).toBeVisible();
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
