const assert = require('node:assert/strict');
const {chromium, expect} = require('@playwright/test');

(async () => {
  const [key, invoiceId, receiptId] = process.argv.slice(2);
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1', 'Solo se admite el servidor QA local.');
  assert.match(key, /^QAR01[0-9a-f]+$/);
  assert.match(invoiceId, /^\d+$/); assert.match(receiptId, /^\d+$/);
  const browser = await chromium.launch();
  try {
    for (const target of [
      {suffix:'N', label:'Factura QF1-'+key+'A', route:'registro-factura', id:invoiceId},
      {suffix:'BOL', label:'Boleta QB1-'+key+'R', route:'registro-boleta', id:receiptId},
    ]) {
      const page=await browser.newPage({baseURL:baseURL.href, viewport:{width:1366,height:820}});
      try {
        const response=await page.goto('/views/reportes/analisis?report=R07',{waitUntil:'domcontentloaded'});
        assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
        await page.getByLabel('Desde',{exact:true}).fill('2039-03-01');
        await page.getByLabel('Hasta',{exact:true}).fill('2039-03-31');
        await page.getByRole('searchbox',{name:'Documento o cliente'}).fill(key+target.suffix);
        await page.getByRole('button',{name:'Consultar',exact:true}).click();
        const link=page.getByRole('link',{name:target.label,exact:true});
        await expect(link).toBeVisible();
        await link.click();
        const destination=new URL('/views/facturacion/'+target.route,baseURL);
        destination.searchParams.set('record_id',target.id);
        await expect(page).toHaveURL(destination.href);
        await expect(page.locator('input[name="id_factura"]')).toHaveValue(target.id,{timeout:30000});
        await expect(page.locator('input[name="facturacion_nro"]')).toHaveValue(key+(target.suffix==='N'?'A':'R'));
      } finally { await page.close(); }
    }
    process.stdout.write('PASS R07 origin navigation loads invoice and receipt in QA\n');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
