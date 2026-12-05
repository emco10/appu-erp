const {test}=require('node:test');
const assert=require('node:assert/strict');
const {setup}=require('./ui-harness.cjs');

test('Gestión organiza secciones y perfiles con permisos agrupados y selección por módulo',async()=>{
 const t=await setup('views/gestion/index.php',['ajax/index.js']);try{
  const config=t.pending(r=>String(r.url).includes('configuracion.php'))[0];
  assert.ok(config);
  config.deferred.resolve({
   company:{},lists:[],fields:[],financial_accounts:[],price_lists:[],connected_users:[],
   roles:[{id:3,code:'sales',name:'Ventas',description:'Equipo comercial',permission_ids:[1]},
     {id:4,code:'finance',name:'Finanzas',description:'Equipo financiero',permission_ids:[3]}],
   permissions:[{id:1,code:'sales.view',name:'Consultar ventas'},{id:2,code:'sales.manage',name:'Gestionar ventas'},{id:3,code:'finance.view',name:'Consultar finanzas'}]
  });
  await t.flush();
  assert.ok(t.$('.appu-management-nav').length);
  assert.ok(t.$('#management-profiles').length);
  assert.equal(t.$('#roles-list').closest('.col-lg-7').length,0);
  assert.match(t.$('.appu-profile-help').text(),/permisos por módulo/i);
  assert.equal(t.$('#management-company')[0].hidden,false);
  assert.equal(t.$('#management-profiles')[0].hidden,true);
  t.$('.appu-management-nav a[href="#management-profiles"]').trigger('click');
  assert.equal(t.$('#management-company')[0].hidden,true);
  assert.equal(t.$('#management-profiles')[0].hidden,false);
  assert.equal(t.$('#management-role-select').val(),'3');
  assert.equal(t.$('.role-form[data-role-id="3"]')[0].hidden,false);
  assert.equal(t.$('.role-form[data-role-id="4"]')[0].hidden,true);
  assert.equal(t.$('.role-form[data-role-id="3"] .appu-permission-group').length,2);
  const $sales=t.$('.role-form[data-role-id="3"] .appu-permission-group').filter(function(){return t.$(this).find('summary span').first().text()==='Ventas';});
  assert.equal($sales.find('details').prop('open'),false);
  assert.equal($sales.find('.js-role-permission:checked').length,1);
  $sales.find('.js-role-category-all').prop('checked',true).trigger('change');
  assert.equal($sales.find('.js-role-permission:checked').length,2);
  assert.match(t.$('.role-form[data-role-id="3"] .badge').text(),/2 permisos/);
  t.$('#management-role-select').val('4').trigger('change');
  assert.equal(t.$('.role-form[data-role-id="3"]')[0].hidden,true);
  assert.equal(t.$('.role-form[data-role-id="4"]')[0].hidden,false);
  t.$('#management-role-select').val('3').trigger('change');
  assert.equal($sales.find('.js-role-permission:checked').length,2);
 }finally{t.dom.window.close();}
});

const snapshot = name => ({
 company:{legal_name:name,ubigeo:'150101'},lists:[],fields:[],roles:[],financial_accounts:[],price_lists:[],connected_users:[]
});
const pending = (t, filename) => t.pending(r=>String(r.url).endsWith('/'+filename+'.php'))[0];

test('Perfiles representa nombres y permisos no confiables como texto', async () => {
 const t=await setup('views/gestion/index.php',['ajax/index.js']);
 try {
  const hostile='<img src=x onerror=alert(1)>';
  pending(t,'configuracion').deferred.resolve({company:{},lists:[],fields:[],financial_accounts:[],price_lists:[],connected_users:[],
   roles:[{id:1,code:'sales',name:hostile,description:hostile,permission_ids:[]}],
   permissions:[{id:1,code:'sales.view',name:hostile}]});
  await t.flush();
  assert.equal(t.$('#roles-list img, #roles-list [onerror]').length,0);
  assert.equal(t.$('#management-role-select option').text(),hostile);
  assert.equal(t.$('.role-form h4').text(),hostile);
  assert.equal(t.$('.appu-permission-option span').text(),hostile);
 } finally {t.dom.window.close();}
});

test('Gestión protege la ficha inicial, explica los fallos y permite actualizar sin perder un borrador', async () => {
 const t=await setup('views/gestion/index.php',['ajax/index.js']);
 try {
  const form=t.$('#company-form')[0], status=t.$('#management-load-status'), refresh=t.$('#management-refresh');
  assert.equal(form.hasAttribute('inert'),true);
  t.$(form).trigger('submit');
  assert.equal(t.requests.filter(r=>r.method==='POST').length,0);
  pending(t,'configuracion').deferred.reject({status:503});
  pending(t,'series').deferred.resolve({series:[]});
  pending(t,'integraciones').deferred.resolve({integrations:[]});
  assert.match(status.text(),/No se pudo actualizar datos generales/);
  assert.equal(refresh.prop('disabled'),false);
  refresh.trigger('click');
  pending(t,'configuracion').deferred.resolve(snapshot('EMPRESA GUARDADA'));
  pending(t,'series').deferred.resolve({series:[]});
  pending(t,'integraciones').deferred.resolve({integrations:[]});
  assert.equal(form.inert,false);
  assert.equal(form.elements.legal_name.value,'EMPRESA GUARDADA');
  form.elements.legal_name.value='BORRADOR';
  form.elements.legal_name.dispatchEvent(new t.window.Event('input',{bubbles:true}));
  const leaving=new t.window.Event('beforeunload',{cancelable:true});
  t.window.dispatchEvent(leaving);
  assert.equal(leaving.defaultPrevented,true);
  refresh.trigger('click');
  pending(t,'configuracion').deferred.resolve(snapshot('EMPRESA GUARDADA'));
  pending(t,'series').deferred.resolve({series:[]});
  pending(t,'integraciones').deferred.resolve({integrations:[]});
  assert.equal(form.elements.legal_name.value,'BORRADOR');
  assert.match(status.text(),/Configuración cargada/);
 } finally { t.dom.window.close(); }
});
