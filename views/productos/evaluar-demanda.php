<div class="content-wrapper" id="demand-observation" data-base="<?= e($functions->direct_sistema()) ?>">
 <div class="content-header"><div class="container-fluid">
  <h1 class="h4">Evaluar demanda</h1>
 </div></div>
 <section class="content"><div class="container-fluid">
  <p id="demand-status" role="status" aria-live="polite"></p>
  <?php if (app_can('inventory.manage')): ?>
  <form id="demand-form" class="card"><div class="card-body">
   <div class="form-row">
    <div class="col-md form-group"><label for="demand-search">Buscar artículo</label><input id="demand-search" type="search" maxlength="100" class="form-control"></div>
    <div class="col-md form-group"><label for="demand-product">Artículo</label><select id="demand-product" name="product_id" class="form-control" required></select></div>
    <div class="col-md form-group"><label for="demand-warehouse">Almacén</label><select id="demand-warehouse" name="warehouse_id" class="form-control" required></select></div>
   </div>
   <div class="form-row">
    <div class="col-md form-group"><label for="demand-quantity">Cantidad solicitada</label><input id="demand-quantity" name="requested_qty" type="number" min="0.001" step="0.001" class="form-control" required></div>
    <div class="col-md form-group"><label for="demand-channel">Canal</label><input id="demand-channel" name="channel" maxlength="60" class="form-control"></div>
    <div class="col-md form-group"><label for="demand-disposition">Disposición</label><select id="demand-disposition" name="disposition" class="form-control" required>
     <option value="">Seleccionar</option><option value="WAIT">Espera</option><option value="PARTIAL">Parcial</option><option value="LOST">Venta perdida</option><option value="SUBSTITUTE">Sustitución</option>
    </select></div>
   </div>
   <?php if (app_can('sales.view')): ?>
   <div class="form-row">
    <div class="col-md form-group"><label for="demand-source-type">Documento de origen</label><select id="demand-source-type" name="reference_type" class="form-control"><option value="">Sin documento</option><option value="quotation">Oferta de venta</option><option value="sales_order">Orden de venta</option></select></div>
    <div class="col-md form-group"><label for="demand-source-id">ID del documento</label><input id="demand-source-id" name="reference_id" type="number" min="1" class="form-control"></div>
   </div>
   <?php endif; ?>
   <button class="btn btn-primary" type="submit">Registrar evaluación</button>
  </div></form>
  <?php else: ?><p>Tu perfil permite consultar inventario.</p><?php endif; ?>
 </div></section>
    <?php if (app_can('reports.view')): ?>
        <nav class="container-fluid px-3 py-3 border-top" aria-label="Reportes relacionados">
            <a class="btn btn-sm btn-outline-primary" href="<?= e($functions->direct_paginas().'reportes/analisis?report=R11') ?>"><i class="fas fa-chart-bar mr-2" aria-hidden="true"></i>Ver demanda no atendida</a>
        </nav>
    <?php endif; ?>
</div>
