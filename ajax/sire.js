$(function () {
  'use strict';
  if (!$('#sire-workspace').length) return;
  var busy = false, version = 0, ticketPage = 1, proposalPage = 1, ticketTotal = 0, proposalTotal = 0;
  var canManage = typeof window.appuCan === 'function' && window.appuCan('management.manage');
  $('#sire-export').toggle(canManage);
  var today = new Date();
  $('#sire-period').val(today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0'));

  function message(text, state) { $('#sire-status').attr('class', 'alert alert-' + (state || 'info')).text(text); }
  var tickets = new Map(), requested = '';
  function bookName(book) { return book === '080000' ? 'RCE' : 'RVIE'; }
  function context(book, period) { return bookName(book) + ' · ' + period.slice(4) + '/' + period.slice(0, 4); }
  function formatOf(row) { return row.files && row.files.length ? row.files[0].format : ''; }
  function matches(data, selected) {
    return (!data.book || data.book === selected.book) && (!data.period || data.period === selected.period);
  }
  function mismatch() {
    message('La respuesta no coincide con el libro, período o ticket seleccionado. Vuelve a consultar los tickets.', 'warning');
  }
  var hint = $('#sire-hint').text();

  function node(tag, text, classes) {
    var item = document.createElement(tag);
    item.textContent = text == null ? '' : String(text);
    if (classes) item.className = classes;
    return item;
  }
  function clearProposal() {
    proposalPage = 1; proposalTotal = 0;
    $('#sire-source').empty();
    $('#sire-proposal-table thead,#sire-proposal-table tbody,#sire-proposal-page').empty();
  }
  function downloadable(row) {
    return row.status === 'completed' && row.can_download === true && Array.isArray(row.files) && row.files.length > 0;
  }
  function previewable(row) {
    return downloadable(row) && row.process_code === '10' && row.can_preview === true;
  }
  function reason(row) {
    if (row.status === 'processing') return 'En proceso. Vuelve a consultar los tickets.';
    if (row.status === 'failed') return 'El proceso terminó con error.';
    if (!downloadable(row)) return 'Sin ZIP disponible para este ticket.';
    if (formatOf(row) === 'CSV') return 'Esta exportación es CSV. Para la vista previa elige una exportación TXT.';
    if (!previewable(row)) return 'Solo descarga. Para ver datos elige una exportación de propuesta TXT.';
    return row.files.length > 1 ? 'Descarga cada ZIP desde la fila del ticket.' : hint;
  }
  function renderTicket(row) {
    var tr = node('tr'), files = node('td'), actions = node('td');
    var state = row.status === 'completed' ? 'success' : row.status === 'failed' ? 'danger' : 'secondary';
    var status = node('td');
    status.appendChild(node('span', row.status_description || row.status, 'badge badge-' + state));
    if (downloadable(row)) {
      row.files.slice(0, 10).forEach(function (file, index) {
        var caption = file.label ? 'ZIP · ' + file.label : row.files.length === 1 ? 'Descargar ZIP' : 'ZIP ' + (index + 1);
        var button = node('button', caption, 'btn btn-sm btn-outline-secondary mr-1 mb-1');
        button.type = 'button';
        button.title = file.name;
        button.dataset.sireDownload = String(index);
        button.dataset.ticket = row.ticket;
        button.dataset.period = row.period;
        files.appendChild(button);
      });
      if (row.files.length > 10) files.appendChild(node('small', 'Solo se admiten los primeros 10 ZIP.'));
    } else {
      files.textContent = reason(row);
    }
    if (previewable(row)) {
      var use = node('button', 'Usar ticket', 'btn btn-sm btn-primary');
      use.type = 'button';
      use.dataset.sireUse = row.ticket;
      actions.appendChild(use);
    } else actions.textContent = downloadable(row) ? (formatOf(row) === 'CSV' ? 'CSV · Solo descarga' : 'Solo descarga') : '—';
    var id = node('td', row.ticket);
    if (row.ticket === requested) {
      id.appendChild(node('small', 'Solicitado ahora', 'd-block font-weight-bold'));
      tr.className = 'table-info';
    }
    var label = row.process_label || 'Otro proceso';
    if (row.process_code === '10' && formatOf(row)) label += ' · ' + formatOf(row);
    tr.append(id, node('td', context(row.book || $('#sire-book').val(), row.period)), node('td', label), status, files, actions);
    return tr;
  }
  function selection(needsTicket) {
    var period = String($('#sire-period').val() || '').replace('-', ''), book = $('#sire-book').val(), ticket = String($('#sire-ticket').val() || '').trim();
    if (!/^(19|20)\d{2}(0[1-9]|1[0-2])$/.test(period)) { message('Selecciona un período válido.', 'warning'); return null; }
    if (needsTicket && !/^\d{12,14}$/.test(ticket)) { message('Indica un ticket de exportación válido.', 'warning'); return null; }
    return { book: book, period: period, ticket: ticket };
  }
  function updateButtons() {
    $('#sire-workspace button').prop('disabled', busy);
    var row = tickets.get(String($('#sire-ticket').val() || '').trim());
    $('#sire-ticket,#sire-per-page').prop('disabled', busy);
    $('#sire-proposal').prop('disabled', busy || !!row && !previewable(row));
    $('#sire-download').prop('disabled', busy || !!row && (!downloadable(row) || row.files.length !== 1));
    $('#sire-hint').text(row ? reason(row) : hint);
    $('#sire-ticket-prev').prop('disabled', busy || ticketPage <= 1);
    $('#sire-ticket-next').prop('disabled', busy || ticketPage * 50 >= ticketTotal);
    $('#sire-proposal-prev').prop('disabled', busy || proposalPage <= 1);
    $('#sire-proposal-next').prop('disabled', busy || proposalPage * Number($('#sire-per-page').val()) >= proposalTotal);
  }
  function request(endpoint, data, method, done) {
    if (busy) return;
    busy = true; updateButtons(); message('Consultando SIRE…');
    var active = version;
    $.ajax({ url: '../../modules/sire/' + endpoint + '.php', method: method || 'GET', data: data, dataType: 'json' })
      .done(function (response) { if (active === version) done(response.data || response); })
      .fail(function (xhr) { if (active === version) message((xhr.responseJSON || {}).message || 'No se pudo completar la consulta SIRE. Intenta nuevamente.', 'danger'); })
      .always(function () { busy = false; updateButtons(); });
  }
  function loadTickets(page) {
    var selected = selection(false); if (!selected) return;
    var query = { book: selected.book, from: selected.period, to: selected.period, page: page, per_page: 50 };
    request('tickets', query, 'GET', function (data) {
      if (!matches(data, selected) || (data.tickets || []).some(function (row) { return !matches(row, selected); })) {
        tickets.clear(); clearProposal();
        $('#sire-ticket-table tbody,#sire-ticket-page,#sire-context').empty();
        $('#sire-ticket').val('');
        ticketPage = 1; ticketTotal = 0;
        mismatch(); return;
      }
      $('#sire-context').text(context(selected.book, selected.period));
      ticketPage = page; ticketTotal = Number((data.pagination || {}).total || 0);
      $('#sire-ticket-page').text('Página ' + page + ' · ' + ticketTotal + ' tickets');
      clearProposal();
      tickets.clear();
      var rows = data.tickets || [], body = document.querySelector('#sire-ticket-table tbody');
      body.replaceChildren();
      rows.forEach(function (row) {
        tickets.set(row.ticket, row);
        body.appendChild(renderTicket(row));
      });
      if (!rows.length) {
        var empty = body.insertRow().insertCell();
        empty.colSpan = 6;
        empty.textContent = 'No hay tickets para este período.';
      }
      var available = rows.filter(previewable).length;
      if (requested && selected.ticket === requested && !tickets.has(requested)) {
        tickets.set(requested, { status: 'processing' });
        message('El ticket ' + requested + ' aún no aparece en esta página. Vuelve a consultar los tickets antes de solicitar otra exportación.');
      } else if (requested && selected.ticket === requested && previewable(tickets.get(requested))) {
        message(context(selected.book, selected.period) + ' · Ticket ' + requested + ' listo. Pulsa Consultar propuesta para ver los registros.', 'success');
      } else if (requested && selected.ticket === requested) {
        message('Ticket ' + requested + ' · ' + reason(tickets.get(requested)));
      } else if (available) message('Propuestas disponibles en esta página · ' + available + '. Pulsa Usar ticket para consultar los datos o Descargar ZIP para guardar el archivo.', 'success');
      else message('No hay propuestas listas en esta página. Revisa el estado de los tickets o busca una exportación de propuesta TXT.');
    });
  }
  function loadProposal(page) {
    var selected = selection(true); if (!selected) return;
    request('proposal', { book: selected.book, period: selected.period, ticket: selected.ticket, page: page, per_page: Number($('#sire-per-page').val()) }, 'GET', function (data) {
      if (!matches(data, selected) || (data.ticket && data.ticket !== selected.ticket)) {
        clearProposal(); mismatch(); return;
      }
      $('#sire-source').text(context(selected.book, selected.period) + ' · Ticket ' + selected.ticket);
      proposalPage = page; proposalTotal = Number((data.pagination || {}).total || 0);
      var header = node('tr');
      (data.columns || []).forEach(function (column) { header.appendChild(node('th', column)); });
      document.querySelector('#sire-proposal-table thead').replaceChildren(header);
      var body = document.querySelector('#sire-proposal-table tbody');
      body.replaceChildren();
      (data.records || []).forEach(function (record) {
        var tr = node('tr');
        record.forEach(function (value) { tr.appendChild(node('td', value)); });
        body.appendChild(tr);
      });
      $('#sire-proposal-page').text('Página ' + page + ' · ' + proposalTotal + ' registros');
      message(proposalTotal ? 'Propuesta consultada. No se modificó el libro.' : 'La exportación no contiene registros.', 'success');
    });
  }
  async function download(ticket, period, index) {
    if (busy) return;
    var selected = selection(false); if (!selected || !/^\d{12,14}$/.test(ticket) || period !== selected.period) { message('Indica un ticket válido para descargar.', 'warning'); return; }
    var active = version;
    busy = true; updateButtons(); message('Preparando la descarga SIRE…');
    try {
      var query = $.param({ book: selected.book, period: period, ticket: ticket, file_index: index });
      var response = await window.fetch('../../modules/sire/download.php?' + query, { credentials: 'same-origin' });
      if (!response.ok) {
        var problem = await response.json();
        throw new Error(problem.message || 'No se pudo descargar el archivo SIRE.');
      }
      var file = await response.blob();
      if (active !== version) return;
      var url = window.URL.createObjectURL(file), link = document.createElement('a');
      link.href = url; link.download = 'SIRE-' + bookName(selected.book) + '-' + period + '-' + ticket + '-' + (index + 1) + '.zip';
      document.body.appendChild(link); link.click(); link.remove(); window.URL.revokeObjectURL(url);
      message('Archivo SIRE descargado.', 'success');
    } catch (error) { if (active === version) message(error.message || 'No se pudo descargar el archivo SIRE.', 'danger'); }
    finally { busy = false; updateButtons(); }
  }

  $('#sire-periods').on('click', function () {
    request('periods', { book: $('#sire-book').val() }, 'GET', function (data) {
      if (data.book && data.book !== $('#sire-book').val()) { mismatch(); return; }
      var list = document.getElementById('sire-period-list');
      list.replaceChildren();
      (data.periods || []).forEach(function (row) {
        list.appendChild(node('span', row.period + ' · ' + row.status_description, 'badge badge-light border mr-1 mb-1'));
      });
      if (!list.childElementCount) list.textContent = 'No se encontraron períodos habilitados.';
      message('Consulta de períodos completada.', 'success');
    });
  });
  $('#sire-filters').on('submit', function (event) { event.preventDefault(); loadTickets(1); });
  $('#sire-export').on('click', function () {
    if (!canManage) return;
    var selected = selection(false); if (!selected) return;
    request('export', { book: selected.book, period: selected.period }, 'POST', function (data) {
      if (!matches(data, selected) || !/^\d{12,14}$/.test(data.ticket || '')) { mismatch(); return; }
      clearProposal(); tickets.clear();
      requested = data.ticket;
      var pending = { book: selected.book, period: selected.period, ticket: requested, process_code: '10',
        process_label: 'Exportación de propuesta', status: 'processing', status_description: 'Solicitado' };
      tickets.set(requested, pending);
      ticketPage = 1; ticketTotal = 0;
      document.querySelector('#sire-ticket-table tbody').replaceChildren(renderTicket(pending));
      $('#sire-context').text(context(selected.book, selected.period));
      $('#sire-ticket-page').text('Pendiente de consultar en SUNAT');
      $('#sire-ticket').val(requested);
      message(context(selected.book, selected.period) + ' · Exportación solicitada. Ticket ' + requested + '. Pulsa Consultar tickets para revisar su avance.');
    });
  });
  $('#sire-proposal').on('click', function () { loadProposal(1); });
  $('#sire-download').on('click', function () { var selected = selection(true); if (selected) download(selected.ticket, selected.period, 0); });
  $('#sire-ticket-prev').on('click', function () { loadTickets(ticketPage - 1); });
  $('#sire-ticket-next').on('click', function () { loadTickets(ticketPage + 1); });
  $('#sire-proposal-prev').on('click', function () { loadProposal(proposalPage - 1); });
  $('#sire-proposal-next').on('click', function () { loadProposal(proposalPage + 1); });
  $('#sire-ticket-table').on('click', '[data-sire-use]', function () {
    clearProposal();
    $('#sire-ticket').val(this.dataset.sireUse);
    updateButtons();
    $('#sire-proposal').trigger('focus');
    message('Ticket seleccionado. Pulsa Consultar propuesta para ver los registros.');
  }).on('click', '[data-sire-download]', function () { download(String($(this).attr('data-ticket')), String($(this).attr('data-period')), Number($(this).attr('data-sire-download'))); });
  $('#sire-ticket').on('input', function () { clearProposal(); updateButtons(); });
  $('#sire-per-page').on('change', function () { clearProposal(); updateButtons(); });
  $('#sire-book,#sire-period').on('change', function () {
    version++; tickets.clear(); requested = '';
    $('#sire-source,#sire-context').empty();
    ticketPage = proposalPage = 1; ticketTotal = proposalTotal = 0;
    $('#sire-ticket').val(''); $('#sire-period-list,#sire-proposal-table thead,#sire-proposal-table tbody,#sire-ticket-table tbody,#sire-ticket-page,#sire-proposal-page').empty();
    message('Selección actualizada. Pulsa Consultar cuando lo necesites.'); updateButtons();
  });
  updateButtons();
});
