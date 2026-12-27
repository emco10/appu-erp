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
        options:[{id:17,value_code:'ANALISTA',label:'Analista Logístico',sort_order:10,active_status:1}]}],fields:[{id:2,entity:'employee',field_key:'cargo_alterno',label:'Cargo alterno',field_type:'select',value_list_code:'CARGO_EMPLEADO',active_status:1,required_status:0}],financial_accounts:[],price_lists:[],connected_users:[],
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
      const go = async id => {
        const parent = id === 'values' ? 'fields' : id;
        if (width < 1051) await page.locator('#settings-picker').selectOption('management-'+parent);
        else await page.locator('.appu-management-nav a[href="#management-'+parent+'"]').click();
        if (parent === 'fields') await page.locator('#settings-forms a[href="#management-'+id+'"]').click();
      };
      await go('profiles');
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
      await go('values');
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
      await go('fields');
      await expect(page.locator('#custom-field-form')).toBeHidden();
      await expect(page.locator('#custom-fields')).toContainText('Cargo alterno');
      await page.locator('#field-entity-filter').selectOption('invoice');
      await expect(page.locator('#custom-fields')).toContainText('No hay campos');
      await page.locator('#field-clear').click();
      await page.locator('.js-edit-custom-field').click();
      await expect(page.locator('#field-key')).toHaveJSProperty('readOnly',true);
      await expect(page.locator('#field-entity')).toBeDisabled();
      await expect(page.locator('#custom-list')).toHaveValue('CARGO_EMPLEADO');
      await page.locator('#field-label').fill('Otra etiqueta');
      await page.locator('#field-open-catalog').click();
      await page.locator('#catalog-return').click();
      await expect(page.locator('#field-sample')).toContainText('Otra etiqueta');
      await page.locator('#field-cancel').click();
      await page.locator('#field-create').click();
      await page.locator('#field-label').fill('Número de contrato');
      await expect(page.locator('#field-key')).toHaveValue('numero_de_contrato');
      await page.locator('#field-type').selectOption('select');
      await page.locator('#custom-list').selectOption('CARGO_EMPLEADO');
      await expect(page.locator('#preview-note')).toContainText('Analista Logístico');
      await page.locator('#field-type').selectOption('number');
      await expect(page.locator('#field-source')).toBeHidden();
      await page.locator('#field-advanced summary').click();
      await expect(page.locator('#field-min')).toBeVisible();
      await expect(page.locator('#field-length')).toBeHidden();
      await page.locator('#field-cancel').click();
      for(const section of ['series','accounts','prices','integrations']){
        await go(section);
        const panel=page.locator('#management-'+section);
        if(section==='series'){
          const period=panel.locator('#series-period');
          await expect(period).toBeEnabled();
          await expect(panel.locator('.settings-create')).toBeHidden();
          if(await panel.locator('#series-prepare').isVisible()){
            await panel.locator('#series-prepare').click();
            await expect(panel.locator('#series-enable')).toBeDisabled();
            await panel.locator('#series-all').check();
            await expect(panel.locator('#series-enable')).toBeEnabled();
            await expect(panel.locator('.series-choice output').first()).toContainText(await period.inputValue()+'-');
            await panel.locator('#series-back').click();
          }
          await period.selectOption('continuous');
        }
        await panel.locator('.settings-create').click();
        await expect(panel.locator('form.settings-inline-editor')).toBeVisible();
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
        await panel.locator('.settings-cancel').click();
        await expect(panel.locator('form.settings-inline-editor')).toBeHidden();
      }
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
      assert.deepEqual(errors,[]);
      await page.close();
    }
    console.log('PASS management sections, profile drafts, permission groups and responsive layout');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
