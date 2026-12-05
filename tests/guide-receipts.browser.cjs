const assert=require('node:assert/strict');
const {chromium,expect}=require('@playwright/test');

(async()=>{
  const baseURL=new URL(process.env.APPU_QA_URL||'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    for (const width of [1366,390]) {
      const page=await browser.newPage({baseURL:baseURL.href,viewport:{width,height:820}}),errors=[],writes=[];
      page.on('pageerror',e=>errors.push(e.message));
      const guide={id:123,number:'QA-GUIA',source_type:'sales_order',source_id:1,source_number:'QA-ORDEN',status:'Entregada',
        inventory_posted:1,issue_date:'2026-11-01',transfer_date:'2026-11-01',destination_address:'QA',transport_mode:'PRIVADO'};
      const hostile='<img src=x onerror=alert(1)>';
      let confirmations=[{id:11,received_date:'2026-11-01',status:'ACTIVE',note:hostile}],received='0.000';
      await page.route('**/modules/logistica/guias.php**',async route=>{
        const url=new URL(route.request().url());
        const body=url.searchParams.get('action')==='detail'?{guide,details:[]}:{guides:[guide]};
        await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(body)});
      });
      await page.route('**/modules/logistica/recepciones-cliente.php**',async route=>{
        if(route.request().method()==='POST') {
          const body=new URLSearchParams(route.request().postData()||'');writes.push({action:body.get('action'),csrf:route.request().headers()['x-csrf-token']});
          if(body.get('action')==='create'){received='4.000';confirmations.unshift({id:12,received_date:'2026-11-01',status:'ACTIVE',note:'Registro QA'});}
          else confirmations=confirmations.map(x=>x.id===11?{...x,status:'CANCELLED',cancellation_reason:body.get('reason')}:x);
          await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({confirmation_id:12,message:'Guardado'})});return;
        }
        await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({guide,lines:[{id:9,item_code:'SKU',description:'Artículo QA',quantity:'10.000',received_qty:received}],confirmations})});
      });
      const response=await page.goto('/views/logistica/guias?record_id=123');
      assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
      const section=page.locator('#guide-receipts');await expect(section).toBeVisible();
      await expect(section.getByText('Artículo QA')).toBeVisible();
      assert.equal(await section.locator('img,[onerror]').count(),0);
      await section.getByLabel('Recibido ahora: SKU').fill('4');
      await section.getByRole('button',{name:'Registrar recepción'}).click();
      await expect(section.getByText('Registro QA')).toBeVisible();
      await section.locator('#guide-receipt-reason-11').fill('Corrección QA');
      await section.locator('[data-cancel-id="11"]').click();
      await expect(section.getByText('Motivo de anulación: Corrección QA')).toBeVisible();
      assert.deepEqual(writes.map(x=>x.action),['create','cancel']);assert.ok(writes.every(x=>x.csrf));
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
      assert.deepEqual(errors,[]);await page.close();
    }
  } finally {await browser.close();}
  console.log('PASS Chromium declared receipt form, safe text, retry actions and responsive layout');
})().catch(error=>{console.error(error);process.exitCode=1;});
