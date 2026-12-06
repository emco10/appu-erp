const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');

(async () => {
  const fixture=JSON.parse(process.env.APPU_QA_COST_FIXTURE || '{}');
  const base=new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(base.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    for (const width of [1366,390]) {
      const page=await browser.newPage({baseURL:base.href,viewport:{width,height:820}});
      const errors=[];page.on('pageerror',error=>errors.push(error.message));
      await page.goto('/views/productos/historial-movimiento');
      const movement=page.locator('#table-movimientos').getByRole('link',{name:String(fixture.movement),exact:true});
      await expect(movement).toHaveAttribute('href',new RegExp('detalle-movimiento\\?record_id='+fixture.movement+'$'));
      await movement.click();
      await expect(page.getByRole('heading',{name:'Detalle de movimiento de inventario'})).toBeVisible();
      await expect(page.locator('.content-wrapper').first()).toContainText('29.2370');
      await expect(page.getByRole('link',{name:'Movimiento #'+fixture.return})).toBeVisible();
      await expect(page.getByRole('link',{name:fixture.number})).toHaveAttribute('href',new RegExp('registro-nota-credito\\?record_id='+fixture.note+'$'));
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      await page.goto('/views/reportes/analisis?report=R09');
      await page.getByRole('searchbox',{name:'SKU, nombre o marca'}).fill(fixture.key);
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await expect(page.locator('#appu-report-table').getByRole('link',{name:String(fixture.movement),exact:true})).toHaveAttribute('href',new RegExp('detalle-movimiento\\?record_id='+fixture.movement+'$'));
      await page.goto('/views/facturacion/resumen-notas-credito');
      await page.locator('[name=factura_numero]').fill(fixture.number);
      await page.locator('#btn-buscar').click();
      const note=page.locator('#table-facturas tbody tr').filter({hasText:fixture.key}).first();
      await expect(note).toContainText('Aceptado');
      await expect(note.locator('.text-success')).toHaveText('Vigente');
      await expect(note.locator('summary')).toHaveText('Más');
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      await page.goto('/views/reportes/analisis?report=R01');
      await page.getByRole('searchbox',{name:'Documento o cliente'}).fill(fixture.key);
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      const fiscal=page.locator('#appu-report-table tbody tr').filter({hasText:'Nota de crédito'}).first();
      await expect(fiscal.locator('.text-success').filter({hasText:'Aceptado'})).toBeVisible();
      assert.deepEqual(errors,[]);await page.close();
    }
    console.log('PASS Chromium movement trace and separate fiscal status at 1366/390');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
