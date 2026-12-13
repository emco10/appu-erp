<?php
require_once dirname(__DIR__).'/global/home-dashboard.php';

$homeAllowed=app_can('reports.view') && app_can('dashboard.view');
$cutoff=new DateTimeImmutable('now',new DateTimeZone('America/Lima'));
$base=$functions->direct_paginas();
$failed=false;
try {
    $home=app_home_dashboard($pdo,$cutoff->setTime(0,0));
} catch (Throwable $exception) {
    error_log('Home dashboard unavailable: '.$exception->getCode());
    $home=[];
    $failed=true;
}
$money=static function(array $amounts): string {
    $values=[];
    foreach ($amounts as $currency=>$amount) {
        $unit=match($currency) { 'PEN'=>'S/', 'USD'=>'US$', ''=>'Sin moneda', default=>$currency };
        $values[]=$unit.' '.number_format((float)$amount,2,'.',',');
    }
    return implode(' · ',$values) ?: 'S/ 0.00';
};
$card=static function($value,string $label,string $icon,string $path='',string $action='',string $id='') use ($base): void {
    ?>
    <div class="col-lg-3 col-6 d-flex">
        <div class="small-box bg-primary w-100 d-flex flex-column">
            <div class="inner flex-grow-1">
                <h3<?= $id!==''?' id="'.e($id).'"':'' ?>><?= e(is_string($value)?$value:number_format($value)) ?></h3>
                <p><?= e($label) ?></p>
            </div>
            <div class="icon" aria-hidden="true"><i class="fas fa-<?= e($icon) ?>"></i></div>
            <?php if ($path!==''): ?>
                <a href="<?= e($base.$path) ?>" class="small-box-footer"><?= e($action) ?> <i class="fas fa-arrow-circle-right" aria-hidden="true"></i></a>
            <?php endif ?>
        </div>
    </div>
    <?php
};
$inv=$home['inventory_counts']??null;
$finance=$home['finance']??null;
$buy=$home['purchases_counts']??null;
$sales=$home['sales']??null;
$orders=$home['sales_counts']??null;
$logistics=$home['logistics_counts']??null;
?>
<div class="content-wrapper appu-home">
    <div class="content-header">
        <div class="container-fluid d-flex align-items-center justify-content-between flex-wrap">
            <h1 class="mr-2 text-dark"><?= $homeAllowed?'Dashboard ejecutivo':'Inicio' ?></h1>
            <?php if ($homeAllowed): ?>
                <a id="appu-report" data-report="R32" class="btn btn-sm btn-outline-primary" href="<?= e($base) ?>reportes/analisis?report=R32">
                    <i class="fas fa-chart-bar mr-1" aria-hidden="true"></i> Ver análisis detallado
                </a>
            <?php endif ?>
        </div>
    </div>
    <section class="content">
        <div class="container-fluid">
            <div class="card card-primary card-outline appu-welcome-card">
                <div class="card-header d-flex flex-wrap align-items-center">
                    <h5 class="m-1 appu-welcome-title"><i class="far fa-hand-spock" aria-hidden="true"></i>
                        ¡Bienvenido(a)! <strong><?= e($_SESSION['loggedInUser']['EMPLOYEE_NAME']??'') ?></strong></h5>
                    <?php if ($home): ?>
                        <span id="appu-report-source" class="ml-auto text-muted">Corte al <?= e($cutoff->format('d/m/Y · H:i')) ?> (Lima)</span>
                    <?php endif ?>
                </div>
            </div>
            <?php if (!$home): ?>
                <p class="text-muted" role="status"><?= $failed?'No se pudieron cargar los indicadores. Vuelve a intentarlo más tarde.':'Tu perfil no tiene indicadores disponibles.' ?></p>
            <?php endif ?>

            <div class="row dashboard-kpis">
                <?php
                if ($inv) $card($inv['expiring_lots'],'Lotes por vencer en 30 días','hourglass-half','productos/stock-por-almacen?state=expiring&expiring_days=30','Ver lotes');
                if ($finance) {
                    $card($money($finance['receivableBalances']),'Saldo por cobrar','hand-holding-usd','finanzas/cuentas-por-cobrar','Ver CxC');
                    $card($money($finance['payableBalances']),'Saldo por pagar','file-invoice-dollar','finanzas/cuentas-por-pagar','Ver CxP');
                }
                if ($buy) $card($buy['pending_purchase_requests'],'Solicitudes de compra abiertas','clipboard-check','compras/solicitudes','Ver solicitudes');
                ?>
            </div>
            <?php if ($finance): ?>
                <div class="card card-outline card-warning appu-due-alerts">
                    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between">
                        <strong class="mr-3"><i class="fas fa-exclamation-triangle mr-2" aria-hidden="true"></i>Alertas de vencimiento</strong>
                        <a class="text-dark mr-3" href="<?= e($base) ?>finanzas/cuentas-por-cobrar"><strong><?= number_format($finance['overdueReceivable']) ?></strong> por cobrar vencidas</a>
                        <a class="text-dark" href="<?= e($base) ?>finanzas/cuentas-por-pagar"><strong><?= number_format($finance['overduePayable']) ?></strong> por pagar vencidas</a>
                    </div>
                </div>
            <?php endif ?>

            <?php if ($sales): ?>
                <div class="row dashboard-kpis">
                    <?php
                    $card($money($sales['currentSales']),'Ventas netas del mes','chart-line','','','dashboard-net-sales');
                    $card(array_sum($sales['currentDocuments']),'Facturas y boletas emitidas','file-invoice','','','dashboard-sales-documents');
                    $card($sales['currentCreditNotes'],'Notas de crédito del mes','undo-alt','','','dashboard-credit-notes');
                    $card($sales['ticket']?$money($sales['ticket']):'—','Ticket promedio del mes','receipt');
                    ?>
                </div>
            <?php endif ?>

            <div class="row dashboard-kpis">
                <?php
                if ($orders) {
                    $card($orders['pending_orders'],'Órdenes de venta pendientes','clipboard-list','ventas/resumen-ordenes-venta','Ver órdenes');
                    $card($orders['open_quotations'],'Cotizaciones abiertas','file-signature','cotizacion/resumen-cotizaciones','Ver cotizaciones');
                }
                if ($buy) $card($buy['pending_purchases'],'Compras por gestionar','shopping-cart','compras/resumen-compras','Ver compras');
                if ($logistics) $card($logistics['guides_transit'],'Guías en tránsito','truck','logistica/guias','Ver guías');
                if ($inv) {
                    $card($inv['low_stock'],'Artículos con stock bajo','exclamation-triangle','productos/listado-producto','Ver inventario');
                    $card($inv['active_warehouses'],'Almacenes activos','warehouse','productos/stock-por-almacen','Ver stock por almacén');
                    $card($inv['monthly_transfers'],'Transferencias del mes','exchange-alt','productos/transferencias','Ver transferencias');
                    $card($inv['empty_positions'],'Posiciones sin stock','boxes','reportes/analisis?report=R08&linked=1&position=out_of_stock','Ver posiciones');
                }
                ?>
            </div>

            <?php if ($sales): ?>
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="fas fa-chart-bar mr-1" aria-hidden="true"></i> Ventas netas de los últimos 6 meses</h2>
                        <a class="float-right" href="<?= e($base) ?>reportes/ventas-periodo">Ver ventas por período</a>
                    </div>
                    <div class="card-body">
                        <?php if (!$sales['hasSales']): ?>
                            <p class="text-muted mb-0">Aún no hay ventas registradas en estos meses.</p>
                        <?php else: ?>
                            <?php foreach ($sales['currencies'] as $currency): ?>
                                <?php foreach ($sales['months'] as $month):
                                    $amount=$month['sales'][$currency]??0;
                                    $max=$sales['scale'][$currency]??0;
                                    $width=$max>0?round(abs($amount)/$max*100,2):0;
                                ?>
                                    <div class="dashboard-sales-row">
                                        <div class="dashboard-sales-label"><?= e($month['label']) ?></div>
                                        <div class="progress dashboard-sales-progress" aria-hidden="true">
                                            <div class="progress-bar <?= $amount<0?'bg-danger':'bg-info' ?>" style="width: <?= $width ?>%"></div>
                                        </div>
                                        <div class="dashboard-sales-amount"><?= e($money([$currency=>$amount])) ?></div>
                                    </div>
                                <?php endforeach ?>
                            <?php endforeach ?>
                        <?php endif ?>
                    </div>
                    <div class="card-footer text-muted">Importes por moneda con impuestos, descontando notas de crédito. Se excluyen anulaciones y anticipos.</div>
                </div>
            <?php endif ?>
        </div>
    </section>
</div>
