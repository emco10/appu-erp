const assert=require('node:assert/strict');
const {chromium,expect}=require('@playwright/test');

(async()=>{
  const baseURL=new URL(process.env.APPU_QA_URL||'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    for (const width of [1366,390]) {
      const page=await browser.newPage({baseURL:baseURL.href,viewport:{width,height:820}}),posts=[],errors=[];
      const navigate=(path)=>page.goto(path,{waitUntil:'domcontentloaded'});
      page.on('pageerror',error=>errors.push(error.message));
      const hostile='<img src=x onerror=alert(1)>';
      const fixture={request:{id:42,received_at:'2000-01-01 09:00:00',external_reference:hostile,customer_id:null,status:'OPEN',revision:1},
        quotations:[],events:[{event_type:'CREATED',created_at:'2000-01-01 09:00:00'}]};
      await page.route('**/modules/ventas/solicitudes-comerciales.php**',async route=>{
        const url=new URL(route.request().url());
        if (route.request().method()==='POST') {
          posts.push({body:new URLSearchParams(route.request().postData()),csrf:route.request().headers()['x-csrf-token']});
          if (posts.length===1) return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:true,message:'Error temporal'})});
          return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({request_id:42})});
        }
        if (url.searchParams.get('mode')==='quotations') return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({quotations:[{id:7,number:hostile,date:'2000-01-01',name:hostile}]})});
        return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(url.searchParams.has('id')?fixture:{requests:[]})});
      });
      const response=await navigate('/views/ventas/solicitudes-comerciales');
      assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
      await page.getByText('Nueva solicitud',{exact:true}).click();
      await page.getByLabel('Fecha y hora de recepción').fill('2000-01-01T09:00');
      await page.getByLabel('Referencia externa').fill('QA');
      await page.getByRole('button',{name:'Registrar solicitud'}).click();
      await expect(page.locator('#cycle-message')).toContainText('Error temporal');
      await page.getByRole('button',{name:'Registrar solicitud'}).click();
      await expect(page.locator('#cycle-title')).toContainText('#42');
      assert.equal(posts[0].body.get('request_key'),posts[1].body.get('request_key'));
      assert.ok(posts.every(post=>post.csrf));
      await expect(page.locator('#cycle-summary')).toContainText(hostile);
      assert.equal(await page.locator('#cycle-detail img,#cycle-detail [onerror]').count(),0);
      await page.getByLabel('Buscar número de cotización').fill('QA');
      await page.getByRole('button',{name:'Buscar cotización'}).click();
      await expect(page.locator('#cycle-quote-message')).toContainText('Selecciona');
      await page.getByLabel('Cotización encontrada').selectOption('7');
      await page.getByLabel('Fecha y hora real de emisión').fill('2000-01-01T10:00');
      await page.getByRole('button',{name:'Vincular cotización'}).click();
      await expect.poll(()=>posts.length).toBe(3);
      assert.equal(posts[2].body.get('action'),'link');assert.equal(posts[2].body.get('issued_at'),'2000-01-01 10:00:00');
      await expect(page.locator('#cycle-message')).toContainText('Solicitud consultada');
      await navigate('/views/reportes/analisis?report=R04');
      await expect(page.getByRole('heading',{name:'Tiempos del ciclo comercial',exact:true})).toBeVisible();
      const responseForScope=scope=>page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R04' && url.searchParams.get('cycle_scope')===scope;
      });
      for (const [label,scope] of [['Mediana recepción a emisión','measured'],['Cobertura de pares vinculados','pairs'],['Solicitudes abiertas con vínculo','open']]) {
        const pending=responseForScope(scope);
        await page.getByRole('button',{name:label,exact:true}).click();
        assert.equal((await pending).status(),200);
        await expect(page.getByLabel('Cobertura del ciclo')).toHaveValue(scope);
      }
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      assert.deepEqual(errors,[]);await page.close();
    }
  } finally {await browser.close();}
  console.log('PASS sales cycle retry, safe text, quotation link and responsive layout');
})().catch(error=>{console.error(error);process.exitCode=1;});
