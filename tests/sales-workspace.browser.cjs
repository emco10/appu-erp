const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');

async function run() {
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1', 'La prueba requiere un servidor QA local');
  const browser = await chromium.launch();
  const orderRoute = '/views/ventas/resumen-ordenes-venta';
  const quotationRoute = '/views/cotizacion/registro-cotizacion?mode=create';
  const headings = ['Datos del documento', 'Artículos', 'Totales y datos adicionales'];

  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({ baseURL: baseURL.href, viewport: { width, height: 820 } });
      const jsErrors = [];
      page.on('pageerror', error => jsErrors.push(error.message));
      page.on('dialog', async dialog => {
        jsErrors.push(dialog.message());
        await dialog.dismiss();
      });
      async function open(route) {
        const response = await page.goto(route);
        assert.equal(response.status(), 200);
        assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
      }

      await open(quotationRoute);
      const quotation = page.locator('#FRM_INSERT_COTIZACION');
      await expect(quotation).toHaveAttribute('data-document-mode', 'CREATE');
      await expect(quotation.locator('h2')).toHaveText(headings);
      await expect(quotation.getByRole('columnheader')).toHaveCount(12);
      const quoteColumns = await quotation.getByRole('columnheader').allTextContents();
      await expect(quotation.getByRole('button', { name: 'Agregar artículo' })).toBeVisible();
      await expect(page.locator('.appu-doc-save')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);

      await open(orderRoute);
      await page.getByRole('button', { name: 'Nuevo', exact: true }).click();
      const order = page.locator('#sales-order-create-form');
      await expect(order).toHaveAttribute('data-document-mode', 'CREATE');
      await expect(order.locator('h2')).toHaveText(headings);
      await expect(order.getByRole('columnheader')).toHaveText(quoteColumns);
      await expect(page.locator('#sales-order-list')).toBeHidden();
      await expect(page.getByRole('heading', { name: 'Orden de venta', exact: true })).toBeFocused();
      await expect(order.getByRole('button', { name: 'Guardar y consultar' })).toBeVisible();
      await expect(order.locator('.sales-order-line')).toHaveCount(1);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
      if (width === 390) {
        const grid = await order.locator('.appu-document-grid-wrap').evaluate(el => ({
          width: el.clientWidth, content: el.scrollWidth
        }));
        assert.ok(grid.content > grid.width, 'La grilla debe desplazarse dentro de su propia región');
      }

      await order.getByRole('button', { name: 'Agregar artículo' }).click();
      await expect(order.locator('.sales-order-line')).toHaveCount(2);
      await order.getByRole('button', { name: 'Quitar artículo' }).last().click();
      await expect(order.locator('.sales-order-line')).toHaveCount(1);
      await order.getByRole('button', { name: 'Volver al listado' }).click();
      await expect(page.getByText('Hay cambios sin guardar', { exact: true })).toBeVisible();
      await page.getByRole('button', { name: 'Descartar y continuar' }).click();
      await expect(order).toBeHidden();
      await expect(page.locator('#sales-order-list')).toBeVisible();
      await expect(page.locator('#btn-new-sales-order')).toBeFocused();
      assert.deepEqual(jsErrors, []);
      await page.close();
    }
    console.log('PASS Chromium fichas de Ventas: secciones y columnas compartidas, teclado, descarte y 1366/390 px');
  } finally {
    await browser.close();
  }
}

run().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
