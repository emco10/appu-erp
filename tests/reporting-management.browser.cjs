const assert = require('node:assert/strict');
const {chromium, expect} = require('@playwright/test');

(async () => {
  const baseURL = new URL(process.env.APPU_QA_URL);
  assert.equal(baseURL.hostname, '127.0.0.1');
  const browser = await chromium.launch();
  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({baseURL: baseURL.href, viewport:{width, height:850}});
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      const visit = async (code) => {
        const response = await page.goto('/views/reportes/analisis?report=' + code, {waitUntil:'domcontentloaded'});
        assert.equal(response.headers()['x-appu-qa-database'], 'db_appu_qa');
        await expect(page.locator('#appu-report-source')).toContainText('Corte', {timeout:15000});
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), code + ' ancho ' + width);
      };
      for (const code of ['R19','R23','R24','R26','R27','R34','R32','R36']) await visit(code);
      const link = page.locator('#appu-report-table a[href*="report=R26"]').first();
      await expect(link).toBeVisible();
      await link.click();
      await expect(page.locator('#appu-report[data-report="R26"] #appu-report-source')).toContainText('Corte');
      assert.deepEqual(errors, []);
      await page.close();
      console.log('PASS informes y navegación R36 a R26 a ' + width + ' px');
    }
  } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
