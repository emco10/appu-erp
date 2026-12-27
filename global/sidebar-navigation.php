<?php

/** Sidebar entries are keyed by the IDs used by screen controllers and quick actions. */
function app_sidebar_catalog(): array
{
    return [
        'm_inicio' => ['Inicio', 'tachometer-alt', 'home'],
        'm_gestion' => ['Gestión', 'sliders-h', [
            'm_gestion_general' => ['Configuración general', 'cog', 'gestion/index'],
            'm_almacenes' => ['Almacenes', 'warehouse', 'productos/almacenes'],
            'm_empleados' => ['Empleados', 'user-tie', 'empleados/registro-empleado'],
            'm_usuarios' => ['Usuarios y perfiles', 'user-cog', 'usuarios/registro-usuario'],
            'm_integraciones_peru' => ['Integraciones Perú', 'plug', 'gestion/integraciones-peru'],
            'm_sire' => ['Consulta SIRE', 'book', 'gestion/sire'],
            'm_management_analytics' => ['Indicadores y control', 'chart-line', [
                'm_r30_trace_report' => ['Trazabilidad documental', 'project-diagram', 'reportes/analisis?report=R30'],
                'm_r31_quality_report' => ['Calidad e integridad', 'tasks', 'reportes/analisis?report=R31'],
                'm_r33_kpi_catalog' => ['Indicadores de procesos', 'chart-line', 'reportes/analisis?report=R33'],
                'm_r34_history' => ['Historial de estados', 'history', 'reportes/analisis?report=R34'],
            ]],
        ]],
        'm_socios_negocio' => ['Socios de negocio', 'users', [
            'm_clientes' => ['Clientes', 'user', 'clientes/registro-cliente'],
            'm_proveedores' => ['Proveedores', 'people-carry', 'proveedores/registro-proveedor'],
        ]],
        'm_ventas' => ['Ventas', 'shopping-cart', [
            'm_sales_cycle' => ['Solicitudes comerciales', 'clipboard-list', 'ventas/solicitudes-comerciales'],
            'm_cotizacion' => ['Ofertas de venta', 'file-invoice-dollar', [
                'm_registro_cotizacion' => ['Registrar oferta', 'file', 'cotizacion/registro-cotizacion'],
                'm_resumen_cotizacion' => ['Consultar ofertas', 'list', 'cotizacion/resumen-cotizaciones'],
            ]],
            'm_ordenes_venta' => ['Órdenes de venta', 'clipboard-list', [
                'm_registro_orden_venta' => ['Registrar orden', 'file', 'ventas/resumen-ordenes-venta?mode=create'],
                'm_resumen_orden_venta' => ['Consultar órdenes', 'list', 'ventas/resumen-ordenes-venta'],
            ]],
            'm_logistica_guias' => ['Entregas y guías de remisión', 'truck-loading', 'logistica/guias'],
            'm_facturacion' => ['Facturas de clientes', 'file-invoice', [
                'm_registro_factura' => ['Registrar factura', 'file', 'facturacion/registro-factura'],
                'm_resumen_factura' => ['Consultar facturas', 'list', 'facturacion/resumen-facturas'],
            ]],
            'm_boleta' => ['Boletas de venta', 'receipt', [
                'm_registro_boleta' => ['Registrar boleta', 'file', 'facturacion/registro-boleta'],
                'm_resumen_boleta' => ['Consultar boletas', 'list', 'facturacion/resumen-boletas'],
            ]],
            'm_nota_credito' => ['Notas de crédito', 'file-invoice', [
                'm_registro_nota_credito' => ['Registrar nota de crédito', 'file', 'facturacion/registro-nota-credito'],
                'm_resumen_nota_credito' => ['Consultar notas de crédito', 'list', 'facturacion/resumen-notas-credito'],
            ]],
            'm_panel_sunat' => ['Panel SUNAT', 'satellite-dish', 'facturacion/panel-sunat'],
            'm_sales_analytics' => ['Análisis comercial', 'chart-bar', [
                'm_r01_sales' => ['Ventas netas por período', 'chart-bar', 'reportes/analisis?report=R01'],
                'm_r02_quotations' => ['Conversión de cotizaciones', 'chart-bar', 'reportes/analisis?report=R02'],
                'm_r03_orders' => ['Seguimiento de órdenes', 'chart-bar', 'reportes/analisis?report=R03'],
                'm_r04_cycle' => ['Tiempos del ciclo comercial', 'clock', 'reportes/analisis?report=R04'],
                'm_r05_channels' => ['Ventas por canal', 'chart-bar', 'reportes/analisis?report=R05'],
                'm_r07_credit_notes' => ['Notas de crédito y devoluciones', 'undo', 'reportes/analisis?report=R07'],
                'm_r35_demand_stock' => ['Demanda y disponibilidad', 'chart-bar', 'reportes/analisis?report=R35'],
                'm_r24_concentration' => ['Concentración ABC', 'chart-pie', 'reportes/analisis?report=R24'],
                'm_r23_activity' => ['Actividad de clientes', 'users', 'reportes/analisis?report=R23'],
                'm_sales_delivery_analytics' => ['Entregas y cumplimiento', 'truck', [
                    'm_r20_otif' => ['Cumplimiento de entregas', 'chart-bar', 'reportes/analisis?report=R20'],
                    'm_r21_deliveries' => ['Entregas parciales y saldos', 'chart-bar', 'reportes/analisis?report=R21'],
                    'm_r22_incidents' => ['Incidencias y reprocesos', 'exclamation-circle', 'reportes/analisis?report=R22'],
                ]],
            ]],
        ]],
        'm_modulo_compras' => ['Compras', 'shopping-basket', [
            'm_solicitudes_compra' => ['Solicitudes de compra', 'clipboard-check', 'compras/solicitudes'],
            'm_ordenes' => ['Órdenes de compra', 'clipboard-list', [
                'm_orden_compra' => ['Registrar orden de compra', 'file', 'ordenes/orden-de-compra'],
                'm_orden_servicio' => ['Registrar orden de servicio', 'file', 'ordenes/orden-de-servicio'],
                'm_resumen_orden' => ['Consultar órdenes', 'list', 'ordenes/resumen-ordenes'],
            ]],
            'm_entrada_mercancias' => ['Recepción de proveedor', 'truck-loading', 'compras/recepciones'],
            'm_compras' => ['Facturas de proveedor', 'file-invoice', [
                'm_compra_interna' => ['Registrar factura', 'file', 'compras/compra-interna'],
                'm_resumen_compra' => ['Consultar facturas', 'list', 'compras/resumen-compras'],
            ]],
            'm_costos_entrega' => ['Costos de entrega', 'coins', 'compras/costos-entrega'],
            'm_purchase_analytics' => ['Análisis de compras', 'chart-bar', [
                'm_r16_purchase_orders' => ['Seguimiento de órdenes de compra', 'chart-bar', 'reportes/analisis?report=R16'],
                'm_r17_purchases' => ['Compras por proveedor', 'chart-bar', 'reportes/analisis?report=R17'],
                'm_r19_cost' => ['Evolución de costos', 'coins', 'reportes/analisis?report=R19'],
            ]],
        ]],
        'm_almacen' => ['Inventario', 'boxes-stacked', [
            'm_registro_producto' => ['Maestro de artículos', 'cube', 'productos/registro-producto'],
            'm_listado_producto' => ['Listado de artículos', 'list', 'productos/listado-producto'],
            'm_entrada_inventario' => ['Entrada de inventario', 'arrow-circle-down', 'productos/entrada-inventario'],
            'm_salida_inventario' => ['Salida de inventario', 'arrow-circle-up', 'productos/salida-inventario'],
            'm_transferencias' => ['Transferencia de stock', 'exchange-alt', 'productos/transferencias'],
            'm_stock_almacen' => ['Stock por almacén y lote', 'warehouse', 'productos/stock-por-almacen'],
            'm_demand_capture' => ['Evaluar demanda', 'clipboard-list', 'productos/evaluar-demanda'],
            'm_physical_counts' => ['Conteos físicos', 'clipboard-check', 'productos/conteos-fisicos'],
            'm_historial_movimiento' => ['Auditoría de movimientos', 'history', 'productos/historial-movimiento'],
            'm_inventory_analytics' => ['Análisis de inventarios', 'chart-bar', [
                'm_r08_stock_report' => ['Disponibilidad por almacén', 'chart-bar', 'reportes/analisis?report=R08'],
                'm_kardex_report' => ['Kardex por almacén', 'history', 'reportes/analisis?report=R09'],
                'm_r10_accuracy' => ['Exactitud de conteos', 'chart-bar', 'reportes/analisis?report=R10'],
                'm_r11_demand' => ['Demanda no atendida', 'chart-bar', 'reportes/analisis?report=R11'],
                'm_r13_valuation' => ['Valorización y antigüedad', 'coins', 'reportes/analisis?report=R13'],
            ]],
        ]],
        'm_finanzas' => ['Finanzas', 'money-check-alt', [
            'm_cuentas_cobrar' => ['Cuentas por cobrar', 'hand-holding-usd', 'finanzas/cuentas-por-cobrar'],
            'm_cuentas_pagar' => ['Cuentas por pagar', 'file-invoice-dollar', 'finanzas/cuentas-por-pagar'],
            'm_cuentas_general' => ['Resumen financiero', 'chart-bar', 'finanzas/cuentas'],
            'm_finance_analytics' => ['Análisis financiero', 'chart-bar', [
                'm_r26_receivable' => ['Antigüedad de cobros', 'calendar-check', 'reportes/analisis?report=R26'],
                'm_r27_payable' => ['Antigüedad de pagos', 'calendar-alt', 'reportes/analisis?report=R27'],
            ]],
        ]],
        'm_logistica' => ['Logística', 'truck', [
            'm_incidents' => ['Registrar incidencias', 'exclamation-circle', 'logistica/incidencias'],
            'm_logistica_documentos' => ['Seguimiento de despachos', 'truck', 'logistica/documentos'],
            'm_gre' => ['Guías electrónicas (GRE)', 'file-invoice', 'logistica/gre'],
        ]],
        'm_reportes' => ['Reportes', 'chart-line', [
            'm_report_catalog' => ['Catálogo de reportes', 'chart-line', 'reportes/analisis'],
            'm_r32_executive' => ['Dashboard ejecutivo', 'chart-bar', 'reportes/analisis?report=R32'],
            'm_r36_management' => ['Informe gerencial', 'file-alt', 'reportes/analisis?report=R36'],
            'm_rpt_clientes' => ['Clientes', 'file-alt', 'reportes/clientes'],
            'm_rpt_productos' => ['Inventario y productos', 'file-alt', 'reportes/productos'],
            'm_ventas_periodo' => ['Análisis de ventas', 'chart-bar', 'reportes/ventas-periodo'],
            'm_gastos_compras' => ['Gastos de compras', 'chart-bar', 'reportes/gastos-compras'],
            'm_finanzas_reporte' => ['Reporte financiero', 'money-check-alt', 'reportes/finanzas'],
            'm_flujo_documental' => ['Mapa de relaciones', 'project-diagram', 'trazabilidad/flujo'],
        ]],
    ];
}

function app_sidebar_visible(array $catalog, string $currentRoute): array
{
    $visible = [];

    foreach ($catalog as $id => [$label, $icon, $target]) {
        if (is_array($target)) {
            $children = app_sidebar_visible($target, $currentRoute);
            if ($children === []) {
                continue;
            }
            $visible[$id] = [
                'label' => $label,
                'icon' => $icon,
                'children' => $children,
                'active' => in_array(true, array_column($children, 'active'), true),
            ];
            continue;
        }

        $route = 'views/' . explode('?', $target, 2)[0];
        $reportCode = $_GET['report'] ?? '';
        if ($id === 'm_registro_orden_venta' && !app_can('sales.manage')) continue;

        // The menu links to the report, independently of any type on the current URL.
        if ($route === 'views/reportes/analisis') {
            require_once __DIR__ . '/reporting/catalog.php';
            parse_str(parse_url($target, PHP_URL_QUERY) ?? '', $reportQuery);
            $entry = app_reporting_catalog()[$reportQuery['report'] ?? ''] ?? null;
            $permission = !$entry || app_reporting_can_view($entry) ? 'reports.view' : null;
        } else {
            $permission = $target === 'trazabilidad/flujo' ? 'reports.view' : app_view_permission($route);
        }
        if ($permission !== null && app_can($permission)) {
            $visible[$id] = ['label' => $label, 'icon' => $icon, 'target' => $target, 'active' => $currentRoute === $route && match ($id) {
                'm_registro_orden_venta' => ($_GET['mode'] ?? '') === 'create' && app_can('sales.manage'),
                'm_resumen_orden_venta' => ($_GET['mode'] ?? '') !== 'create' || !app_can('sales.manage'),
                'm_r34_history' => $reportCode === 'R34',
                'm_r23_activity' => $reportCode === 'R23',
                'm_r24_concentration' => $reportCode === 'R24',
                'm_r19_cost' => $reportCode === 'R19',
                'm_r26_receivable' => $reportCode === 'R26',
                'm_r27_payable' => $reportCode === 'R27',
                'm_r36_management' => $reportCode === 'R36',
                'm_r01_sales' => $reportCode === 'R01',
                'm_r02_quotations' => $reportCode === 'R02',
                'm_r03_orders' => $reportCode === 'R03',
                'm_r04_cycle' => $reportCode === 'R04',
                'm_r05_channels' => $reportCode === 'R05',
                'm_r07_credit_notes' => $reportCode === 'R07',
                'm_r16_purchase_orders' => $reportCode === 'R16',
                'm_r17_purchases' => $reportCode === 'R17',
                'm_r20_otif' => $reportCode === 'R20',
                'm_r21_deliveries' => $reportCode === 'R21',
                'm_r22_incidents' => $reportCode === 'R22',
                'm_r08_stock_report' => $reportCode === 'R08',
                'm_kardex_report' => $reportCode === 'R09',
                'm_r10_accuracy' => $reportCode === 'R10',
                'm_r11_demand' => $reportCode === 'R11',
                'm_r13_valuation' => $reportCode === 'R13',
                'm_r30_trace_report' => $reportCode === 'R30',
                'm_r31_quality_report' => $reportCode === 'R31',
                'm_r33_kpi_catalog' => $reportCode === 'R33',
                'm_r32_executive' => $reportCode === 'R32',
                'm_r35_demand_stock' => $reportCode === 'R35',
                'm_report_catalog' => $reportCode === '',
                default => true,
            }];
        }
    }

    return $visible;
}

function app_sidebar_current_route(string $route): string
{
    return match ($route) {
        'views/gestion' => 'views/gestion/index',
        'views/productos/mantenimiento-producto', 'views/productos/editar-producto' => 'views/productos/registro-producto',
        'views/productos/ingreso-almacen', 'views/productos/actualizar-stock' => 'views/productos/entrada-inventario',
        'views/ventas/flujo-comercial', 'views/reportes/flujo-documental' => 'views/trazabilidad/flujo',
        default => $route,
    };
}
