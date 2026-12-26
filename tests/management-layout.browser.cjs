const assert=require('node:assert/strict');
const {chromium,expect}=require('@playwright/test');

(async()=>{
  const base=new URL(process.env.APPU_QA_URL || 'http://127.0.0.1:8765');
  assert.equal(base.hostname,'127.0.0.1');
  const browser=await chromium.launch();
  try {
    for (const width of [1366,390]) {
      const page=await browser.newPage({baseURL:base.href,viewport:{width,height:820}});
      const errors=[];page.on('pageerror',error=>errors.push(error.message));
      await page.route('**/modules/gestion/configuracion.php',route=>route.fulfill({json:{company:{legal_name:'QA'},lists:[{id:10,code:'CARGO_EMPLEADO',name:'Cargos',active_status:1,native:true,label_limit:50,
        options:[{id:17,value_code:'ANALISTA',label:'Analista Logístico',sort_order:10,active_status:1}]}],fields:[],financial_accounts:[],price_lists:[],connected_users:[],
        roles:[{id:3,code:'sales',name:'Ventas',description:'Equipo',permission_ids:[1]},{id:4,code:'finance',name:'Finanzas',description:'Equipo',permission_ids:[3]}],
        permissions:[{id:1,code:'sales.view',name:'Consultar ventas'},{id:2,code:'sales.manage',name:'Gestionar ventas'},{id:3,code:'finance.view',name:'Consultar finanzas'}]}}));
      const response=await page.goto('/views/gestion/index',{waitUntil:'domcontentloaded'});
      assert.match(response.headers()['x-appu-qa-database']||'',/_qa$/);
      assert.equal(await page.locator('#m_management_analytics').count(),1);
      assert.equal(await page.locator('#m_sales_analytics').count(),1);
      assert.equal(await page.locator('#m_inventory_analytics').count(),1);
      assert.equal(await page.locator('#m_r33_kpi_catalog').count(),1);
      assert.equal(await page.locator('#m_r01_sales').count(),1);
      assert.equal(await page.locator('#m_kardex_report').count(),1);
      await expect(page.locator('#company-form')).toBeVisible();
      await expect(page.locator('#management-profiles')).toBeHidden();
      await page.locator('.appu-management-nav a[href="#management-profiles"]').click();
      await expect(page.locator('#management-profiles')).toBeVisible();
      await expect(page.locator('#management-company')).toBeHidden();
      await expect(page.locator('.role-form[data-role-id="3"]')).toBeVisible();
      await expect(page.locator('.role-form[data-role-id="4"]')).toBeHidden();
      const sales=page.locator('.role-form[data-role-id="3"] .appu-permission-group').filter({hasText:'Ventas'});
      await sales.locator('summary').click();
      if (process.env.APPU_MANAGEMENT_SCREENSHOT_DIR) await page.screenshot({path:require('node:path').join(process.env.APPU_MANAGEMENT_SCREENSHOT_DIR,`management-${width}.png`),fullPage:true});
      await sales.locator('.js-role-category-all').check();
      await expect(sales.locator('.js-role-permission:checked')).toHaveCount(2);
      await page.locator('#management-role-select').selectOption('4');
      await page.locator('#management-role-select').selectOption('3');
      await expect(sales.locator('.js-role-permission:checked')).toHaveCount(2);
      await page.locator('.appu-management-nav a[href="#management-values"]').click();
      await expect(page.locator('#management-values')).toBeVisible();
      await expect(page.locator('#value-lists')).toContainText('Analista Logístico');
      await expect(page.locator('#catalog-key')).toBeHidden();
      await expect(page.locator('.js-toggle-value-option')).toBeInViewport();
      await page.locator('.js-edit-value-option').click();
      await expect(page.locator('#catalog-label')).toHaveValue('Analista Logístico');
      await expect(page.locator('#catalog-order')).toHaveValue('10');
      await page.locator('#value-option-new').click();
      await page.locator('#catalog-search').fill('xyz');
      await expect(page.locator('#value-lists')).toContainText('Sin coincidencias');
      await page.locator('#catalog-search').fill('');
      await expect(page.locator('#custom-list option[value="CARGO_EMPLEADO"]')).toHaveCount(1);
      await expect(page.locator('#management-fields')).toBeHidden();
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      assert.deepEqual(errors,[]);
      await page.close();
    }
    console.log('PASS management sections, profile drafts, permission groups and responsive layout');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
