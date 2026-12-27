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
<div class="content-wrapper appu-settings">
 <header class="settings-heading">
   <h1>Configuración general</h1>
   <div class="settings-refresh">
     <span id="management-load-status" role="status">Cargando configuración…</span>
     <button type="button" id="management-refresh" class="btn btn-sm btn-outline-secondary" disabled><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i>Actualizar</button>
   </div>
 </header>
 <div class="settings-mobile"><label for="settings-picker">Sección</label><select id="settings-picker" class="form-control"></select></div>
 <nav class="appu-management-nav" aria-label="Secciones de gestión">
   <div class="container-fluid"><div class="nav nav-pills">
    <a class="nav-link" href="#management-company"><i class="fas fa-building mr-1" aria-hidden="true"></i>Empresa</a>
    <a class="nav-link" href="#management-fields"><i class="fas fa-pen-square mr-1" aria-hidden="true"></i>Formularios</a>
    <a class="nav-link" href="#management-profiles"><i class="fas fa-user-shield mr-1" aria-hidden="true"></i>Perfiles</a>
    <a class="nav-link" href="#management-series"><i class="fas fa-hashtag mr-1" aria-hidden="true"></i>Series</a>
    <a class="nav-link" href="#management-accounts"><i class="fas fa-university mr-1" aria-hidden="true"></i>Cajas y bancos</a>
    <a class="nav-link" href="#management-prices"><i class="fas fa-tags mr-1" aria-hidden="true"></i>Precios</a>
    <a class="nav-link" href="#management-integrations"><i class="fas fa-plug mr-1" aria-hidden="true"></i>Integraciones</a>
   </div></div>
 </nav>
 <noscript><p class="alert alert-warning">Activa JavaScript para editar la configuración y consultar los catálogos de Gestión.</p></noscript>
 <div class="content"><div class="container-fluid">
  <section class="card appu-management-section" id="management-company">
    <div class="card-header"><div><h2 class="card-title">Datos de la empresa</h2><p>Información que se utiliza en los documentos del ERP.</p></div></div>
    <div class="card-body">
      <?php if ($companyReadFailed): ?><p class="text-warning" id="management-company-source">No se pudo cargar la empresa al abrir la página.</p><?php endif; ?>
      <form id="company-form" method="post" data-management-load="general" inert>
        <input type="hidden" name="action" value="company">
        <fieldset><legend>Identificación</legend><div class="settings-grid">
          <div class="form-group"><label for="company-tax-id">RUC</label><input id="company-tax-id" name="tax_id" class="form-control" inputmode="numeric" maxlength="11" required value="<?php echo e($company['tax_id'] ?? ''); ?>"></div>
          <div class="form-group"><label for="company-currency">Moneda base</label><select id="company-currency" name="currency" class="form-control">
            <?php foreach (['PEN' => 'PEN - Sol', 'USD' => 'USD - Dólar', 'EUR' => 'EUR - Euro'] as $code => $label): ?>
              <option value="<?php echo e($code); ?>" <?php echo ($company['currency'] ?? 'PEN') === $code ? 'selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
          </select></div>
          <div class="form-group settings-wide"><label for="company-legal-name">Razón social</label><input id="company-legal-name" name="legal_name" class="form-control" maxlength="200" required value="<?php echo e($company['legal_name'] ?? ''); ?>"></div>
          <div class="form-group settings-wide"><label for="company-trade-name">Nombre comercial</label><input id="company-trade-name" name="trade_name" class="form-control" maxlength="200" value="<?php echo e($company['trade_name'] ?? ''); ?>"></div>
        </div></fieldset>
        <fieldset><legend>Domicilio fiscal</legend><div class="settings-grid">
          <div class="form-group settings-wide"><label for="company-address">Dirección</label><input id="company-address" name="address" class="form-control" maxlength="300" value="<?php echo e($company['address'] ?? ''); ?>"></div>
          <div class="form-group"><label for="company-ubigeo">Ubigeo SUNAT</label><input id="company-ubigeo" name="ubigeo" class="form-control" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required value="<?php echo e($company['ubigeo'] ?? ''); ?>"></div>
          <div class="form-group"><label for="company-department">Departamento</label><input id="company-department" name="department" class="form-control" maxlength="100" required value="<?php echo e($company['department'] ?? ''); ?>"></div>
          <div class="form-group"><label for="company-province">Provincia</label><input id="company-province" name="province" class="form-control" maxlength="100" required value="<?php echo e($company['province'] ?? ''); ?>"></div>
          <div class="form-group"><label for="company-district">Distrito</label><input id="company-district" name="district" class="form-control" maxlength="100" required value="<?php echo e($company['district'] ?? ''); ?>"></div>
        </div></fieldset>
        <fieldset><legend>Contacto</legend><div class="settings-grid">
          <div class="form-group"><label for="company-phone">Teléfono</label><input id="company-phone" name="phone" class="form-control" maxlength="50" value="<?php echo e($company['phone'] ?? ''); ?>"></div>
          <div class="form-group"><label for="company-email">Correo</label><input id="company-email" type="email" name="email" class="form-control" maxlength="150" value="<?php echo e($company['email'] ?? ''); ?>"></div>
        </div></fieldset>
        <div class="settings-actions"><button type="submit" class="btn btn-primary">Guardar datos de empresa</button></div>
      </form>
    </div>
  </section>
  <nav class="appu-management-shortcuts appu-workspace-links" aria-label="Accesos de configuración">
    <a class="btn btn-outline-primary" href="<?php echo $functions->direct_paginas()."productos/almacenes" ?>"><i class="fas fa-warehouse mr-1" aria-hidden="true"></i>Administrar almacenes</a>
    <a class="btn btn-outline-primary" href="<?php echo $functions->direct_paginas(); ?>gestion/integraciones-peru"><i class="fas fa-plug mr-1" aria-hidden="true"></i>Integraciones Perú</a>
  </nav>

  <nav id="settings-forms" aria-label="Diseño de formularios" hidden>
    <a href="#management-fields"><i class="fas fa-table-list mr-1" aria-hidden="true"></i>Campos <span id="fields-total"></span></a>
    <a href="#management-values"><i class="fas fa-list mr-1" aria-hidden="true"></i>Catálogos <span id="lists-total"></span></a>
  </nav>
  <section class="card appu-management-section" id="management-values" hidden>
    <div class="card-header"><div><h2 class="card-title">Catálogos de opciones</h2><p>Administra los valores disponibles en las listas desplegables, como los cargos de empleados.</p></div><button type="button" id="catalog-return" class="btn btn-outline-primary" hidden>Volver al campo</button></div>
    <div class="card-body">
     <div class="settings-catalog-bar">
      <div class="catalog-selection">
       <label for="value-list-select">Catálogo</label>
       <select id="value-list-select" name="list_id" form="value-option-form" class="form-control" required></select>
      </div>
      <div><label for="catalog-search">Buscar en la lista</label><input id="catalog-search" type="search" class="form-control" placeholder="Buscar opción"></div>
     </div>
     <p id="catalog-note" class="settings-note"></p>
     <form id="value-option-form" method="post" data-management-load="general" inert class="border rounded bg-light p-3 mb-3">
      <input type="hidden" name="action" value="value_option"><input type="hidden" name="option_id">
      <div class="form-row align-items-end">
       <div class="form-group col-md mb-2"><label for="catalog-label">Nombre de la opción</label><input id="catalog-label" name="label" placeholder="Escribe una opción" class="form-control" required maxlength="120"></div>
       <div class="form-group col-md-3 mb-2" id="catalog-code-group"><label for="catalog-key">Código</label><input id="catalog-key" name="value_code" class="form-control" maxlength="60" placeholder="PROYECTOS"></div>
       <div class="form-group col-4 col-md-2 mb-2"><label for="catalog-order">Orden</label><input type="number" id="catalog-order" name="sort_order" class="form-control" value="0" required></div>
       <div class="col-8 col-md-auto mb-2"><button type="submit" class="btn btn-primary">Agregar opción</button>
        <button type="button" class="btn btn-link" id="value-option-new" hidden>Cancelar</button></div>
      </div>
     </form>
     <div class="settings-subheading"><h3>Opciones</h3><span id="catalog-count"></span></div>
     <div id="value-lists" aria-live="polite"></div>
     <details class="appu-management-advanced mt-3" id="settings-new-catalog">
      <summary>Crear otro catálogo</summary>
      <form id="value-list-form" method="post" data-management-load="general" inert class="pt-3">
       <div class="form-row align-items-end">
        <input type="hidden" name="action" value="value_list">
        <div class="form-group col-md-4"><label for="list-key">Código</label><input name="code" id="list-key" class="form-control" placeholder="CANAL_VENTA" maxlength="60" required></div>
        <div class="form-group col-md-5"><label for="list-name">Nombre</label><input id="list-name" name="name" class="form-control" placeholder="Canal de ventas" maxlength="120" required></div>
        <div class="form-group col-md-3"><button class="btn btn-outline-primary" type="submit">Crear catálogo</button></div>
       </div>
      </form>
     </details>
    </div>
   </section>
  <section class="card appu-management-section" id="management-fields" hidden>
    <div class="card-header">
      <div><h2 class="card-title">Campos personalizados</h2>
      <p>Elige qué datos adicionales se solicitan en cada formulario.</p></div>
      <button type="button" class="btn btn-primary" id="field-create" hidden><i class="fas fa-plus mr-1" aria-hidden="true"></i>Nuevo campo</button>
    </div>
    <div class="card-body">
      <div id="field-directory">
        <div class="settings-filters">
          <div><label for="field-search">Buscar campo</label><input id="field-search" class="form-control" type="search" placeholder="Nombre o catálogo"></div>
          <div><label for="field-entity-filter">Formulario</label><select id="field-entity-filter" class="form-control"><option value="">Todos los formularios</option></select></div>
          <div><label for="field-status-filter">Estado</label><select id="field-status-filter" class="form-control"><option value="">Todos</option><option value="1">Activos</option><option value="0">Inactivos</option></select></div>
          <button type="button" class="btn btn-link" id="field-clear">Limpiar</button>
        </div>
        <div class="settings-subheading"><h3>Campos por formulario</h3><span id="field-count" role="status"></span></div>
        <div id="custom-fields"></div>
      </div>
      <form id="custom-field-form" method="post" data-management-load="general" inert hidden>
        <input type="hidden" name="action" value="custom_field">
        <div class="settings-editor">
          <div>
            <h3 id="field-editor-title">Nuevo campo</h3>
            <div class="settings-grid">
              <div class="form-group"><label for="field-entity">Formulario</label><select id="field-entity" name="entity" class="form-control"><optgroup label="Ventas"><option value="quotation">Cotización</option><option value="sales_order">Orden de venta</option><option value="invoice">Factura</option><option value="receipt">Boleta</option><option value="credit_note">Nota de crédito</option></optgroup><optgroup label="Compras"><option value="purchase_request">Solicitud de compra</option><option value="order">Orden de compra</option><option value="purchase">Compra</option><option value="goods_receipt">Recepción de mercancía</option></optgroup><optgroup label="Inventario y logística"><option value="remission_guide">Guía de remisión</option><option value="stock_transfer">Transferencia de almacén</option></optgroup><optgroup label="Finanzas"><option value="incoming_payment">Cobro recibido</option><option value="outgoing_payment">Pago efectuado</option></optgroup><optgroup label="Maestros"><option value="customer">Cliente</option><option value="provider">Proveedor</option><option value="product">Artículo</option><option value="employee">Empleado</option><option value="user">Usuario</option></optgroup></select></div>
              <div class="form-group"><label for="field-label">Nombre visible</label><input id="field-label" name="label" class="form-control" placeholder="Ej. Canal de ventas" maxlength="120" required></div>
              <div class="form-group"><label for="field-type">Tipo de dato</label><select id="field-type" name="field_type" class="form-control"><option value="text">Texto</option><option value="number">Número</option><option value="date">Fecha</option><option value="select">Lista de opciones</option><option value="checkbox">Sí / No</option></select></div>
              <div class="form-group"><label for="field-required">Obligatorio</label><select id="field-required" name="required_status" class="form-control"><option value="0">No</option><option value="1">Sí</option></select></div>
              <div class="form-group settings-wide" id="field-source" hidden>
                <label for="custom-list">Catálogo de origen</label><select name="value_list_code" id="custom-list" class="form-control"></select>
                <button class="btn btn-link btn-sm px-0" type="button" id="field-open-catalog">Administrar opciones en Catálogos</button>
              </div>
            </div>
            <details class="appu-management-advanced" id="field-advanced">
              <summary>Propiedades avanzadas</summary>
              <div class="settings-grid">
                <div class="form-group"><label for="field-key">Clave técnica</label><input id="field-key" name="field_key" class="form-control" maxlength="60" required pattern="[a-z][a-z0-9_]{1,59}" title="De 2 a 60 letras minúsculas, números o guiones bajos. Empieza con una letra."><small>Se genera con el nombre y queda fija al guardar.</small></div>
                <div class="form-group"><label for="field-default">Valor inicial</label><input id="field-default" name="default_value" class="form-control"></div>
                <div class="form-group"><label for="field-order">Orden</label><input id="field-order" name="display_order" type="number" value="0" class="form-control"></div>
                <div class="form-group"><label for="field-section">Sección</label><input id="field-section" name="section" maxlength="80" class="form-control"></div>
                <div class="form-group" data-field-for="text"><label for="field-length">Máximo de caracteres</label><input id="field-length" name="max_length" type="number" min="1" max="4096" class="form-control"></div>
                <div class="form-group" data-field-for="text"><label for="field-pattern">Patrón de validación</label><input id="field-pattern" name="validation_pattern" maxlength="250" class="form-control"></div>
                <div class="form-group" data-field-for="number"><label for="field-min">Mínimo</label><input id="field-min" name="min_value" type="number" step="any" class="form-control"></div>
                <div class="form-group" data-field-for="number"><label for="field-max">Máximo</label><input id="field-max" name="max_value" type="number" step="any" class="form-control"></div>
                <div class="form-group"><label for="field-visible">Visible</label><select id="field-visible" name="visible" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div>
                <div class="form-group"><label for="field-searchable">Incluir en búsquedas</label><select id="field-searchable" name="searchable" class="form-control"><option value="0">No</option><option value="1">Sí</option></select></div>
                <div class="form-group settings-wide"><label for="field-copy">Copiar a documentos compatibles</label><select id="field-copy" name="copy_to_target" class="form-control"><option value="0">No</option><option value="1">Sí</option></select></div>
              </div>
            </details>
          </div>
          <aside class="settings-preview"><h3><i class="far fa-eye mr-1" aria-hidden="true"></i>Vista previa</h3>
            <p id="preview-entity"></p><div id="field-sample"></div><small id="preview-note"></small>
          </aside>
        </div>
        <div class="settings-actions"><button type="button" id="field-cancel" class="btn btn-outline-secondary">Cancelar</button><button class="btn btn-primary" type="submit">Guardar campo</button></div>
      </form>
    </div>
  </section>
   <div class="card appu-management-section" id="management-profiles" hidden><div class="card-header"><div><h2 class="card-title">Perfiles de usuario</h2><p class="appu-profile-help">Configura los permisos por módulo para cada perfil.</p></div></div><div class="card-body"><div id="roles-list"></div><details class="appu-management-advanced"><summary>Usuarios conectados</summary><div id="connected-users" class="mt-2"></div></details></div></div>
  <div class="card appu-management-section" id="management-series" hidden>
    <div class="card-header"><div><h2 class="card-title">Series y numeración</h2><p>Programa la numeración de documentos internos por año de registro.</p></div>
      <button type="button" class="btn btn-primary settings-create" aria-controls="document-series-form" aria-expanded="false" hidden><i class="fas fa-plus mr-1" aria-hidden="true"></i>Nueva serie continua</button>
    </div>
    <div class="card-body">
      <div class="series-toolbar">
        <div><label for="series-period">Período</label><select id="series-period" class="form-control" disabled></select></div>
        <div><label for="series-search">Buscar documento o serie</label><input type="search" class="form-control" id="series-search" placeholder="Ej. Oferta de venta"></div>
        <button id="series-prepare" type="button" class="btn btn-primary" hidden>Preparar año</button>
      </div>
      <div class="series-guide">
        <i class="far fa-calendar-alt" aria-hidden="true"></i>
        <div><strong id="series-heading"></strong><p id="series-hint"></p></div>
      </div>
      <form id="annual-series-plan" method="post" data-management-load="series" hidden inert>
        <input type="hidden" name="action" value="plan"><input type="hidden" name="year">
        <h3>Habilitar series anuales</h3>
        <p>Selecciona documentos y ajusta sus prefijos. Los dos primeros dígitos del número corresponden al año y los siete restantes al correlativo.</p>
        <label class="series-all"><input type="checkbox" id="series-all"> Seleccionar todos</label>
        <div id="series-choices"></div>
        <div class="settings-actions">
          <button type="button" class="btn btn-outline-secondary" id="series-back">Cancelar</button>
          <button type="submit" class="btn btn-primary" id="series-enable">Habilitar</button>
        </div>
      </form>
      <form id="document-series-form" method="post" data-management-load="series" inert class="settings-grid settings-inline-editor" hidden>
        <input type="hidden" name="action" value="create">
        <div class="settings-wide"><h3>Nueva serie continua</h3>La serie conserva su correlativo al cambiar el año. Para reiniciar la cuenta anual, usa Preparar año.</div>
        <div class="form-group"><label for="document-series-form-document_type">Tipo de documento</label><select id="document-series-form-document_type" name="document_type" class="form-control"><option value="INVOICE">Factura</option><option value="RECEIPT">Boleta</option><option value="CREDIT_NOTE">Nota de crédito</option><option value="QUOTATION">Oferta de venta</option><option value="SALES_ORDER">Orden de venta</option><option value="PURCHASE">Compra</option><option value="PURCHASE_REQUEST">Solicitud de compra</option><option value="ORDER">Orden de compra</option><option value="SERVICE_ORDER">Orden de servicio</option><option value="GOODS_RECEIPT">Recepción de mercancía</option><option value="REMISSION_GUIDE">Guía de remisión</option><option value="INCOMING_PAYMENT">Cobro recibido</option><option value="OUTGOING_PAYMENT">Pago efectuado</option><option value="STOCK_TRANSFER">Transferencia de stock</option></select></div>
        <div class="form-group"><label for="document-series-form-series">Serie</label><input id="document-series-form-series" name="series" class="form-control" maxlength="10" placeholder="F001" required></div>
        <div class="form-group"><label for="document-series-form-next_number">Siguiente número</label><input id="document-series-form-next_number" name="next_number" type="number" min="1" value="1" class="form-control" required></div>
        <div class="form-group"><label for="document-series-form-number_padding">Dígitos</label><input id="document-series-form-number_padding" name="number_padding" type="number" min="1" max="12" value="7" class="form-control" required></div>
        <div class="form-group"><label for="document-series-form-active_status">Activo</label><select id="document-series-form-active_status" name="active_status" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div>
        <div class="settings-actions settings-wide"><button type="button" class="btn btn-outline-secondary settings-cancel">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div></form>
      <div class="table-responsive" id="series-list">
        <table id="document-series-table" class="table table-sm">
          <thead><tr><th>Documento</th><th>Serie</th><th>Próximo número</th><th>Estado</th><th>Acciones</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="card appu-management-section" id="management-accounts" hidden>
    <div class="card-header"><div><h2 class="card-title">Cajas y cuentas bancarias</h2><p>Configura las cajas y bancos que se utilizan para los cobros y pagos.</p></div>
      <button type="button" class="btn btn-primary settings-create" aria-controls="financial-account-form" aria-expanded="false" hidden><i class="fas fa-plus mr-1" aria-hidden="true"></i>Nueva cuenta</button>
    </div>
    <div class="card-body">
      <form id="financial-account-form" method="post" data-management-load="general" inert class="settings-grid settings-inline-editor" hidden><input type="hidden" name="action" value="financial_account"><input type="hidden" name="id">
        <div class="form-group"><label for="financial-account-form-code">Código</label><input id="financial-account-form-code" name="code" class="form-control" placeholder="BANCO-PEN" required></div>
        <div class="form-group"><label for="financial-account-form-name">Nombre</label><input id="financial-account-form-name" name="name" class="form-control" placeholder="Cuenta bancaria principal" required></div>
        <div class="form-group"><label for="financial-account-form-account_type">Tipo</label><select id="financial-account-form-account_type" name="account_type" class="form-control"><option value="Caja">Caja</option><option value="Banco">Banco</option></select></div>
        <div class="form-group"><label for="financial-account-form-currency">Moneda</label><input id="financial-account-form-currency" name="currency" class="form-control" value="PEN" maxlength="10" required></div>
        <div class="form-group"><label for="financial-account-form-account_number">Número</label><input id="financial-account-form-account_number" name="account_number" class="form-control"></div>
        <div class="form-group"><label for="financial-account-form-active_status">Activo</label><select id="financial-account-form-active_status" name="active_status" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div>
        <div class="settings-actions settings-wide"><button type="button" class="btn btn-outline-secondary settings-cancel">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div></form>
      <div class="table-responsive"><table class="table table-sm" id="financial-accounts-table"><thead><tr><th>Código</th><th>Nombre</th><th>Tipo</th><th>Moneda</th><th>Número</th><th>Estado</th><th>Acciones</th></tr></thead><tbody></tbody></table></div></div></div>
  <div class="card appu-management-section" id="management-prices" hidden>
    <div class="card-header"><div><h2 class="card-title">Listas de precios</h2><p>Define la moneda y el factor que se aplica al precio base de los artículos.</p></div>
      <button type="button" class="btn btn-primary settings-create" aria-controls="price-list-form" aria-expanded="false" hidden><i class="fas fa-plus mr-1" aria-hidden="true"></i>Nueva lista</button>
    </div>
    <div class="card-body">
      <form id="price-list-form" method="post" data-management-load="general" inert class="settings-grid settings-inline-editor" hidden><input type="hidden" name="action" value="price_list"><input type="hidden" name="id">
        <div class="form-group"><label for="price-list-form-code">Código</label><input id="price-list-form-code" name="code" class="form-control" placeholder="MAYORISTA" required></div>
        <div class="form-group"><label for="price-list-form-name">Nombre</label><input id="price-list-form-name" name="name" class="form-control" placeholder="Lista mayorista" required></div>
        <div class="form-group"><label for="price-list-form-currency">Moneda</label><select id="price-list-form-currency" name="currency" class="form-control"><option>PEN</option><option>USD</option><option>EUR</option></select></div>
        <div class="form-group"><label for="price-list-form-factor">Factor</label><input id="price-list-form-factor" name="factor" type="number" min="0.0001" step="0.0001" value="1" class="form-control" required></div>
        <div class="form-group"><label for="price-list-form-active_status">Activo</label><select id="price-list-form-active_status" name="active_status" class="form-control"><option value="1">Sí</option><option value="0">No</option></select></div>
        <div class="settings-actions settings-wide"><button type="button" class="btn btn-outline-secondary settings-cancel">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div></form>
      <div class="table-responsive"><table class="table table-sm" id="price-lists-table"><thead><tr><th>Código</th><th>Nombre</th><th>Moneda</th><th>Factor</th><th>Estado</th><th>Acciones</th></tr></thead><tbody></tbody></table></div></div></div>
  <div class="card appu-management-section" id="management-integrations" hidden>
    <div class="card-header"><div><h2 class="card-title">Integraciones externas</h2><p>Registra servicios externos. La configuración de SUNAT está en Integraciones Perú.</p></div>
      <button type="button" class="btn btn-primary settings-create" aria-controls="external-integration-form" aria-expanded="false" hidden><i class="fas fa-plus mr-1" aria-hidden="true"></i>Nueva integración</button>
    </div>
    <div class="card-body">
      <form id="external-integration-form" method="post" data-management-load="integrations" inert class="settings-grid settings-inline-editor" hidden>
        <div class="form-group"><label for="external-integration-form-code">Código</label><input id="external-integration-form-code" name="code" class="form-control" placeholder="MARKETPLACE_X" required></div>
        <div class="form-group"><label for="external-integration-form-name">Nombre</label><input id="external-integration-form-name" name="name" class="form-control" required></div>
        <div class="form-group"><label for="external-integration-form-integration_type">Tipo</label><select id="external-integration-form-integration_type" name="integration_type" class="form-control"><option>MARKETPLACE</option><option>LOGISTICS</option><option>FINANCIAL</option><option>WEBHOOK</option><option>OTHER</option></select></div>
        <div class="form-group"><label for="external-integration-form-base_url">URL base</label><input id="external-integration-form-base_url" name="base_url" class="form-control" type="url"></div>
        <div class="form-group"><label for="external-integration-form-active_status">Activo</label><select id="external-integration-form-active_status" name="active_status" class="form-control"><option value="0">No</option><option value="1">Sí</option></select></div>
        <div class="settings-actions settings-wide"><button type="button" class="btn btn-outline-secondary settings-cancel">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div></form>
      <div id="external-integrations-list"></div></div></div>
 </div></div>
</div>
