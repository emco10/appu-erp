<?php

require_once __DIR__.'/delivery-declarations.php';

/** R20 starts with order-level coverage. Physical exit is not proof of customer receipt. */
function app_reporting_delivery_otif(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('sales.view') || !app_can('logistics.view')) throw new AppReportingPermissionException('Se requieren permisos de ventas y logística.');
    $columns=[];
    foreach (['order'=>'Orden','issue_date'=>'Emisión','customer_name'=>'Cliente','status'=>'Estado comercial',
        'fulfillment_state'=>'Salida física verificada','original_commitment'=>'Compromiso original',
        'delivery_date'=>'Compromiso actual','changes'=>'Cambios registrados','line_count'=>'Líneas de orden',
        'declaration'=>'Recepción declarada','declared_lines'=>'Líneas con declaración','complete_lines'=>'Líneas declaradas completas',
        'first_declared'=>'Primera recepción declarada','last_declared'=>'Última recepción declarada',
        'first_receipt'=>'Primera recepción acreditada','last_receipt'=>'Última recepción acreditada',
        'otif'=>'OTIF','evidence'=>'Cobertura'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['changes','line_count','declared_lines','complete_lines'],true)];
    }
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[], 'warnings'=>[
            'OTIF no es medible todavía: no hay una trazabilidad validada de recepción por el cliente y cantidad por línea. La salida física, guía o factura no se consideran recepción.',
            'El compromiso original aparece solo cuando existe captura inicial y el último evento concuerda con la fecha actual. Las órdenes históricas sin captura permanecen sin dato; cambios externos intermedios pueden no detectarse.',
            'Las declaraciones son manuales. Se consideran solo las activas de guías directas conciliadas. La cobertura es completa cuando se declara toda la cantidad solicitada de cada línea. Las fechas corresponden a la recepción declarada, sin validación independiente.',
        ]];
    $scope=app_reporting_sales_orders($pdo,$filters,false,true);
    if (!isset($scope['sql'],$scope['params'])) {
        $result['warnings'][]='No está disponible el motor documental necesario para evaluar las órdenes.';
        return $result;
    }
    $hasCommitment=app_sales_commitment_available($pdo);
    $changeCount=$hasCommitment?"(SELECT COUNT(*) FROM tbl_sales_order_commitment_event e WHERE e.sales_order_id=l.order_id AND e.event_type='CHANGE')":"NULL";
    $available=app_delivery_receipt_available($pdo);
    $source=$available?'1':'0';
    $options=app_reporting_catalog()['R20']['filters']['declaration']['options'];
    $cte=$scope['sql'].app_reporting_declarations_sql($available).", coverage AS (
        SELECT l.order_id,l.number,l.customer_name,l.issue_date,l.delivery_date,l.status,l.fulfillment_state,
            MAX(l.original_commitment) AS original_commitment,COUNT(*) AS line_count,{$changeCount} AS changes,
            COUNT(r.line_id) AS declared_lines,SUM(IF(r.qty=l.item_quantity,1,0)) AS complete_lines,
            MIN(r.first_date) AS first_declared,MAX(r.last_date) AS last_declared,
            CASE WHEN l.status='Anulada' THEN 'cancelled'
                WHEN {$source}=0 THEN 'unavailable'
                WHEN COUNT(r.line_id)=0 THEN 'none'
                WHEN MAX(r.bad)>0 OR SUM(IF(r.line_id IS NOT NULL AND
                    (l.evidence<>'Sin inconsistencias detectadas' OR r.qty>l.observed_qty),1,0))>0 THEN 'invalid'
                WHEN SUM(IF(r.qty=l.item_quantity,1,0))=COUNT(*) THEN 'complete'
                ELSE 'partial' END AS declaration
        FROM selected_lines l LEFT JOIN receipt_lines r ON r.line_id=l.line_id
        GROUP BY l.order_id,l.number,l.customer_name,l.issue_date,l.delivery_date,l.status,l.fulfillment_state
    ) ";
    $condition=match($filters['commitment_coverage']) {
        'known'=>'original_commitment IS NOT NULL', 'unknown'=>'original_commitment IS NULL', default=>'1=1',
    };
    if (($filters['declaration']??'')!=='') {
        $condition.=' AND declaration=?';
        $scope['params'][]=$filters['declaration'];
    }
    $stats=$pdo->prepare($cte."SELECT declaration,COUNT(*) AS total,SUM(original_commitment IS NOT NULL) AS known
        FROM coverage WHERE {$condition} GROUP BY declaration");
    $stats->execute($scope['params']);
    $counts=array_fill_keys(array_keys($options),0);
    $known=0;
    foreach ($stats as $item) {
        $counts[$item['declaration']]=(int)$item['total'];
        $known+=(int)$item['known'];
    }
    $total=array_sum($counts);
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $sort=$filters['sort']==='oldest'?'issue_date,order_id':'issue_date DESC,order_id DESC';
    $query=$pdo->prepare($cte."SELECT * FROM coverage WHERE {$condition} ORDER BY {$sort} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $query->execute($scope['params']);$rows=$query->fetchAll();
    foreach ($rows as &$row) {
        $row['order']=$row['number'];
        $row['order_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'sales_order','id'=>$row['order_id']]);
        if ($row['original_commitment']===null) $row['changes']=null;
        $row['first_receipt']=$row['last_receipt']=$row['otif']=null;
        if (in_array($row['declaration'],['invalid','cancelled','unavailable'],true)) {
            $row['declared_lines']=$row['complete_lines']=$row['first_declared']=$row['last_declared']=null;
        }
        $row['declaration']=$options[$row['declaration']];
        $row['evidence']=$row['original_commitment']===null
            ? 'Sin compromiso original ni recepción acreditada' : 'Recepción por línea no acreditada';
    }
    unset($row);
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$total?'NOT_COMPUTABLE':'NO_DATA'];
    $result['rows']=$rows;
    $result['kpis']=[
        ['label'=>'Órdenes consultadas','value'=>$total?:null,'unit'=>'órdenes','sample_size'=>$total],
        ['label'=>'Compromiso original capturado','value'=>$total?$known:null,'unit'=>'órdenes','sample_size'=>$total,'filter'=>['commitment_coverage'=>'known']],
        ['label'=>'Compromiso original no acreditado','value'=>$total?$total-$known:null,'unit'=>'órdenes','sample_size'=>$total,'filter'=>['commitment_coverage'=>'unknown']],
        ['label'=>'OTIF','value'=>null,'unit'=>'%','sample_size'=>0],
    ];
    if (!$export && $total) $result['charts'][]=['title'=>'Cobertura del compromiso original','unit'=>'órdenes','series'=>[
        ['label'=>'Capturado y concordante','value'=>$known,'filter'=>['commitment_coverage'=>'known']],
        ['label'=>'No acreditado','value'=>$total-$known,'filter'=>['commitment_coverage'=>'unknown']],
    ]];
    if (!$export && $total) {
        $series=[];
        foreach ($options as $key=>$label) {
            if ($counts[$key]) $series[]=['label'=>$label,'value'=>$counts[$key],'filter'=>['declaration'=>$key]];
        }
        $result['charts'][]=['title'=>'Recepción declarada por orden','unit'=>'órdenes','series'=>$series];
    }
    return $result;
}
