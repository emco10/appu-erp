<?php

/** R07: notas por documento. La clasificación monetaria se comparte con R01. */
function app_reporting_credit_notes(PDO $pdo, array $filters, bool $export): array
{
    $byLine=$filters['grain']==='line';
    $labels=['document'=>'Nota de crédito','date'=>'Emisión','name'=>'Cliente','reason'=>'Motivo registrado',
        'origin'=>'Comprobante de origen','currency'=>'Moneda','commercial_status'=>'Estado comercial',
        'fiscal_status'=>'Estado SUNAT registrado','classification'=>'Cobertura','credit_base'=>'Base conciliada sin IGV'];
    if ($byLine) {
        $labels['item_code']='Código registrado';$labels['item_name']='Artículo registrado';
        $labels['item_quantity']='Cantidad registrada';$labels['credit_base']='Base de línea conciliada sin IGV';
    }
    $canInventory=app_can('inventory.view');
    if ($canInventory) $labels['physical_evidence']='Evidencia de devolución';
    $columns=[];
    foreach ($labels as $key=>$label) $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['credit_base','item_quantity'],true)];
    $warnings=[
        'La base es el importe positivo de notas conciliadas en R01, por fecha de emisión y moneda original; no se mezclan monedas.',
        'El motivo registrado no demuestra por sí solo una devolución física. Las cantidades devueltas y la tasa sobre ventas aún no están calculadas.',
        'Una nota sin origen, sin aceptación fiscal registrada o con importes sin conciliar permanece visible, pero su base conciliada es N/D.',
        'El estado fiscal registrado no acredita el ambiente SUNAT ni sustituye la revisión del XML y CDR.',
        'El gráfico de motivos cuenta notas registradas, incluidas excepciones y anuladas si no se filtran. Los motivos no reconocidos se agrupan sin atribuirles una causa.',
    ];
    if ($byLine) $warnings[]='Cada fila es una línea registrada de la nota, no una devolución física demostrada ni una línea conciliada con el comprobante de origen. Las notas sin líneas se muestran aparte. Los indicadores y gráficos cuentan notas, no filas; el estado de evidencia se repite por nota.';
    if ($filters['product_id']) $warnings[]='El filtro selecciona notas que contienen el artículo. Los importes, indicadores, gráfico y detalle por línea abarcan toda la nota seleccionada, incluidos otros artículos.';
    if ($canInventory) $warnings[]='La evidencia compara líneas por artículo con movimientos de devolución de la nota en el almacén registrado; no acredita lote, línea de origen ni recepción física por el cliente. Una diferencia o duplicidad queda sin conciliar.';
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>'Original','state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'kpis'=>[],'charts'=>[],'warnings'=>$warnings];
    $sourceFilters=app_reporting_filters(['date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],
        'currency'=>$filters['currency'],'q'=>$filters['q'],'document_type'=>'credit_note']
        +($filters['product_id']?['product_id'=>$filters['product_id']]:[]),app_reporting_catalog()['R01']);
    $source=app_reporting_sales_net($pdo,$sourceFilters,false,true);
    if (!isset($source['sql'],$source['params'])) {
        $result['warnings'][]='No está disponible la fuente de clasificación fiscal de R01.';
        return $result;
    }
    $coverageWhere=match ($filters['coverage']) {
        'covered'=>"classification='Base ERP conciliada'",
        'exceptions'=>"classification<>'Base ERP conciliada'",
        default=>'1=1',
    };
    $reasonCase="CASE WHEN n.reason IS NULL OR TRIM(n.reason)='' THEN 'missing'
        WHEN BINARY TRIM(n.reason)=BINARY 'ANULACION' THEN 'anulacion'
        WHEN BINARY TRIM(n.reason)=BINARY 'CORRECCION' THEN 'correccion'
        WHEN BINARY TRIM(n.reason)=BINARY 'DEVOLUCION_TOTAL' THEN 'devolucion_total'
        WHEN BINARY TRIM(n.reason)=BINARY 'DEVOLUCION_ITEM' THEN 'devolucion_item'
        WHEN BINARY TRIM(n.reason)=BINARY 'DISMINUCION_VALOR' THEN 'disminucion_valor'
        WHEN BINARY TRIM(n.reason)=BINARY 'OTROS' THEN 'otros' ELSE 'unrecognized' END";
    $reasonWhere=$filters['reason_scope']!==''?' AND reason_bucket=?':'';
    $cte=$source['sql'].", labeled_notes AS (SELECT c.*,{$reasonCase} AS reason_bucket FROM classified c JOIN tbl_credit_note n ON n.id=c.id),
        report_notes AS (SELECT * FROM labeled_notes WHERE {$coverageWhere}{$reasonWhere}) ";
    $params=$source['params'];if ($filters['reason_scope']!=='') $params[]=$filters['reason_scope'];
    $lineJoin=$byLine?' LEFT JOIN tbl_credit_note_detail detail ON detail.credit_note_id=c.id ':'';
    $statement=$pdo->prepare($cte.($byLine?'SELECT COUNT(*) FROM report_notes c '.$lineJoin:'SELECT COUNT(*) FROM report_notes'));$statement->execute($params);
    $total=(int)$statement->fetchColumn();[$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest'?'c.doc_date,c.id':'c.doc_date DESC,c.id DESC';
    if ($byLine) $order.=',detail.id';
    $evidenceCte=$canInventory?", return_lines AS (
        SELECT l.credit_note_id AS id,l.item_id,COUNT(*) AS line_count,SUM(l.item_quantity) AS quantity,
            SUM(l.item_id IS NULL OR l.item_id<=0 OR l.item_quantity IS NULL OR l.item_quantity<=0) AS bad
        FROM tbl_credit_note_detail l JOIN report_notes c ON c.id=l.credit_note_id GROUP BY l.credit_note_id,l.item_id
    ), return_movements AS (
        SELECT m.source_id AS id,m.product_id,COUNT(*) AS movements,SUM(m.quantity) AS quantity,
            MIN(m.warehouse_id) AS warehouse_min,MAX(m.warehouse_id) AS warehouse_max,
            SUM(m.type<>4 OR m.quantity IS NULL OR m.quantity<=0) AS bad
        FROM tbl_warehouse_movement m JOIN report_notes c ON c.id=m.source_id
        WHERE m.source_type='credit_note' GROUP BY m.source_id,m.product_id
    ), return_evidence AS (
        SELECT r.id,COUNT(*) AS positions,
            SUM(r.line_count<>1 OR r.bad<>0 OR COALESCE(m.movements,0)<>1 OR COALESCE(m.bad,1)<>0
                OR m.warehouse_min<>c.warehouse_id OR m.warehouse_max<>c.warehouse_id
                OR ABS(COALESCE(m.quantity,0)-r.quantity)>0.000001) AS discrepancies
        FROM return_lines r JOIN report_notes c ON c.id=r.id
        LEFT JOIN return_movements m ON m.id=r.id AND m.product_id=r.item_id GROUP BY r.id
    ), orphan_movements AS (
        SELECT m.id,COUNT(*) AS orphans FROM return_movements m
        LEFT JOIN return_lines r ON r.id=m.id AND r.item_id=m.product_id WHERE r.id IS NULL GROUP BY m.id
    ) ":'';
    $evidenceSelect=$canInventory?',e.positions,e.discrepancies,COALESCE(o.orphans,0) AS orphan_count':'';
    $evidenceJoin=$canInventory?' LEFT JOIN return_evidence e ON e.id=c.id LEFT JOIN orphan_movements o ON o.id=c.id ':'';
    $lineSelect=$byLine?',detail.id AS detail_id,detail.item_code,detail.item_name,detail.item_quantity,detail.item_discounted_total':'';
    $statement=$pdo->prepare($cte.$evidenceCte."SELECT c.*,n.reason,oi.id AS invoice_origin_id,oi.series AS invoice_series,oi.number AS invoice_number,
        ob.id AS receipt_origin_id,ob.series AS receipt_series,ob.number AS receipt_number {$evidenceSelect} {$lineSelect} FROM report_notes c
        JOIN tbl_credit_note n ON n.id=c.id
        LEFT JOIN tbl_invoice oi ON c.ref_type=1 AND oi.id=c.ref_id
        LEFT JOIN tbl_receipt ob ON c.ref_type=2 AND ob.id=c.ref_id
        {$evidenceJoin} {$lineJoin}
        ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $statement->execute($params);$rows=[];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $originType=(int)$item['ref_type'];
        $originId=$originType===1?(int)$item['invoice_origin_id']:($originType===2?(int)$item['receipt_origin_id']:0);
        $series=$originType===1?$item['invoice_series']:$item['receipt_series'];
        $number=$originType===1?$item['invoice_number']:$item['receipt_number'];
        $origin=$originId>0 ? (($originType===1?'Factura ':'Boleta ').($series!==null && $number!==null
            ? $series.'-'.$number : '#'.$originId.' (número no disponible)')) : 'Origen no identificado';
        $row=['document'=>'Nota de crédito '.$item['series'].'-'.$item['number'],'date'=>$item['doc_date'],
            'name'=>$item['name'],'reason'=>$item['reason']?:'Sin motivo registrado','origin'=>$origin,
            'currency'=>$item['normalized_currency']?:'No reconocida',
            'commercial_status'=>app_sales_status_label((int)$item['status']),
            'fiscal_status'=>match ($item['fiscal_status']) {'accepted'=>'Aceptado','observed'=>'Aceptado con observaciones',
                'rejected'=>'Rechazado',default=>'Sin aceptación registrada'},
            'classification'=>$item['classification'],
            'credit_base'=>$item['classification']==='Base ERP conciliada'?round((float)$item['total_sub'],2):null];
        if ($byLine) {
            $row['item_code']=$item['detail_id']===null?'Sin línea registrada':($item['item_code']?:'Sin código registrado');
            $row['item_name']=$item['detail_id']===null?'Sin línea registrada':($item['item_name']?:'Sin nombre registrado');
            $row['item_quantity']=$item['detail_id']!==null && $item['item_quantity']!==null?(float)$item['item_quantity']:null;
            $row['credit_base']=$item['classification']==='Base ERP conciliada' && $item['detail_id']!==null
                && $item['item_discounted_total']!==null?round((float)$item['item_discounted_total'],2):null;
        }
        if ($canInventory) {
            if (!in_array($item['reason'],['DEVOLUCION_TOTAL','DEVOLUCION_ITEM'],true)) $row['physical_evidence']='Motivo distinto de devolución';
            elseif (!in_array((int)$item['status'],[1,3],true)) $row['physical_evidence']='Nota no vigente';
            elseif ($item['classification']==='Base ERP conciliada' && (int)$item['positions']>0
                && (int)$item['discrepancies']===0 && (int)$item['orphan_count']===0 && (int)$item['warehouse_id']>0)
                $row['physical_evidence']='Movimientos conciliados';
            else $row['physical_evidence']='Sin conciliar';
        }
        if (!$export) {
            $row['document_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'credit_note','id'=>(int)$item['id']]);
            if ($originId>0) {
                $route=$originType===1?'registro-factura':'registro-boleta';
                $row['origin_path']='/views/facturacion/'.$route.'?'.http_build_query(['record_id'=>$originId]);
            }
        }
        $rows[]=$row;
    }
    $statement=$pdo->prepare($cte."SELECT normalized_currency AS currency,COUNT(*) AS total,
        SUM(classification='Base ERP conciliada') AS covered,
        SUM(CASE WHEN classification='Base ERP conciliada' THEN total_sub ELSE 0 END) AS base
        FROM report_notes GROUP BY normalized_currency ORDER BY normalized_currency");
    $statement->execute($params);$kpis=[];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $group) {
        $currency=$group['currency']?:'No reconocida';$covered=(int)$group['covered'];$count=(int)$group['total'];
        $baseCard=['label'=>'Base de notas conciliadas','value'=>$covered?round((float)$group['base'],2):null,'unit'=>$currency,'sample_size'=>$covered];
        $coverageCard=['label'=>'Cobertura de notas','value'=>$count?round(100*$covered/$count,2):null,'unit'=>'% · '.$currency,'numerator'=>$covered,'denominator'=>$count];
        if (in_array($currency,['PEN','USD','EUR'],true)) {
            $baseCard['filter']=['currency'=>$currency,'coverage'=>'covered'];
            $coverageCard['filter']=['currency'=>$currency,'coverage'=>$filters['coverage']];
        }
        $kpis[]=$baseCard;$kpis[]=$coverageCard;
    }
    if ($canInventory) {
        // Count notes once even when the report shows several detail lines.
        $statement=$pdo->prepare($cte.$evidenceCte."SELECT COUNT(*) AS n,
            SUM(c.classification='Base ERP conciliada' AND COALESCE(e.positions,0)>0
                AND e.discrepancies=0 AND COALESCE(o.orphans,0)=0 AND c.warehouse_id>0) AS matched
            FROM report_notes c {$evidenceJoin}
            WHERE c.reason_bucket IN ('devolucion_item','devolucion_total') AND c.status IN (1,3)");
        $statement->execute($params);
        $physical=$statement->fetch(PDO::FETCH_ASSOC);
        $n=(int)$physical['n'];$matched=(int)$physical['matched'];
        $kpis[]=['label'=>'Devoluciones con movimientos conciliados','value'=>$n?round(100*$matched/$n,2):null,
            'unit'=>'%','numerator'=>$matched,'denominator'=>$n,'sample_size'=>$n];
        $result['warnings'][]='La tasa compara notas de devolución conciliadas con las notas de devolución vigentes filtradas. No mide el porcentaje de ventas devueltas.';
    }
    if (!$export && $total) {
        $statement=$pdo->prepare($cte."SELECT DATE_FORMAT(doc_date,'%Y-%m') AS month,normalized_currency AS currency,
            COUNT(*) AS covered,SUM(total_sub) AS base FROM report_notes
            WHERE classification='Base ERP conciliada' AND normalized_currency IN ('PEN','USD','EUR')
            GROUP BY DATE_FORMAT(doc_date,'%Y-%m'),normalized_currency ORDER BY normalized_currency,month");
        $statement->execute($params);$series=[];$previous=[];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $point) {
            $currency=$point['currency'];$month=DateTimeImmutable::createFromFormat('!Y-m',$point['month']);
            $series[$currency][]=['label'=>$point['month'].'-01','value'=>round((float)$point['base'],2),
                'evaluated_rows'=>(int)$point['covered'],'break_before'=>isset($previous[$currency]) && $previous[$currency]->modify('+1 month')->format('Y-m')!==$point['month']];
            $previous[$currency]=$month;
        }
        foreach ($series as $currency=>$points) $result['charts'][]=['title'=>'Base conciliada de notas · '.$currency,
            'kind'=>'line','continuous'=>true,'unit'=>$currency,'series'=>$points];
        $statement=$pdo->prepare($cte.'SELECT reason_bucket,COUNT(*) AS total FROM report_notes GROUP BY reason_bucket ORDER BY total DESC,reason_bucket');
        $statement->execute($params);$reasonSeries=[];
        $reasonLabels=app_reporting_catalog()['R07']['filters']['reason_scope']['options'];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $reason) {
            $bucket=$reason['reason_bucket'];
            $reasonSeries[]=['label'=>$reasonLabels[$bucket],'value'=>(int)$reason['total'],'filter'=>['reason_scope'=>$bucket]];
        }
        if ($reasonSeries) $result['charts'][]=['title'=>'Notas por motivo registrado','unit'=>'notas','series'=>$reasonSeries];
    }
    $result['rows']=$rows;$result['kpis']=$kpis;
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>'Original','state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'];
    return $result;
}
