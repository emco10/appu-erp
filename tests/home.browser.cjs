const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');
const path = require('node:path');

(async () => {
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1');
  const browser = await chromium.launch();
  try {
    for (const width of [1330, 390, 1024, 1189]) {
      const page = await browser.newPage({baseURL: baseURL.href, viewport: {width, height: 860}});
      await page.mouse.move(width - 80, 500);
      const response = await page.goto('/views/home', {waitUntil:'domcontentloaded'});
      assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
      const cards = page.locator('.appu-home .small-box');
      await expect(cards).toHaveCount(16);
      await expect(page.getByText('Alertas de vencimiento')).toBeVisible();
      await expect(page.locator('#dashboard-net-sales')).toBeVisible();
      await expect(page.locator('#appu-report-results')).toHaveCount(0);
      if (width === 1189) {
        await page.locator('[data-widget=pushmenu]').first().click();
        await expect(page.locator('body')).toHaveClass(/sidebar-collapse/);
      }
      await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.all(document.getAnimations().filter(a => a instanceof CSSTransition).map(a => a.finished.catch(() => {})));
      });
      if (width >= 992 && width !== 1189) {
        await expect.poll(() => page.locator('.appu-home').evaluate(el =>
          el.getBoundingClientRect().left >= document.querySelector('.main-sidebar').getBoundingClientRect().right
        )).toBe(true);
      }
      await page.screenshot({path:path.resolve(__dirname, '../output/reporting/inicio-' + width + '.png')});
      const collisions = await cards.evaluateAll(boxes => boxes.filter(box => {
        const icon = box.querySelector('.icon > *').getBoundingClientRect();
        const label = box.querySelector('p').getBoundingClientRect();
        return label.right > icon.left + 1 || box.scrollWidth > box.clientWidth + 1;
      }).map(box => box.querySelector('p').innerText));
      assert.deepEqual(collisions, [], 'Label overlapping icon at width ' + width + ' ' + collisions.join(', '));
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      await page.getByRole('link', {name: 'Ver análisis detallado'}).click();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(new URL(page.url()).searchParams.get('report'), 'R32');
      console.log('PASS executive home and R32 at ' + width + 'px');
      await page.close();
    }
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
