const assert = require('node:assert/strict');
const { chromium, expect } = require('@playwright/test');

(async () => {
  const baseURL = new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(baseURL.hostname, '127.0.0.1', 'La prueba requiere un servidor QA local.');
  const browser = await chromium.launch();
  const navigate = (page, path) => page.goto(path, {waitUntil: 'domcontentloaded'});
  try {
    for (const width of [1366, 390]) {
      const page = await browser.newPage({baseURL: baseURL.href, viewport: {width, height: 820}});
      const errors = [];
      const failedRequests = [];
      page.on('pageerror', error => errors.push(`${page.url()}: ${error.stack || error.message}`));
      page.on('requestfailed', request => failedRequests.push(`${request.url()}: ${request.failure()?.errorText || 'unknown'}`));
      const home = await navigate(page, '/views/home');
      assert.match(home.headers()['x-appu-qa-database'] || '', /_qa$/);
      await expect(page.locator('#appu-report')).toHaveAttribute('data-report','R32');
      await expect(page.getByRole('heading',{name:'Dashboard ejecutivo',exact:true})).toBeVisible();
      await expect(page.locator('#appu-report-source')).toContainText('Corte');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      const response = await navigate(page, '/views/reportes/analisis');
      assert.match(response.headers()['x-appu-qa-database'] || '', /_qa$/);
      await expect(page.locator('#m_sales_analytics_items')).toBeAttached();
      await expect(page.locator('#m_inventory_analytics_items')).toBeAttached();
      await expect(page.locator('#m_management_analytics_items')).toBeAttached();
      await page.getByRole('link', {name: /Disponibilidad por almac/}).last().click();
      await expect(page.getByRole('heading', {name: /Disponibilidad por almac/})).toBeVisible();
      const search = page.getByRole('searchbox', {name: 'SKU, nombre o marca'});
      await search.fill('APPU-QA-SIN-RESULTADOS');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.getByRole('status').filter({hasText: 'Sin registros para los filtros aplicados.'})).toBeVisible();
      await page.getByRole('button', {name: 'Limpiar', exact: true}).click();
      await expect(search).toHaveValue('');
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, [], `Errores JS; solicitudes fallidas: ${failedRequests.join(' | ')}`);
      await navigate(page, '/views/reportes/analisis?report=R13');
      await expect(page.getByRole('heading',{name:'Valorización y antigüedad de stock',exact:true})).toBeVisible();
      const valuationWarehouseId=await page.getByLabel('Almacén').locator('option').evaluateAll(options=>options.find(option=>option.value)?.value);
      assert.ok(valuationWarehouseId,'QA requiere un almacén para el enlace de R13.');
      const valuationUrl=url=>url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R13';
      const valuationMock=async route=>{
        const response=await route.fetch();if (!response.ok()) return route.fulfill({response});
        const body=await response.json();
        const query=new URLSearchParams({report:'R09',linked:'1',date_from:'2000-01-01',date_to:'2000-01-31',product_id:'1',warehouse_id:valuationWarehouseId});
        body.rows.push({product_id:1,product_code:'SKU QA',warehouse_id:valuationWarehouseId,kardex:'Kardex QA',kardex_path:'/views/reportes/analisis?'+query});
        return route.fulfill({response,json:body});
      };
      await page.route(valuationUrl,valuationMock);
      await page.getByLabel('Posiciones').selectOption('unvalued');
      const valuationRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R13' && url.searchParams.get('position')==='unvalued';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await valuationRequest).status(),200);
      await expect(page.locator('#appu-report-warnings')).toContainText('antigüedad');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      await page.unroute(valuationUrl,valuationMock);
      const valuationKardex=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R09'
          && url.searchParams.get('product_id')==='1' && url.searchParams.get('warehouse_id')===valuationWarehouseId;
      });
      await page.getByRole('link',{name:'Kardex QA',exact:true}).click();
      assert.equal((await valuationKardex).status(),200);
      await expect(page.getByLabel('Artículo (ID)')).toHaveValue('1');
      await expect(page.getByLabel('Almacén')).toHaveValue(valuationWarehouseId);
      const purchasesUrl=url=>url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R17';
      const purchasesMock=async route=>{
        const response=await route.fetch();if (!response.ok()) return route.fulfill({response});
        const body=await response.json();body.charts.push({title:'Proveedor QA',unit:'USD · Servicios',series:[
          {label:'Proveedor sintético',value:100,filter:{provider_id:1,currency:'USD',purchase_type:'service'}}]});
        return route.fulfill({response,json:body});
      };
      await page.route(purchasesUrl,purchasesMock);
      await navigate(page, '/views/reportes/analisis?report=R17');
      await expect(page.getByRole('heading',{name:'Compras por proveedor y período',exact:true})).toBeVisible();
      await page.getByLabel('Moneda original').selectOption('USD');
      await page.getByLabel('Tipo',{exact:true}).selectOption('service');
      await page.getByLabel('Detalle',{exact:true}).selectOption('line');
      await page.getByLabel('Artículo contenido (ID)').fill('1');
      const purchaseInvoiceRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R17'
          && url.searchParams.get('purchase_type')==='service' && url.searchParams.get('currency')==='USD'
          && url.searchParams.get('grain')==='line' && url.searchParams.get('product_id')==='1';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await purchaseInvoiceRequest).status(),200);
      const providerRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return purchasesUrl(url) && url.searchParams.get('provider_id')==='1'
          && url.searchParams.get('purchase_type')==='service' && url.searchParams.get('currency')==='USD';
      });
      await page.getByRole('button',{name:'Proveedor sintético',exact:true}).click();
      assert.equal((await providerRequest).status(),200);
      await expect(page.getByLabel('Proveedor (ID)')).toHaveValue('1');
      await page.getByLabel('Detalle',{exact:true}).selectOption('provider');
      const groupedPurchaseRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return purchasesUrl(url) && url.searchParams.get('grain')==='provider'
          && url.searchParams.get('provider_id')==='1' && url.searchParams.get('product_id')==='1'
          && url.searchParams.get('currency')==='USD' && url.searchParams.get('purchase_type')==='service';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await groupedPurchaseRequest).status(),200);
      await expect(page.locator('#appu-report-table thead')).toContainText('Puesto');
      await expect(page.locator('#appu-report-warnings')).toContainText('todos los proveedores');
      await expect(page.locator('#appu-report-export')).toHaveAttribute('href',/grain=provider/);
      await page.unroute(purchasesUrl,purchasesMock);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      await navigate(page, '/views/reportes/analisis?report=R16');
      await expect(page.getByRole('heading', {name: 'Seguimiento de órdenes de compra', exact: true})).toBeVisible();
      await expect(page.getByLabel('Orden de compra (ID)')).toBeVisible();
      await expect(page.locator('#appu-report-source')).toContainText('Órdenes de compra');
      const overdueRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R16' && url.searchParams.get('purchase_state')==='overdue';
      });
      await page.getByRole('button',{name:'Órdenes vencidas con saldo verificable',exact:true}).click();
      assert.equal((await overdueRequest).status(),200);
      await expect(page.getByLabel('Seguimiento')).toHaveValue('overdue');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      await navigate(page, '/views/reportes/analisis?report=R05');
      await expect(page.getByRole('heading',{name:'Ventas por canal comercial',exact:true})).toBeVisible();
      await page.getByLabel('Moneda original').selectOption('USD');
      await page.getByRole('searchbox',{name:'Canal'}).fill('APPU-QA-CANAL-SIN-RESULTADOS');
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await expect(page.getByRole('status').filter({hasText:'Sin registros para los filtros aplicados.'})).toBeVisible();
      await page.getByLabel('Detalle',{exact:true}).selectOption('sku');
      const skuRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R05' && url.searchParams.get('grain')==='sku';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await skuRequest).status(),200);
      await expect(page.getByLabel('Detalle',{exact:true})).toHaveValue('sku');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      const notesUrl=url=>url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R07';
      const notesMock=async route=>{
        const response=await route.fetch();
        if (!response.ok()) return route.fulfill({response});
        const body=await response.json();
        body.kpis.push({label:'Base QA',value:20,unit:'PEN',sample_size:1,filter:{currency:'PEN',coverage:'covered'}});
        body.charts.push({title:'Motivos QA',unit:'notas',series:[{label:'Sin motivo QA',value:1,filter:{reason_scope:'missing'}}]});
        body.rows.push({document:'Nota QA',origin:'Factura QA',origin_path:'/views/facturacion/registro-factura?record_id=1'});
        return route.fulfill({response,json:body});
      };
      await page.route(notesUrl,notesMock);
      await navigate(page, '/views/reportes/analisis?report=R07');
      await expect(page.getByRole('heading',{name:'Devoluciones y notas de crédito',exact:true})).toBeVisible();
      const creditKpiRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return notesUrl(url) && url.searchParams.get('currency')==='PEN' && url.searchParams.get('coverage')==='covered';
      });
      await page.getByRole('button',{name:'Base QA',exact:true}).click();
      assert.equal((await creditKpiRequest).status(),200);
      await expect(page.getByRole('link',{name:'Factura QA'})).toHaveAttribute('href',/registro-factura\?record_id=1$/);
      await expect(page.getByLabel('Cobertura',{exact:true})).toHaveValue('covered');
      const reasonRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return notesUrl(url) && url.searchParams.get('reason_scope')==='missing';
      });
      await page.getByRole('button',{name:'Sin motivo QA',exact:true}).click();
      assert.equal((await reasonRequest).status(),200);
      await expect(page.getByLabel('Motivo registrado',{exact:true})).toHaveValue('missing');
      await page.getByRole('searchbox',{name:'Documento o cliente'}).fill('APPU-QA-NOTA-SIN-RESULTADOS');
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await expect(page.getByRole('status').filter({hasText:'Sin registros para los filtros aplicados.'})).toBeVisible();
      await page.getByLabel('Detalle',{exact:true}).selectOption('line');
      await page.getByLabel('Artículo contenido (ID)').fill('1');
      await page.getByLabel('Cobertura',{exact:true}).selectOption('exceptions');
      const creditLineRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R07' && url.searchParams.get('grain')==='line' && url.searchParams.get('product_id')==='1' && url.searchParams.get('coverage')==='exceptions';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await creditLineRequest).status(),200);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      await page.unroute(notesUrl,notesMock);
      await navigate(page, '/views/reportes/analisis?report=R35');
      await expect(page.getByRole('heading', {name:'Demanda y disponibilidad',exact:true})).toBeVisible();
      await expect(page.getByLabel('Almacén')).toBeVisible();
      await expect(page.locator('#appu-report-source')).toContainText('Corte');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      const warehouseId=await page.getByLabel('Almacén').locator('option').evaluateAll(options=>options.find(option=>option.value)?.value);
      assert.ok(warehouseId,'QA requiere un almacén para probar el enlace.');
      const salesRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R01' && url.searchParams.get('product_id')==='1'
          && url.searchParams.get('warehouse_id')===warehouseId;
      });
      await navigate(page,'/views/reportes/analisis?report=R01&linked=1&date_from=2000-01-01&date_to=2000-01-31&product_id=1&warehouse_id='+encodeURIComponent(warehouseId));
      assert.equal((await salesRequest).status(),200);
      await expect(page.getByLabel('Artículo contenido (ID)')).toHaveValue('1');
      await expect(page.getByLabel('Almacén registrado')).toHaveValue(warehouseId);
      const r11Request=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R11' && url.searchParams.get('product_id')==='1'
          && url.searchParams.get('warehouse_id')===warehouseId && url.searchParams.get('date_from')==='2000-01-01';
      });
      await navigate(page,'/views/reportes/analisis?report=R11&linked=1&date_from=2000-01-01&date_to=2000-01-31&product_id=1&warehouse_id='+encodeURIComponent(warehouseId));
      assert.equal((await r11Request).status(),200);
      await expect(page.getByLabel('Artículo (ID)')).toHaveValue('1');
      await expect(page.getByLabel('Almacén')).toHaveValue(warehouseId);
      const kardexRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R09' && url.searchParams.get('product_id')==='1'
          && url.searchParams.get('warehouse_id')===warehouseId && url.searchParams.get('date_from')==='2000-01-01';
      });
      await navigate(page,'/views/reportes/analisis?report=R09&linked=1&date_from=2000-01-01&date_to=2000-01-31&product_id=1&warehouse_id='+encodeURIComponent(warehouseId));
      assert.equal((await kardexRequest).status(),200);
      await expect(page.getByLabel('Almacén')).toHaveValue(warehouseId);
      await expect(page.getByLabel('Artículo (ID)')).toHaveValue('1');
      const orderRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R03' && url.searchParams.get('date_scope')==='all_open'
          && url.searchParams.get('product_id')==='1' && url.searchParams.get('warehouse_id')===warehouseId;
      });
      await navigate(page,'/views/reportes/analisis?report=R03&linked=1&date_from=2000-01-01&date_to=2000-01-31&date_scope=all_open&product_id=1&warehouse_id='+encodeURIComponent(warehouseId));
      assert.equal((await orderRequest).status(),200);
      await expect(page.getByLabel('Alcance temporal')).toHaveValue('all_open');
      await expect(page.getByLabel('Artículo (ID)')).toHaveValue('1');
      const purchaseRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R16' && url.searchParams.get('date_scope')==='all_open' && url.searchParams.get('product_id')==='1';
      });
      await navigate(page,'/views/reportes/analisis?report=R16&linked=1&date_from=2000-01-01&date_to=2000-01-31&date_scope=all_open&product_id=1');
      assert.equal((await purchaseRequest).status(),200);
      await expect(page.getByLabel('Alcance temporal')).toHaveValue('all_open');
      await expect(page.getByLabel('Artículo (ID)')).toHaveValue('1');
      const qualityRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R31' && url.searchParams.get('rule')==='stock_total';
      });
      await navigate(page,'/views/reportes/analisis?report=R31&linked=1&rule=stock_total');
      assert.equal((await qualityRequest).status(),200);
      await expect(page.getByLabel('Regla en detalle')).toHaveValue('stock_total');
      const incidentUrl = url => url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report') === 'R22';
      const incidentMock = async route => {
        const response=await route.fetch();
        if (!response.ok()) return route.fulfill({response});
        const body=await response.json();
        body.kpis.push({label:'Costo de reproceso declarado (PEN)',value:'10.25',unit:'PEN',sample_size:2,filter:{cost_coverage:'measured',cost_currency:'PEN'}});
        return route.fulfill({response,json:body});
      };
      await page.route(incidentUrl,incidentMock);
      await navigate(page, '/views/reportes/analisis?report=R22');
      await expect(page.getByRole('heading', {name: 'Incidencias y reprocesos', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-kpis')).toContainText('Muestra:');
      const durationRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R22' && url.searchParams.get('resolution_coverage')==='valid';
      });
      await page.getByRole('button',{name:'Mediana de resolución'}).click();
      await durationRequest;
      await expect(page.getByLabel('Duración de resolución')).toHaveValue('valid');
      const costResponse=page.waitForResponse(response=>incidentUrl(new URL(response.url())) && new URL(response.url()).searchParams.get('cost_currency')==='PEN');
      await page.getByRole('button',{name:'Costo de reproceso declarado (PEN)'}).click();
      await costResponse;
      await expect(page.locator('#appu-report-results')).toBeVisible();
      await expect(page.getByLabel('Costo de reproceso',{exact:true})).toHaveValue('measured');
      await expect(page.getByLabel('Moneda de costo')).toHaveValue('PEN');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, [], `Errores JS; solicitudes fallidas: ${failedRequests.join(' | ')}`);
      await page.unroute(incidentUrl,incidentMock);
      await navigate(page, '/views/reportes/analisis?report=R33');
      await expect(page.getByRole('heading',{name:'Catálogo de indicadores de procesos'})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      const exportLink=page.locator('#appu-report-export');
      await expect(exportLink).toBeVisible();
      await page.getByLabel('Formato de exportación').selectOption('xlsx');
      await expect(exportLink).toHaveAttribute('href',/format=xlsx/);
      await page.getByLabel('Formato de exportación').selectOption('pdf');
      await expect(exportLink).toHaveAttribute('href',/format=pdf/);
      await page.getByLabel('Formato de exportación').selectOption('csv');
      await expect(exportLink).toHaveAttribute('href',/format=csv/);
      await page.getByRole('searchbox',{name:'Indicador u objetivo'}).fill('KPI-I01');
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await expect(page.locator('#appu-report-results')).toContainText('KPI-I01');
      await expect(page.locator('#appu-report-results').getByRole('link',{name:'R10'})).toHaveAttribute('href',/report=R10$/);
      await page.getByRole('searchbox',{name:'Indicador u objetivo'}).fill('');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-I01');
      await page.getByLabel('Serie desde').fill('1984-01-15');
      await page.getByLabel('Serie hasta').fill('1984-03-04');
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await expect(page.locator('#appu-report-results')).toContainText('1984-02-29');
      await expect(page.locator('#appu-report-results')).toContainText('Sin datos');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-V02');
      await page.getByLabel('Ventana de cotización').selectOption('7');
      const quoteResponse=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('metric')==='KPI-V02' && url.searchParams.get('series_maturity')==='7';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await quoteResponse;
      await expect(page.locator('#appu-report-results')).toContainText('R02');
      const linkedDetail=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R02'
          && url.searchParams.get('date_from')==='1984-01-15' && url.searchParams.get('date_to')==='1984-01-31' && url.searchParams.get('maturity')==='7';
      });
      await page.locator('#appu-report-results').getByRole('link',{name:'R02'}).first().click();
      await linkedDetail;
      await expect(page.getByLabel('Desde',{exact:true})).toHaveValue('1984-01-15');
      await expect(page.getByLabel('Hasta',{exact:true})).toHaveValue('1984-01-31');
      await expect(page.getByLabel('Ventana desde la emisión')).toHaveValue('7');
      await navigate(page, '/views/reportes/analisis?report=R33');
      await page.getByLabel('Serie desde').fill('1984-01-15');
      await page.getByLabel('Serie hasta').fill('1984-03-04');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-V01');
      await page.getByLabel('Moneda de ventas').selectOption('USD');
      const monetarySeries=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('metric')==='KPI-V01' && url.searchParams.get('series_currency')==='USD';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await monetarySeries).status(),200);
      await expect(page.locator('#appu-report-results')).toContainText('Valor (USD)');
      const monetaryDetail=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R01'
          && url.searchParams.get('date_from')==='1984-01-15' && url.searchParams.get('date_to')==='1984-01-31' && url.searchParams.get('currency')==='USD';
      });
      await page.locator('#appu-report-results').getByRole('link',{name:'R01'}).first().click();
      assert.equal((await monetaryDetail).status(),200);
      await expect(page.getByLabel('Moneda original')).toHaveValue('USD');
      await navigate(page, '/views/reportes/analisis?report=R33');
      await page.getByLabel('Serie desde').fill('1984-01-15');
      await page.getByLabel('Serie hasta').fill('1984-03-04');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-V03');
      const responseSeries=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('metric')==='KPI-V03';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      assert.equal((await responseSeries).status(),200);
      await expect(page.locator('#appu-report-results')).toContainText('Pares vinculados');
      const responseDetail=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('report')==='R04'
          && url.searchParams.get('date_from')==='1984-01-15' && url.searchParams.get('date_to')==='1984-01-31';
      });
      await page.locator('#appu-report-results').getByRole('link',{name:'R04'}).first().click();
      assert.equal((await responseDetail).status(),200);
      await expect(page.getByLabel('Desde',{exact:true})).toHaveValue('1984-01-15');
      await navigate(page, '/views/reportes/analisis?report=R33');
      await page.getByLabel('Serie desde').fill('1984-01-15');
      await page.getByLabel('Serie hasta').fill('1984-03-04');
      await page.getByLabel('Ventana de cotización').selectOption('7');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-L02');
      const incidentSeriesResponse=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('metric')==='KPI-L02';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await incidentSeriesResponse;
      await expect(page.locator('#appu-report-results')).toContainText('R22');
      await expect(page.locator('#appu-report-results')).toContainText('horas');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-G01');
      const traceResponse=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('metric')==='KPI-G01';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await traceResponse;
      await expect(page.locator('#appu-report-results')).toContainText('R30');
      await page.getByLabel('Vista',{exact:true}).selectOption('KPI-G02');
      await page.getByLabel('Regla de calidad').selectOption('stock_total');
      const qualityResponse=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('metric')==='KPI-G02' && url.searchParams.get('series_rule')==='stock_total';
      });
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await qualityResponse;
      await expect(page.getByRole('status').filter({hasText:'Sin registros para los filtros aplicados.'})).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R02&linked=1&date_from=1984-02-31&date_to=1984-03-04');
      await expect(page.getByRole('status').filter({hasText:'El enlace contiene filtros inválidos'})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeHidden();
      await page.getByLabel('Desde',{exact:true}).fill('1984-02-01');
      await page.getByRole('button',{name:'Consultar',exact:true}).click();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      await navigate(page, '/views/reportes/analisis?report=R02&linked=1&date_from=1984-01-15');
      await expect(page.getByRole('status').filter({hasText:'El enlace contiene filtros inválidos'})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeHidden();
      await navigate(page, '/views/reportes/analisis?report=R01');
      await expect(page.getByRole('heading', {name: 'Ventas netas y facturación por período', exact: true})).toBeVisible();
      await page.getByLabel('Moneda original').selectOption('PEN');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R02');
      await expect(page.getByRole('heading', {name: 'Cotizaciones y conversión', exact: true})).toBeVisible();
      await page.getByLabel('Ventana desde la emisión').selectOption('7');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      await expect(page.getByLabel('Clasificación')).toBeVisible();
      const rateRequest=page.waitForResponse(response=>{
        const url=new URL(response.url());return url.pathname.endsWith('/modules/reportes/consulta.php')
          && url.searchParams.get('report')==='R02' && url.searchParams.get('cohort_state')==='eligible';
      });
      await page.getByRole('button',{name:'Tasa observada'}).click();
      await rateRequest;
      await page.getByLabel('Nivel de detalle').selectOption('line');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.getByRole('columnheader', {name: 'Evidencia de línea'})).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R03');
      await expect(page.getByRole('heading', {name: 'Seguimiento de órdenes de venta', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R20');
      await expect(page.getByRole('heading', {name: 'Cumplimiento de entregas y OTIF', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      await navigate(page, '/views/reportes/analisis?report=R21');
      await expect(page.getByRole('heading', {name: 'Entregas parciales y saldos por atender', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      await page.getByLabel('Análisis').selectOption('channel');
      await expect(page.getByLabel('Canal asignado')).toBeVisible();
      await page.getByLabel('Análisis').selectOption('delay');
      await expect(page.getByLabel('Días de atraso actual')).toBeVisible();
      await page.getByLabel('Nivel de detalle').selectOption('application');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.getByRole('columnheader', {name: 'Documento de aplicación'})).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R09');
      await expect(page.getByRole('heading', {name: /Kardex por almac/})).toBeVisible();
      const from = page.getByLabel('Desde', {exact: true});
      const to = page.getByLabel('Hasta', {exact: true});
      await expect(from).toHaveValue(/^\d{4}-\d{2}-\d{2}$/);
      await from.fill('2026-02-02');
      await to.fill('2026-02-01');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-status')).toContainText(/fecha inicial/);
      await page.getByRole('button', {name: 'Limpiar', exact: true}).click();
      await expect(from).not.toHaveValue('2026-02-02');
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R30');
      await expect(page.getByRole('heading', {name: 'Trazabilidad documental', exact: true})).toBeVisible();
      const level = page.locator('select[name="grain"]');
      await level.selectOption('line');
      const lines = page.waitForResponse(response => {
        const url = new URL(response.url());
        return url.pathname.endsWith('/modules/reportes/consulta.php') && url.searchParams.get('grain') === 'line';
      });
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      const responseLines = await lines;
      assert.equal(responseLines.status(), 200);
      await expect(page.getByRole('columnheader', {name: 'Aplicación', exact: true})).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/reportes/analisis?report=R31');
      await expect(page.getByRole('heading', {name: 'Calidad e integridad', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-rule-summary').getByRole('columnheader', {name:'Evaluados'})).toBeVisible();
      await page.locator('select[name="rule"]').selectOption('overapplied');
      await page.getByRole('button', {name: 'Consultar', exact: true}).click();
      await expect(page.locator('#appu-report-status')).toContainText('Sin datos suficientes');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      await navigate(page, '/views/productos/evaluar-demanda');
      await expect(page.locator('#demand-form')).toBeVisible();
      await expect(page.locator('#demand-product option').nth(1)).toBeAttached();
      await navigate(page, '/views/reportes/analisis?report=R11');
      await expect(page.getByRole('heading', {name: 'Demanda no atendida', exact: true})).toBeVisible();
      await expect(page.locator('#appu-report-results')).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
      assert.deepEqual(errors, []);
      for (const code of ['R01','R02','R03','R04','R08','R09','R10','R11','R20','R21','R22','R30','R31','R33']) {
        await navigate(page, '/views/reportes/analisis?report=' + code);
        await expect(page.locator('.content-header h1')).not.toBeEmpty();
        await expect(page.locator('#appu-report-results')).toBeVisible();
        await expect(page.locator('#appu-report-export-format option')).toHaveCount(3);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true,
          code + ' desborda el viewport de ' + width + ' px.');
        assert.deepEqual(errors, [], code + ' generó errores JavaScript.');
      }
      await navigate(page, '/views/gestion/index');
      await page.locator('.appu-management-nav a[href="#management-profiles"]').click();
      const permissionTree=page.locator('.role-form:visible .appu-permission-tree').first();
      await expect(permissionTree).toBeVisible();
      await expect(permissionTree.locator('details summary').first()).toBeVisible();
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true,
        'Gestión desborda el viewport de ' + width + ' px.');
      assert.deepEqual(errors, [], 'Gestión generó errores JavaScript.');
      await page.close();
    }
  } finally {
    await browser.close();
  }
  console.log('PASS Chromium reporting catalog, filters, reset, empty state and responsive layout');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
