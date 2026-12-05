<?php

$web_root_dir = dirname(__DIR__, 2);
require_once $web_root_dir . '/global/config.php';

// Set the default timezone
// This is important for date and time functions to work correctly
date_default_timezone_set("America/Lima");

if (isset($_GET['url'])) {

    // Initialize and check session
    include $web_root_dir.'/global/session.php';
    // Todas las vistas y sus campos adicionales comparten esta conexión.
    require_once $web_root_dir . '/global/connection.php';

    // Load Web Functions
    include $web_root_dir."/modules/web_functions.php";
    $functions = new WebFunctions();

    // Web View (Content)
    $route = trim((string) $_GET['url'], '/');
    $routeParts = explode('/', $route);

    if (
        !preg_match('#^views(?:/[a-z0-9-]+){1,2}$#i', $route)
        || $routeParts[0] !== 'views'
    ) {
        http_response_code(404);
        $routeParts = ['views', 'home'];
    }

    $viewParts = array_slice($routeParts, 1);
    $page_name = end($viewParts);
    $viewPath = realpath($web_root_dir . '/views/' . implode('/', $viewParts) . '.php');
    $viewsRoot = realpath($web_root_dir . '/views') . DIRECTORY_SEPARATOR;

    if (
        $viewPath === false
        || !str_starts_with($viewPath, $viewsRoot)
        || str_starts_with($viewPath, $viewsRoot . 'template' . DIRECTORY_SEPARATOR)
    ) {
        http_response_code(404);
        $page_name = 'home';
        $viewPath = $web_root_dir . '/views/home.php';
    }

    $requiredPermission = app_view_permission($route);
    $reportDenied = false;
    if ($route === 'views/reportes/analisis' && isset($_GET['report']) && is_string($_GET['report'])) {
        require_once $web_root_dir . '/global/reporting/catalog.php';
        $requestedReport = app_reporting_catalog()[$_GET['report']] ?? null;
        $reportDenied = $requestedReport !== null && !app_reporting_can_view($requestedReport);
    }
    if (($requiredPermission !== null && !app_can($requiredPermission)) || $reportDenied) {
        http_response_code(403);
        $page_name = 'forbidden';
        $viewPath = $web_root_dir . '/views/forbidden.php';
    }

    $workspaceLayout = match ($page_name) {
        'home' => 'dashboard',
        'forbidden' => 'message',
        'registro-cliente', 'registro-proveedor', 'registro-empleado', 'registro-usuario',
        'registro-producto', 'mantenimiento-producto', 'editar-producto', 'almacenes' => 'master',
        'registro-cotizacion', 'resumen-ordenes-venta', 'registro-factura', 'registro-boleta',
        'registro-nota-credito', 'solicitudes', 'orden-de-compra', 'orden-de-servicio',
        'recepciones', 'compra-interna', 'costos-entrega', 'guias', 'actualizar-stock',
        'entrada-inventario', 'ingreso-almacen', 'salida-inventario', 'transferencias' => 'document',
        'index', 'integraciones-peru' => 'settings',
        'cuentas-por-cobrar', 'cuentas-por-pagar', 'cuentas', 'gre', 'sire', 'panel-sunat' => 'operations',
        default => 'query',
    };

    include $web_root_dir . '/views/template/header.php';
    include $web_root_dir . '/views/template/sidebar.php';

    $page_script = $page_name;
    include $viewPath;

    ?>
    <div id="appu-startup-panel" class="content-wrapper">
        <div class="appu-startup-message">
            <p id="appu-startup-status" role="status">Cargando pantalla…</p>
            <button id="appu-startup-retry" type="button" class="btn btn-sm btn-light" hidden>Recargar</button>
            <noscript><p>Activa JavaScript para abrir esta pantalla.</p></noscript>
        </div>
    </div>
    <?php
    // Web Footer
    include $web_root_dir."/views/template/footer.php";

    echo '<script src="' . e($functions->direct_sistema()) . '/js/workspace-startup.js?v='
        . rawurlencode(substr(hash_file('sha256', $web_root_dir . '/js/workspace-startup.js'), 0, 12)) . '"></script>';

    // AJAX Directory Path
    $script_name = isset($page_script) && preg_match('/^[a-z0-9-]+$/i', (string) $page_script) ? (string) $page_script : $page_name;
    // AJAX Directory Relative Path
    $ajax_dir_rel_path = $functions->directorio_carpetas()."/ajax/".$script_name.".js";

    // Check if an AJAX file for requested view exists 
    if (file_exists($ajax_dir_rel_path)) {
        $assetVersion = SCRIPT_VER . '-' . substr(hash_file('sha256', $ajax_dir_rel_path), 0, 12);
        $ajax_dir_path = $functions->direct_sistema() . '/ajax/' . $script_name . '.js?v=' . rawurlencode($assetVersion);
        echo '<script data-appu-page-script src="' . htmlspecialchars($ajax_dir_path, ENT_QUOTES, 'UTF-8') . '"></script>';
    }

    echo '</body></html>';
} else {
    // Show login page
    include $web_root_dir . "/views/login.php";
}

?>
