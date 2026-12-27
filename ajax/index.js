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
  const formsNav = document.getElementById('settings-forms');
  const formLinks = $('#settings-forms a');
  const picker = document.getElementById('settings-picker');
  managementLinks.each(function () { picker.add(new Option(this.textContent.trim(), this.hash.slice(1))); });
  function navigate(id) {
    if (location.hash !== '#' + id) history.pushState(null, '', '#' + id);
    showManagementSection(id);
  }
  picker.addEventListener('change', () => navigate(picker.value));
  function showManagementSection(id) {
    const allowed = managementLinks.add(formLinks).toArray().some(link => link.hash === '#' + id);
    if (!allowed) id = 'management-company';
    formsNav.hidden = !['management-values', 'management-fields'].includes(id);
    picker.value = formsNav.hidden ? id : 'management-fields';
    $('.appu-management-shortcuts').prop('hidden', id !== 'management-company');
    $('.appu-management-section').each(function () {
      this.hidden = this.id !== id;
    });
    managementLinks.add(formLinks).each(function () {
      const active = this.hash === '#' + (formsNav.contains(this) ? id : picker.value);
      $(this).toggleClass('active', active).attr('aria-current', active ? 'page' : null);
    });
  }
  managementLinks.add(formLinks).on('click', function (event) {
    event.preventDefault();
    navigate(this.hash.slice(1));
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
    document.querySelectorAll('.settings-create').forEach(button => {
      const form = document.getElementById(button.getAttribute('aria-controls'));
      button.hidden = !canManage || !form.hidden || !reads[form.dataset.managementLoad].ready;
    });
    document.getElementById('field-create').hidden = !canManage || !reads.general.ready || !document.getElementById('custom-field-form').hidden;
    byId('settings-new-catalog').hidden = !canManage;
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
    const payload = new FormData(form);
    if (form === editor && editing) payload.set('entity', editing.entity);
    const data = new URLSearchParams(payload).toString();
    savingForms.add(form);
    form.inert = true;
    $.post(url, data).done(function (response) {
      dirtyForms.delete(form);
      toastr.success(response.message || 'Configuración guardada.');
      if (done) done(response);
    }).fail(function (xhr) {
      if (xhr.responseJSON?.errors) {
        if (form === editor) byId('field-advanced').open = true;
        appuShowValidation(form, xhr.responseJSON);
      }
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
    byId('lists-total').textContent = catalogs.length;
    selector.replaceChildren();
    custom.replaceChildren(new Option('Selecciona un catálogo', ''));
    catalogs.forEach(list => {
      selector.add(new Option(list.name, list.id));
      custom.add(new Option(list.name, list.code));
    });
    custom.value = selected;
    if (!editor.hidden) fieldType(controls.default_value.value);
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
    byId('catalog-count').textContent = '';
    byId('catalog-note').textContent = '';
    if (!list) return host.text('Aún no hay catálogos activos.');
    const native = Boolean(list.native);
    $('#catalog-code-group').prop('hidden', native);
    optionForm.elements.value_code.required = !native;
    optionForm.elements.label.maxLength = list.label_limit || 120;
    $('#catalog-note').text(native
      ? 'Los registros guardados conservan la opción original aunque la edites o desactives.'
      : 'Los campos vinculados comparten estas opciones. El código de cada opción se mantiene al editarla.');
    const query = search.value.trim().toLocaleLowerCase();
    const rows = (list.options || []).filter(o => o.label.toLocaleLowerCase().includes(query) || (!native && o.value_code.toLowerCase().includes(query)));
    byId('catalog-count').textContent = rows.length + ' de ' + (list.options || []).length;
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
    updateCatalogURL();
  });
  function updateCatalogURL() {
    const url = new URL(location.href);
    if (currentCatalog()) url.searchParams.set('catalog', currentCatalog().code);
    history.replaceState(null, '', url);
  }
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
      byId('settings-new-catalog').open = false;
      this.reset();
      search.value = '';
      resetOption();
      load();
    });
  });

  const byId = id => document.getElementById(id);
  const editor = byId('custom-field-form');
  const controls = editor.elements;
  const filters = [byId('field-search'), byId('field-entity-filter'), byId('field-status-filter')];
  const [fieldSearch, entityFilter, stateFilter] = filters;
  const names = select => Object.fromEntries(Array.from(select.options, option => [option.value, option.text]));
  const entities = names(controls.entity), types = names(controls.field_type);
  Array.from(controls.entity.children).forEach(group => entityFilter.append(group.cloneNode(true)));
  let definitions = [], editing = null, generatedKey = true;
  const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

  function fieldDirectory() {
    const query = normalize(fieldSearch.value.trim());
    const lists = Object.fromEntries(catalogs.map(list => [list.code, list.name]));
    const rows = definitions.filter(field =>
      (!entityFilter.value || field.entity === entityFilter.value) &&
      (!stateFilter.value || String(field.active_status) === stateFilter.value) &&
      [field.label, field.field_key, entities[field.entity], lists[field.value_list_code]].some(value => normalize(value).includes(query))
    );
    const host = byId('custom-fields');
    host.replaceChildren();
    byId('field-count').textContent = rows.length + ' de ' + definitions.length;
    if (!rows.length) {
      const empty = document.createElement('p');
      empty.className = 'settings-empty';
      empty.textContent = definitions.length ? 'No hay campos con estos filtros.' : 'Todavía no hay campos personalizados.';
      host.append(empty);
      return;
    }
    const table = document.createElement('table');
    table.className = 'table table-sm table-hover settings-table';
    const headings = ['Campo', 'Formulario', 'Tipo de dato', 'Obligatorio', 'Estado'];
    if (canManage) headings.push('Acciones');
    const head = table.createTHead().insertRow();
    headings.forEach(text => {
      const th = document.createElement('th');
      th.scope = 'col';
      th.textContent = text;
      head.append(th);
    });
    const body = table.createTBody();
    for (const field of rows) {
      const row = body.insertRow();
      const active = Number(field.active_status) === 1;
      const values = [field.label, entities[field.entity] || field.entity, types[field.field_type] || field.field_type, Number(field.required_status) ? 'Sí' : 'No'];
      values.forEach((value, index) => {
        const cell = row.insertCell();
        cell.textContent = value;
        if (index === 2 && field.value_list_code) {
          const source = document.createElement('button');
          source.type = 'button';
          source.className = 'settings-source';
          source.title = 'Ver opciones de este catálogo';
          source.addEventListener('click', () => visitCatalog(field.value_list_code));
          source.textContent = lists[field.value_list_code] || field.value_list_code;
          cell.append(source);
        }
      });
      const badge = document.createElement('span');
      badge.className = active ? 'badge badge-success' : 'badge badge-secondary';
      badge.textContent = active ? 'Activo' : 'Inactivo';
      row.insertCell().append(badge);
      if (canManage) {
        const edit = actionButton('Editar', 'btn-outline-primary js-edit-custom-field');
        edit.addEventListener('click', () => openField(field));
        const toggle = actionButton(active ? 'Desactivar' : 'Activar', 'js-toggle-custom-field ' + (active ? 'btn-outline-danger' : 'btn-outline-success'));
        toggle.dataset.id = field.id;
        toggle.dataset.active = active ? '0' : '1';
        row.insertCell().append(edit, toggle);
      }
    }
    host.append(table);
    labelTable(table);
  }

  function clearFilters() {
    filters.forEach(input => { input.value = ''; });
    fieldDirectory();
  }
  filters.forEach(input => input.addEventListener(input === fieldSearch ? 'input' : 'change', fieldDirectory));
  byId('field-clear').addEventListener('click', clearFilters);

  function defaultInput(value) {
    const type = controls.field_type.value;
    const select = ['checkbox', 'select'].includes(type);
    const input = document.createElement(select ? 'select' : 'input');
    input.className = 'form-control';
    input.name = 'default_value';
    input.id = 'field-default';
    if (select) {
      input.add(new Option('Sin valor inicial', ''));
      if (type === 'checkbox') {
        input.add(new Option('Sí', '1'));
        input.add(new Option('No', '0'));
      } else {
        const list = catalogs.find(item => item.code === controls.value_list_code.value);
        for (const item of list?.options || []) {
          if (Number(item.active_status)) input.add(new Option(item.label, item.value_code));
        }
      }
      if (value && !Array.from(input.options).some(option => option.value === value)) input.add(new Option(value + ' (anterior)', value));
    } else {
      input.type = type;
      if (type === 'number') input.step = 'any';
    }
    input.value = value;
    byId('field-default').replaceWith(input);
  }

  function preview() {
    const title = document.createElement('label');
    title.textContent = (controls.label.value.trim() || 'Nombre del campo') + (controls.required_status.value === '1' ? ' *' : '');
    const sample = byId('field-default').cloneNode(true);
    sample.removeAttribute('name');
    sample.id = 'preview-input';
    sample.disabled = true;
    sample.value = controls.default_value.value;
    if (sample.tagName === 'SELECT' && !sample.value) sample.options[0].text = 'Selecciona una opción';
    if (sample.type === 'text') sample.placeholder = 'Escribe una respuesta';
    title.htmlFor = sample.id;
    byId('field-sample').replaceChildren(title, sample);
    byId('preview-entity').textContent = entities[controls.entity.value];
    byId('preview-note').textContent = controls.visible.value === '0' ? 'Oculto en el formulario' :
      controls.required_status.value === '1' ? '* Respuesta obligatoria' : 'Respuesta opcional';
    if (controls.field_type.value === 'select' && sample.options?.length > 1) {
      const examples = Array.from(sample.options).slice(1, 4).map(option => option.text);
      byId('preview-note').textContent += ' · ' + examples.join(', ') + (sample.options.length > 4 ? '…' : '');
    }
  }

  function fieldType(value = '') {
    const type = controls.field_type.value;
    byId('field-source').hidden = type !== 'select';
    controls.value_list_code.required = type === 'select';
    editor.querySelectorAll('[data-field-for]').forEach(group => {
      group.hidden = group.dataset.fieldFor !== type;
      if (group.hidden && editing?.field_type !== type) group.querySelector('input').value = '';
    });
    defaultInput(value);
    preview();
  }

  function openField(field) {
    if (!canManage || editor.inert) return;
    editor.reset();
    editing = field;
    generatedKey = !field;
    controls.field_key.readOnly = Boolean(field);
    controls.entity.disabled = Boolean(field);
    byId('field-editor-title').textContent = field ? 'Editar campo' : 'Nuevo campo';
    byId('field-advanced').open = false;
    if (field) {
      for (const [key, value] of Object.entries(field)) {
        const control = controls.namedItem(key);
        if (control && value != null) control.value = value;
      }
    } else if (entityFilter.value) controls.entity.value = entityFilter.value;
    fieldType(String(field?.default_value ?? ''));
    byId('field-directory').hidden = byId('field-create').hidden = true;
    editor.hidden = false;
    controls.label.focus();
  }

  function closeField() {
    editor.hidden = true;
    byId('field-directory').hidden = byId('field-create').hidden = false;
    byId('catalog-return').hidden = true;
    editing = null;
    controls.entity.disabled = false;
    dirtyForms.delete(editor);
    appuClearValidation(editor);
    byId('field-create').focus();
  }

  controls.field_key.addEventListener('input', () => { generatedKey = false; });
  controls.label.addEventListener('input', () => {
    if (!generatedKey) return;
    const key = normalize(controls.label.value).replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    controls.field_key.value = (/^[a-z].+/.test(key) ? key : 'campo_' + key).slice(0, 60);
  });
  controls.field_type.addEventListener('change', () => fieldType());
  controls.value_list_code.addEventListener('change', () => fieldType());
  editor.addEventListener('input', preview);
  editor.addEventListener('change', preview);
  editor.addEventListener('invalid', event => {
    if (byId('field-advanced').contains(event.target)) byId('field-advanced').open = true;
  }, true);
  byId('field-create').addEventListener('click', () => openField(null));
  byId('field-cancel').addEventListener('click', closeField);
  function visitCatalog(code) {
    const list = catalogs.find(item => item.code === code);
    if (list && String(list.id) !== selector.value) {
      if (dirtyForms.has(optionForm) && !window.confirm('¿Descartar los cambios en la opción que estabas editando?')) return;
      selector.value = String(list.id);
      search.value = '';
      resetOption();
      drawOptions();
    }
    byId('catalog-return').hidden = editor.hidden;
    byId('settings-new-catalog').open = !list && canManage;
    navigate('management-values');
    updateCatalogURL();
    if (!list && canManage) byId('list-name').focus();
  }
  byId('field-open-catalog').addEventListener('click', () => visitCatalog(controls.value_list_code.value));
  byId('catalog-return').addEventListener('click', () => {
    navigate('management-fields');
    controls.value_list_code.focus();
  });
  editor.addEventListener('submit', event => {
    event.preventDefault();
    if (!canManage || editor.inert) return;
    if (!editing && definitions.some(f => f.entity === controls.entity.value && f.field_key === controls.field_key.value)) {
      byId('field-advanced').open = true;
      controls.field_key.focus();
      return toastr.error('La clave ya existe en este formulario. Elige otra o edita el campo existente.');
    }
    post(editor, '../../modules/gestion/configuracion.php', () => {
      closeField();
      clearFilters();
      load();
    });
  });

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
      definitions = data.fields || [];
      byId('fields-total').textContent = definitions.length;
      fieldDirectory();
      if (!$('.role-form').filter(function () { return dirtyForms.has(this) || savingForms.has(this); }).length) {
        renderRoles(data.roles, data.permissions || []);
      }
      renderAccounts(data.financial_accounts || []);
      renderPriceLists(data.price_lists || []);
      labelTable(byId('financial-accounts-table'));
      labelTable(byId('price-lists-table'));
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
      const documents = names(byId('document-series-form').elements.document_type);
      data.series.forEach(function (series) {
        const row = body.insertRow();
        [documents[series.document_type] || series.document_type, series.series].forEach(value => { row.insertCell().textContent = value; });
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
      labelTable(byId('document-series-table'));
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
  function labelTable(table) {
    table.classList.add('settings-table');
    const headings = Array.from(table.tHead.rows[0].cells, cell => cell.textContent);
    const body = table.tBodies[0];
    if (!body.rows.length) {
      const cell = body.insertRow().insertCell();
      cell.colSpan = headings.length;
      cell.className = 'settings-empty';
      cell.textContent = 'Todavía no hay registros.';
    }
    for (const row of body.rows) {
      Array.from(row.cells).forEach((cell, index) => {
        cell.dataset.heading = headings[index];
        cell.querySelectorAll('input, select').forEach(input => input.setAttribute('aria-label', headings[index] + ' ' + row.cells[1].textContent));
      });
    }
  }

  function editRecord(form, record) {
    if (!canManage || form.inert || (dirtyForms.has(form) && !window.confirm('¿Descartar los cambios sin guardar?'))) return;
    form.reset();
    dirtyForms.delete(form);
    appuClearValidation(form);
    for (const [key, value] of Object.entries(record || {})) {
      const input = form.elements.namedItem(key);
      if (input) input.value = value ?? '';
    }
    const button = form.closest('.appu-management-section').querySelector('.settings-create');
    button.hidden = true;
    button.setAttribute('aria-expanded', 'true');
    form.hidden = false;
    form.querySelector('.form-control').focus();
  }

  function closeRecord(form) {
    form.reset();
    const id = form.elements.namedItem('id');
    if (id) id.value = '';
    dirtyForms.delete(form);
    form.hidden = true;
    const button = form.closest('.appu-management-section').querySelector('.settings-create');
    button.hidden = false;
    button.setAttribute('aria-expanded', 'false');
    button.focus();
  }
  document.querySelectorAll('.settings-create').forEach(button => {
    button.addEventListener('click', () => editRecord(byId(button.getAttribute('aria-controls'))));
  });
  document.querySelectorAll('.settings-cancel').forEach(button => {
    button.addEventListener('click', () => closeRecord(button.form));
  });
  $('.settings-inline-editor').on('submit', function (event) {
    event.preventDefault();
    const form = this;
    const section = form.dataset.managementLoad;
    const endpoints = {general: 'configuracion', series: 'series', integrations: 'integraciones'};
    post(form, '../../modules/gestion/' + endpoints[section] + '.php', () => {
      closeRecord(form);
      if (section === 'series') loadSeries();
      else if (section === 'integrations') loadIntegrations();
      else load();
    });
  });
  $(document).on("submit", ".role-form", function (e) { e.preventDefault(); post(this, "../../modules/gestion/configuracion.php", load); });
  $(document).on("click", ".js-toggle-custom-field", function () { if (!canManage) return; $.post("../../modules/gestion/configuracion.php", { action: "custom_field_toggle", field_id: $(this).data("id"), active_status: $(this).data("active") }).done(function (r) { toastr.success(r.message); load(); }).fail(function (x) { fail(x, "No se pudo actualizar el campo."); }); });
  $(document).on("click", ".js-toggle-value-option", function () { if (!canManage) return; $.post("../../modules/gestion/configuracion.php", { action: "value_option_toggle", option_id: $(this).data("id"), active_status: $(this).data("active") }).done(function (r) { toastr.success(r.message); load(); }).fail(function (x) { fail(x, "No se pudo actualizar la opción."); }); });
  $(document).on('click', '.financial-account-edit', function () {
    editRecord(byId('financial-account-form'), $(this).data('account'));
  });
  $(document).on('click', '.price-list-edit', function () {
    editRecord(byId('price-list-form'), $(this).data('list'));
  });
  $(document).on("click", ".series-save", function () { if (!canManage) return; var $r = $(this).closest("tr"); $.post("../../modules/gestion/series.php", { id: $(this).data("id"), next_number: $r.find(".series-next").val(), number_padding: $r.find(".series-padding").val(), active_status: $r.find(".series-active").val() }).done(function (x) { toastr.success(x.message); loadSeries(); }).fail(function (x) { fail(x, "No se pudo actualizar la serie."); }); });
  $(document).on("click", ".js-toggle-integration", function () { if (!canManage) return; var i = $(this).data("integration"); if (typeof i === "string") i = JSON.parse(i); $.post("../../modules/gestion/integraciones.php", { code: i.code, name: i.name, integration_type: i.integration_type, base_url: i.base_url || "", active_status: $(this).data("active") }).done(function (r) { toastr.success(r.message); loadIntegrations(); }).fail(function (x) { fail(x, "No se pudo actualizar la integración."); }); });
  $(document).on("click", ".js-test-integration", function () { if (!canManage) return; var $b = $(this).prop("disabled", true).text("Probando..."); $.post("../../modules/gestion/integraciones.php", { action: "test", code: $b.data("code") }).done(function (r) { toastr.success((r.message || "Integración disponible") + (r.http_status ? " HTTP " + r.http_status : "") + " · " + Number(r.elapsed_ms || 0) + " ms"); }).fail(function (x) { fail(x, "No se pudo probar la integración."); }).always(function () { $b.prop("disabled", false).text("Probar"); }); });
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
