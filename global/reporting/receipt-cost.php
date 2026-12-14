<?php

/** Compare consecutive, comparable receipt lines. Never infer a missing exchange rate. */
function app_reporting_receipt_cost(PDO $pdo,array $filters,bool $export): array
{
    $where="g.status='Registrado' AND g.receipt_date<=?";
    $params=[$filters['date_to']];
    foreach (['product_id'=>'d.product_id','provider_id'=>'g.provider_id'] as $key=>$column) {
        if ($filters[$key]) { $where.=" AND {$column}=?";$params[]=$filters[$key]; }
    }
    $currency=app_report_currency_sql('g.valuation_currency');
    $original=app_report_currency_sql('g.currency');
    $freight=app_report_currency_sql('c.currency');
    if ($filters['currency']!=='') { $where.=" AND {$currency}=?"; $params[]=$filters['currency']; }
    $params[]=$filters['date_from'];
    $cte="WITH allocations AS (
        SELECT c.id,c.goods_receipt_id,{$freight} AS currency,c.total_cost,SUM(l.allocated_cost) AS allocated,
            SUM(d.id IS NULL OR d.product_id<>l.product_id OR d.goods_receipt_id<>c.goods_receipt_id
                OR ABS(l.quantity-d.quantity)>0.000001 OR l.allocated_cost<0) AS invalid
        FROM tbl_landed_cost c LEFT JOIN tbl_landed_cost_detail l ON l.landed_cost_id=c.id
        LEFT JOIN tbl_goods_receipt_detail d ON d.id=l.goods_receipt_detail_id
        WHERE c.status='Registrado' GROUP BY c.id,c.goods_receipt_id,c.currency,c.total_cost
    ), charges AS (
        SELECT goods_receipt_id,MIN(currency) AS currency,
            SUM(invalid>0 OR allocated IS NULL OR ABS(allocated-total_cost)>0.01)+
                (COUNT(DISTINCT currency)<>1) AS invalid FROM allocations GROUP BY goods_receipt_id
    ), extra AS (
        SELECT a.goods_receipt_id,l.goods_receipt_detail_id AS line_id,SUM(l.allocated_cost) AS amount
        FROM tbl_landed_cost_detail l JOIN allocations a ON a.id=l.landed_cost_id
        GROUP BY a.goods_receipt_id,l.goods_receipt_detail_id
    ), checked AS (
        SELECT g.id AS receipt_id,g.number,g.receipt_date,g.provider_id,d.id AS line_id,d.product_id,d.item_code,
            d.unit_of_measure,d.quantity,d.base_inventory_value AS base_value,COALESCE(e.amount,0) AS additions,
            {$currency} AS currency,{$original} AS original_currency,g.valuation_exchange_rate AS rate,
            CASE WHEN g.provider_id IS NULL OR d.product_id IS NULL OR COALESCE(TRIM(d.unit_of_measure),'')=''
                THEN 'Faltan claves comparables'
                WHEN {$currency} IS NULL OR {$currency} NOT IN ('PEN','USD','EUR') OR {$original} NOT IN ('PEN','USD','EUR')
                    THEN 'Falta moneda acreditada'
                WHEN d.quantity<=0 OR d.base_inventory_value IS NULL OR d.base_inventory_value<0 OR d.base_unit_cost IS NULL
                    OR ABS(d.base_unit_cost*d.quantity-d.base_inventory_value)>0.011 THEN 'Base sin conciliar'
                WHEN {$original}<>{$currency} AND (COALESCE(g.valuation_exchange_rate,0)<=0 OR d.document_inventory_value IS NULL
                    OR ABS(d.document_inventory_value*g.valuation_exchange_rate-d.base_inventory_value)>0.011)
                    THEN 'Conversión sin conciliar'
                WHEN a.invalid>0 OR a.currency<>{$currency} THEN 'Reparto sin conciliar'
                ELSE 'Conciliada' END AS evidence
        FROM tbl_goods_receipt g JOIN tbl_goods_receipt_detail d ON d.goods_receipt_id=g.id
        LEFT JOIN charges a ON a.goods_receipt_id=g.id LEFT JOIN extra e ON e.line_id=d.id AND e.goods_receipt_id=g.id WHERE {$where}
    ), costs AS (
        SELECT checked.*,CASE WHEN evidence='Conciliada' THEN base_value+additions END AS cost FROM checked
    ), per_receipt AS (
        SELECT receipt_id,provider_id,product_id,currency,unit_of_measure,receipt_date,
            CASE WHEN COUNT(cost)=COUNT(*) THEN SUM(cost)/NULLIF(SUM(quantity),0) END AS unit_cost
        FROM costs GROUP BY receipt_id,provider_id,product_id,currency,unit_of_measure,receipt_date
    ), compared AS (
        SELECT per_receipt.*,LAG(unit_cost) OVER w AS prior_cost,LAG(receipt_id) OVER w AS prior_receipt
        FROM per_receipt WINDOW w AS (PARTITION BY provider_id,product_id,currency,unit_of_measure ORDER BY receipt_date,receipt_id)
    ), detail AS (
        SELECT x.*,c.prior_receipt,ROUND(c.prior_cost,6) AS previous_unit,ROUND(c.unit_cost,6) AS current_unit,
            CASE WHEN c.prior_cost>0 THEN ROUND(100*(c.unit_cost-c.prior_cost)/c.prior_cost,2) END AS variation
        FROM costs x LEFT JOIN compared c ON c.receipt_id=x.receipt_id AND c.product_id=x.product_id
            AND c.unit_of_measure=x.unit_of_measure WHERE x.receipt_date>=?
    )";
    $result=app_reporting_management_result($pdo,$filters,$export,$cte,$params,'receipt_date DESC,receipt_id DESC,line_id',[
        'number'=>'Recepción','line_id'=>'Línea (ID)','receipt_date'=>'Fecha','provider_id'=>'Proveedor (ID)','item_code'=>'SKU',
        'quantity'=>'Cantidad','unit_of_measure'=>'Unidad','original_currency'=>'Origen','rate'=>'Tasa','currency'=>'Valorización',
        'base_value'=>'Base','additions'=>'Costos adicionales','cost'=>'Costo conciliado','current_unit'=>'Unitario de recepción',
        'prior_receipt'=>'Recepción previa (ID)','previous_unit'=>'Unitario anterior','variation'=>'Variación (%)','evidence'=>'Control'
    ],['quantity','rate','base_value','additions','cost','current_unit','previous_unit','variation'],[
        'La base y los costos de entrega vigentes corresponden a la línea. El costo unitario ponderado agrupa las líneas equivalentes de cada recepción.',
        'La recepción anterior puede preceder al intervalo. Se ordena por fecha e ID. Sin tasa documentada para moneda extranjera, reparto válido o base previa positiva no se estima la variación.'
    ],'cost','Costo de recepción conciliado');
    if (!$export) foreach ($result['rows'] as &$row) {
        $row['number_path']='/views/trazabilidad/flujo?type=goods_receipt&id='.(int)$row['receipt_id'];
    }
    return $result;
}
