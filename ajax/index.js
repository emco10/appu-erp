$(function () {
  "use strict";
  $("#m_gestion").addClass("active");
  const canManage = appuCan('management.manage');
  const reads = {
    general: { label: 'datos generales', ready: false },
    series: { label: 'series', ready: false },
    integrations: { label: 'integraciones', ready: false }
  };
  const savingForms = new WeakSet(), dirtyForms = new WeakSet();
  const refresh = document.getElementById('management-refresh');
  const status = document.getElementById('management-load-status');

  // Sections remain in the DOM so unsaved edits survive navigation.
  const managementLinks = $('.appu-management-nav a[href^="#management-"]');
  function showManagementSection(id) {
    const allowed = managementLinks.toArray().some(link => link.hash === '#' + id);
    if (!allowed) id = 'management-company';
    $('.appu-management-shortcuts').prop('hidden', id !== 'management-company');
    $('.appu-management-section').each(function () {
      this.hidden = this.id !== id;
      const column = $(this).parent('.col-lg-5, .col-lg-7');
      if (column.length) column.prop('hidden', this.hidden).toggleClass('appu-management-full-column', !this.hidden);
    });
    managementLinks.each(function () {
      const active = this.hash === '#' + id;
      $(this).toggleClass('active', active).attr('aria-current', active ? 'page' : null);
    });
  }
  managementLinks.on('click', function (event) {
    event.preventDefault();
    if (location.hash !== this.hash) history.pushState(null, '', this.hash);
    showManagementSection(this.hash.slice(1));
  });
  $(window).on('popstate hashchange', function () { showManagementSection(location.hash.slice(1)); });
  showManagementSection(location.hash.slice(1));

  function updateStatus() {
    const sections = Object.values(reads);
    const failures = sections.filter(section => section.failed).map(section => section.label);
    const busy = sections.some(section => section.pending);
    if (refresh) refresh.disabled = busy;
    if (status) {
      status.classList.toggle('text-danger', failures.length > 0);
      status.textContent = failures.length
        ? 'No se pudo actualizar ' + failures.join(', ') + '. Pulsa Actualizar para reintentar.'
        : busy ? 'Cargando configuración…' : 'Configuración cargada';
    }
  }

  function updateForms(section) {
    document.querySelectorAll('form[data-management-load]').forEach(form => {
      if (form.dataset.managementLoad !== section) return;
      form.inert = !reads[section].ready || savingForms.has(form);
      if (!canManage) Array.from(form.elements).forEach(control => { if (control.id !== "value-list-select") control.disabled = true; });
    });
    if (!canManage) {
      $('.js-edit-custom-field,.js-toggle-custom-field,.js-edit-value-option,.js-toggle-value-option,.financial-account-edit,.price-list-edit,.series-save,.series-next,.series-padding,.series-active,.js-toggle-integration,.js-test-integration').prop('disabled', true);
    }
  }

  function readSection(section, url, render) {
    const state = reads[section];
    const epoch = (state.epoch || 0) + 1;
    state.epoch = epoch;
    state.pending = true;
    state.failed = false;
    updateStatus();
    state.request?.abort?.();
    state.request = $.ajax({ url, dataType: 'json', timeout: 15000 }).done(function (data) {
      if (epoch !== state.epoch) return;
      try {
        render(data);
        state.ready = true;
        updateForms(section);
      } catch (_) {
        state.failed = true;
      }
    }).fail(function () {
      if (epoch === state.epoch) state.failed = true;
    }).always(function () {
      if (epoch !== state.epoch) return;
      state.pending = false;
      updateStatus();
    });
  }

  function esc(v) { return appuEscapeHtml(String(v == null ? "" : v)); }
  function fail(x, message) { var response = x.responseJSON || {}; toastr.error(response.message || (typeof response.error === 'string' ? response.error : message)); }
  function post(form, url, done) {
    const section = form.dataset.managementLoad || 'general';
    if (!canManage || !reads[section].ready || form.inert || savingForms.has(form)) return;
    appuClearValidation(form);
    const data = new URLSearchParams(new FormData(form)).toString();
    savingForms.add(form);
    form.inert = true;
    $.post(url, data).done(function (response) {
      dirtyForms.delete(form);
      toastr.success(response.message || 'Configuración guardada.');
      if (done) done(response);
    }).fail(function (xhr) {
      if (xhr.responseJSON?.errors) appuShowValidation(form, xhr.responseJSON);
      else fail(xhr, 'No se pudo guardar la configuración.');
    }).always(function () {
      savingForms.delete(form);
      updateForms(section);
    });
  }
  $(document).on('input change', '.content-wrapper form :input', function (event) {
    if (!event.isTrigger && this.form) dirtyForms.add(this.form);
  });
  window.addEventListener('beforeunload', function (event) {
    if (Array.from(document.querySelectorAll('.content-wrapper form')).some(form => dirtyForms.has(form) || savingForms.has(form))) {
      event.preventDefault();
      event.returnValue = '';
    }
  });
  $('<details class="appu-management-advanced mb-3"><summary><i class="fas fa-plus-circle mr-1"></i>Crear un perfil nuevo</summary><form id="role-create-form" method="post" data-management-load="general" inert class="border rounded p-3 mt-2"><input type="hidden" name="action" value="role_create"><div class="form-row"><div class="form-group col-md-3"><label>Código del nuevo perfil</label><input name="code" class="form-control" maxlength="50" pattern="[a-z][a-z0-9_]{1,49}" placeholder="ventas_corporativas" required></div><div class="form-group col-md-4"><label>Nombre</label><input name="name" class="form-control" maxlength="100" required></div><div class="form-group col-md-5"><label>Descripción</label><input name="description" class="form-control" maxlength="255"></div></div><button class="btn btn-primary" type="submit">Crear perfil</button><small class="form-text text-muted">El perfil nuevo inicia sin permisos. Asígnalos en la tarjeta del perfil y guarda.</small></form></details>').insertBefore('#roles-list');
  [['LANDED_COST','Costos de entrega'],['INVENTORY_ENTRY','Entrada de inventario'],['INVENTORY_ISSUE','Salida de inventario']].forEach(function(option){$('<option>').val(option[0]).text(option[1]).appendTo('#document-series-form [name=document_type]');});

  var $customConfig = $('#custom-field-form');
  var $metadata = $('<div class="row"></div>');
  [
    ['default_value', 'Valor por defecto', 'text'], ['max_length', 'Longitud máxima', 'number'],
    ['min_value', 'Mínimo numérico', 'number'], ['max_value', 'Máximo numérico', 'number'],
    ['display_order', 'Orden', 'number'], ['section', 'Sección', 'text'],
    ['validation_pattern', 'Patrón de validación (opcional)', 'text']
  ].forEach(function (entry) {
    var $group = $('<div class="form-group col-md-4">').appendTo($metadata);
    $('<label>').attr('for', 'custom-config-' + entry[0]).text(entry[1]).appendTo($group);
    $('<input class="form-control">').attr({ id: 'custom-config-' + entry[0], name: entry[0], type: entry[2], step: 'any' }).appendTo($group);
  });
  [['searchable', 'Usar en búsquedas', '0'], ['copy_to_target', 'Copiar a documento destino compatible', '0'], ['visible', 'Visible', '1']].forEach(function (entry) {
    var $group = $('<div class="form-group col-md-4">').appendTo($metadata);
    $('<label>').attr('for', 'custom-config-' + entry[0]).text(entry[1]).appendTo($group);
    $('<select class="form-control"><option value="0">No</option><option value="1">Sí</option></select>').attr({ id: 'custom-config-' + entry[0], name: entry[0] }).val(entry[2]).appendTo($group);
  });
  var $advancedFields = $('<details class="appu-management-advanced mb-3"><summary><i class="fas fa-sliders-h mr-1"></i>Opciones avanzadas del campo</summary><div class="row pt-3"></div></details>');
  $advancedFields.find('.row').append($metadata.children());
  $customConfig.find('[type=submit]').before($advancedFields);
  $customConfig.find('[name=visible] option[value="1"]').prop('defaultSelected', true);
  $customConfig.attr('novalidate', 'novalidate');
  $(document).on('click', '.js-edit-custom-field', function () {
    var field = $(this).data('field');
    Object.keys(field).forEach(function (key) { $customConfig.find('[name]').filter(function () { return this.name === key; }).val(field[key] == null ? '' : field[key]); });
    $customConfig.find('[name=field_type]').trigger('change');
    $customConfig[0].scrollIntoView({ block: 'center' }); $customConfig.find('[name=label]').trigger('focus');
  });

  const selector = document.getElementById('value-list-select');
  const optionForm = document.getElementById('value-option-form');
  const search = document.getElementById('catalog-search');
  let catalogs = [];
  let requestedCode = new URLSearchParams(location.search).get('catalog') || 'CARGO_EMPLEADO';
  const currentCatalog = () => catalogs.find(list => String(list.id) === selector.value);

  function renderLists(lists) {
    const previous = selector.value;
    const custom = document.getElementById('custom-list'), selected = custom.value;
    catalogs = lists.filter(list => Number(list.active_status) === 1);
    selector.replaceChildren();
    custom.replaceChildren(new Option('Selecciona un catálogo', ''));
    catalogs.forEach(list => {
      selector.add(new Option(list.name, list.id));
      custom.add(new Option(list.name, list.code));
    });
    custom.value = selected;
    const target = catalogs.find(list => requestedCode ? list.code === requestedCode : String(list.id) === previous);
    if (target) selector.value = target.id;
    requestedCode = '';
    drawOptions();
    if (!dirtyForms.has(optionForm)) resetOption();
  }

  function resetOption() {
    const list = currentCatalog();
    const fields = optionForm.elements;
    fields.option_id.value = fields.label.value = fields.value_code.value = '';
    fields.value_code.readOnly = false;
    fields.sort_order.value = (list?.options || []).reduce((max, row) => Math.max(max, Number(row.sort_order)), 0) + 10;
    $('#value-option-new').prop('hidden', true);
    $(optionForm).find('[type=submit]').text('Agregar opción');
    dirtyForms.delete(optionForm);
  }

  function drawOptions() {
    const list = currentCatalog();
    const host = $('#value-lists').empty();
    optionForm.hidden = !list || !canManage;
    if (!list) return host.text('Aún no hay catálogos activos.');
    const native = Boolean(list.native);
    $('#catalog-code-group').prop('hidden', native);
    optionForm.elements.value_code.required = !native;
    optionForm.elements.label.maxLength = list.label_limit || 120;
    $('#catalog-note').text(native
      ? 'Los cambios se aplican a las nuevas selecciones. Las fichas y pagos ya guardados conservan su texto anterior.'
      : 'Usa este catálogo en Campos personalizados. El código identifica la opción y se conserva al editarla.');
    const query = search.value.trim().toLocaleLowerCase();
    const rows = (list.options || []).filter(o => o.label.toLocaleLowerCase().includes(query) || (!native && o.value_code.toLowerCase().includes(query)));
    if (!rows.length) return host.text(query ? 'Sin coincidencias.' : 'Este catálogo aún no tiene opciones.');
    const table = $('<table class="table table-sm table-hover mb-0"><thead><tr></tr></thead><tbody></tbody></table>');
    const headers = ['Opción', ...(native ? [] : ['Código']), 'Orden', 'Estado', ...(canManage ? ['Acciones'] : [])];
    headers.forEach(title => $('<th scope="col">').text(title).appendTo(table.find('thead tr')));
    rows.forEach(o => {
      const active = Number(o.active_status) === 1;
      const row = $('<tr>').appendTo(table.find('tbody'));
      $('<td>').text(o.label).appendTo(row);
      if (!native) $('<td>').text(o.value_code).appendTo(row);
      $('<td class="catalog-order-cell">').text(o.sort_order).appendTo(row);
      $('<td>').append($('<span class="badge">').addClass(active ? 'badge-success' : 'badge-secondary').text(active ? 'Activo' : 'Inactivo')).appendTo(row);
      if (!canManage) return;
      const edit = $('<button type="button" class="btn btn-sm btn-outline-primary mr-1 js-edit-value-option">Editar</button>').data('option', o);
      const toggle = $('<button type="button" class="btn btn-sm js-toggle-value-option">').addClass(active ? 'btn-outline-danger' : 'btn-outline-success')
        .text(active ? 'Desactivar' : 'Activar').data({id:o.id, active:active ? 0 : 1});
      $('<td class="text-nowrap">').append(edit, toggle).appendTo(row);
    });
    host.append($('<div class="table-responsive">').append(table));
  }

  selector.addEventListener('change', () => {
    search.value = '';
    resetOption();
    drawOptions();
    const url = new URL(location.href);
    if (currentCatalog()) url.searchParams.set('catalog', currentCatalog().code);
    history.replaceState(null, '', url);
  });
  search.addEventListener('input', drawOptions);
  $('#value-option-new').on('click', resetOption);
  $(document).on('click', '.js-edit-value-option', function () {
    const option = $(this).data('option'), fields = optionForm.elements;
    fields.option_id.value = option.id;
    fields.value_code.value = option.value_code;
    fields.value_code.readOnly = true;
    fields.label.value = option.label;
    fields.sort_order.value = option.sort_order;
    $('#value-option-new').prop('hidden', false);
    $(optionForm).find('[type=submit]').text('Guardar cambios');
    dirtyForms.add(optionForm);
    fields.label.focus();
  });
  $(optionForm).on('submit', function (e) {
    e.preventDefault();
    post(this, '../../modules/gestion/configuracion.php', () => {
      search.value = '';
      resetOption();
      load();
    });
  });
  $('#value-list-form').on('submit', function (e) {
    e.preventDefault();
    post(this, '../../modules/gestion/configuracion.php', () => {
      requestedCode = this.elements.code.value.trim().toUpperCase();
      this.reset();
      search.value = '';
      resetOption();
      load();
    });
  });

  function renderFields(fields) {
    var labels = {}; $("#custom-field-form [name='entity'] option").each(function () { labels[$(this).val()] = $(this).text(); });
    var rows = fields.map(function (f) { var active = Number(f.active_status) === 1; return "<tr><td>" + esc(labels[f.entity] || f.entity) + "</td><td>" + esc(f.label) + " <small class='text-muted'>[" + esc(f.field_key) + "]</small></td><td>" + esc(f.field_type) + (f.value_list_code ? " · " + esc(f.value_list_code) : "") + "</td><td>" + (Number(f.required_status) === 1 ? "Sí" : "No") + "</td><td>" + (active ? "Activo" : "Inactivo") + "</td><td><button type='button' class='btn btn-sm " + (active ? "btn-outline-danger" : "btn-outline-success") + " js-toggle-custom-field' data-id='" + Number(f.id) + "' data-active='" + (active ? 0 : 1) + "'>" + (active ? "Desactivar" : "Activar") + "</button></td></tr>"; });
    $("#custom-fields").html(rows.length ? "<div class='table-responsive'><table class='table table-sm table-bordered'><thead><tr><th>Entidad</th><th>Campo</th><th>Tipo/lista</th><th>Obligatorio</th><th>Estado</th><th>Acción</th></tr></thead><tbody>" + rows.join("") + "</tbody></table></div>" : "<span class='text-muted'>Aún no hay campos definidos.</span>");
  }

  function addCustomFieldEditButtons(fields) {
    $('#custom-fields tbody tr').each(function (index) {
      $('<button type="button" class="btn btn-sm btn-outline-primary mr-1 js-edit-custom-field">Editar</button>').data('field', fields[index]).prependTo($(this).children('td').last());
    });
  }

  function permissionGroupName(code) {
    var labels = { dashboard: "Inicio", customers: "Clientes", providers: "Proveedores", employees: "Empleados", users: "Usuarios", sales: "Ventas", purchases: "Compras", inventory: "Inventario", logistics: "Logística", finance: "Finanzas", management: "Gestión", reports: "Reportes" };
    var key = String(code || "").split(".")[0];
    return { key: key || "other", label: labels[key] || "Otros permisos" };
  }
  function syncPermissionGroup($group) {
    var $checks = $group.find(".js-role-permission");
    var checked = $checks.filter(":checked").length;
    $group.find('.appu-permission-count').text(checked + ' / ' + $checks.length);
    $group.find(".js-role-category-all").prop("checked", checked === $checks.length && checked > 0).prop("indeterminate", checked > 0 && checked < $checks.length);
    var $form = $group.closest(".role-form");
    $form.find(".appu-role-card__header .badge").text($form.find(".js-role-permission:checked").length + " permisos");
  }
  function renderRoles(roles, permissions) {
    var previousRole = $('#management-role-select').val();
    var markup = roles.map(function (r) {
      var selected = (r.permission_ids || []).map(Number);
      var groups = {};
      permissions.forEach(function (p) {
        var category = permissionGroupName(p.code);
        if (!groups[category.key]) groups[category.key] = { label: category.label, permissions: [] };
        groups[category.key].permissions.push(p);
      });
      var groupMarkup = Object.keys(groups).sort(function (a, b) { return groups[a].label.localeCompare(groups[b].label, "es"); }).map(function (key) {
        var group = groups[key];
        var checks = group.permissions.map(function (p) {
          var checked = selected.indexOf(Number(p.id)) !== -1;
          return "<label class='appu-permission-option'><input type='checkbox' class='js-role-permission' data-category='" + esc(key) + "' name='permission_ids[]' value='" + Number(p.id) + "'" + (checked ? " checked" : "") + "><span>" + esc(p.name) + "</span><small>" + esc(p.code) + "</small></label>";
        }).join("");
        return "<fieldset class='appu-permission-group'><legend class='sr-only'>" + esc(group.label) + "</legend><details><summary><span>" + esc(group.label) + "</span><span class='appu-permission-count'></span></summary><label class='appu-permission-select-all'><input type='checkbox' class='js-role-category-all'> Seleccionar todos</label><div class='appu-permission-options'>" + checks + "</div></details></fieldset>";
      }).join("");
      return "<form class='role-form appu-role-card mb-3' method='post' data-management-load='general' data-role-id='" + Number(r.id) + "'><input type='hidden' name='action' value='role'><input type='hidden' name='role_id' value='" + Number(r.id) + "'><div class='appu-role-card__header'><div><h4>" + esc(r.name) + "</h4><span class='text-muted'>" + esc(r.description || "Sin descripción") + " · Código: " + esc(r.code) + "</span></div><span class='badge badge-secondary'>" + selected.length + " permisos</span></div><div class='form-row'><div class='form-group col-md-6'><label>Nombre del perfil</label><input name='name' class='form-control' value='" + esc(r.name) + "' required></div><div class='form-group col-md-6'><label>Descripción</label><input name='description' class='form-control' maxlength='255' value='" + esc(r.description) + "'></div></div><fieldset><legend class='appu-permissions-heading'>Accesos por módulo</legend><p class='text-muted'>Abre un módulo para revisar sus permisos.</p><div class='appu-permission-tree'>" + groupMarkup + "</div></fieldset><button class='btn btn-primary' type='submit'><i class='fas fa-save mr-1'></i>Guardar perfil y permisos</button></form>";
    }).join("");
    $("#roles-list").html(markup || "<div class='alert alert-light border mb-0'>No hay perfiles configurados.</div>");
    if (roles.length) {
      var selector = $('<div class="form-group appu-role-picker"><label for="management-role-select">Seleccionar perfil</label><select id="management-role-select" class="form-control"></select></div>').prependTo('#roles-list');
      roles.forEach(function (role) { $('<option>').val(String(role.id)).text(role.name).appendTo(selector.find('select')); });
      if (roles.some(function (role) { return String(role.id) === previousRole; })) selector.find('select').val(previousRole);
      selector.find('select').trigger('change');
    }
    $("#roles-list .appu-permission-group").each(function () { syncPermissionGroup($(this)); });
  }

  $(document).on('change', '#management-role-select', function () {
    var chosen = this.value;
    $('#roles-list .role-form').each(function () { this.hidden = this.dataset.roleId !== chosen; });
  });

  $(document).on("change", ".js-role-category-all", function () {
    var $group = $(this).closest(".appu-permission-group");
    $group.find(".js-role-permission").prop("checked", this.checked);
    syncPermissionGroup($group);
  });
  $(document).on("change", ".js-role-permission", function () { syncPermissionGroup($(this).closest(".appu-permission-group")); });

  function renderAccounts(accounts) { $("#financial-accounts-table tbody").html(accounts.map(function (a) { return "<tr><td>" + esc(a.code) + "</td><td>" + esc(a.name) + "</td><td>" + esc(a.account_type) + "</td><td>" + esc(a.currency) + "</td><td>" + esc(a.account_number || "-") + "</td><td>" + (Number(a.active_status) === 1 ? "Activo" : "Inactivo") + "</td><td><button type='button' class='btn btn-sm btn-outline-primary financial-account-edit' data-account='" + esc(JSON.stringify(a)) + "'>Editar</button></td></tr>"; }).join("")); }
  function renderPriceLists(lists) { $("#price-lists-table tbody").html(lists.map(function (a) { return "<tr><td>"+esc(a.code)+"</td><td>"+esc(a.name)+"</td><td>"+esc(a.currency)+"</td><td>"+Number(a.factor).toFixed(4)+"</td><td>"+(Number(a.active_status)===1?"Activo":"Inactivo")+"</td><td><button type='button' class='btn btn-sm btn-outline-primary price-list-edit' data-list='"+esc(JSON.stringify(a))+"'>Editar</button></td></tr>"; }).join("")); }

  function renderConnectedUsers(users){$("#connected-users").html(users.length ? users.map(function(u){return "<span class='badge badge-secondary mr-2 mb-1'><i class='fas fa-circle text-success mr-1'></i>"+esc(u.display_name)+" ("+esc(u.username)+")</span>";}).join('') : "<span class='text-muted'>No hay usuarios activos en los últimos 5 minutos.</span>");}
  function load() {
    readSection('general', '../../modules/gestion/configuracion.php', function (data) {
      if (!data?.company || !Array.isArray(data.lists) || !Array.isArray(data.roles)) throw new Error('Configuración inválida');
      const company = document.getElementById('company-form');
      if (company && !dirtyForms.has(company)) {
        Object.keys(data.company).forEach(function (key) {
          const field = company.elements.namedItem(key);
          if (field) field.value = data.company[key] ?? '';
        });
      }
      $('#management-company-source').remove();
      renderLists(data.lists);
      renderFields(data.fields || []);
      addCustomFieldEditButtons(data.fields || []);
      if (!$('.role-form').filter(function () { return dirtyForms.has(this) || savingForms.has(this); }).length) {
        renderRoles(data.roles, data.permissions || []);
      }
      renderAccounts(data.financial_accounts || []);
      renderPriceLists(data.price_lists || []);
      renderConnectedUsers(data.connected_users || []);
    });
  }

  function actionButton(label, classes) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm ' + classes;
    button.textContent = label;
    return button;
  }

  function loadSeries() {
    readSection('series', '../../modules/gestion/series.php', function (data) {
      if (!Array.isArray(data?.series)) throw new Error('Series inválidas');
      const body = document.querySelector('#document-series-table tbody');
      body.replaceChildren();
      data.series.forEach(function (series) {
        const row = body.insertRow();
        [series.document_type, series.series].forEach(value => { row.insertCell().textContent = value; });
        for (const [name, value] of [['series-next', series.next_number], ['series-padding', series.number_padding]]) {
          const input = document.createElement('input');
          input.className = 'form-control form-control-sm ' + name;
          input.type = 'number';
          input.min = '1';
          if (name === 'series-padding') input.max = '12';
          input.value = Number(value);
          row.insertCell().append(input);
        }
        const active = document.createElement('select');
        active.className = 'form-control form-control-sm series-active';
        active.add(new Option('Sí', '1'));
        active.add(new Option('No', '0'));
        active.value = Number(series.active_status) === 1 ? '1' : '0';
        row.insertCell().append(active);
        const save = actionButton('Guardar', 'btn-primary series-save');
        save.dataset.id = series.id;
        row.insertCell().append(save);
      });
    });
  }

  function loadIntegrations() {
    readSection('integrations', '../../modules/gestion/integraciones.php', function (data) {
      if (!Array.isArray(data?.integrations)) throw new Error('Integraciones inválidas');
      const host = document.getElementById('external-integrations-list');
      host.replaceChildren();
      if (!data.integrations.length) {
        host.textContent = 'No hay integraciones configuradas.';
        return;
      }
      data.integrations.forEach(function (integration) {
        const active = Number(integration.active_status) === 1, hasUrl = Boolean(String(integration.base_url || '').trim());
        const card = document.createElement('div');
        card.className = 'd-inline-block border rounded p-2 mr-2 mb-2';
        const title = document.createElement('strong');
        title.textContent = integration.name;
        const detail = document.createElement('small');
        detail.className = 'd-block';
        detail.textContent = [integration.integration_type, active ? 'Activo' : 'Inactivo', hasUrl ? 'URL configurada' : 'Sin URL'].join(' · ');
        const toggle = actionButton(active ? 'Desactivar' : 'Activar', 'mt-1 mr-1 js-toggle-integration ' + (active ? 'btn-outline-danger' : 'btn-outline-success'));
        toggle.dataset.integration = JSON.stringify(integration);
        toggle.dataset.active = active ? '0' : '1';
        card.append(title, detail, toggle);
        if (hasUrl) {
          const test = actionButton('Probar', 'mt-1 btn-outline-primary js-test-integration');
          test.dataset.code = integration.code;
          card.append(test);
        }
        host.append(card);
      });
    });
  }

  $("#company-form").on("submit", function (e) { e.preventDefault(); post(this, "../../modules/gestion/configuracion.php", load); });
  $('#role-create-form').on('submit',function(e){e.preventDefault();var form=this;post(form,'../../modules/gestion/configuracion.php',function(){form.reset();load();});});
  $("#custom-field-form,#financial-account-form,#price-list-form").on("submit", function (e) { e.preventDefault(); var form = this; post(form, "../../modules/gestion/configuracion.php", function () { form.reset();$(form).find('[name=id],[name=option_id]').val('');$(form).find('[name=value_code]').prop('readonly',false); load(); }); });
  $(document).on("submit", ".role-form", function (e) { e.preventDefault(); post(this, "../../modules/gestion/configuracion.php", load); });
  $(document).on("click", ".js-toggle-custom-field", function () { if (!canManage) return; $.post("../../modules/gestion/configuracion.php", { action: "custom_field_toggle", field_id: $(this).data("id"), active_status: $(this).data("active") }).done(function (r) { toastr.success(r.message); load(); }).fail(function (x) { fail(x, "No se pudo actualizar el campo."); }); });
  $(document).on("click", ".js-toggle-value-option", function () { if (!canManage) return; $.post("../../modules/gestion/configuracion.php", { action: "value_option_toggle", option_id: $(this).data("id"), active_status: $(this).data("active") }).done(function (r) { toastr.success(r.message); load(); }).fail(function (x) { fail(x, "No se pudo actualizar la opción."); }); });
  $(document).on("click", ".financial-account-edit", function () { var a = $(this).data("account"); if (typeof a === "string") a = JSON.parse(a); var form = document.getElementById('financial-account-form'); Object.keys(a).forEach(function (key) { var field = form.elements.namedItem(key); if (field) field.value = a[key] ?? ''; }); });
  $(document).on("click", ".price-list-edit", function () { var a=$(this).data("list"); if(typeof a==="string")a=JSON.parse(a); var form=document.getElementById('price-list-form'); Object.keys(a).forEach(function(key){var field=form.elements.namedItem(key);if(field)field.value=a[key] ?? '';}); });
  $(document).on("click", ".series-save", function () { if (!canManage) return; var $r = $(this).closest("tr"); $.post("../../modules/gestion/series.php", { id: $(this).data("id"), next_number: $r.find(".series-next").val(), number_padding: $r.find(".series-padding").val(), active_status: $r.find(".series-active").val() }).done(function (x) { toastr.success(x.message); loadSeries(); }).fail(function (x) { fail(x, "No se pudo actualizar la serie."); }); });
  $("#document-series-form").on("submit", function (e) { e.preventDefault(); if (!canManage || this.inert || !reads.series.ready) return; var form = this; $.post("../../modules/gestion/series.php", $(form).serialize() + "&action=create").done(function (r) { toastr.success(r.message); form.reset(); loadSeries(); }).fail(function (x) { fail(x, "No se pudo crear la serie."); }); });
  $("#external-integration-form").on("submit", function (e) { e.preventDefault(); var form = this; post(form, "../../modules/gestion/integraciones.php", function () { form.reset(); loadIntegrations(); }); });
  $(document).on("click", ".js-toggle-integration", function () { if (!canManage) return; var i = $(this).data("integration"); if (typeof i === "string") i = JSON.parse(i); $.post("../../modules/gestion/integraciones.php", { code: i.code, name: i.name, integration_type: i.integration_type, base_url: i.base_url || "", active_status: $(this).data("active") }).done(function (r) { toastr.success(r.message); loadIntegrations(); }).fail(function (x) { fail(x, "No se pudo actualizar la integración."); }); });
  $(document).on("click", ".js-test-integration", function () { if (!canManage) return; var $b = $(this).prop("disabled", true).text("Probando..."); $.post("../../modules/gestion/integraciones.php", { action: "test", code: $b.data("code") }).done(function (r) { toastr.success((r.message || "Integración disponible") + (r.http_status ? " HTTP " + r.http_status : "") + " · " + Number(r.elapsed_ms || 0) + " ms"); }).fail(function (x) { fail(x, "No se pudo probar la integración."); }).always(function () { $b.prop("disabled", false).text("Probar"); }); });
  $("#custom-field-form [name='field_type']").on("change", function () { var list = $(this).val() === "select"; $("#custom-field-form [name='value_list_code']").prop("required", list).closest(".form-group").toggle(list); }).trigger("change");
  function reloadManagement() {
    load();
    loadSeries();
    loadIntegrations();
  }
  refresh?.addEventListener('click', reloadManagement);
  reloadManagement();
  window.setInterval(function () {
    if (document.hidden || !reads.general.ready) return;
    $.getJSON('../../modules/gestion/configuracion.php', { section: 'presence' }).done(function (data) {
      if (Array.isArray(data?.connected_users)) renderConnectedUsers(data.connected_users);
    });
  }, 60000);
});
