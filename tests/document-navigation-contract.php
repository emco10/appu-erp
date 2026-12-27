<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$contracts = [
    'ajax/registro-cotizacion.js' => ['appuOpenRequestedRecord', 'cotizacion_listado', 'btn-select-cotizacion'],
    'ajax/registro-factura.js' => ['appuOpenRequestedRecord', 'facturas_listado', 'btn-select-factura'],
    'ajax/registro-boleta.js' => ['appuOpenRequestedRecord', 'facturas_listado', 'btn-select-factura'],
    'ajax/registro-nota-credito.js' => ['appuOpenRequestedRecord', 'facturas_listado', 'btn-select-factura'],
    'ajax/orden-de-compra.js' => ['appuOpenRequestedRecord', 'orden_listado', 'btn-select-orden'],
    'ajax/resumen-ordenes-venta.js' => ['record_id', 'table-primary', 'scrollIntoView'],
    'ajax/resumen-compras.js' => ['record_id', 'table-primary', 'scrollIntoView'],
    'ajax/solicitudes.js' => ['record_id', 'table-primary', 'scrollIntoView'],
    'ajax/documentos.js' => ['Ver relaciones', 'Abrir módulo', 'record_id', 'initialType', 'initialId'],
    'ajax/flujo-comercial.js' => ['flow-report-refresh', 'flow-summary', 'Ver relaciones', 'incoming_payment', 'outgoing_payment'],
];

foreach ($contracts as $relativePath => $needles) {
    $contents = file_get_contents($root . '/' . $relativePath);
    if ($contents === false) throw new RuntimeException('No se pudo leer ' . $relativePath);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) throw new RuntimeException("Falta {$needle} en {$relativePath}");
    }
}

$routes = [
    'views/cotizacion/registro-cotizacion.php', 'views/ventas/resumen-ordenes-venta.php',
    'views/facturacion/registro-factura.php', 'views/facturacion/registro-boleta.php',
    'views/facturacion/registro-nota-credito.php', 'views/compras/solicitudes.php',
    'views/ordenes/orden-de-compra.php', 'views/compras/resumen-compras.php',
];
foreach ($routes as $route) {
    if (!is_file($root . '/' . $route)) throw new RuntimeException('Ruta documental inexistente: ' . $route);
}

require_once $root . '/global/config.php';
require_once $root . '/global/authorization.php';

function renderSidebar(string $root, array $user, string $route): DOMXPath
{
    $_SESSION['loggedInUser'] = $user;
    $_GET['url'] = $route;
    $functions = new class {
        public function direct_paginas(): string { return '/views/'; }
        public function direct_sistema(): string { return ''; }
    };
    ob_start();
    require $root . '/views/template/sidebar.php';
    $html = ob_get_clean();
    $document = new DOMDocument();
    $document->loadHTML('<meta charset="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($document);
}

$sidebar = renderSidebar($root, ['ROLE_CODE' => 'admin'], 'views/clientes/registro-cliente');
$mainModules = [];
foreach ($sidebar->query('//nav/ul/li/a | //nav/ul/li/details/summary') as $link) {
    $mainModules[] = $link->getAttribute('id');
}
if ($mainModules !== ['m_inicio', 'm_gestion', 'm_socios_negocio', 'm_ventas', 'm_modulo_compras', 'm_almacen', 'm_finanzas', 'm_logistica', 'm_reportes']) {
    throw new RuntimeException('Orden incorrecto de módulos del ERP.');
}
// Reports should never displace a task or a document lookup, even in a nested menu.
foreach ($sidebar->query('//nav//ul') as $menu) {
    $reportsStarted = false;
    foreach ($sidebar->query('./li', $menu) as $child) {
        $links = $sidebar->query('.//a[@href]', $child);
        $reports = $sidebar->query('.//a[starts-with(@href,"/views/reportes/") or @href="/views/trazabilidad/flujo"]', $child);
        if ($links->length > 0 && $links->length === $reports->length) {
            $reportsStarted = true;
        } elseif ($reportsStarted) {
            throw new RuntimeException('Hay una operación después de los reportes en ' . $menu->getAttribute('id'));
        }
    }
}
foreach ([
    'm_gestion' => ['m_management_analytics', 'R33'],
    'm_ventas' => ['m_sales_analytics', 'R01'],
    'm_modulo_compras' => ['m_purchase_analytics', 'R16'],
    'm_almacen' => ['m_inventory_analytics', 'R08'],
    'm_finanzas' => ['m_finance_analytics', 'R26'],
] as $module => [$group, $code]) {
    if ($sidebar->query("//*[@id='{$module}_items']/li[last()]/details/summary[@id='$group']")->length !== 1) {
        throw new RuntimeException("El análisis debe cerrar el módulo $module.");
    }
    $_GET['report'] = $code;
    $reportMenu = renderSidebar($root, ['ROLE_CODE' => 'admin'], 'views/reportes/analisis');
    unset($_GET['report']);
    if ($reportMenu->query("//*[@id='$group']/parent::details[@open]//a[@aria-current='page' and contains(@href,'report=$code')]")->length !== 1) {
        throw new RuntimeException("El grupo de análisis no se abre al consultar $code.");
    }
}
foreach (['ventas/solicitudes-comerciales'=>'R04', 'logistica/incidencias'=>'R22', 'productos/conteos-fisicos'=>'R10', 'productos/evaluar-demanda'=>'R11'] as $form => $code) {
    $source = file_get_contents("$root/views/$form.php");
    $link = "reportes/analisis?report=$code";
    if (substr_count($source, $link) !== 1 || strpos($source, $link) < strrpos($source, '</section>')) {
        throw new RuntimeException("El reporte $code debe aparecer al final de $form.");
    }
}
$partners = $sidebar->query('//*[@id="m_socios_negocio_items"]/li/a');
if ($partners->length !== 2 || $partners[0]->getAttribute('id') !== 'm_clientes' || $partners[1]->getAttribute('id') !== 'm_proveedores') {
    throw new RuntimeException('Socios de negocio no agrupa clientes y proveedores.');
}
if ($sidebar->evaluate('count(//a[@aria-current="page" and @id="m_clientes"])') !== 1.0 ||
    $sidebar->query('//*[@id="m_socios_negocio"]/parent::*[@open]')->length !== 1) {
    throw new RuntimeException('La ruta activa no abre su módulo o no declara la página actual.');
}
$limitedSidebar = renderSidebar($root, ['PERMISSIONS' => ['providers.view', 'finance.view']], 'views/proveedores/registro-proveedor');
if ($limitedSidebar->query('//nav/ul/li/a | //nav/ul/li/details/summary')->length !== 2 ||
    $limitedSidebar->query('//*[@id="m_proveedores" or @id="m_cuentas_pagar"]')->length !== 2 ||
    $limitedSidebar->query('//*[@id="m_clientes" or @id="m_gestion" or @id="m_almacen"]')->length !== 0) {
    throw new RuntimeException('El menú restringido no respeta los permisos independientes de cada módulo.');
}
if ($limitedSidebar->query('//*[@id="m_finance_analytics" or @id="m_reportes"]')->length !== 0) {
    throw new RuntimeException('Un usuario sin permiso de reportes no debe ver grupos de análisis vacíos.');
}
$alias = renderSidebar($root, ['PERMISSIONS' => ['inventory.view']], 'views/productos/mantenimiento-producto');
if ($alias->query('//*[@id="m_registro_producto" and @aria-current="page"]')->length !== 1) {
    throw new RuntimeException('Un enlace heredado perdió el indicador de navegación del maestro de artículos.');
}
unset($_SESSION['loggedInUser'], $_GET['url']);

$header = file_get_contents($root . '/views/template/header.php');
$salesOrderView = file_get_contents($root . '/views/ventas/resumen-ordenes-venta.php');
$navigationScript = file_get_contents($root . '/js/footer-functions.js');
if ($header === false || $salesOrderView === false || $navigationScript === false) throw new RuntimeException('No se pudo leer la navegación principal.');
if (strpos($header, 'reportes/ventas-periodo') < strpos($header, 'gestion/index')) {
    throw new RuntimeException('Navegar debe mostrar los reportes después de los accesos operativos.');
}
$menuIds = [];
foreach ($sidebar->query('//nav//a[@id] | //nav//summary[@id]') as $link) {
    $id = $link->getAttribute('id');
    if (isset($menuIds[$id])) throw new RuntimeException('Identificador repetido en el menú: ' . $id);
    $menuIds[$id] = true;
}
foreach (glob($root . '/ajax/*.js') as $scriptPath) {
    $contents = file_get_contents($scriptPath);
    if ($contents === false) throw new RuntimeException('No se pudo leer ' . $scriptPath);
    preg_match_all('/#(m_[A-Za-z0-9_-]+)/', $contents, $selectorMatches);
    foreach (array_unique($selectorMatches[1]) as $menuId) {
        if (!isset($menuIds[$menuId])) {
            throw new RuntimeException('Selector de menú inexistente #' . $menuId . ' en ' . basename($scriptPath));
        }
    }
}
foreach ([
    "\$submenu.find('.nav-link.active')",
    "\$group.toggleClass('menu-open', hasActiveLink)",
    'window.setTimeout(appuCollapseNavigation, 750)',
    'route.indexOf("resumen-ordenes-venta") !== -1 ? "#btn-new-sales-order"',
    '$target.trigger("click")',
    'contextmenu.appuDocumentRelations',
    'Mapa de relaciones',
    "'.appu-doc-relations'",
    'isEditableContextTarget(event.target)',
] as $navigationRule) {
    if (!str_contains($navigationScript, $navigationRule)) {
        throw new RuntimeException('Falta regla de navegación activa: ' . $navigationRule);
    }
}
foreach (['customers.manage', 'inventory.manage', 'employees.manage', 'users.manage', 'sales.manage', 'purchases.manage'] as $createPermission) {
    if (!str_contains($header, "app_can('" . $createPermission . "')")) {
        throw new RuntimeException('El menú Crear no valida el permiso ' . $createPermission);
    }
}
if (substr_count($header, '<button type="button" class="nav-link dropdown-toggle border-0 bg-transparent"') !== 3) {
    throw new RuntimeException('Crear, Buscar y Navegar deben usar botones sin href javascript:void(0).');
}
if (!str_contains($header, 'd-none d-sm-inline-block appu-quick-nav')) {
    throw new RuntimeException('Navegar debe estar disponible en pantallas de computadora compactas.');
}
if (preg_match('/<a\b[^>]*class="[^"]*dropdown-toggle[^"]*"[^>]*href="javascript:void\(0\)"/', $header)) {
    throw new RuntimeException('Los accesos desplegables de navegación usan enlaces con destino javascript:void(0).');
}
if (preg_match('/<a\b[^>]*class="nav-link"[^>]*href="[^"]*facturacion\/registro-nota-credito"/', $header)) {
    throw new RuntimeException('Se encontró un acceso de nota de crédito sin control dentro de la barra superior.');
}
if (!str_contains($salesOrderView, 'id="btn-new-sales-order"')) {
    throw new RuntimeException('El resumen de órdenes no contiene el control de creación esperado.');
}
$commercialFlow = file_get_contents($root . '/views/ventas/flujo-comercial.php');
$legacyFlowReport = file_get_contents($root . '/views/reportes/flujo-documental.php');
$logisticsDocuments = file_get_contents($root . '/views/logistica/documentos.php');
if ($commercialFlow === false || $legacyFlowReport === false || $logisticsDocuments === false) {
    throw new RuntimeException('No se pudieron leer las vistas de trazabilidad.');
}
if (!str_contains($legacyFlowReport, "require __DIR__.'/../ventas/flujo-comercial.php'") || !str_contains($legacyFlowReport, "'flujo-comercial'")) {
    throw new RuntimeException('La ruta anterior de flujo documental no reutiliza el mapa unificado.');
}
if (!str_contains($commercialFlow, 'id="flow-summary"') || !str_contains($commercialFlow, 'id="commercial-flow-canvas"')) {
    throw new RuntimeException('El mapa unificado debe conservar el resumen y el grafo interactivo.');
}
if (!str_contains($logisticsDocuments, 'Seguimiento de despachos')) {
    throw new RuntimeException('La vista logística conserva un nombre que puede confundirse con el mapa de relaciones.');
}

echo 'PASS document map direct navigation contract' . PHP_EOL;
