<?php

/** Shared observation universe for R11 and the cross-domain analysis. */
function app_reporting_demand_scope(array $filters, bool $cancelTable): array
{
    $scope=" FROM tbl_demand_observation d JOIN tbl_product p ON p.id=d.product_id
        JOIN tbl_warehouse w ON w.id=d.warehouse_id
        WHERE d.created_at>=? AND d.created_at<DATE_ADD(?,INTERVAL 1 DAY)";
    if ($cancelTable) $scope.=' AND NOT EXISTS (SELECT 1 FROM tbl_demand_observation_cancellation c WHERE c.observation_id=d.id)';
    $params=[$filters['date_from'],$filters['date_to']];
    if ($filters['warehouse_id']) { $scope.=' AND d.warehouse_id=?'; $params[]=$filters['warehouse_id']; }
    if (!empty($filters['product_id'])) { $scope.=' AND d.product_id=?'; $params[]=$filters['product_id']; }
    if ($filters['q']!=='') { $scope.=" AND LOCATE(?,CONCAT_WS(' ',p.code,p.name,p.brand))>0"; $params[]=$filters['q']; }
    return [$scope,$params];
}

function app_reporting_demand(PDO $pdo, array $filters, bool $export, bool $metricsOnly = false): array
{
    $columns = [];
    foreach (['created_at'=>'Fecha','id'=>'ID','product_code'=>'SKU','product_name'=>'Artículo','warehouse'=>'Almacén',
        'unit'=>'Unidad','requested_qty'=>'Solicitado','available_qty'=>'Disponible observado','shortage_qty'=>'Faltante',
        'channel'=>'Canal','disposition'=>'Disposición'] as $key=>$label) {
        $columns[] = ['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['requested_qty','available_qty','shortage_qty'],true)];
    }
    $warnings = ['El universo contiene únicamente demandas evaluadas y registradas expresamente.',
        'Las cantidades observadas corresponden al momento de la evaluación.'];
    $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='tbl_demand_observation'")->fetchColumn();
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[],'warnings'=>$warnings];
    if (!$exists) {
        $result['warnings'][]='La captura de demanda requiere la migración correspondiente.';
        return $result;
    }
    $cancelTable=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='tbl_demand_observation_cancellation'")->fetchColumn();
    if (!$cancelTable) $warnings[]='La anulación requiere la migración correspondiente.';
    [$scope,$params]=app_reporting_demand_scope($filters,(bool)$cancelTable);
    $statement=$pdo->prepare('SELECT COUNT(*) AS total,COUNT(CASE WHEN d.shortage_qty>0 THEN 1 END) AS shortages'.$scope);
    $statement->execute($params);
    $stats=$statement->fetch();
    $total=(int)$stats['total'];
    $shortages=(int)$stats['shortages'];
    $kpis=[
        ['label'=>'Demandas evaluadas','value'=>$total ?: null,'unit'=>'líneas','sample_size'=>$total],
        ['label'=>'Demandas con faltante','value'=>$total ? $shortages : null,'unit'=>'líneas','sample_size'=>$total],
        ['label'=>'Tasa de faltantes','value'=>$total ? round(100*$shortages/$total,2) : null,
            'unit'=>'%','numerator'=>$shortages,'denominator'=>$total,'sample_size'=>$total],
    ];
    if ($metricsOnly) {
        $result['meta']['state']=$total?'READY':'NO_DATA';
        $result['kpis']=[$kpis[2]];
        return $result;
    }
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest' ? 'd.created_at,d.id' : 'd.created_at DESC,d.id DESC';
    $statement=$pdo->prepare("SELECT d.id,d.created_at,d.product_id,p.code AS product_code,p.name AS product_name,
        w.name AS warehouse,p.unit_value AS unit,d.requested_qty,d.available_qty,d.shortage_qty,d.channel,d.disposition,d.reference_type,d.reference_id"
        .$scope." ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $statement->execute($params);
    $rows=$statement->fetchAll();
    foreach ($rows as &$row) {
        $row['reference'] = null;
        if (app_can('sales.view') && in_array($row['reference_type'], ['quotation','sales_order'], true) && $row['reference_id']) {
            $row['reference'] = ($row['reference_type'] === 'quotation' ? 'Oferta #' : 'Orden #') . $row['reference_id'];
            $row['reference_path'] = '/views/trazabilidad/flujo?' . http_build_query(['type'=>$row['reference_type'],'id'=>$row['reference_id']]);
        }
        unset($row['reference_type'],$row['reference_id']);
        $row['channel']=$row['channel'] ?: 'Sin asignar';
        $row['disposition']=['WAIT'=>'Espera','PARTIAL'=>'Parcial','LOST'=>'Venta perdida','SUBSTITUTE'=>'Sustitución'][$row['disposition']] ?? $row['disposition'];
    }
    unset($row);
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$total?'READY':'NO_DATA'];
    $result['rows']=$rows;
    $result['warnings']=$warnings;
    $result['can_cancel']=$cancelTable && !$export && app_can('inventory.manage');
    $result['kpis']=$kpis;
    $groups=$pdo->prepare('SELECT p.unit_value AS unit,SUM(d.shortage_qty) AS shortage,COUNT(*) AS sample'
        .$scope.' GROUP BY p.unit_value ORDER BY p.unit_value');
    $groups->execute($params);
    foreach ($groups->fetchAll() as $group) {
        $result['kpis'][]=['label'=>'Cantidad no atendida','value'=>$group['shortage'],
            'unit'=>$group['unit'] ?: 'unidad sin especificar','sample_size'=>(int)$group['sample']];
    }
    if ($cancelTable) {
        [$allScope,$allParams]=app_reporting_demand_scope($filters,false);
        $excluded=$pdo->prepare('SELECT COUNT(*)'.$allScope.' AND EXISTS (SELECT 1 FROM tbl_demand_observation_cancellation c WHERE c.observation_id=d.id)');
        $excluded->execute($allParams);
        $cancelled=(int)$excluded->fetchColumn();
        $result['kpis'][]=['label'=>'Evaluaciones anuladas excluidas','value'=>$cancelled,'unit'=>'eventos','sample_size'=>$total+$cancelled];
        $result['warnings'][]='Se excluyeron '.$cancelled.' evaluaciones anuladas según la fecha de la evaluación original. La tasa usa solo las evaluaciones vigentes.';
    }
    if (!$total) $result['warnings'][]='Sin evaluaciones vigentes no se puede calcular la tasa de faltantes.';
    if (!$export && $total) {
        $chartQueries = [
            ['Faltantes por fecha', "SELECT DATE(d.created_at) AS label,COUNT(*) AS value", ' GROUP BY DATE(d.created_at) ORDER BY label'],
            ['Artículos con más evaluaciones con faltante', "SELECT CONCAT(p.code,' - ',p.name) AS label,COUNT(*) AS value", ' GROUP BY p.id,p.code,p.name ORDER BY value DESC,p.id LIMIT 10'],
            ['Faltantes por canal', "SELECT COALESCE(NULLIF(TRIM(d.channel),''),'Sin asignar') AS label,COUNT(*) AS value", " GROUP BY COALESCE(NULLIF(TRIM(d.channel),''),'Sin asignar') ORDER BY value DESC,label LIMIT 10"],
        ];
        foreach ($chartQueries as [$title,$select,$group]) {
            $statement=$pdo->prepare($select.$scope.' AND d.shortage_qty>0'.$group);
            $statement->execute($params);
            $series=$statement->fetchAll();
            if ($series) {
                $result['charts'][]=['title'=>$title,'unit'=>'evaluaciones con faltante','series'=>$series];
            }
        }
    }
    return $result;
}
