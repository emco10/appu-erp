<?php
require_once __DIR__ . '/../../global/company-settings.php';

$companyReadFailed = false;
try {
    $company = app_company_settings($pdo);
} catch (PDOException $exception) {
    $company = [];
    $companyReadFailed = true;
    error_log('APPU company settings could not be loaded for Gestión');
}

?>
<div class="content-wrapper">
 <div class="content-header"><div class="container-fluid"><h1>Configuración general</h1></div></div>
 <nav class="appu-management-nav" aria-label="Secciones de gestión">
   <div class="container-fluid"><div class="nav nav-pills">
    <a class="nav-link" href="#management-company"><i class="fas fa-building mr-1" aria-hidden="true"></i>Empresa</a>
    <a class="nav-link" href="#management-values"><i class="fas fa-list mr-1" aria-hidden="true"></i>Catálogos</a>
    <a class="nav-link" href="#management-fields"><i class="fas fa-tags mr-1" aria-hidden="true"></i>Campos</a>
    <a class="nav-link" href="#management-profiles"><i class="fas fa-user-shield mr-1" aria-hidden="true"></i>Perfiles</a>
    <a class="nav-link" href="#management-series"><i class="fas fa-hashtag mr-1" aria-hidden="true"></i>Series</a>
    <a class="nav-link" href="#management-accounts"><i class="fas fa-university mr-1" aria-hidden="true"></i>Cajas y bancos</a>
    <a class="nav-link" href="#management-prices"><i class="fas fa-tags mr-1" aria-hidden="true"></i>Precios</a>
    <a class="nav-link" href="#management-integrations"><i class="fas fa-plug mr-1" aria-hidden="true"></i>Integraciones</a>
   </div></div>
 </nav>
 <div class="appu-document-toolbar appu-list-toolbar" role="group" aria-label="Acciones de configuración">
   <span id="management-load-status" role="status">Cargando configuración…</span>
   <button type="button" id="management-refresh" class="btn btn-sm btn-light" disabled><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i>Actualizar</button>
 </div>
 <noscript><p class="alert alert-warning">Activa JavaScript para editar la configuración y consultar los catálogos de Gestión.</p></noscript>
 <div class="content"><div class="container-fluid">
  <nav class="appu-management-shortcuts appu-workspace-links" aria-label="Accesos de configuración">
    <a class="btn btn-outline-primary" href="<?php echo $functions->direct_paginas()."productos/almacenes" ?>"><i class="fas fa-warehouse mr-1" aria-hidden="true"></i>Administrar almacenes</a>
    <a class="btn btn-outline-primary" href="<?php echo $functions->direct_paginas(); ?>gestion/integraciones-peru"><i class="fas fa-plug mr-1" aria-hidden="true"></i>Integraciones Perú</a>
  </nav>
  <section class="card card-primary appu-management-section" id="management-company">
    <div class="card-header"><h2 class="card-title">Datos de la empresa</h2></div>
    <div class="card-body">
      <?php if ($companyReadFailed): ?><p class="text-warning" id="management-company-source">No se pudo cargar la empresa al abrir la página.</p><?php endif; ?>
      <form id="company-form" method="post" data-management-load="general" inert>
        <input type="hidden" name="action" value="company">
        <div class="form-row">
          <div class="form-group col-md-3"><label for="company-tax-id">RUC</label><input id="company-tax-id" name="tax_id" class="form-control" inputmode="numeric" maxlength="11" required value="<?php echo e($company['tax_id'] ?? ''); ?>"></div>
          <div class="form-group col-md-5"><label for="company-legal-name">Razón social</label><input id="company-legal-name" name="legal_name" class="form-control" maxlength="200" required value="<?php echo e($company['legal_name'] ?? ''); ?>"></div>
          <div class="form-group col-md-4"><label for="company-trade-name">Nombre comercial</label><input id="company-trade-name" name="trade_name" class="form-control" maxlength="200" value="<?php echo e($company['trade_name'] ?? ''); ?>"></div>
        </div>
        <div class="form-row">
          <div class="form-group col-md-5"><label for="company-address">Dirección</label><input id="company-address" name="address" class="form-control" maxlength="300" value="<?php echo e($company['address'] ?? ''); ?>"></div>
          <div class="form-group col-md-2"><label for="company-phone">Teléfono</label><input id="company-phone" name="phone" class="form-control" maxlength="50" value="<?php echo e($company['phone'] ?? ''); ?>"></div>
          <div class="form-group col-md-3"><label for="company-email">Correo</label><input id="company-email" type="email" name="email" class="form-control" maxlength="150" value="<?php echo e($company['email'] ?? ''); ?>"></div>
          <div class="form-group col-md-2"><label for="company-currency">Moneda base</label><select id="company-currency" name="currency" class="form-control">
            <?php foreach (['PEN' => 'PEN - Sol', 'USD' => 'USD - Dólar', 'EUR' => 'EUR - Euro'] as $code => $label): ?>
              <option value="<?php echo e($code); ?>" <?php echo ($company['currency'] ?? 'PEN') === $code ? 'selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
          </select></div>
        </div>
        <div class="form-row">
          <div class="form-group col-md-3"><label for="company-ubigeo">Ubigeo SUNAT</label><input id="company-ubigeo" name="ubigeo" class="form-control" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required value="<?php echo e($company['ubigeo'] ?? ''); ?>"></div>
          <div class="form-group col-md-3"><label for="company-department">Departamento</label><input id="company-department" name="department" class="form-control" maxlength="100" required value="<?php echo e($company['department'] ?? ''); ?>"></div>
          <div class="form-group col-md-3"><label for="company-province">Provincia</label><input id="company-province" name="province" class="form-control" maxlength="100" required value="<?php echo e($company['province'] ?? ''); ?>"></div>
          <div class="form-group col-md-3"><label for="company-district">Distrito</label><input id="company-district" name="district" class="form-control" maxlength="100" required value="<?php echo e($company['district'] ?? ''); ?>"></div>
        </div>
        <button class="btn btn-primary" type="submit">Guardar datos de empresa</button>
      </form>
    </div>
  </section>
  <div class="row"><div class="col-lg-5">
   <section class="card card-info appu-management-section" id="management-values">
    <div class="card-header"><h3 class="card-title">Catálogos de opciones</h3></div>
    <div class="card-body">
     <div class="d-flex align-items-end flex-wrap mb-3">
      <div class="flex-grow-1 mr-2">
       <label for="value-list-select">Catálogo</label>
       <select id="value-list-select" name="list_id" form="value-option-form" class="form-control" required></select>
      </div>
      <div class="mt-2"><label for="catalog-search" class="sr-only">Buscar opción</label><input id="catalog-search" type="search" class="form-control" placeholder="Buscar opción"></div>
     </div>
     <p id="catalog-note" class="small text-muted"></p>
     <form id="value-option-form" method="post" data-management-load="general" inert class="border rounded bg-light p-3 mb-3">
      <input type="hidden" name="action" value="value_option"><input type="hidden" name="option_id">
      <div class="form-row align-items-end">
       <div class="form-group col-md mb-2"><label for="catalog-label">Nombre visible</label><input id="catalog-label" name="label" class="form-control" required maxlength="120"></div>
       <div class="form-group col-md-3 mb-2" id="catalog-code-group"><label for="catalog-key">Código</label><input id="catalog-key" name="value_code" class="form-control" maxlength="60" placeholder="PROYECTOS"></div>
       <div class="form-group col-4 col-md-2 mb-2"><label for="catalog-order">Orden</label><input type="number" id="catalog-order" name="sort_order" class="form-control" value="0" required></div>
       <div class="col-8 col-md-auto mb-2"><button type="submit" class="btn btn-primary">Agregar opción</button>
        <button type="button" class="btn btn-link" id="value-option-new" hidden>Cancelar</button></div>
      </div>
     </form>
     <div id="value-lists" aria-live="polite"></div>
     <details class="appu-management-advanced mt-3">
      <summary>Crear catálogo para campos personalizados</summary>
      <form id="value-list-form" method="post" data-management-load="general" inert class="pt-3">
       <div class="form-row align-items-end">
        <input type="hidden" name="action" value="value_list">
        <div class="form-group col-md-4"><label for="list-key">Código</label><input name="code" id="list-key" class="form-control" placeholder="CANAL_VENTA" maxlength="60" required></div>
        <div class="form-group col-md-5"><label for="list-name">Nombre</label><input id="list-name" name="name" class="form-control" placeholder="Canal de ventas" maxlength="120" required></div>
        <div class="form-group col-md-3"><button class="btn btn-outline-primary" type="submit">Crear lista</button></div>
       </div>
      </form>
     </details>
    </div>
   </section>
  </div>
   <div class="col-lg-7"><div class="card card-success appu-management-section" id="management-fields"><div class="card-header"><h3 class="card-title">Campos personalizados</h3></div><div class="card-body"><p class="text-muted">Define campos adicionales para documentos y maestros. La clave técnica identifica el campo y no debe cambiar después de usarlo.</p><form id="custom-field-form" method="post" data-management-load="general" inert><input type="hidden" name="action" value="custom_field"><div class="form-row"><div class="form-group col-md-4"><label>Entidad</label><select name="entity" class="form-control"><optgroup label="Ventas"><option value="quotation">Cotización</option><option value="sales_order">Orden de venta</option><option value="invoice">Factura</option><option value="receipt">Boleta</option><option value="credit_note">Nota de crédito</option></optgroup><optgroup label="Compras"><option value="purchase_request">Solicitud de compra</option><option value="order">Orden de compra</option><option value="purchase">Compra</option><option value="goods_receipt">Recepción de mercancía</option></optgroup><optgroup label="Inventario y logística"><option value="remission_guide">Guía de remisión</option><option value="stock_transfer">Transferencia de almacén</option></optgroup><optgroup label="Finanzas"><option value="incoming_payment">Cobro recibido</option><option value="outgoing_payment">Pago efectuado</option></optgroup><optgroup label="Maestros"><option value="customer">Cliente</option><option value="provider">Proveedor</option><option value="product">Artículo</option><option value="employee">Empleado</option><option value="user">Usuario</option></optgroup></select></div><div class="form-group col-md-4"><label>Clave técnica</label><input name="field_key" class="form-control" placeholder="canal_venta" required></div><div class="form-group col-md-4"><label>Etiqueta visible</label><input name="label" class="form-control" placeholder="Canal de ventas" required></div></div><div class="form-row"><div class="form-group col-md-4"><label>Tipo</label><select name="field_type" class="form-control"><option value="select">Lista de valores</option><option value="text">Texto</option><option value="number">Número</option><option value="date">Fecha</option><option value="checkbox">Sí / No</option></select></div><div class="form-group col-md-5"><label for="custom-list">Catálogo</label><select name="value_list_code" id="custom-list" class="form-control"></select></div><div class="form-group col-md-3"><label>Obligatorio</label><select name="required_status" class="form-control"><option value="0">No</option><option value="1">Sí</option></select></div></div><button class="btn btn-success" type="submit">Guardar campo</button></form><hr><div id="custom-fields"></div></div></div></div></div>
   <div class="card card-primary appu-management-section" id="management-profiles"><div class="card-header"><h3 class="card-title">Perfiles de usuario</h3></div><div class="card-body"><div class="alert alert-light border"><strong><i class="fas fa-users mr-1"></i>Usuarios conectados</strong><div id="connected-users" class="mt-2"></div></div><p class="text-muted appu-profile-help">Cada perfil reúne permisos por módulo. Asigna solo los accesos necesarios.</p><div id="roles-list"></div></div></div>
  <div class="card card-secondary appu-management-section" id="management-series"><div class="card-header"><h3 class="card-title">Series y numeración</h3></div><div class="card-body"><p class="text-muted">Administra el siguiente número y el relleno de ceros por tipo de documento. Es configuración interna; no realiza envío a SUNAT.</p><form id="document-series-form" method="post" data-management-load="series" inert class="form-row mb-3"><div class="form-group col-md-3"><label>Tipo de documento</label><select name="document_type" class="form-control"><option value="INVOICE">Factura</option><option value="RECEIPT">Boleta</option><option value="CREDIT_NOTE">Nota de crédito</option><option value="QUOTATION">Cotización</option><option value="SALES_ORDER">Orden de venta</option><option value="PURCHASE">Compra</option><option value="PURCHASE_REQUEST">Solicitud de compra</option><option value="ORDER">Orden de compra</option><option value="GOODS_RECEIPT">Recepción de mercancía</option><option value="REMISSION_GUIDE">Guía de remisión</option><option value="INCOMING_PAYMENT">Cobro recibido</option><option value="OUTGOING_PAYMENT">Pago efectuado</option><option value="STOCK_TRANSFER">Transferencia de stock</option></select></div><div class="form-group col-md-2"><label>Serie</label><input name="series" class="form-control" maxlength="10" placeholder="F001" required></div><div class="form-group col-md-2"><label>Siguiente número</label><input name="next_number" type="number" min="1" value="1" class="form-control" required></div><div class="form-group col-md-2"><label>Dígitos</label><input name="number_padding" type="number" min="1" max="12" value="7" class="form-control" required></div><div class="form-group col-md-2"><label>Activo</label><select name="active_status" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div><div class="form-group col-md-1 d-flex align-items-end"><button class="btn btn-primary btn-block" type="submit">Crear</button></div></form><div class="table-responsive"><table id="document-series-table" class="table table-sm"><thead><tr><th>Documento</th><th>Serie</th><th>Siguiente número</th><th>Dígitos</th><th>Activo</th><th></th></tr></thead><tbody></tbody></table></div></div></div>
  <div class="card card-info appu-management-section" id="management-accounts"><div class="card-header"><h3 class="card-title">Cajas y cuentas bancarias</h3></div><div class="card-body"><p class="text-muted">Define desde qué caja o banco se registran los cobros y pagos.</p><form id="financial-account-form" method="post" data-management-load="general" inert class="form-row"><input type="hidden" name="action" value="financial_account"><input type="hidden" name="id"><div class="form-group col-md-2"><label>Código</label><input name="code" class="form-control" placeholder="BANCO-PEN" required></div><div class="form-group col-md-3"><label>Nombre</label><input name="name" class="form-control" placeholder="Cuenta bancaria principal" required></div><div class="form-group col-md-2"><label>Tipo</label><select name="account_type" class="form-control"><option value="Caja">Caja</option><option value="Banco">Banco</option></select></div><div class="form-group col-md-1"><label>Moneda</label><input name="currency" class="form-control" value="PEN" maxlength="10" required></div><div class="form-group col-md-2"><label>Número</label><input name="account_number" class="form-control"></div><div class="form-group col-md-1"><label>Activo</label><select name="active_status" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div><div class="form-group col-md-1 d-flex align-items-end"><button class="btn btn-info" type="submit">Guardar</button></div></form><div class="table-responsive"><table class="table table-sm" id="financial-accounts-table"><thead><tr><th>Código</th><th>Nombre</th><th>Tipo</th><th>Moneda</th><th>Número</th><th>Estado</th><th></th></tr></thead><tbody></tbody></table></div></div></div>
  <div class="card card-secondary appu-management-section" id="management-prices"><div class="card-header"><h3 class="card-title">Listas de precios</h3></div><div class="card-body"><p class="text-muted">Configura las listas que pueden asignarse a los clientes. El factor servirá para calcular precios específicos sobre el precio base del artículo.</p><form id="price-list-form" method="post" data-management-load="general" inert class="form-row"><input type="hidden" name="action" value="price_list"><input type="hidden" name="id"><div class="form-group col-md-2"><label>Código</label><input name="code" class="form-control" placeholder="MAYORISTA" required></div><div class="form-group col-md-4"><label>Nombre</label><input name="name" class="form-control" placeholder="Lista mayorista" required></div><div class="form-group col-md-2"><label>Moneda</label><select name="currency" class="form-control"><option>PEN</option><option>USD</option><option>EUR</option></select></div><div class="form-group col-md-2"><label>Factor</label><input name="factor" type="number" min="0.0001" step="0.0001" value="1" class="form-control" required></div><div class="form-group col-md-1"><label>Activo</label><select name="active_status" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div><div class="form-group col-md-1 d-flex align-items-end"><button class="btn btn-secondary btn-block" type="submit">Guardar</button></div></form><div class="table-responsive"><table class="table table-sm" id="price-lists-table"><thead><tr><th>Código</th><th>Nombre</th><th>Moneda</th><th>Factor</th><th>Estado</th><th></th></tr></thead><tbody></tbody></table></div></div></div>
  <div class="card card-dark appu-management-section" id="management-integrations"><div class="card-header"><h3 class="card-title">Integraciones externas futuras</h3></div><div class="card-body"><p class="text-muted">Registra marketplaces, operadores logísticos, entidades financieras o webhooks. Esta sección no ejecuta conexiones ni integra SUNAT.</p><form id="external-integration-form" method="post" data-management-load="integrations" inert class="form-row"><div class="form-group col-md-2"><label>Código</label><input name="code" class="form-control" placeholder="MARKETPLACE_X" required></div><div class="form-group col-md-3"><label>Nombre</label><input name="name" class="form-control" required></div><div class="form-group col-md-2"><label>Tipo</label><select name="integration_type" class="form-control"><option>MARKETPLACE</option><option>LOGISTICS</option><option>FINANCIAL</option><option>WEBHOOK</option><option>OTHER</option></select></div><div class="form-group col-md-3"><label>URL base</label><input name="base_url" class="form-control" type="url"></div><div class="form-group col-md-1"><label>Activo</label><select name="active_status" class="form-control"><option value="0">No</option><option value="1">Sí</option></select></div><div class="form-group col-md-1 d-flex align-items-end"><button class="btn btn-dark" type="submit">Guardar</button></div></form><div id="external-integrations-list"></div></div></div>
 </div></div>
</div>
