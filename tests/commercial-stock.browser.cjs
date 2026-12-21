const assert = require('node:assert/strict');
const {chromium, expect} = require('@playwright/test');
const [quote,order,product,warehouse,key,purchase,invoice,receipt] = process.argv.slice(2);
const baseURL = new URL(process.env.APPU_QA_URL);
assert.equal(baseURL.hostname,'127.0.0.1');
(async () => {
  const browser = await chromium.launch();
  try {
    for (const width of [1366,390]) {
      const page = await browser.newPage({baseURL:baseURL.href,viewport:{width,height:850}});
      const errors=[];
      page.on('pageerror',error=>errors.push(error.message));
      await page.addInitScript(() => {
        Object.defineProperty(navigator,'canShare',{value:({files})=>files.length===1});
        Object.defineProperty(navigator,'share',{value:async ({files})=>{
          window.qaSharedFile = [files[0].name,files[0].type,await files[0].slice(0,5).text()];
        }});
      });
      const visit = async path => {
        const r=await page.goto(path,{waitUntil:'domcontentloaded'});
        assert.match(r.headers()['x-appu-qa-database']||'',/_qa$/);
      };
      for (const [route,id,name,form] of [
        ['cotizacion/registro-cotizacion',quote,'Oferta','#FRM_INSERT_COTIZACION'],
        ['ventas/resumen-ordenes-venta',order,'Orden','#sales-order-create-form']
      ]) {
        await visit('/views/'+route+'?record_id='+id);
        const button=page.locator(form+' .appu-sales-copy');
        await expect(button).toBeVisible({timeout:10000});
        await button.click();
        const filename=name+'-'+key+'.pdf';
        await expect(page.locator('#sales-copy-download')).toHaveAttribute('download',filename);
        await page.screenshot({path:'output/reporting/'+name+'-'+width+'.png'});
        await page.locator('#sales-copy-share').click();
        await expect.poll(()=>page.evaluate(()=>window.qaSharedFile)).toEqual([filename,'application/pdf','%PDF-']);
        const download=page.waitForEvent('download');
        await page.locator('#sales-copy-download').click();
        assert.equal((await download).suggestedFilename(),filename);
        await page.locator('#sales-copy-close').click();
        await expect(page.locator('#sales-copy-dialog')).toBeHidden();
        await page.locator(name==='Oferta'?'#quotation-edit':'#sales-order-edit').click();
        await expect(button).toBeHidden();
      }
      for (const route of ['cotizacion/resumen-cotizaciones','ventas/resumen-ordenes-venta']) {
        await visit('/views/'+route);
        await page.locator('tbody tr').filter({hasText:key}).locator('.appu-sales-copy').first().click({timeout:10000});
        await expect(page.locator('#sales-copy-download')).toBeVisible();
        await page.locator('#sales-copy-close').click();
      }
      await visit('/views/ordenes/resumen-ordenes');
      await page.locator('tbody tr').filter({hasText:key}).locator('.appu-sales-copy').first().click({timeout:10000});
      await expect(page.locator('#sales-copy-download')).toHaveAttribute('download','Orden-compra-'+key+'.pdf');
      await page.locator('#sales-copy-close').click();
      await visit('/views/ordenes/orden-de-compra?record_id='+purchase);
      await page.locator('.appu-sales-copy').click({timeout:10000});
      await expect(page.locator('#sales-copy-download')).toHaveAttribute('download','Orden-compra-'+key+'.pdf');
      await page.locator('#sales-copy-close').click();
      for (const [type,id] of [['invoice',invoice],['receipt',receipt]]) {
        const result=page.waitForResponse(r=>r.url().includes('raw=1'),{timeout:10000});
        await page.goto('/modules/facturacion/pdf-documento.php?type='+type+'&id='+id);
        await expect(page.locator('link[rel=icon]')).toHaveAttribute('href',/favicon\.ico\?v=/);
        assert.match((await result).headers()['content-type'],/application\/pdf/);
        await expect(page.locator('a[download]')).toHaveAttribute('download',/\.pdf$/);
      }
      await visit('/views/productos/stock-por-almacen');
      await expect(page.locator('#stock-results')).toBeVisible();
      await page.selectOption('#stock-product',product);
      await page.selectOption('#stock-warehouse',warehouse);
      await page.locator('[data-stock=expiring]').click();
      await expect(page.locator('#stock-next')).toHaveText('1');
      await expect(page.locator('#stock-query-table tbody')).toContainText(key+'-30');
      await page.locator('[data-stock=expired]').click();
      await expect(page.locator('#stock-expired')).toHaveText('1');
      await expect(page.locator('#stock-query-table tbody')).toContainText('Vencido');
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      await page.screenshot({path:'output/reporting/stock-'+width+'.png'});
      const csv = page.waitForEvent('download');
      await page.locator('#stock-query-export').click();
      const csvBytes = await require('node:fs/promises').readFile(await (await csv).path(),'utf8');
      assert.ok(csvBytes.includes(key+'--1') && !csvBytes.includes(key+'-30'));
      await page.locator('#stock-query-table a').first().click();
      const report=new URL(page.url()).searchParams;
      assert.equal(report.get('report'),'R09');
      assert.equal(report.get('product_id'),product);
      assert.equal(report.get('warehouse_id'),warehouse);
      assert.deepEqual(errors,[]);
      console.log('PASS sales documents, share mock, downloads, stock shortcuts and Kardex at '+width);
      await page.close();
    }
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
