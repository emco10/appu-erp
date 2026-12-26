const {chromium,expect}=require('@playwright/test');
const assert=require('node:assert/strict');
(async()=>{
  const baseURL=new URL(process.env.APPU_QA_URL||'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    const page=await browser.newPage({baseURL:baseURL.href,viewport:{width:1075,height:880}});
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    const name='Distribuidora de prueba <b>QA</b>';
    const quote={CODIGOID:10,CODIGO:'OF-0000010',CLIENTNAME:name,FECREG:'20/12/2026',TOTAL_NET:'1332.40',ESTADO:1,CURRENCY:'ME'};
    await page.route('**/cotizaciones/filtrar-cotizaciones.php',r=>r.fulfill({json:[quote,{...quote,CODIGOID:9,ESTADO:2,CODIGO:'OF-0000009'},{...quote,CODIGOID:8,LINKED:true,CODIGO:'OF-0000008'}]}));
    await page.route('**/modules/logistica/guias.php',r=>r.fulfill({json:{guides:[{id:7,number:'T001-0000007',source_type:'sales_order',source_id:22,destination_address:'Av. Comercial 123, Lima',transfer_date:'2026-12-20',warehouse_code:'ALM01',transport_mode:'Privado',status:'Registrada',inventory_posted:1,unbilled_quantity:1}]}}));
    await page.route('**/modules/sunat/panel.php*',r=>r.fulfill({json:{summary:{accepted:1},series:[],documents:[{source_type:'invoice',source_id:10,series:'F001',number:'0000009',document_date:'2026-12-20',customer_name:name,total_net:1332.4,currency:'USD',effective_status:'accepted',sunat_description:'Aceptado',xml_path:true,cdr_path:true}]}}));
    await page.route('**/modules/ventas/solicitudes-comerciales.php',r=>r.fulfill({json:{requests:[{id:22,status:'OPEN',external_reference:name,received_at:'2026-12-20 09:00:00'}]}}));
    for (const [path,table] of [['cotizacion/resumen-cotizaciones','table-cotizaciones'],['logistica/guias','table-remission-guides'],['facturacion/panel-sunat','sunat-documents'],['ventas/solicitudes-comerciales','cycle-list']]) {
      const response=await page.goto('/views/'+path);
      assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
      const target=page.locator('#'+table), first=target.locator('tbody tr').first();
      await expect(first.locator('button,a').first()).toBeVisible({timeout:10000});
      if (table==='table-cotizaciones'||table==='sunat-documents') await expect(first).toContainText('US$ 1,332.40');
      await expect(target.locator('b')).toHaveCount(0);
      if (table==='table-cotizaciones') await expect(target.locator('summary')).toHaveCount(1);
      for(const width of [1075,390,1366]) {
        await page.setViewportSize({width,height:880});
        await page.waitForTimeout(430);
        if(table!=='cycle-list') {
          await first.locator('summary').click();
          await expect(first.locator('details .btn').last()).toBeVisible();
        }
        const size=await target.evaluate(t=>{const z=t.closest('.summary-zone');return [z.scrollWidth-z.clientWidth,document.documentElement.scrollWidth-innerWidth]});
        assert.ok(size.every(n=>n<=1),table+' desborda a '+width);
        await page.keyboard.press('Escape');
      }
      if(table==='table-remission-guides') {
        await page.locator('#guide-number-filter').fill('XYZ');
        await page.locator('#guide-filters [type=submit]').click();
        await expect(first).not.toContainText('T001');
        await page.locator('#guide-filters [type=reset]').click();
        await expect(first).toContainText('T001');
      }
    }
    assert.deepEqual(errors,[]);
    console.log('PASS ofertas, entregas, panel SUNAT y solicitudes en tres anchos');
  }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
