<?php

require_once __DIR__ . '/../../modules/inventory/stock.php';
require_once __DIR__ . '/quality-rules.php';
require_once __DIR__ . '/quality-tracking.php';

function app_reporting_movement_types(): array
{
    return [
        STOCK_MOVEMENT_ENTRY => 'Entrada', STOCK_MOVEMENT_ADJUSTMENT => 'Ajuste',
        STOCK_MOVEMENT_SALE => 'Salida comercial', STOCK_MOVEMENT_CUSTOMER_RETURN => 'Devolución de cliente',
        STOCK_MOVEMENT_DOCUMENT_REVERSAL => 'Reversión', STOCK_MOVEMENT_TRANSFER_OUT => 'Traslado de salida',
        STOCK_MOVEMENT_TRANSFER_IN => 'Traslado de entrada', STOCK_MOVEMENT_COST_ADJUSTMENT => 'Ajuste de costo',
        STOCK_MOVEMENT_ISSUE => 'Salida de inventario',
    ];
}

function app_reporting_catalog(): array
{
    return [
        'R33' => [
            'title'=>'Catálogo de indicadores de procesos', 'group'=>'Gestión y auditoría', 'permission'=>'reports.view',
            'purpose'=>'Consulta fichas preliminares y series disponibles de indicadores de tus dominios autorizados.',
            'source'=>'Registro metodológico versionado de indicadores',
            'definition'=>'Fichas metodológicas y series observadas disponibles; no contiene metas aprobadas.', 'version'=>'0.6',
            'filters'=>[
                'metric'=>['type'=>'select','label'=>'Vista','empty'=>'Fichas metodológicas','options'=>[
                    'KPI-I01'=>'Serie: exactitud de conteo','KPI-I02'=>'Serie: demanda con faltante','KPI-V02'=>'Serie: conversión de cotizaciones',
                    'KPI-L02'=>'Serie: resolución de incidencias','KPI-G01'=>'Serie: trazabilidad documental','KPI-G02'=>'Serie: calidad por regla'],
                    'option_permissions'=>['KPI-I01'=>'inventory.view','KPI-I02'=>'inventory.view','KPI-V02'=>'sales.view','KPI-L02'=>'logistics.view','KPI-G01'=>'reports.audit.view','KPI-G02'=>'reports.audit.view'],
                    'option_all_permissions'=>['KPI-L02'=>['reports.audit.view']],
                    'option_any_permissions'=>['KPI-G01'=>['sales.view','purchases.view','logistics.view','finance.view']]],
                'date_from'=>['type'=>'date','label'=>'Serie desde','offset'=>'-89 days'],
                'date_to'=>['type'=>'date','label'=>'Serie hasta','offset'=>'today'],
                'series_maturity'=>['type'=>'select','label'=>'Ventana de cotización','empty'=>'30 días','options'=>['7'=>'7 días','60'=>'60 días','90'=>'90 días'],
                    'permission'=>'sales.view'],
                'series_rule'=>['type'=>'select','label'=>'Regla de calidad','empty'=>'Selecciona una regla',
                    'permission'=>'reports.audit.view',
                    'options'=>array_map(static fn(array $rule): string=>$rule['label'],app_reporting_quality_rules()),
                    'option_permissions'=>array_map(static fn(array $rule): string=>$rule['permission'],app_reporting_quality_rules()),
                    'option_all_permissions'=>array_map('app_reporting_quality_scope_permissions',array_combine(array_keys(app_reporting_quality_rules()),array_keys(app_reporting_quality_rules())))],
                'q'=>['type'=>'text','label'=>'Indicador u objetivo'],
                'domain'=>['type'=>'select','label'=>'Dimensión','empty'=>'Todas','options'=>[
                    'Ventas'=>'Ventas','Inventario'=>'Inventario','Logística'=>'Logística','Compras'=>'Compras','Gestión'=>'Gestión']],
                'versions'=>['type'=>'select','label'=>'Versiones','empty'=>'Última versión', 'options'=>['all'=>'Todas las versiones']],
            ],
            'sorts'=>['indicator'=>'Indicador'], 'table_title'=>'Fichas metodológicas',
        ],
        'R01' => [
            'title'=>'Ventas netas y facturación por período','group'=>'Ventas','permission'=>'sales.view',
            'purpose'=>'Consulta bases netas conciliadas de comprobantes y notas de crédito por moneda.',
            'source'=>'Facturas, boletas, notas de crédito, líneas y estado SUNAT registrado',
            'definition'=>'Base ERP conciliada sin IGV de comprobantes elegibles menos notas de crédito elegibles, por moneda original.',
            'version'=>'0.1',
            'filters'=>[
                'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
                'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'document_type'=>['type'=>'select','label'=>'Documento','empty'=>'Todos',
                    'options'=>['invoice'=>'Facturas','receipt'=>'Boletas','credit_note'=>'Notas de crédito']],
                'currency'=>['type'=>'select','label'=>'Moneda original','empty'=>'Todas',
                    'options'=>['PEN'=>'PEN','USD'=>'USD','EUR'=>'EUR']],
                'q'=>['type'=>'text','label'=>'Documento o cliente'],
                'seller_id'=>['type'=>'id','label'=>'Vendedor (ID)'],
                'customer_id'=>['type'=>'id','label'=>'Cliente (ID)'],
            ],
            'sorts'=>['newest'=>'Emisión reciente','oldest'=>'Emisión antigua'],
            'table_title'=>'Comprobantes y cobertura',
        ],
        'R02' => [
            'title' => 'Cotizaciones y conversión', 'group' => 'Ventas', 'permission' => 'sales.view',
            'purpose' => 'Consulta conversiones verificables de cotizaciones por cohorte.',
            'source' => 'Cotizaciones, órdenes, comprobantes y relaciones documentales',
            'definition' => 'Cotizaciones vigentes con conversión vigente registrada dentro de la ventana / cotizaciones vigentes de la cohorte madura sin evidencia inconsistente detectada.',
            'version' => '0.2',
            'filters' => [
                'date_from' => ['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
                'date_to' => ['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'maturity' => ['type'=>'select','label'=>'Ventana desde la emisión','empty'=>'30 días',
                    'options'=>['7'=>'7 días','60'=>'60 días','90'=>'90 días']],
                'grain' => ['type'=>'select','label'=>'Nivel de detalle','empty'=>'Cotizaciones',
                    'options'=>['line'=>'Líneas de cotización']],
                'q' => ['type'=>'text','label'=>'Cotización o cliente'],
                'seller_id' => ['type'=>'id','label'=>'Vendedor (ID)'],
                'cohort_state' => ['type'=>'select','label'=>'Clasificación','empty'=>'Todas', 'options'=>[
                    'eligible'=>'Elegibles para la tasa','converted'=>'Convertidas en ventana',
                    'not_converted'=>'Sin conversión vigente en ventana','inconsistent'=>'Evidencia inconsistente',
                    'immature'=>'Cohorte inmadura','cancelled'=>'Anulada o cancelada','unknown'=>'Estado desconocido']],
            ],
            'sorts' => ['newest'=>'Emisión reciente','oldest'=>'Emisión antigua'],
            'table_title' => 'Cotizaciones por cohorte',
        ],
        'R03' => [
            'title'=>'Seguimiento de órdenes de venta', 'group'=>'Ventas', 'permission'=>'sales.view',
            'purpose'=>'Consulta cantidades por línea y evidencia de salida física para órdenes de venta.',
            'source'=>'Órdenes, aplicaciones documentales y movimientos de almacén',
            'definition'=>'Pendiente verificable = cantidad solicitada menos salidas físicas trazables y vigentes.',
            'version'=>'0.1',
            'filters'=>[
                'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
                'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'q'=>['type'=>'text','label'=>'Orden o cliente'],
                'warehouse_id'=>['type'=>'warehouse','label'=>'Almacén','empty'=>'Todos'],
                'order_id'=>['type'=>'id','label'=>'Orden (ID)'],
                'fulfillment'=>['type'=>'select','label'=>'Cumplimiento','empty'=>'Todos', 'options'=>[
                    'open'=>'Abiertas verificables','unstarted'=>'Sin salida verificable','partial'=>'Parciales verificables','complete'=>'Completas verificables',
                    'overdue'=>'Vencidas: compromiso actual','uncertain'=>'Sin evidencia suficiente','cancelled'=>'Anuladas']],
            ],
            'sorts'=>['newest'=>'Emisión reciente','oldest'=>'Emisión antigua'],
            'table_title'=>'Líneas de órdenes de venta',
        ],
        'R20' => [
            'title'=>'Cumplimiento de entregas y OTIF', 'group'=>'Ventas', 'permission'=>'sales.view',
            'additional_permissions'=>['logistics.view'],
            'purpose'=>'Consulta la cobertura del compromiso original y la evidencia disponible por orden.',
            'source'=>'Órdenes, historial de compromiso, aplicaciones y movimientos de almacén',
            'definition'=>'OTIF requiere compromiso original y recepción del cliente por línea; no se calcula sin evidencia verificable.',
            'version'=>'0.1',
            'filters'=>[
                'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
                'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'q'=>['type'=>'text','label'=>'Orden o cliente'],
                'warehouse_id'=>['type'=>'warehouse','label'=>'Almacén','empty'=>'Todos'],
                'order_id'=>['type'=>'id','label'=>'Orden (ID)'],
                'fulfillment'=>['type'=>'select','label'=>'Salida física','empty'=>'Todas','options'=>[
                    'open'=>'Abiertas verificables','unstarted'=>'Sin salida verificable','partial'=>'Parciales verificables',
                    'complete'=>'Completas verificables','overdue'=>'Vencidas: compromiso actual',
                    'uncertain'=>'Sin evidencia suficiente','cancelled'=>'Anuladas']],
                'commitment_coverage'=>['type'=>'select','label'=>'Compromiso original','empty'=>'Todos',
                    'options'=>['known'=>'Con captura concordante','unknown'=>'Sin captura concordante']],
            ],
            'sorts'=>['newest'=>'Emisión reciente','oldest'=>'Emisión antigua'],
            'table_title'=>'Órdenes y cobertura de cumplimiento',
        ],
        'R21' => [
            'title'=>'Entregas parciales y saldos por atender', 'group'=>'Ventas', 'permission'=>'sales.view',
            'additional_permissions'=>['logistics.view'],
            'purpose'=>'Consulta el saldo por línea de orden y sus aplicaciones de salida relacionadas.',
            'source'=>'Órdenes, aplicaciones documentales, guías y movimientos de almacén',
            'definition'=>'Saldo verificable = cantidad solicitada menos salidas físicas trazables vigentes; las aplicaciones se muestran como referencias, no como prueba de recepción.',
            'version'=>'0.5',
            'filters'=>[
                'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
                'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'q'=>['type'=>'text','label'=>'Orden o cliente'],
                'grain'=>['type'=>'select','label'=>'Nivel de detalle','empty'=>'Saldo por línea',
                    'options'=>['application'=>'Aplicaciones de salida']],
                'breakdown'=>['type'=>'select','label'=>'Análisis','empty'=>'Cliente',
                    'options'=>['channel'=>'Canal','delay'=>'Atrasos actuales']],
                'delay_bucket'=>['type'=>'select','label'=>'Días de atraso actual','empty'=>'Todos',
                    'options'=>['1_7'=>'1 a 7 días','8_30'=>'8 a 30 días','31_plus'=>'31 días o más']],
                'channel_presence'=>['type'=>'select','label'=>'Canal asignado','empty'=>'Todos',
                    'options'=>['assigned'=>'Con canal','unassigned'=>'Sin canal']],
                'channel'=>['type'=>'text','label'=>'Código de canal'],
                'warehouse_id'=>['type'=>'warehouse','label'=>'Almacén','empty'=>'Todos'],
                'order_id'=>['type'=>'id','label'=>'Orden (ID)'],
                'customer_id'=>['type'=>'id','label'=>'Cliente (ID)'],
                'product_id'=>['type'=>'id','label'=>'Artículo (ID)'],
                'fulfillment'=>['type'=>'select','label'=>'Cumplimiento','empty'=>'Todos', 'options'=>[
                    'open'=>'Abiertas verificables','unstarted'=>'Sin salida verificable','partial'=>'Parciales verificables','complete'=>'Completas verificables',
                    'overdue'=>'Vencidas: compromiso actual','uncertain'=>'Sin evidencia suficiente','cancelled'=>'Anuladas']],
            ],
            'sorts'=>['newest'=>'Emisión reciente','oldest'=>'Emisión antigua'],
            'table_title'=>'Saldos y referencias de entregas',
        ],
        'R22' => [
            'title'=>'Incidencias y reprocesos', 'group'=>'Ventas', 'permission'=>'logistics.view',
            'additional_permissions'=>['reports.audit.view'],
            'purpose'=>'Consulta incidencias registradas, estados y tiempos de resolución disponibles.',
            'source'=>'Incidencias de proceso registradas, con referencias autorizadas',
            'definition'=>'Conteos por ocurrencia declarada; mediana y percentil 90 de horas corridas hasta la resolución actual, con cobertura.',
            'version'=>'0.7',
            'filters'=>[
                'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
                'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'status'=>['type'=>'select','label'=>'Estado','empty'=>'Todos','options'=>['OPEN'=>'Abierta','IN_PROGRESS'=>'En curso','RESOLVED'=>'Resuelta','CANCELLED'=>'Anulada']],
                'resolution_coverage'=>['type'=>'select','label'=>'Duración de resolución','empty'=>'Todas','options'=>['valid'=>'Fecha válida','invalid'=>'Fecha inválida o ausente']],
                'cost_coverage'=>['type'=>'select','label'=>'Costo de reproceso','empty'=>'Todos','permission'=>'reports.cost.view','options'=>['measured'=>'Medido','unmeasured'=>'Sin medición válida']],
                'cost_currency'=>['type'=>'select','label'=>'Moneda de costo','empty'=>'Todas','permission'=>'reports.cost.view','options'=>['PEN'=>'PEN','USD'=>'USD','EUR'=>'EUR']],
                'process_code'=>['type'=>'select','label'=>'Proceso','empty'=>'Todos','options'=>['LOGISTICA'=>'Logística','VENTAS'=>'Ventas']],
                'stage_code'=>['type'=>'select','label'=>'Etapa','empty'=>'Todas','options'=>['SOLICITUD'=>'Solicitud','COTIZACION'=>'Cotización','ORDEN'=>'Orden','PREPARACION'=>'Preparación','DESPACHO'=>'Despacho','TRANSPORTE'=>'Transporte','ENTREGA'=>'Entrega','OTRA'=>'Otra']],
                'type_code'=>['type'=>'select','label'=>'Tipo','empty'=>'Todos','options'=>['RETRASO'=>'Retraso','DANO'=>'Daño','FALTANTE'=>'Faltante','DOCUMENTACION'=>'Documentación','INFORMACION'=>'Información','OTRA'=>'Otra']],
            ],
            'sorts'=>['newest'=>'Más recientes','oldest'=>'Más antiguas'],
            'table_title'=>'Incidencias registradas',
        ],
        'R08' => [
            'title' => 'Disponibilidad por almacén',
            'group' => 'Inventario',
            'permission' => 'inventory.view',
            'purpose' => 'Consulta el saldo físico, reservado y disponible por artículo y almacén.',
            'source' => 'Existencias por almacén y maestro de artículos',
            'definition' => 'Disponible = físico − reservado. El corte corresponde a la consulta actual.',
            'version' => '1.0',
            'filters' => [
                'warehouse_id' => ['type' => 'warehouse', 'label' => 'Almacén', 'empty' => 'Todos'],
                'q' => ['type' => 'text', 'label' => 'SKU, nombre o marca'],
                'position' => ['type' => 'select', 'label' => 'Posiciones', 'empty' => 'Todas',
                    'options' => ['active' => 'Artículos activos', 'out_of_stock' => 'Sin stock', 'reserved' => 'Con reserva']],
                'product_id' => ['type' => 'id'],
            ],
            'sorts' => ['article' => 'Artículo', 'available' => 'Menor disponibilidad'],
            'table_title' => 'Existencias',
        ],
        'R09' => [
            'title' => 'Kardex por almacén',
            'group' => 'Inventario',
            'permission' => 'inventory.view',
            'purpose' => 'Consulta movimientos, saldo inicial y saldo acumulado por artículo y almacén.',
            'source' => 'Movimientos y existencias por almacén',
            'definition' => 'Saldo inicial más movimientos en orden de registro. La cobertura se verifica contra el saldo vigente.',
            'version' => '1.0',
            'filters' => [
                'date_from' => ['type' => 'date', 'label' => 'Desde', 'offset' => '-29 days'],
                'date_to' => ['type' => 'date', 'label' => 'Hasta', 'offset' => 'today'],
                'warehouse_id' => ['type' => 'warehouse', 'label' => 'Almacén', 'empty' => 'Todos'],
                'q' => ['type' => 'text', 'label' => 'SKU, nombre o marca'],
                'movement_type' => ['type' => 'select', 'label' => 'Tipo de movimiento', 'empty' => 'Todos',
                    'options' => app_reporting_movement_types()],
                'document' => ['type' => 'text', 'label' => 'Referencia documental'],
                'user_id' => ['type' => 'id', 'label' => 'Usuario (ID)', 'permission' => 'reports.audit.view'],
                'product_id' => ['type' => 'id'],
            ],
            'sorts' => ['oldest' => 'Antiguos primero', 'newest' => 'Recientes primero'],
            'table_title' => 'Movimientos de inventario',
        ],
        'R10' => [
            'title' => 'Exactitud de conteos físicos',
            'group' => 'Inventario',
            'permission' => 'inventory.view',
            'purpose' => 'Compara cantidades contadas con la existencia al corte de cada sesión cerrada.',
            'source' => 'Sesiones y líneas de conteo físico',
            'definition' => 'Coincidencia cuando la diferencia absoluta no excede la tolerancia del conteo.',
            'version' => '1.0',
            'capture_path' => 'productos/conteos-fisicos',
            'filters' => [
                'date_from' => ['type'=>'date','label'=>'Desde','offset'=>'-29 days'],
                'date_to' => ['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'warehouse_id' => ['type'=>'warehouse','label'=>'Almacén','empty'=>'Todos'],
                'count_id' => ['type'=>'id','label'=>'ID de conteo'],
            ],
            'sorts' => ['newest'=>'Corte reciente','largest'=>'Mayor diferencia absoluta'],
            'table_title' => 'Detalle de conteos cerrados',
        ],
        'R11' => [
            'title'=>'Demanda no atendida',
            'group'=>'Inventario',
            'permission'=>'inventory.view',
            'purpose'=>'Consulta demanda evaluada y faltantes observados.',
            'source'=>'Observaciones de demanda registradas',
            'definition'=>'Faltante = máximo entre cero y cantidad solicitada menos disponibilidad observada.',
            'version'=>'1.0',
            'filters'=>[
                'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-29 days'],
                'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today'],
                'warehouse_id'=>['type'=>'warehouse','label'=>'Almacén','empty'=>'Todos'],
                'q'=>['type'=>'text','label'=>'SKU, nombre o marca'],
            ],
            'sorts'=>['newest'=>'Recientes primero','oldest'=>'Antiguos primero'],
            'table_title'=>'Demanda evaluada',
        ],
        'R30' => [
            'title' => 'Trazabilidad documental',
            'group' => 'Gestión y auditoría',
            'permission' => 'reports.view',
            'purpose' => 'Sigue relaciones y aplicaciones desde el documento de origen hasta el destino.',
            'source' => 'Relaciones, aplicaciones por línea y movimientos vinculados',
            'definition' => 'La verificación compara extremos autorizados, líneas, etapa y cantidades.',
            'version' => '1.0',
            'filters' => [
                'date_from' => ['type' => 'date', 'label' => 'Desde', 'offset' => '-29 days'],
                'date_to' => ['type' => 'date', 'label' => 'Hasta', 'offset' => 'today'],
                'grain' => ['type' => 'select', 'label' => 'Nivel', 'empty' => 'Relaciones de cabecera',
                    'options' => ['line' => 'Aplicaciones por línea']],
                'q' => ['type' => 'text', 'label' => 'Número o etapa'],
                'document_id' => ['type' => 'id', 'label' => 'ID de documento'],
            ],
            'sorts' => ['newest' => 'Recientes primero', 'oldest' => 'Antiguos primero'],
            'table_title' => 'Relaciones y aplicaciones',
        ],
        'R31' => [
            'title' => 'Calidad e integridad',
            'group' => 'Gestión y auditoría',
            'permission' => 'reports.audit.view',
            'purpose' => 'Revisa excepciones actuales y su evidencia por regla.',
            'source' => 'Maestros, inventario, comprobantes y aplicaciones documentales',
            'definition' => 'Conformidad por regla = (evaluados − excepciones) / evaluados.',
            'version' => APPU_REPORTING_QUALITY_VERSION,
            'filters' => [
                'rule' => ['type' => 'select', 'label' => 'Regla en detalle', 'empty' => 'Primera regla disponible',
                    'options' => array_map(static fn (array $rule): string => $rule['label'], app_reporting_quality_rules()),
                    'option_permissions' => array_map(static fn (array $rule): string => $rule['permission'], app_reporting_quality_rules())],
            ],
            'sorts' => ['lowest' => 'ID ascendente', 'highest' => 'ID descendente'],
            'table_title' => 'Excepciones detectadas',
        ],
    ];
}

function app_reporting_can_view(array $report): bool
{
    if (!app_can('reports.view') || !app_can($report['permission'])) return false;
    foreach ($report['additional_permissions'] ?? [] as $permission) {
        if (!app_can($permission)) return false;
    }
    return true;
}

function app_reporting_default_date(string $offset): string
{
    return (new DateTimeImmutable('today', new DateTimeZone('America/Lima')))->modify($offset)->format('Y-m-d');
}
