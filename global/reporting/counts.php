<?php

require_once __DIR__ . '/../inventory-count.php';

function app_reporting_inventory_count(PDO $pdo, array $filters, bool $export, bool $costAllowed, bool $metricsOnly = false): array
{
    $columns = [];
    foreach (['count_id'=>'Conteo','warehouse'=>'Almacén','cutoff_at'=>'Corte','product_code'=>'SKU','lot_number'=>'Lote','unit'=>'Unidad',
        'snapshot_qty'=>'Existencia al corte','counted_qty'=>'Contado','difference'=>'Diferencia','tolerance_qty'=>'Tolerancia',
        'outcome'=>'Resultado','counted_by'=>'Contado por (ID)','counted_at'=>'Fecha de captura','count_note'=>'Observación'] as $key=>$label) {
        $columns[] = ['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['snapshot_qty','counted_qty','difference','tolerance_qty'],true)];
    }
    if ($costAllowed) {
        $columns[] = ['key'=>'difference_value','label'=>'Diferencia valorizada','numeric'=>true];
        $columns[] = ['key'=>'currency','label'=>'Moneda'];
    }
    $warnings = [
        'Solo cuentan las sesiones cerradas. La exactitud usa las líneas contadas; la completitud usa todas las líneas del alcance.',
        'El valor corresponde al costo promedio al corte y se muestra cuando está disponible. Los artículos con serie se miden por cantidad si no existe padrón de series.',
    ];
    $result = [
        'meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[],'warnings'=>$warnings,
    ];
    if (!app_inventory_count_available($pdo)) {
        $result['warnings'][] = 'Aún no existe la captura de conteos físicos en este entorno.';
        return $result;
    }
    $scope = " FROM tbl_inventory_count c JOIN tbl_inventory_count_line l ON l.count_id=c.id
        JOIN tbl_warehouse w ON w.id=c.warehouse_id WHERE c.status='CLOSED'
        AND c.cutoff_at>=? AND c.cutoff_at<DATE_ADD(?,INTERVAL 1 DAY)";
    $params = [$filters['date_from'],$filters['date_to']];
    foreach (['warehouse_id'=>'c.warehouse_id','count_id'=>'c.id'] as $key=>$column) {
        if ($filters[$key]) {
            $scope .= ' AND '.$column.'=?';
            $params[] = $filters[$key];
        }
    }
    $difference = 'l.counted_qty-l.snapshot_qty';
    $match = "ABS({$difference})<=c.tolerance_qty";
    $summary = $pdo->prepare("SELECT COUNT(*) AS total,COUNT(l.counted_qty) AS captured,
        COUNT(CASE WHEN {$match} THEN 1 END) AS matched" . $scope);
    $summary->execute($params);
    $stats = $summary->fetch();
    [$total,$captured,$matched] = array_map('intval',array_values($stats));
    $kpis = [
        ['label'=>'Exactitud', 'value'=>$captured ? round(100*$matched/$captured,2) : null,'unit'=>'%',
            'numerator'=>$matched,'denominator'=>$captured],
        ['label'=>'Completitud', 'value'=>$total ? round(100*$captured/$total,2) : null,'unit'=>'%',
            'numerator'=>$captured,'denominator'=>$total],
    ];
    $state = !$total ? 'NO_DATA' : (!$captured ? 'NOT_COMPUTABLE' : ($captured<$total ? 'PARTIAL_COVERAGE' : 'READY'));
    if ($metricsOnly) {
        $result['meta']['state']=$state;
        $result['meta']['source_available']=true;
        $result['kpis']=[$kpis[0]];
        return $result;
    }
    [$page,$size] = app_reporting_page($filters,$total,$export);
    $value = $costAllowed ? ", CASE WHEN c.currency IS NOT NULL THEN ROUND(({$difference})*l.snapshot_unit_cost,4) END AS difference_value,c.currency" : '';
    $order = $filters['sort'] === 'largest' ? "ABS({$difference}) DESC,c.id DESC,l.id" : 'c.cutoff_at DESC,c.id DESC,l.id';
    $query = $pdo->prepare("SELECT c.id AS count_id,w.name AS warehouse,c.cutoff_at,l.product_code,l.lot_number,l.unit,
        l.snapshot_qty,l.counted_qty,({$difference}) AS difference,c.tolerance_qty,l.counted_by,l.counted_at,l.count_note,
        CASE WHEN l.counted_qty IS NULL THEN 'Pendiente' WHEN {$match} THEN 'Coincide' ELSE 'Diferencia' END AS outcome{$value}"
        . $scope . " ORDER BY {$order} LIMIT {$size} OFFSET " . (($page-1)*$size));
    $query->execute($params);
    $rows = $query->fetchAll();
    foreach ($rows as &$row) {
        $row['count_id_path']='/views/productos/conteos-fisicos?id='.(int)$row['count_id'];
    }
    unset($row);

    $groups = $pdo->prepare("SELECT l.unit,SUM(ABS({$difference})) AS absolute_difference,COUNT(l.counted_qty) AS captured"
        . $scope . ' GROUP BY l.unit HAVING COUNT(l.counted_qty)>0 ORDER BY l.unit');
    $groups->execute($params);
    foreach ($groups->fetchAll() as $group) {
        $kpis[] = ['label'=>'Diferencia absoluta', 'value'=>$group['absolute_difference'],
            'unit'=>$group['unit'] ?: 'unidad sin especificar','sample_size'=>(int)$group['captured']];
    }
    if ($costAllowed) {
        $groups = $pdo->prepare("SELECT c.currency,SUM(ABS({$difference})*l.snapshot_unit_cost) AS absolute_value,
            COUNT(l.counted_qty*l.snapshot_unit_cost) AS known,COUNT(l.counted_qty) AS captured"
            . $scope . ' GROUP BY c.currency HAVING COUNT(l.counted_qty)>0 ORDER BY c.currency');
        $groups->execute($params);
        foreach ($groups->fetchAll() as $group) {
            if (!$group['currency']) continue;
            $kpis[] = ['label'=>'Diferencia absoluta valorizada','value'=>$group['absolute_value'],
                'unit'=>$group['currency'],'sample_size'=>(int)$group['known'],'denominator'=>(int)$group['captured']];
        }
    }

    $charts = [];
    if (!$export && $captured) {
        $query = $pdo->prepare("SELECT c.id,DATE(c.cutoff_at) AS cutoff_date,
            COUNT(l.counted_qty) AS evaluated_rows,ROUND(100*COUNT(CASE WHEN {$match} THEN 1 END)/COUNT(l.counted_qty),2) AS value,
            COUNT(l.counted_qty)-COUNT(CASE WHEN {$match} THEN 1 END) AS discrepancies"
            . $scope . ' GROUP BY c.id,c.cutoff_at HAVING COUNT(l.counted_qty)>0 ORDER BY c.cutoff_at DESC,c.id DESC LIMIT 12');
        $query->execute($params);
        $series = $query->fetchAll();
        foreach ($series as &$point) {
            $point['label'] = '#'.$point['id'].' · '.$point['cutoff_date'];
            $point['filter'] = ['count_id'=>$point['id']];
        }
        unset($point);
        $charts = [
            ['title'=>'Exactitud por sesión (hasta 12 recientes)','unit'=>'%','maximum'=>100,'series'=>array_reverse($series)],
            ['title'=>'Líneas con diferencia por sesión','unit'=>'líneas','series'=>array_map(static function(array $point): array {
                $point['value']=(int)$point['discrepancies'];
                return $point;
            },$series)],
        ];
    }
    $kpis[]=['label'=>'Líneas pendientes de conteo','value'=>$total ? $total-$captured : null,'unit'=>'líneas','sample_size'=>$total];
    if (!$total) $result['warnings'][]='No hay líneas de sesiones cerradas para el período y los filtros seleccionados.';
    elseif ($captured<$total) $result['warnings'][]='Hay líneas pendientes. La exactitud solo representa las líneas contadas.';
    $result['meta'] = ['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$state];
    $result['rows']=$rows;
    $result['charts']=$charts;
    $result['kpis']=$kpis;
    return $result;
}
