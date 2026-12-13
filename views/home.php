<?php
// Inicio and the report catalog share one dashboard implementation and its domain permissions.
if (app_can('reports.view')) {
    $appuSelectedReport = 'R32';
    $page_script = 'analisis';
    require __DIR__ . '/reportes/analisis.php';
    return;
}
?>
<div class="content-wrapper">
    <div class="content-header"><div class="container-fluid"><h1 class="h4">Inicio</h1></div></div>
    <section class="content"><div class="container-fluid">
        <p>Bienvenido(a), <?= e($_SESSION['loggedInUser']['EMPLOYEE_NAME'] ?? '') ?>.</p>
        <p class="text-muted">No tienes permisos para consultar indicadores de reportería.</p>
    </div></section>
</div>
