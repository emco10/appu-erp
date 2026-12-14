<?php

require_once __DIR__ . '/../purchase-receipt.php';

/** R16: order-line grain; the purchasing receipt service defines the physical quantity. */
function app_reporting_purchase_orders(PDO $pdo, array $filters, bool $export, bool $scopeOnly = false): array
{
    $costAllowed=!$scopeOnly && app_can('reports.cost.view');
    $columns=[];
    foreach (['order'=>'Orden','issue_date'=>'Emisión','provider'=>'Proveedor','status'=>'Estado',
        'delivery_date'=>'Fecha actual prevista','delay_days'=>'Días de atraso actual','item_code'=>'SKU','item_description'=>'Artículo',
        'unit'=>'Unidad','ordered'=>'Ordenado','received'=>'Recibido verificable','pending'=>'Pendiente verificable',
        'evidence'=>'Evidencia'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['ordered','received','pending','delay_days'],true)];
    }
    if ($costAllowed) {
        $columns[]=['key'=>'currency','label'=>'Moneda original','numeric'=>false];
        $columns[]=['key'=>'pending_value','label'=>'Importe pendiente sin IGV','numeric'=>true];
        $columns[]=['key'=>'amount_evidence','label'=>'Cobertura del importe','numeric'=>false];
    }
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NO_DATA'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[], 'warnings'=>[
            'Se cuentan recepciones físicas registradas, no facturas. La correspondencia con una factura usa el artículo solo si identifica una única línea en cada documento.',
            'Una línea con referencias ambiguas, artículos incompatibles, exceso recibido o estado no vigente conserva el detalle con saldo N/D.',
            'Cada recepción activa atribuible se compara con sus movimientos de entrada por documento, artículo y almacén; no se acredita el detalle de lote o serie.',
            'La fecha prevista es la actual y puede haber cambiado: no acredita el compromiso original ni puntualidad del proveedor.',
            'Las órdenes pendientes y vencidas cuentan órdenes distintas con al menos una línea cuyo saldo es verificable; no representan las órdenes con evidencia insuficiente.',
            'El almacén de destino, los documentos históricos sin vínculo y el desempeño del proveedor aún no se calculan.',
        ]];
    if ($costAllowed) $result['warnings'][]='El importe pendiente es proporcional a la base de cada línea sin IGV, en moneda original, solo cuando la cabecera y todas sus líneas concilian. No incluye moneda desconocida ni convierte divisas.';
    if (($filters['date_scope']??'')==='all_open') {
        $where="doc.type=1 AND doc.issue_date>=DATE('1000-01-01') AND doc.issue_date<=CURDATE()
            AND doc.status IN ('Aprobado','Convertida','Parcial','Atendido')";
        $params=[];
        $result['warnings'][]='Alcance: todas las órdenes vigentes emitidas hasta hoy; las fechas del formulario no restringen este universo.';
    } else {
        $where='doc.type=1 AND doc.issue_date>=? AND doc.issue_date<DATE_ADD(?, INTERVAL 1 DAY)';
        $params=[$filters['date_from'],$filters['date_to']];
    }
    if ($filters['q']!=='') { $where.=" AND LOCATE(?,CONCAT_WS(' ',doc.number,provider.business_name,line.item_code))>0"; $params[]=$filters['q']; }
    if ($filters['order_id']) { $where.=' AND doc.id=?'; $params[]=$filters['order_id']; }
    if (!empty($filters['product_id'])) { $where.=' AND line.item_id=?'; $params[]=$filters['product_id']; }
    $received=app_purchase_receipt_received_sql('ORDER');
    $currency=app_report_currency_sql('doc.currency');
    if (!empty($filters['currency'])) {
        if (!$costAllowed) throw new AppReportingPermissionException('Se requiere acceso a costos.');
        $where.=" AND {$currency}=?"; $params[]=$filters['currency'];
    }
    $moneyFields=$costAllowed ? ",{$currency} AS currency,line.item_discounted_total AS line_base,doc.total_purchase AS document_base,
        (SELECT SUM(l.item_discounted_total) FROM tbl_order_detail l WHERE l.order_id=doc.id) AS lines_base,
        (SELECT COUNT(*) FROM tbl_order_detail l WHERE l.order_id=doc.id AND
            (l.item_quantity IS NULL OR l.item_unit_price IS NULL OR l.item_discounted_total IS NULL OR l.item_discount_rate IS NULL
             OR l.item_quantity<=0 OR l.item_unit_price<0 OR l.item_discounted_total<0 OR l.item_discount_rate<0 OR l.item_discount_rate>100
             OR ABS(l.item_discounted_total-ROUND(l.item_quantity*l.item_unit_price*(1-l.item_discount_rate/100),2))>0.011)) AS bad_money_lines" : '';
    $cte="WITH scoped AS (
        SELECT doc.id AS order_id,doc.number,doc.issue_date,doc.delivery_date,doc.status,provider.business_name AS provider,
            line.id AS line_id,line.item_id,line.item_code,line.item_description,line.item_unit_value AS unit,line.item_quantity AS ordered{$moneyFields},
            {$received} AS observed_received,
            CASE WHEN doc.status NOT IN ('Aprobado','Convertida','Parcial','Atendido') OR doc.status IS NULL THEN 'Orden no vigente o no aprobada'
                WHEN line.item_id IS NULL OR line.item_id<=0 OR line.item_quantity<=0 THEN 'Artículo o cantidad sin identificar'
                WHEN (SELECT COUNT(*) FROM tbl_order_detail sibling WHERE sibling.order_id=doc.id AND sibling.item_id=line.item_id)>1
                    THEN 'Artículo repetido en orden'
                WHEN EXISTS (SELECT 1 FROM tbl_purchase p JOIN tbl_purchase_detail pl ON pl.purchase_id=p.id
                    WHERE p.purchase_order_id=doc.id AND pl.item_id=line.item_id GROUP BY p.id HAVING COUNT(*)>1)
                    THEN 'Artículo repetido en factura vinculada'
                WHEN EXISTS (SELECT 1 FROM tbl_goods_receipt_detail rd JOIN tbl_goods_receipt rh ON rh.id=rd.goods_receipt_id
                    WHERE rd.order_detail_id=line.id AND rh.status='Registrado'
                      AND (rd.product_id<>line.item_id OR rd.quantity<=0 OR rh.purchase_order_id IS NULL OR rh.purchase_order_id<>doc.id))
                    THEN 'Recepción directa incompatible'
                WHEN EXISTS (SELECT 1 FROM tbl_purchase p JOIN tbl_purchase_detail pl ON pl.purchase_id=p.id
                    JOIN tbl_goods_receipt_detail rd ON rd.purchase_detail_id=pl.id
                    JOIN tbl_goods_receipt rh ON rh.id=rd.goods_receipt_id
                    WHERE p.purchase_order_id=doc.id AND pl.item_id=line.item_id AND rh.status='Registrado'
                      AND (rd.product_id<>line.item_id OR rd.quantity<=0 OR p.status IN ('Anulado','Anulada','Cancelada')))
                    THEN 'Recepción de factura incompatible'
                WHEN EXISTS (SELECT 1 FROM tbl_goods_receipt_detail rd
                    JOIN tbl_goods_receipt rh ON rh.id=rd.goods_receipt_id
                    LEFT JOIN tbl_purchase_detail pl ON pl.id=rd.purchase_detail_id
                    LEFT JOIN tbl_purchase p ON p.id=pl.purchase_id
                    WHERE rh.status='Registrado' AND rd.product_id=line.item_id
                      AND (rd.order_detail_id=line.id OR (p.purchase_order_id=doc.id AND pl.item_id=line.item_id))
                      AND (rh.warehouse_id IS NULL OR
                        ABS((SELECT COALESCE(SUM(m.quantity),0) FROM tbl_warehouse_movement m
                            WHERE m.source_type='goods_receipt' AND m.source_id=rh.id AND m.product_id=line.item_id
                              AND m.warehouse_id=rh.warehouse_id AND m.type=1)
                          -(SELECT COALESCE(SUM(d.quantity),0) FROM tbl_goods_receipt_detail d
                            WHERE d.goods_receipt_id=rh.id AND d.product_id=line.item_id))>0.000001
                        OR EXISTS (SELECT 1 FROM tbl_warehouse_movement m WHERE m.source_type='goods_receipt'
                            AND m.source_id=rh.id AND m.product_id=line.item_id AND m.quantity<>0
                            AND (m.warehouse_id<>rh.warehouse_id OR m.type<>1))))
                    THEN 'Movimiento de recepción no conciliado'
                ELSE 'Sin inconsistencias detectadas' END AS initial_evidence
        FROM tbl_order doc JOIN tbl_order_detail line ON line.order_id=doc.id
        JOIN tbl_provider provider ON provider.id=doc.provider_id WHERE {$where}
    ), evaluated AS (SELECT scoped.*,CASE WHEN initial_evidence='Sin inconsistencias detectadas' AND observed_received>ordered
        THEN 'Recepción superior a la orden'
        WHEN initial_evidence='Sin inconsistencias detectadas' AND status='Atendido' AND observed_received+0.000001<ordered
        THEN 'Estado atendido sin recepción completa' ELSE initial_evidence END AS evidence FROM scoped),
    filtered AS (SELECT * FROM evaluated WHERE ".([
        'pending'=>"evidence='Sin inconsistencias detectadas' AND observed_received<ordered",
        'overdue'=>"evidence='Sin inconsistencias detectadas' AND observed_received<ordered AND delivery_date IS NOT NULL AND delivery_date<CURDATE() AND delivery_date>='1000-01-01'",
        'uncertain'=>"evidence<>'Sin inconsistencias detectadas'",
    ][$filters['purchase_state']] ?? '1=1').") ";
    if ($scopeOnly) return ['sql'=>$cte,'params'=>$params];
    $q=$pdo->prepare($cte."SELECT COUNT(*) AS total,COUNT(DISTINCT order_id) AS orders,
        COUNT(DISTINCT CASE WHEN evidence='Sin inconsistencias detectadas' AND observed_received<ordered THEN order_id END) AS pending_orders,
        COUNT(DISTINCT CASE WHEN evidence='Sin inconsistencias detectadas' AND observed_received<ordered
            AND delivery_date IS NOT NULL AND delivery_date<CURDATE() AND delivery_date>='1000-01-01' THEN order_id END) AS overdue_orders,
        SUM(evidence<>'Sin inconsistencias detectadas') AS uncertain FROM filtered");
    $q->execute($params);$stats=$q->fetch(PDO::FETCH_ASSOC);$total=(int)$stats['total'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest'?'issue_date,order_id,line_id':'issue_date DESC,order_id DESC,line_id';
    $pendingValue=$costAllowed?",CASE WHEN evidence='Sin inconsistencias detectadas' AND currency IN ('PEN','USD','EUR')
        AND document_base IS NOT NULL AND document_base>=0 AND lines_base IS NOT NULL AND bad_money_lines=0
        AND ABS(document_base-lines_base)<=0.011 THEN ROUND(line_base*(ordered-observed_received)/ordered,2) ELSE NULL END AS pending_value":'';
    $q=$pdo->prepare($cte."SELECT *,CASE WHEN evidence='Sin inconsistencias detectadas' AND observed_received<ordered
        AND delivery_date IS NOT NULL AND delivery_date<CURDATE() AND delivery_date>='1000-01-01' THEN DATEDIFF(CURDATE(),delivery_date) ELSE NULL END AS delay_days{$pendingValue}
        FROM filtered ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['order']=$row['number'];
        if (!$export) $row['order_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'order','id'=>(int)$row['order_id']]);
        $row['received']=$row['pending']=null;
        if ($row['evidence']==='Sin inconsistencias detectadas') {
            $row['received']=$row['observed_received'];
            $row['pending']=max(0,(float)$row['ordered']-(float)$row['observed_received']);
        }
        if ($costAllowed) {
            $valid=$row['evidence']==='Sin inconsistencias detectadas' && in_array($row['currency'],['PEN','USD','EUR'],true)
                && $row['document_base']!==null && (float)$row['document_base']>=0 && $row['lines_base']!==null && (int)$row['bad_money_lines']===0
                && abs((float)$row['document_base']-(float)$row['lines_base'])<=0.011;
            $row['pending_value']=$valid?(float)$row['pending_value']:null;
            $row['amount_evidence']=$valid?'Base conciliada; proporcional':'Sin base conciliada o saldo verificable';
            unset($row['line_base'],$row['document_base'],$row['lines_base'],$row['bad_money_lines']);
        }
        unset($row['observed_received'],$row['initial_evidence']);
    }
    unset($row);
    $result['rows']=$rows;
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>$costAllowed?'Original':null,'state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'];
    $result['kpis']=[['label'=>'Órdenes de compra','value'=>$total?(int)$stats['orders']:null,'sample_size'=>$total,'unit'=>'órdenes'],
        ['label'=>'Órdenes con saldo verificable pendiente','value'=>$total?(int)$stats['pending_orders']:null,'unit'=>'órdenes','filter'=>['purchase_state'=>'pending']],
        ['label'=>'Órdenes vencidas con saldo verificable','value'=>$total?(int)$stats['overdue_orders']:null,'unit'=>'órdenes','filter'=>['purchase_state'=>'overdue']],
        ['label'=>'Líneas sin saldo verificable','value'=>$total?(int)$stats['uncertain']:null,'unit'=>'líneas','sample_size'=>$total,'filter'=>['purchase_state'=>'uncertain']]];
    if ($costAllowed && $total) {
        $q=$pdo->prepare($cte."SELECT currency,COUNT(*) AS n,
            SUM(ROUND(line_base*(ordered-observed_received)/ordered,2)) AS pending_total FROM filtered
            WHERE evidence='Sin inconsistencias detectadas' AND currency IN ('PEN','USD','EUR')
                AND document_base IS NOT NULL AND document_base>=0 AND lines_base IS NOT NULL AND bad_money_lines=0
                AND ABS(document_base-lines_base)<=0.011 GROUP BY currency ORDER BY currency");
        $q->execute($params);
        $covered=0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $group) {
            $covered+=(int)$group['n'];
            $result['kpis'][]=['label'=>'Importe pendiente sin IGV',
                'value'=>round((float)$group['pending_total'],2),'unit'=>$group['currency'],'sample_size'=>(int)$group['n'],'filter'=>['currency'=>$group['currency']]];
        }
        $result['kpis'][]=['label'=>'Cobertura de importes','value'=>round(100*$covered/$total,2),
            'unit'=>'%','numerator'=>$covered,'denominator'=>$total];
    }
    if ($total) {
        $q=$pdo->prepare($cte.'SELECT evidence AS label,COUNT(*) AS value FROM filtered GROUP BY evidence ORDER BY value DESC,label');
        $q->execute($params);$result['charts'][]=['title'=>'Cobertura de líneas','kind'=>'bar','unit'=>'líneas','series'=>$q->fetchAll(PDO::FETCH_ASSOC)];
    }
    return $result;
}
