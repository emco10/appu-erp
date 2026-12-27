<?php $canManage=app_can('sales.manage'); ?>
<div class="content-wrapper" id="sales-cycle" data-base="<?= e($functions->direct_sistema()) ?>">
 <div class="content-header"><div class="container-fluid">
  <div class="summary-heading"><h1>Solicitudes comerciales</h1></div>
  <p>Registra la recepción real y vincula las cotizaciones emitidas para medir tiempos del proceso. Las fechas y horas se registran en horario de Lima.</p>
 </div></div>
 <section class="content"><div class="container-fluid">
  <p class="alert alert-info">Registra únicamente fechas y horas conocidas. No incluyas contraseñas ni información personal sensible en la referencia.</p>
  <p id="cycle-message" role="status" aria-live="polite"></p>
  <?php if ($canManage): ?>
  <details class="card"><summary class="card-header">Nueva solicitud</summary><div class="card-body">
   <form id="cycle-create">
    <div class="form-row">
     <div class="form-group col-md-4"><label for="cycle-received">Fecha y hora de recepción</label><input class="form-control" id="cycle-received" name="received_at" type="datetime-local" step="1" required></div>
     <div class="form-group col-md-4"><label for="cycle-reference">Referencia externa</label><input class="form-control" id="cycle-reference" name="external_reference" maxlength="100"></div>
     <div class="form-group col-md-4"><label for="cycle-customer">Cliente (ID, opcional)</label><input class="form-control" id="cycle-customer" name="customer_id" type="number" min="1" max="2147483647"></div>
    </div><button class="btn btn-primary" type="submit">Registrar solicitud</button>
   </form>
  </div></details>
  <?php endif; ?>
  <section class="card"><div class="card-header"><h2 class="h6 mb-0">Solicitudes recientes</h2></div><div class="card-body">
   <p class="text-muted">Se muestran las 50 solicitudes más recientes. También puedes consultar por ID.</p>
   <form id="cycle-search" class="form-inline"><label for="cycle-id" class="mr-2">ID de solicitud</label><input class="form-control mr-2" id="cycle-id" type="number" min="1" max="2147483647" required><button class="btn btn-outline-secondary">Consultar</button></form>
   <div class="table-responsive mt-3">
    <table id="cycle-list" class="table table-hover" aria-label="Solicitudes comerciales recientes">
      <thead><tr><th>N.° de solicitud</th><th>Recepción</th><th>Referencia</th><th>Cliente (ID)</th><th>Estado</th><th>Acciones</th></tr></thead>
      <tbody></tbody>
    </table>
   </div>
  </div></section>
  <section id="cycle-detail" class="card" hidden><div class="card-header"><h2 id="cycle-title" class="h6 mb-0"></h2></div><div class="card-body">
   <p id="cycle-summary"></p>
   <h3 class="h6">Cotizaciones vinculadas</h3><ul id="cycle-links" class="pl-3"></ul>
   <?php if ($canManage): ?>
   <div id="cycle-actions">
    <form id="cycle-link" class="border rounded p-3 mb-3">
     <div class="form-row"><div class="form-group col-md-5"><label for="cycle-quote-query">Buscar número de cotización</label><input id="cycle-quote-query" class="form-control" type="search" maxlength="50"></div>
      <div class="form-group col-md-auto align-self-end"><button type="button" class="btn btn-outline-secondary" id="cycle-quote-search">Buscar cotización</button></div></div>
     <p id="cycle-quote-message" role="status"></p>
     <div class="form-row"><div class="form-group col-md-6"><label for="cycle-quote">Cotización encontrada</label><select class="form-control" id="cycle-quote" name="quotation_id" required><option value="">Seleccionar</option></select></div>
      <div class="form-group col-md-4"><label for="cycle-issued">Fecha y hora real de emisión</label><input class="form-control" id="cycle-issued" name="issued_at" type="datetime-local" step="1" required></div></div>
     <button type="submit" class="btn btn-primary">Vincular cotización</button>
    </form>
    <form id="cycle-cancel"><label for="cycle-reason">Motivo de anulación (opcional)</label><input class="form-control mb-2" id="cycle-reason" name="reason" maxlength="500"><button type="submit" class="btn btn-outline-danger">Anular solicitud</button></form>
   </div>
   <?php endif; ?>
   <hr><h3 class="h6">Historial</h3><ul id="cycle-events" class="pl-3"></ul>
  </div></section>
 </div></section>
    <?php if (app_can('reports.view')): ?>
        <nav class="container-fluid px-3 py-3 border-top" aria-label="Reportes relacionados">
            <a class="btn btn-sm btn-outline-primary" href="<?= e($functions->direct_paginas().'reportes/analisis?report=R04') ?>"><i class="fas fa-chart-bar mr-2" aria-hidden="true"></i>Consultar tiempos del ciclo comercial</a>
        </nav>
    <?php endif; ?>
</div>
