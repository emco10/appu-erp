<?php

/** Reuse R01 classification. The sales date, never the date of a credit, defines activity. */
function app_reporting_customers(PDO $pdo,array $filters,bool $export,bool $abc): array
{
    $input=array_intersect_key($filters,array_flip(['date_from','date_to','currency']));
    $scope=app_reporting_filters($input,app_reporting_catalog()['R01']);
    if (!$abc) $scope['date_from']='1000-01-01';
    $source=app_reporting_sales_net($pdo,$scope,false,true);
    if (!isset($source['sql'])) {
        $source['warnings'][]='La clasificación requiere la fuente fiscal de R01.';
        return $source;
    }
    $params=$source['params'];
    $params[]=$filters['date_from'];
    $cte=$source['sql'].", customer_base AS (
        SELECT c.customer_id,c.normalized_currency AS currency,c.doc_type,c.doc_date,c.total_sub,
            c.classification='Base ERP conciliada' AS eligible,c.doc_date>=? AS in_period
        FROM classified c JOIN tbl_customer u ON u.client_id=c.customer_id
        WHERE TRIM(u.ruc)<>'' AND c.normalized_currency IN ('PEN','USD','EUR')
    ), clients AS (
        SELECT customer_id,currency,
            SUM(in_period) AS documents,SUM(in_period AND eligible) AS covered,
            MAX(CASE WHEN eligible AND doc_type<>'credit_note' THEN DATE(doc_date) END) AS last_sale,
            SUM(eligible AND NOT in_period AND doc_type<>'credit_note') AS prior_sales,
            SUM(eligible AND in_period AND doc_type<>'credit_note') AS sales,
            SUM(CASE WHEN eligible AND in_period THEN IF(doc_type='credit_note',-total_sub,total_sub) END) AS net
        FROM customer_base GROUP BY customer_id,currency
    )";
    $labels=['customer_id'=>'Cliente (ID)','currency'=>'Moneda','documents'=>'Documentos del período','covered'=>'Conciliados',
        'sales'=>'Ventas conciliadas','net'=>'Base neta','last_sale'=>'Última venta'];
    $warnings=['Solo se muestran identificadores de clientes con documento en el maestro. Se excluyen consumidor final y monedas sin identificar.',
        'La base sigue R01 por moneda y fecha de emisión. Los abonos restan en su período y no cuentan como compras del cliente.'];
    if ($abc) {
        $a=match($filters['threshold']){'70'=>70,'75'=>75,default=>80};$b=$a===70?90:95;
        $cte.=", ranked AS (
            SELECT clients.*,SUM(net) OVER (PARTITION BY currency) AS total_base,
                SUM(net) OVER (PARTITION BY currency ORDER BY net DESC,customer_id ROWS UNBOUNDED PRECEDING) AS running,
                SUM(net IS NULL OR net<0 OR documents<>covered) OVER (PARTITION BY currency) AS uncertain
            FROM clients
        ), detail AS (
            SELECT customer_id,currency,documents,covered,sales,net,last_sale,
                IF(uncertain=0 AND total_base>0,ROUND(100*net/total_base,2),NULL) AS share_pct,
                IF(uncertain=0 AND total_base>0,ROUND(100*running/total_base,2),NULL) AS cumulative_pct,
                CASE WHEN uncertain>0 OR total_base<=0 THEN NULL
                    WHEN 100*(running-net)<{$a}*total_base THEN 'A'
                    WHEN 100*(running-net)<{$b}*total_base THEN 'B' ELSE 'C' END AS segment
            FROM ranked
        )";
        $order='currency,net DESC,customer_id';
        $labels+=['share_pct'=>'Participación (%)','cumulative_pct'=>'Acumulado (%)','segment'=>'Clase'];
        $warnings[]="Cortes de {$a} % y {$b} % sobre el acumulado previo, con desempate por ID. Si hay bases negativas, documentos excluidos o total no positivo, se omite la clasificación de esa moneda.";
    } else {
        $days=(int)($filters['inactive']?:90);
        $params[]=$filters['date_to'];
        $cte.=", activity AS (SELECT clients.*,DATEDIFF(?,last_sale) AS idle_days FROM clients),
        detail AS (
            SELECT customer_id,currency,documents,covered,sales,net,last_sale,idle_days,
                CASE WHEN last_sale IS NULL THEN 'Sin venta conciliada'
                    WHEN idle_days>={$days} THEN 'Inactivo'
                    WHEN sales=0 THEN 'Sin venta en el período'
                    WHEN prior_sales>0 THEN 'Recurrente' ELSE 'Nuevo en el registro' END AS segment
            FROM activity WHERE documents>0 OR last_sale IS NOT NULL
        )";
        $order='last_sale DESC,customer_id,currency';
        $labels+=['idle_days'=>'Días desde la venta','segment'=>'Actividad'];
        $warnings[]="La inactividad desde {$days} días tiene prioridad. Nuevo indica primera venta conciliada conocida en esa moneda. La ausencia de documentos previos no prueba que el cliente sea nuevo fuera del ERP.";
    }
    $result=app_reporting_management_result($pdo,$filters,$export,$cte,$params,$order,$labels,
        ['documents','covered','sales','net','share_pct','cumulative_pct','idle_days'],$warnings,'net','Base neta identificada');
    if (!$export) foreach ($result['rows'] as &$row) {
        $row['customer_id_path']='/views/reportes/analisis?'.http_build_query(['report'=>'R01','linked'=>1,
            'date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],'customer_id'=>$row['customer_id'],'currency'=>$row['currency']]);
    }
    return $result;
}
