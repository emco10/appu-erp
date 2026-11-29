(function (window, document) {
  'use strict';

  const status = document.getElementById('appu-startup-status');
  const retry = document.getElementById('appu-startup-retry');
  if (!status || !retry) return;
  const $ = window.jQuery;
  let listening = true;

  function finish(state, message) {
    listening = false;
    window.clearTimeout(timeout);
    window.removeEventListener('error', onError, true);
    if ($) $(document).off('.appuStartup');
    document.body.dataset.appuStartup = state;
    if (message) {
      status.textContent = message;
      retry.hidden = false;
    }
  }

  function onError(event) {
    if (event.target?.hasAttribute?.('data-appu-page-script') ||
        (event.filename && event.filename === document.querySelector('[data-appu-page-script]')?.src)) {
      finish('failed', 'No se pudo iniciar esta pantalla. Recarga para reintentar.');
    }
  }

  if ($) {
    $(document).on('ajaxError.appuStartup', function (_event, xhr, settings) {
      const url = new URL(settings.url, window.location.href);
      if (url.origin !== window.location.origin || !url.pathname.includes('/modules/')) return;
      // Gestión presenta el error y el reintento junto al catálogo afectado.
      if (document.getElementById('management-load-status') && url.pathname.includes('/modules/gestion/')) return;
      if (xhr.status >= 500 || (xhr.status === 0 && xhr.statusText !== 'abort')) {
        finish('failed', 'No se pudieron cargar los datos de esta pantalla. Recarga para reintentar.');
      }
    });
  }

  retry.addEventListener('click', () => window.location.reload());
  window.addEventListener('error', onError, true);
  const timeout = window.setTimeout(() => {
    finish('failed', 'La carga está tardando más de lo esperado. Recarga para reintentar.');
  }, 15000);

  document.addEventListener('DOMContentLoaded', function () {
    if (!listening) return;
    if (!$) {
      finish('failed', 'No se pudieron cargar los controles. Recarga para reintentar.');
      return;
    }
    $.ready.then(function () {
      if (!listening) return;
      if ($.active) $(document).one('ajaxStop.appuStartup', () => finish('ready'));
      else finish('ready');
    });
  }, { once: true });
})(window, document);
