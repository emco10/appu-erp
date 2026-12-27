<?php
require_once __DIR__ . '/../../global/process-incident.php';
$incidentCanManage = app_can('logistics.manage') && app_can('reports.audit.manage');
$incidentTaxonomy = json_encode(app_incident_taxonomy(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
?>
<div class="content-wrapper" id="incident-workspace" data-base="<?= e($functions->direct_sistema()) ?>" data-now="<?= e(date('Y-m-d\TH:i:s')) ?>" data-taxonomy="<?= e($incidentTaxonomy) ?>">
 <div class="content-header"><div class="container-fluid">
  <h1 class="h4">Incidencias y reprocesos</h1>
  <p>Registra y da seguimiento a incidencias observadas en el proceso.</p>
 </div></div>
 <section class="content"><div class="container-fluid">
  <p class="alert alert-info">No incluyas contraseñas, tokens, datos bancarios ni información personal sensible en las descripciones.</p>
  <p id="incident-message" role="status" aria-live="polite"></p>
  <?php if ($incidentCanManage): ?>
  <details class="card" id="incident-create-panel"><summary class="card-header">Registrar incidencia</summary><div class="card-body">
   <form id="incident-create">
    <div class="form-row">
     <div class="col-md-3 form-group"><label for="incident-process">Proceso</label><select id="incident-process" name="process" class="form-control" required><option value="">Seleccionar</option><?php foreach (app_incident_taxonomy() as $code => $_): ?><option value="<?= e($code) ?>"><?= e(ucfirst(mb_strtolower($code))) ?></option><?php endforeach; ?></select></div>
     <div class="col-md-3 form-group"><label for="incident-stage">Etapa</label><select id="incident-stage" name="stage" class="form-control" required><option value="">Seleccionar proceso</option></select></div>
     <div class="col-md-3 form-group"><label for="incident-type">Tipo</label><select id="incident-type" name="type" class="form-control" required><option value="">Seleccionar proceso</option></select></div>
     <div class="col-md-3 form-group"><label for="incident-severity">Gravedad</label><select id="incident-severity" name="severity" class="form-control" required><option value="">Seleccionar</option><option value="LOW">Baja</option><option value="MEDIUM">Media</option><option value="HIGH">Alta</option><option value="CRITICAL">Crítica</option></select></div>
    </div>
    <div class="form-row"><div class="col-md-4 form-group"><label for="incident-occurred">Fecha y hora de ocurrencia</label><input id="incident-occurred" name="occurred_at" type="datetime-local" step="1" class="form-control" required></div>
     <div class="col-md-8 form-group"><label for="incident-symptom">Síntoma observado</label><input id="incident-symptom" name="symptom" maxlength="500" minlength="5" class="form-control" required></div></div>
    <div class="form-row"><div class="col-md-4 form-group"><label for="incident-document-type">Tipo de documento vinculado</label><select id="incident-document-type" name="document_type" class="form-control"><option value="">Sin documento</option><?php foreach (app_document_flow_visible_catalog() as $type=>$config): ?><option value="<?= e($type) ?>"><?= e($config['label']) ?></option><?php endforeach; ?></select></div>
     <div class="col-md-5 form-group"><label for="incident-document-search">Buscar número de documento</label><input id="incident-document-search" type="search" maxlength="50" class="form-control"><small>Selecciona un tipo e ingresa al menos dos caracteres.</small></div><div class="col-md-auto form-group align-self-center"><button id="incident-document-search-button" type="button" class="btn btn-outline-secondary">Buscar documento</button></div></div>
    <p id="incident-document-search-message" role="status" aria-live="polite"></p>
    <div class="form-group"><label for="incident-document-id">Documento encontrado</label><select id="incident-document-id" name="document_id" class="form-control"><option value="">Sin documento</option></select></div>
    <button type="submit" class="btn btn-primary">Registrar incidencia</button>
   </form></div></details>
  <?php endif; ?>
  <div class="card"><div class="card-body"><form id="incident-find" class="form-inline">
   <label for="incident-id" class="mr-2">Número de incidencia</label><input id="incident-id" type="number" min="1" max="2147483647" class="form-control mr-2" required>
   <button type="submit" class="btn btn-outline-primary">Consultar</button>
  </form></div></div>
  <section id="incident-detail" class="card" hidden>
   <div class="card-header"><h2 class="h5 mb-0" id="incident-heading"></h2></div><div class="card-body">
    <p id="incident-summary"></p><p id="incident-symptom-display"></p><p id="incident-responsible-display"></p><p id="incident-document" hidden><a id="incident-document-link"></a></p>
    <?php if ($incidentCanManage): ?>
    <details id="incident-reference-panel" class="mb-3"><summary>Corregir documento vinculado</summary>
     <form id="incident-reference" class="pt-3">
      <div class="form-group"><label for="incident-reference-mode">Acción sobre el vínculo</label><select id="incident-reference-mode" class="form-control" required><option value="">Seleccionar acción</option><option value="replace">Vincular otro documento</option><option value="remove">Retirar vínculo</option></select></div>
      <div id="incident-reference-picker" hidden>
       <div class="form-row"><div class="col-md-4 form-group"><label for="incident-reference-document-type">Tipo del nuevo documento</label><select id="incident-reference-document-type" name="document_type" class="form-control"><option value="">Seleccionar tipo</option><?php foreach (app_document_flow_visible_catalog() as $type=>$config): ?><option value="<?= e($type) ?>"><?= e($config['label']) ?></option><?php endforeach; ?></select></div>
       <div class="col-md-5 form-group"><label for="incident-reference-document-search">Número del nuevo documento</label><input id="incident-reference-document-search" type="search" maxlength="50" class="form-control"></div><div class="col-md-auto form-group align-self-center"><button id="incident-reference-document-search-button" type="button" class="btn btn-outline-secondary">Buscar nuevo documento</button></div></div>
       <p id="incident-reference-document-search-message" role="status" aria-live="polite"></p>
       <div class="form-group"><label for="incident-reference-document-id">Nuevo documento encontrado</label><select id="incident-reference-document-id" name="document_id" class="form-control"><option value="">Seleccionar documento</option></select></div>
      </div>
      <div class="form-group"><label for="incident-reference-reason">Motivo de la corrección</label><input id="incident-reference-reason" name="reason" minlength="5" maxlength="500" class="form-control" required></div>
      <button type="submit" class="btn btn-outline-primary">Guardar corrección</button>
     </form>
    </details>
    <form id="incident-assignment"><h3 class="h6">Responsable</h3>
     <div class="form-row align-items-end"><div class="col-md-6 form-group"><label for="incident-assignee-search">Buscar usuario por nombre o usuario</label><input id="incident-assignee-search" type="search" maxlength="50" class="form-control"><small>Ingresa al menos dos caracteres.</small></div><div class="col-md-auto form-group"><button id="incident-assignee-search-button" type="button" class="btn btn-outline-secondary">Buscar usuario</button></div></div>
     <p id="incident-assignee-message" role="status" aria-live="polite"></p>
     <div class="form-group"><label for="incident-responsible">Usuario responsable</label><select id="incident-responsible" name="responsible_id" class="form-control"><option value="">Sin asignar</option></select><small>Selecciona «Sin asignar» para retirar la asignación.</small></div><button type="submit" class="btn btn-outline-primary">Guardar responsable</button></form><hr>
    <form id="incident-investigation"><h3 class="h6">Investigación y acción</h3>
     <div class="form-row"><div class="col-md-6 form-group"><label for="incident-suspected">Causa sospechada</label><input id="incident-suspected" name="suspected_cause" maxlength="500" class="form-control"></div>
     <div class="col-md-6 form-group"><label for="incident-confirmed">Causa confirmada</label><input id="incident-confirmed" name="confirmed_cause" maxlength="500" class="form-control"></div></div>
     <div class="form-row"><div class="col-md-6 form-group"><label for="incident-action">Acción realizada</label><input id="incident-action" name="corrective_action" maxlength="500" class="form-control"></div>
     <div class="col-md-6 form-group"><label for="incident-evidence">Descripción de evidencia</label><input id="incident-evidence" name="evidence_description" maxlength="500" class="form-control"></div></div>
     <div class="form-group"><label for="incident-rework">Minutos de reproceso medidos</label><input id="incident-rework" name="rework_minutes" type="number" min="0" max="10000000" step="1" class="form-control"><small>Déjalo vacío si no se midió.</small></div>
     <button type="submit" class="btn btn-primary">Guardar investigación</button>
    </form><hr>
    <?php if (app_can('reports.cost.view')): ?>
    <form id="incident-cost"><h3 class="h6">Costo de reproceso medido</h3>
     <div class="form-row"><div class="col-md-5 form-group"><label for="incident-cost-amount">Importe medido</label><input id="incident-cost-amount" name="amount" type="text" inputmode="decimal" maxlength="13" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" class="form-control"><small>Usa punto decimal; vacío significa no medido.</small></div>
     <div class="col-md-4 form-group"><label for="incident-cost-currency">Moneda del costo</label><select id="incident-cost-currency" name="currency" class="form-control"><option value="">Sin moneda</option><option value="PEN">PEN</option><option value="USD">USD</option><option value="EUR">EUR</option></select></div></div>
     <button type="submit" class="btn btn-outline-primary">Guardar costo medido</button>
    </form><hr>
    <?php endif; ?>
    <form id="incident-change-status"><h3 class="h6">Cambiar estado</h3><div class="form-row">
     <div class="col-md-4 form-group"><label for="incident-new-status">Nuevo estado</label><select id="incident-new-status" name="status" class="form-control" required><option value="">Seleccionar</option><option value="OPEN">Abierta</option><option value="IN_PROGRESS">En curso</option><option value="RESOLVED">Resuelta</option><option value="CANCELLED">Anulada</option></select></div>
     <div class="col-md-8 form-group"><label for="incident-note">Motivo del cambio</label><input id="incident-note" name="note" minlength="5" maxlength="500" class="form-control" required></div></div>
     <button type="submit" class="btn btn-outline-primary">Actualizar estado</button>
    </form>
    <?php else: ?><h3 class="h6">Investigación</h3><p id="incident-investigation-readonly"></p><?php if (app_can('reports.cost.view')): ?><p id="incident-cost-readonly"></p><?php endif; ?><?php endif; ?>
    <hr><h3 class="h6">Historial registrado</h3><ul id="incident-events" class="pl-3"></ul>
   </div>
  </section>
 </div></section>
    <?php if (app_can('reports.view')): ?>
        <nav class="container-fluid px-3 py-3 border-top" aria-label="Reportes relacionados">
            <a class="btn btn-sm btn-outline-primary" href="<?= e($functions->direct_paginas().'reportes/analisis?report=R22') ?>"><i class="fas fa-chart-bar mr-2" aria-hidden="true"></i>Consultar reporte de incidencias</a>
        </nav>
    <?php endif; ?>
</div>
