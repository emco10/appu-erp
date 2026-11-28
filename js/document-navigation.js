(function (global) {
  'use strict';

  const directions = [
    ['first', 'Primer documento', 'angle-double-left'],
    ['prev', 'Documento anterior', 'angle-left'],
    ['next', 'Documento siguiente', 'angle-right'],
    ['last', 'Último documento', 'angle-double-right']
  ];

  function recordId(value) {
    return /^[1-9]\d*$/.test(String(value)) ? String(value) : '';
  }

  function button(label, icon) {
    const control = document.createElement('button');
    control.type = 'button';
    control.className = 'btn btn-sm btn-light';
    control.title = label;
    control.setAttribute('aria-label', label);
    const glyph = document.createElement('i');
    glyph.className = 'fas fa-' + icon;
    glyph.setAttribute('aria-hidden', 'true');
    control.append(glyph);
    return control;
  }

  global.appuMountDocumentNavigation = function (host, type, source) {
    if (!host || !source || host.dataset.navigationReady) return;
    host.dataset.navigationReady = 'true';
    host.classList.add('appu-record-navigation');
    host.setAttribute('role', 'group');
    host.setAttribute('aria-label', 'Navegación de documentos');

    const position = document.createElement('span');
    position.className = 'appu-record-navigation__position text-muted';
    position.setAttribute('role', 'status');
    const retry = button('Reintentar navegación', 'redo');
    retry.hidden = true;
    const controls = new Map(directions.map(([direction, label, icon]) => {
      const control = button(label, icon);
      control.dataset.recordDirection = direction;
      control.disabled = true;
      return [direction, control];
    }));
    host.append(controls.get('first'), controls.get('prev'), position, controls.get('next'), controls.get('last'), retry);

    const form = source.closest('form') || source;
    let current = null, navigation = null, activeRequest = null;
    const getId = () => recordId(source.dataset.recordId || source.value);
    const busy = () => form.inert || form.getAttribute('aria-busy') === 'true';
    function render() {
      retry.disabled = busy();
      controls.forEach((control, direction) => {
        const target = recordId(navigation?.[direction]);
        control.disabled = busy() || !target || target === current;
      });
    }

    async function refresh(force = false) {
      const id = getId();
      if (!force && current === id) {
        render();
        return;
      }
      if (activeRequest) activeRequest.abort();
      const request = new AbortController();
      activeRequest = request;
      current = id;
      navigation = null;
      position.textContent = 'Cargando…';
      retry.hidden = true;
      render();

      try {
        const url = new URL('../../modules/documentos/navegacion.php', global.location.href);
        url.searchParams.set('type', type);
        if (id) url.searchParams.set('id', id);
        const response = await global.fetch(url, { signal: request.signal, cache: 'no-store' });
        const result = await response.json();
        if (request.signal.aborted || getId() !== id) return;
        if (!response.ok || recordId(result.id) !== id || !Number.isInteger(result.position) || !Number.isInteger(result.total)) {
          throw new Error('Respuesta de navegación inválida');
        }
        navigation = result;
        position.textContent = result.position + ' de ' + result.total;
      } catch (_) {
        if (request.signal.aborted) return;
        position.textContent = 'Navegación no disponible';
        retry.hidden = false;
      } finally {
        if (activeRequest === request) render();
      }
    }

    controls.forEach((control, direction) => control.addEventListener('click', () => {
      const target = recordId(navigation?.[direction]);
      if (control.disabled || !target || getId() !== current || busy()) return;
      const anchor = current;
      // Existing document readers own their save lock and their discard confirmation.
      const event = new CustomEvent('appu:record-navigate', { cancelable: true, detail: target });
      if (!host.dispatchEvent(event)) return;
      const hadChanges = global.appuFormDirty;
      global.appuConfirmDiscard(() => {
        if (getId() === anchor && !busy()) {
          const url = new URL(global.appuDocumentRecordUrl(target));
          if (host.dataset.recordParameter) {
            url.searchParams.delete('record_id');
            url.searchParams.set(host.dataset.recordParameter, target);
          }
          global.location.assign(url.href);
        } else if (hadChanges) {
          global.appuMarkDirty();
        }
      });
    }));
    retry.addEventListener('click', () => refresh(true));
    const observer = new MutationObserver(() => refresh());
    observer.observe(source, { attributes: true, attributeFilter: ['value', 'data-record-id', 'aria-busy', 'inert'] });
    if (form !== source) observer.observe(form, { attributes: true, attributeFilter: ['aria-busy', 'inert'] });
    refresh();
  };

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-record-navigation]').forEach(host => {
      global.appuMountDocumentNavigation(host, host.dataset.recordNavigation, document.querySelector(host.dataset.recordSource));
    });
  });
})(window);
