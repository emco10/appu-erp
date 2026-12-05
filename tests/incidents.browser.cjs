const assert=require('node:assert/strict');
const {chromium,expect}=require('@playwright/test');

(async()=>{
  const baseURL=new URL(process.env.APPU_QA_URL||'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    for(const width of [1366,390]) {
      const page=await browser.newPage({baseURL:baseURL.href,viewport:{width,height:820}}),errors=[],posts=[];
      page.on('pageerror',error=>errors.push(error.message));
      const hostile='<img src=x onerror=alert(1)>';
      const fixture={incident:{id:42,revision:1,process_code:'LOGISTICA',stage_code:'ENTREGA',type_code:'RETRASO',symptom:hostile,
        severity:'MEDIUM',status:'OPEN',occurred_at:'2026-11-29 10:00:00',document_type:'sales_order',document_id:100,document_label:'Orden de venta',document_state:'PRESENT',suspected_cause:hostile,confirmed_cause:'',corrective_action:'',evidence_description:'',rework_minutes:null,rework_cost:'0.00',rework_currency:'USD'},
        events:[{event_type:'CREATED',created_at:'2026-11-29 10:00:00',new_status:'OPEN',note:hostile}]};
      await page.route('**/modules/logistica/incidencias.php**',async route=>{
        if(new URL(route.request().url()).searchParams.get('mode')==='documents') {
          const old=new URL(route.request().url()).searchParams.get('q')==='viejo';
          if(old) await new Promise(resolve=>setTimeout(resolve,300));
          return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({documents:old?[{id:200,document_number:'Antiguo',document_date:'2026-01-01'}]:[{id:100,document_number:hostile,document_date:'2026-11-29'}]})});
        }
        if(new URL(route.request().url()).searchParams.get('mode')==='assignees') {
          const old=new URL(route.request().url()).searchParams.get('q')==='viejo';
          if(old) await new Promise(resolve=>setTimeout(resolve,300));
          return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({users:old?[{id:2,name:'Resultado antiguo',username:'old'}]:[{id:1,name:hostile,username:'qa'}]})});
        }
        if(route.request().method()==='POST') {
          posts.push({body:new URLSearchParams(route.request().postData()),csrf:route.request().headers()['x-csrf-token']});
          if(posts.length===1) return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:true,message:'Error temporal'})});
          return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({incident_id:42})});
        }
        await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(fixture)});
      });
      const response=await page.goto('/views/logistica/incidencias');
      assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
      await page.locator('#incident-create-panel summary').click();
      await page.getByLabel('Proceso',{exact:true}).selectOption('LOGISTICA');
      await page.getByLabel('Etapa',{exact:true}).selectOption('ENTREGA');
      await page.getByLabel('Tipo',{exact:true}).selectOption('RETRASO');
      await page.getByLabel('Gravedad').selectOption('MEDIUM');
      await page.getByLabel('Síntoma observado').fill('Demora observada en QA');
      await page.getByLabel('Tipo de documento vinculado').selectOption('sales_order');
      await page.getByLabel('Buscar número de documento').fill('viejo');
      await page.getByRole('button',{name:'Buscar documento'}).click();
      await page.getByLabel('Tipo de documento vinculado').selectOption('quotation');
      await page.getByLabel('Tipo de documento vinculado').selectOption('sales_order');
      await page.getByLabel('Buscar número de documento').fill('QA');
      await page.getByLabel('Buscar número de documento').press('Enter');
      await expect(page.locator('#incident-document-search-message')).toContainText('Selecciona el documento');
      await page.waitForTimeout(400);
      assert.equal(await page.locator('#incident-document-id option[value="200"]').count(),0);
      assert.equal(await page.locator('#incident-create img,#incident-create [onerror]').count(),0);
      await page.getByLabel('Documento encontrado',{exact:true}).selectOption('100');
      await page.getByRole('button',{name:'Registrar incidencia'}).click();
      await expect(page.locator('#incident-message')).toContainText('Error temporal');
      await page.getByRole('button',{name:'Registrar incidencia'}).click();
      await expect(page.locator('#incident-heading')).toContainText('#42');
      assert.equal(posts.length,2);assert.equal(posts[0].body.get('request_key'),posts[1].body.get('request_key'));
      assert.equal(posts[0].body.get('document_type'),'sales_order');assert.equal(posts[0].body.get('document_id'),'100');
      assert.ok(posts.every(post=>post.csrf));
      await expect(page.locator('#incident-document-link')).toHaveAttribute('href',/type=sales_order&id=100$/);
      assert.equal(await page.locator('#incident-detail img,#incident-detail [onerror]').count(),0);
      await expect(page.locator('#incident-symptom-display')).toContainText(hostile);
      await page.getByLabel('Causa sospechada').fill('Demora de transporte');
      await page.getByRole('button',{name:'Guardar investigación'}).click();
      await expect.poll(()=>posts.length).toBe(3);
      assert.equal(posts[2].body.get('action'),'investigation');
      await expect(page.locator('#incident-message')).toContainText('Incidencia consultada');
      await page.getByLabel('Buscar usuario por nombre o usuario').fill('viejo');
      await page.getByRole('button',{name:'Buscar usuario'}).click();
      await page.getByLabel('Buscar usuario por nombre o usuario').fill('qa');
      await page.getByLabel('Buscar usuario por nombre o usuario').press('Enter');
      await expect(page.locator('#incident-assignee-message')).toContainText('Selecciona un usuario');
      await page.waitForTimeout(400);
      assert.equal(await page.locator('#incident-responsible option[value="2"]').count(),0);
      assert.equal(posts.length,3, 'Enter en la búsqueda no debe guardar la asignación');
      assert.equal(await page.locator('#incident-assignment img,#incident-assignment [onerror]').count(),0);
      await page.getByLabel('Usuario responsable').selectOption('1');
      await page.getByRole('button',{name:'Guardar responsable'}).click();
      await expect.poll(()=>posts.length).toBe(4);
      assert.equal(posts[3].body.get('action'),'assignment');
      assert.equal(posts[3].body.get('responsible_id'),'1');
      await expect(page.locator('#incident-message')).toContainText('Incidencia consultada');
      await page.getByLabel('Nuevo estado').selectOption('RESOLVED');
      await page.getByLabel('Motivo del cambio').fill('Solución registrada');
      await page.getByRole('button',{name:'Actualizar estado'}).click();
      await expect.poll(()=>posts.length).toBe(5);
      assert.equal(posts[4].body.get('action'),'status');
      await expect(page.locator('#incident-message')).toContainText('Incidencia consultada');
      await page.locator('#incident-reference-panel summary').click();
      await page.getByLabel('Acción sobre el vínculo').selectOption('remove');
      await page.getByLabel('Motivo de la corrección').fill('Referencia no encontrada');
      await page.getByRole('button',{name:'Guardar corrección'}).click();
      await expect.poll(()=>posts.length).toBe(6);
      assert.equal(posts[5].body.get('action'),'reference');
      assert.equal(posts[5].body.get('document_type'),'');
      await expect(page.locator('#incident-message')).toContainText('Incidencia consultada');
      await page.getByLabel('Acción sobre el vínculo').selectOption('replace');
      await page.getByLabel('Tipo del nuevo documento').selectOption('sales_order');
      await page.getByLabel('Número del nuevo documento').fill('QA');
      await page.getByRole('button',{name:'Buscar nuevo documento'}).click();
      await expect(page.locator('#incident-reference-document-search-message')).toContainText('Selecciona el documento');
      await page.getByLabel('Nuevo documento encontrado').selectOption('100');
      await page.getByLabel('Motivo de la corrección').fill('Referencia comprobada');
      await page.getByRole('button',{name:'Guardar corrección'}).click();
      await expect.poll(()=>posts.length).toBe(7);
      assert.equal(posts[6].body.get('action'),'reference');
      assert.equal(posts[6].body.get('document_type'),'sales_order');assert.equal(posts[6].body.get('document_id'),'100');
      await expect(page.locator('#incident-message')).toContainText('Incidencia consultada');
      await expect(page.getByLabel('Importe medido')).toHaveValue('0.00');
      await expect(page.getByLabel('Moneda del costo')).toHaveValue('USD');
      await page.getByLabel('Importe medido').fill('12.34');
      await page.getByLabel('Moneda del costo').selectOption('PEN');
      await page.getByRole('button',{name:'Guardar costo medido'}).click();
      await expect.poll(()=>posts.length).toBe(8);
      assert.equal(posts[7].body.get('action'),'cost');
      assert.equal(posts[7].body.get('amount'),'12.34');
      assert.equal(posts[7].body.get('currency'),'PEN');
      await expect(page.locator('#incident-message')).toContainText('Incidencia consultada');
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      await page.goto('/views/logistica/incidencias?id=42');
      await expect(page.locator('#incident-heading')).toContainText('#42');
      assert.equal(await page.locator('#incident-detail img,#incident-detail [onerror]').count(),0);
      fixture.incident.document_state='MISSING';
      await page.reload();
      await expect(page.locator('#incident-document-link')).toContainText('no encontrado');
      assert.equal(await page.locator('#incident-document-link').getAttribute('href'),null);
      assert.deepEqual(errors,[]);await page.close();
    }
  } finally {await browser.close();}
  console.log('PASS Chromium incident retry, secure text and responsive layout');
})().catch(error=>{console.error(error);process.exitCode=1;});
