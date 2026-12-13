<?php

/** R04 initial stage: only explicitly recorded receipt/emission pairs are measurable. */
function app_reporting_sales_cycle(PDO $pdo, array $filters, bool $export): array
{
    $columns=[];
    foreach (['request_id'=>'Solicitud','external_reference'=>'Referencia','received_at'=>'Recepción declarada','quotation'=>'Cotización','issued_at'=>'Emisión declarada',
        'classification'=>'Cobertura','elapsed_hours'=>'Horas corridas'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>$key==='elapsed_hours'];
    }
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[],'warnings'=>[
            'Solo mide solicitud a cotización con fechas declaradas y vínculo explícito. No se reconstruyen fechas históricas ni se infiere hora desde una fecha.',
            'La cobertura usa pares activos de solicitudes abiertas con cotización; vínculos ambiguos, fechas inválidas y cotizaciones no vigentes no se incluyen en la mediana.',
            'Las horas son corridas; no se calcula tiempo hábil sin calendario. Las demás etapas del ciclo aún no son medibles en este reporte.',
            'Una solicitud con varias cotizaciones aparece en varias filas; los indicadores de solicitudes cuentan identificadores únicos.',
        ]];
    $available=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('tbl_sales_cycle_request','tbl_sales_cycle_quotation','tbl_sales_cycle_event')")->fetchColumn();
    if ($available!==3) { $result['warnings'][]='La captura de solicitudes comerciales no está instalada.';return $result; }
    $where='r.received_at>=? AND r.received_at<DATE_ADD(?,INTERVAL 1 DAY)';$params=[$filters['date_from'],$filters['date_to']];
    if ($filters['q']!=='') { $where.=" AND LOCATE(?,CONCAT_WS(' ',r.external_reference,q.number))>0";$params[]=$filters['q']; }
    $cte="WITH duplicate_quotes AS (
        SELECT l.quotation_id,COUNT(DISTINCT l.request_id) AS requests FROM tbl_sales_cycle_quotation l
        JOIN tbl_sales_cycle_request r ON r.id=l.request_id AND r.status='OPEN' WHERE l.status='ACTIVE' GROUP BY l.quotation_id
    ), classified AS (
        SELECT r.id AS request_id,r.external_reference,r.received_at,r.status AS request_status,l.quotation_id,l.issued_at,q.number AS quotation,
        CASE WHEN r.status='CANCELLED' THEN 'Solicitud anulada'
             WHEN l.quotation_id IS NULL THEN 'Sin cotización vinculada'
             WHEN q.status IS NULL OR q.status NOT IN (1,3) THEN 'Cotización no vigente o estado desconocido'
             WHEN r.customer_id IS NOT NULL AND (q.customer_id IS NULL OR q.customer_id<>r.customer_id) THEN 'Cliente no coincide'
             WHEN d.requests>1 THEN 'Cotización vinculada a varias solicitudes'
             WHEN l.issued_at IS NULL OR l.issued_at>NOW() OR l.issued_at<r.received_at OR q.date IS NULL OR DATE(l.issued_at)<>DATE(q.date) THEN 'Fechas inconsistentes'
             ELSE 'Medido' END AS classification,
        TIMESTAMPDIFF(SECOND,r.received_at,l.issued_at) AS elapsed_seconds
        FROM tbl_sales_cycle_request r LEFT JOIN tbl_sales_cycle_quotation l ON l.request_id=r.id AND l.status='ACTIVE'
        LEFT JOIN tbl_quotation q ON q.id=l.quotation_id LEFT JOIN duplicate_quotes d ON d.quotation_id=l.quotation_id
        WHERE {$where}
    ), filtered AS (SELECT * FROM classified WHERE ".([ 'measured'=>"classification='Medido'", 'pairs'=>"request_status='OPEN' AND quotation_id IS NOT NULL", 'open'=>"request_status='OPEN'" ][$filters['cycle_scope']] ?? '1=1').") ";
    $q=$pdo->prepare($cte."SELECT COUNT(*) total, SUM(request_status='OPEN' AND quotation_id IS NOT NULL) pairs,
        COUNT(DISTINCT CASE WHEN request_status='OPEN' THEN request_id END) AS open_requests,
        COUNT(DISTINCT CASE WHEN request_status='OPEN' AND quotation_id IS NOT NULL THEN request_id END) AS linked_requests,
        SUM(classification='Medido') measured FROM filtered");$q->execute($params);$stats=$q->fetch(PDO::FETCH_ASSOC);
    $total=(int)$stats['total'];$pairs=(int)$stats['pairs'];$measured=(int)$stats['measured'];
    $openRequests=(int)$stats['open_requests'];$linkedRequests=(int)$stats['linked_requests'];
    $q=$pdo->prepare($cte."SELECT AVG(CASE WHEN row_position IN (FLOOR((population_count+1)/2),FLOOR((population_count+2)/2)) THEN elapsed_seconds END)/3600 AS median,
        MAX(CASE WHEN row_position=CEIL(population_count*0.9) THEN elapsed_seconds END)/3600 AS p90
        FROM (SELECT elapsed_seconds,ROW_NUMBER() OVER(ORDER BY elapsed_seconds,request_id,quotation_id) row_position,COUNT(*) OVER() population_count
              FROM filtered WHERE classification='Medido') ranked");$q->execute($params);$duration=$q->fetch(PDO::FETCH_ASSOC);
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest'?'received_at,request_id,quotation_id':'received_at DESC,request_id DESC,quotation_id';
    $q=$pdo->prepare($cte."SELECT request_id,external_reference,received_at,quotation_id,quotation,issued_at,classification,
        CASE WHEN classification='Medido' THEN ROUND(elapsed_seconds/3600,2) ELSE NULL END elapsed_hours FROM filtered ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $q->execute($params);$result['rows']=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($result['rows'] as &$row) {
        if (!$export) {
            $row['request_id_path']='/views/ventas/solicitudes-comerciales?id='.(int)$row['request_id'];
            if ($row['quotation_id'] !== null && $row['quotation'] !== null) {
                $row['quotation_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'quotation','id'=>(int)$row['quotation_id']]);
            }
        }
        unset($row['quotation_id']);
    }
    unset($row);
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'];
    $result['kpis']=[
        ['label'=>'Mediana recepción a emisión','value'=>$measured?round((float)$duration['median'],2):null,'unit'=>'horas','sample_size'=>$measured,'filter'=>['cycle_scope'=>'measured']],
        ['label'=>'Percentil 90 recepción a emisión','value'=>$measured?round((float)$duration['p90'],2):null,'unit'=>'horas','sample_size'=>$measured,'filter'=>['cycle_scope'=>'measured']],
        ['label'=>'Cobertura de pares vinculados','value'=>$pairs?round(100*$measured/$pairs,2):null,'unit'=>'%','numerator'=>$measured,'denominator'=>$pairs,'filter'=>['cycle_scope'=>'pairs']],
        ['label'=>'Solicitudes abiertas con vínculo','value'=>$openRequests?round(100*$linkedRequests/$openRequests,2):null,'unit'=>'%','numerator'=>$linkedRequests,'denominator'=>$openRequests,'filter'=>['cycle_scope'=>'open']],
    ];
    if ($total) {
        $q=$pdo->prepare($cte.'SELECT classification AS label,COUNT(*) AS value FROM filtered GROUP BY classification ORDER BY value DESC,label');
        $q->execute($params);$result['charts'][]=['title'=>'Cobertura de solicitudes y vínculos','kind'=>'bar','unit'=>'registros','series'=>$q->fetchAll(PDO::FETCH_ASSOC)];
    }
    if ($measured) {
        $result['charts'][]=['title'=>'Mediana por etapa medida','kind'=>'bar','unit'=>'horas','series'=>[
            ['label'=>'Solicitud a cotización','value'=>round((float)$duration['median'],2),'sample_size'=>$measured],
        ]];
        $q=$pdo->prepare($cte."SELECT period,COUNT(*) AS sample_size,
            AVG(CASE WHEN position_in_month IN (FLOOR((month_count+1)/2),FLOOR((month_count+2)/2)) THEN elapsed_seconds END)/3600 AS median_hours
            FROM (SELECT DATE_FORMAT(received_at,'%Y-%m') AS period,elapsed_seconds,
                ROW_NUMBER() OVER(PARTITION BY DATE_FORMAT(received_at,'%Y-%m') ORDER BY elapsed_seconds,request_id,quotation_id) AS position_in_month,
                COUNT(*) OVER(PARTITION BY DATE_FORMAT(received_at,'%Y-%m')) AS month_count
                FROM filtered WHERE classification='Medido') AS ranked_month GROUP BY period ORDER BY period");
        $q->execute($params);$monthly=[];$previousMonth=null;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $month) {
            $monthDate=DateTimeImmutable::createFromFormat('!Y-m',$month['period']);
            $monthly[]=['label'=>$month['period'],'value'=>round((float)$month['median_hours'],2),
                'evaluated_rows'=>(int)$month['sample_size'],
                'break_before'=>$previousMonth!==null && $previousMonth->modify('+1 month')->format('Y-m')!==$month['period']];
            $previousMonth=$monthDate;
        }
        $result['charts'][]=['title'=>'Mediana mensual por recepción (N = pares medidos)','kind'=>'line','continuous'=>true,'unit'=>'horas','series'=>$monthly];
        $q=$pdo->prepare($cte."SELECT CASE WHEN elapsed_seconds<3600 THEN 0 WHEN elapsed_seconds<14400 THEN 1
            WHEN elapsed_seconds<86400 THEN 2 WHEN elapsed_seconds<259200 THEN 3 ELSE 4 END AS bucket,COUNT(*) AS n
            FROM filtered WHERE classification='Medido' GROUP BY bucket");
        $q->execute($params);$histogram=[0,0,0,0,0];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $bucket) $histogram[(int)$bucket['bucket']]=(int)$bucket['n'];
        $labels=['Menos de 1 h','1 a menos de 4 h','4 a menos de 24 h','24 a menos de 72 h','72 h o más'];
        $series=[];foreach ($labels as $index=>$label) $series[]=['label'=>$label,'value'=>$histogram[$index]];
        $result['charts'][]=['title'=>'Distribución de duraciones medidas','kind'=>'bar','unit'=>'pares','series'=>$series];
    }
    return $result;
}
