<?php

/** R20 starts with order-level coverage. Physical exit is not proof of customer receipt. */
function app_reporting_delivery_otif(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('sales.view') || !app_can('logistics.view')) throw new AppReportingPermissionException('Se requieren permisos de ventas y logística.');
    $columns=[];
    foreach (['order'=>'Orden','issue_date'=>'Emisión','customer_name'=>'Cliente','status'=>'Estado comercial',
        'fulfillment_state'=>'Salida física verificada','original_commitment'=>'Compromiso original',
        'delivery_date'=>'Compromiso actual','changes'=>'Cambios registrados','line_count'=>'Líneas de orden',
        'first_receipt'=>'Primera recepción acreditada','last_receipt'=>'Última recepción acreditada',
        'otif'=>'OTIF','evidence'=>'Cobertura'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['changes','line_count'],true)];
    }
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[], 'warnings'=>[
            'OTIF no es medible todavía: no hay una trazabilidad validada de recepción por el cliente y cantidad por línea. La salida física, guía o factura no se consideran recepción.',
            'El compromiso original aparece solo cuando existe captura inicial y el último evento concuerda con la fecha actual. Las órdenes históricas sin captura permanecen sin dato; cambios externos intermedios pueden no detectarse.',
            'El despacho interno registra un estado y hora para una factura o boleta, pero su relación con cantidades recibidas de cada línea de orden aún no está acreditada.',
        ]];
    $scope=app_reporting_sales_orders($pdo,$filters,false,true);
    if (!isset($scope['sql'],$scope['params'])) {
        $result['warnings'][]='No está disponible el motor documental necesario para evaluar las órdenes.';
        return $result;
    }
    $hasCommitment=app_sales_commitment_available($pdo);
    $changeCount=$hasCommitment?"(SELECT COUNT(*) FROM tbl_sales_order_commitment_event e WHERE e.sales_order_id=o.id AND e.event_type='CHANGE')":"NULL";
    $cte=$scope['sql'].", coverage AS (
        SELECT s.order_id,o.number,o.customer_name,o.issue_date,o.delivery_date,o.status,s.fulfillment_state,
            MAX(l.original_commitment) AS original_commitment,COUNT(*) AS line_count,{$changeCount} AS changes
        FROM selected_orders s JOIN orders_scope o ON o.id=s.order_id JOIN order_lines l ON l.order_id=o.id
        GROUP BY s.order_id,o.number,o.customer_name,o.issue_date,o.delivery_date,o.status,s.fulfillment_state
    ) ";
    $condition=match($filters['commitment_coverage']) {
        'known'=>'original_commitment IS NOT NULL', 'unknown'=>'original_commitment IS NULL', default=>'1=1',
    };
    $stats=$pdo->prepare($cte."SELECT COUNT(*) AS total,SUM(original_commitment IS NOT NULL) AS known FROM coverage WHERE {$condition}");
    $stats->execute($scope['params']);$summary=$stats->fetch();$total=(int)$summary['total'];$known=(int)$summary['known'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $sort=$filters['sort']==='oldest'?'issue_date,order_id':'issue_date DESC,order_id DESC';
    $query=$pdo->prepare($cte."SELECT * FROM coverage WHERE {$condition} ORDER BY {$sort} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $query->execute($scope['params']);$rows=$query->fetchAll();
    foreach ($rows as &$row) {
        $row['order']=$row['number'];
        $row['order_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'sales_order','id'=>$row['order_id']]);
        if ($row['original_commitment']===null) $row['changes']=null;
        $row['first_receipt']=$row['last_receipt']=$row['otif']=null;
        $row['evidence']='Recepción por línea no acreditada';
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
    return $result;
}
