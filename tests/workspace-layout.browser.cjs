const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');

async function run() {
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1', 'La prueba requiere un servidor QA local');
  const browser = await chromium.launch();
  const layouts = ['dashboard', 'document', 'master', 'operations', 'query', 'settings'];
  const profiles = new Set();
  let count = 0;

  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({ baseURL: baseURL.href, viewport: { width, height: 820 } });
      await page.goto('/views/home', { waitUntil: 'domcontentloaded' });
      const routes = await page.locator('#appu-sidebar-navigation a[href]').evaluateAll(links =>
        [...new Set(links.map(link => new URL(link.href).pathname))]
      );
      assert.ok(routes.length >= 40, 'La revisión tiene que cubrir el catálogo completo de navegación');
      for (const route of routes) {
        const response = await page.goto(route, { waitUntil: 'domcontentloaded' });
        assert.equal(response.status(), 200, route);
        assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
        const shell = page.locator('body.appu-workspace');
        const layout = await shell.getAttribute('data-appu-layout');
        assert.ok(layouts.includes(layout), route + ' requiere un patrón visual');
        profiles.add(layout);
        await expect(page.locator('.content-wrapper').first()).toBeVisible();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width, route + ' desborda la pantalla');
        const gutter = await shell.evaluate(element => getComputedStyle(element).getPropertyValue('--appu-workspace-gutter'));
        assert.ok(gutter.trim(), route + ' requiere cargar la hoja visual compartida');
        count++;
      }

      await page.goto('/views/logistica/guias', { waitUntil: 'domcontentloaded' });
      await page.locator('#btn-new-remission-guide').click();
      const guide = page.locator('#remission-guide-form');
      await expect(guide).toBeVisible();
      await expect(guide.locator('h2')).toHaveText(['Datos del documento', 'Artículos', 'Transporte y datos adicionales']);
      await expect(guide.getByRole('button', { name: 'Guardar y consultar' })).toBeVisible();
      await guide.getByRole('button', { name: 'Volver al listado' }).click();
      await expect(guide).toBeHidden();
      await expect(page.locator('#btn-new-remission-guide')).toBeFocused();
      await page.close();
    }
    assert.deepEqual([...profiles].sort(), layouts);
    console.log('PASS Chromium revisión de seis patrones de interfaz en ' + count + ' vistas de 1366/390 px; Entrega a página completa');
  } finally {
    await browser.close();
  }
}

run().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
