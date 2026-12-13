<?php

function app_reporting_sales_net(PDO $pdo, array $filters, bool $export, bool $scopeOnly = false): array
{
    $columns=[];
    foreach (['document'=>'Documento','date'=>'Emisión','name'=>'Cliente','seller_id'=>'Vendedor (ID)',
        'currency'=>'Moneda','commercial_status'=>'Estado comercial','fiscal_status'=>'Estado SUNAT registrado',
        'classification'=>'Cobertura','source_subtotal'=>'Base ERP registrada','source_tax'=>'Impuesto ERP registrado',
        'source_total'=>'Total ERP registrado','net_base'=>'Base neta conciliada'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['seller_id','source_subtotal','source_tax','source_total','net_base'],true)];
    }
    $warnings=[
        'Se suman por separado PEN, USD y EUR, sin conversión. Las notas elegibles restan en su propia fecha de emisión.',
        'La base mostrada proviene del ERP y se incluye solo con estado fiscal registrado aceptado u observado y conciliación de cabecera y líneas; no se compara con el XML.',
        'El estado registrado no acredita el ambiente SUNAT ni sustituye la verificación del CDR. Documentos sin evidencia fiscal o con descuentos globales o redondeos se excluyen de la base conciliada.',
        'Se excluyen anticipos y sus notas. Una nota requiere origen vigente, moneda coincidente y evidencia fiscal del origen; las excepciones permanecen visibles.',
        'La revisión de sobreacreditación considera notas aceptadas u observadas vigentes del origen, incluso fuera del período consultado.',
        'La cobertura es parcial: no se atribuyen impuestos, importes o ajustes a líneas individuales sin evidencia suficiente.',
    ];
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE','source_available'=>false],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[],'warnings'=>$warnings];
    $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sunat_document'")->fetchColumn();
    if (!$exists) { $result['warnings'][]='No está disponible la fuente de estado SUNAT.'; return $result; }
    $where='d.doc_date>=? AND d.doc_date<DATE_ADD(?,INTERVAL 1 DAY)';
    $params=[$filters['date_from'],$filters['date_to']];
    if ($filters['document_type']!=='') { $where.=' AND d.doc_type=?';$params[]=$filters['document_type']; }
    if ($filters['currency']!=='') { $where.=' AND '.app_report_currency_sql('d.currency').'=?';$params[]=$filters['currency']; }
    if ($filters['q']!=='') { $where.=" AND LOCATE(?,CONCAT_WS(' ',d.series,d.number,d.name,d.ruc))>0";$params[]=$filters['q']; }
    foreach (['seller_id','customer_id'] as $key) if ($filters[$key]) { $where.=" AND d.{$key}=?";$params[]=$filters[$key]; }
    if (!empty($filters['warehouse_id'])) {
        if (!app_can('inventory.view')) throw new AppReportingPermissionException('No tienes permiso para filtrar por almacén.');
        $where.=' AND d.warehouse_id=?';$params[]=$filters['warehouse_id'];
    }
    if (!empty($filters['product_id'])) {
        $where.=" AND ((d.doc_type='invoice' AND EXISTS (SELECT 1 FROM tbl_invoice_detail x WHERE x.invoice_id=d.id AND x.item_id=?))
            OR (d.doc_type='receipt' AND EXISTS (SELECT 1 FROM tbl_receipt_detail x WHERE x.receipt_id=d.id AND x.item_id=?))
            OR (d.doc_type='credit_note' AND EXISTS (SELECT 1 FROM tbl_credit_note_detail x WHERE x.credit_note_id=d.id AND x.item_id=?)))";
        array_push($params,$filters['product_id'],$filters['product_id'],$filters['product_id']);
        $result['warnings'][]='El filtro de artículo selecciona comprobantes que lo contienen; los importes de R01 siguen siendo de todo el documento.';
    }
    $text=static fn(string $field):string=>"CONVERT({$field} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
    $parts=[];
    foreach ([['invoice','tbl_invoice','document_subtype','rounding_adjustment','0','0'],
        ['receipt','tbl_receipt',"'STANDARD'",'0','0','0'],
        ['credit_note','tbl_credit_note',"'STANDARD'",'0','referenced_doc_type_id','referenced_doc_id']] as [$type,$table,$subtype,$rounding,$refType,$refId]) {
        $subtypeSql=$subtype==="'STANDARD'"?$subtype:'x.'.$subtype;
        $roundingSql=$rounding==='0'?'0':'x.'.$rounding;
        $refTypeSql=$refType==='0'?'0':'x.'.$refType;
        $refIdSql=$refId==='0'?'0':'x.'.$refId;
        $parts[]="SELECT CONVERT('{$type}' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS doc_type,x.id,x.date AS doc_date,".$text('x.series')." AS series,".$text('x.number')." AS number,
            x.status,".$text($subtypeSql)." AS subtype,x.customer_id,x.seller_id,x.warehouse_id,".$text('x.name')." AS name,".$text('x.ruc')." AS ruc,
            ".$text('x.currency')." AS currency,x.total_sub,x.total_tax,x.total_net,x.discount_rate,x.discount_value,
            {$roundingSql} AS rounding_adjustment,{$refTypeSql} AS ref_type,{$refIdSql} AS ref_id FROM {$table} x";
    }
    $documents=implode(' UNION ALL ',$parts);
    $lineParts=[];
    foreach ([['invoice','tbl_invoice_detail','invoice_id'],['receipt','tbl_receipt_detail','receipt_id'],
        ['credit_note','tbl_credit_note_detail','credit_note_id']] as [$type,$table,$foreign]) {
        $lineParts[]="SELECT CONVERT('{$type}' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS doc_type,l.{$foreign} AS doc_id,COUNT(*) AS line_count,
            SUM(l.item_discounted_total) AS line_base,
            SUM(CASE WHEN l.item_quantity<=0 OR l.item_unit_price<0 OR l.item_discounted_total<0
                OR l.item_discount_rate<0 OR l.item_discount_rate>100
                OR ABS(l.item_discounted_total-ROUND(l.item_quantity*l.item_unit_price*(1-l.item_discount_rate/100),2))>0.011
                THEN 1 ELSE 0 END) AS bad_lines
            FROM {$table} l JOIN needed_lines s ON s.doc_type='{$type}' AND s.id=l.{$foreign} GROUP BY l.{$foreign}";
    }
    $lineUnion=implode(' UNION ALL ',$lineParts);
    $currency=app_report_currency_sql('d.currency');
    $originCurrency="CASE WHEN d.ref_type=1 THEN ".app_report_currency_sql('oi.currency')
        ." WHEN d.ref_type=2 THEN ".app_report_currency_sql('orx.currency')." ELSE '' END";
    $cte="WITH documents AS ({$documents}), selected AS (SELECT d.* FROM documents d WHERE {$where}),
        needed_lines AS (SELECT doc_type,id FROM selected UNION
            SELECT CASE ref_type WHEN 1 THEN 'invoice' ELSE 'receipt' END,ref_id FROM selected
            WHERE doc_type='credit_note' AND ref_type IN (1,2) AND ref_id>0),
        line_totals AS ({$lineUnion}), fiscal AS (SELECT source_type,source_id,COUNT(*) AS n,MIN(status) AS status
            FROM tbl_sunat_document GROUP BY source_type,source_id),
        credit_totals AS (SELECT c.referenced_doc_type_id,c.referenced_doc_id,
            ".app_report_currency_sql('c.currency')." AS currency,
            SUM(GREATEST(c.total_sub,0)) AS total_credit
            FROM tbl_credit_note c JOIN fiscal cf ON cf.source_type='credit-note' AND cf.source_id=c.id
                AND cf.n=1 AND cf.status IN ('accepted','observed')
            WHERE c.status IN (1,3) GROUP BY c.referenced_doc_type_id,c.referenced_doc_id,".app_report_currency_sql('c.currency')."),
        classified AS (SELECT d.* ,{$currency} AS normalized_currency,l.line_count,l.line_base,
            f.status AS fiscal_status,f.n AS fiscal_count,
            CASE WHEN d.status IN (2,4) THEN 'Anulado o cancelado'
                WHEN d.status NOT IN (1,3) OR d.status IS NULL THEN 'Estado comercial desconocido'
                WHEN d.doc_type='invoice' AND d.subtype='ADVANCE' THEN 'Anticipo excluido'
                WHEN d.doc_type='invoice' AND d.subtype NOT IN ('STANDARD','RESERVE') THEN 'Subtipo desconocido'
                WHEN d.doc_type='credit_note' AND (d.ref_type NOT IN (1,2) OR (d.ref_type=1 AND oi.id IS NULL) OR (d.ref_type=2 AND orx.id IS NULL)) THEN 'Origen de nota ausente'
                WHEN d.doc_type='credit_note' AND d.ref_type=1 AND oi.document_subtype='ADVANCE' THEN 'Nota de anticipo excluida'
                WHEN d.doc_type='credit_note' AND ((d.ref_type=1 AND oi.status NOT IN (1,3)) OR (d.ref_type=2 AND orx.status NOT IN (1,3))) THEN 'Origen de nota no vigente'
                WHEN d.doc_type='credit_note' AND {$originCurrency}<>{$currency} THEN 'Moneda de origen inconsistente'
                WHEN d.doc_type='credit_note' AND ((d.ref_type=1 AND (oi.document_subtype NOT IN ('STANDARD','RESERVE')
                        OR ABS(oi.discount_rate)>0.000001 OR ABS(oi.discount_value)>0.000001 OR ABS(oi.rounding_adjustment)>0.000001
                        OR oi.total_sub<0 OR oi.total_tax<0 OR oi.total_net<0 OR ABS(oi.total_sub+oi.total_tax-oi.total_net)>0.011))
                    OR (d.ref_type=2 AND (ABS(orx.discount_rate)>0.000001 OR ABS(orx.discount_value)>0.000001
                        OR orx.total_sub<0 OR orx.total_tax<0 OR orx.total_net<0 OR ABS(orx.total_sub+orx.total_tax-orx.total_net)>0.011))) THEN 'Origen de nota sin base conciliada'
                WHEN d.doc_type='credit_note' AND (ol.line_count IS NULL OR ol.bad_lines>0
                    OR ABS(ol.line_base-(CASE WHEN d.ref_type=1 THEN oi.total_sub ELSE orx.total_sub END))>0.011) THEN 'Origen de nota sin líneas conciliadas'
                WHEN d.doc_type='credit_note' AND ct.total_credit > (CASE WHEN d.ref_type=1 THEN oi.total_sub ELSE orx.total_sub END)+0.011 THEN 'Notas exceden base del origen'
                WHEN {$currency} NOT IN ('PEN','USD','EUR') THEN 'Moneda no reconocida'
                WHEN f.n IS NULL OR f.n<>1 OR f.status NOT IN ('accepted','observed') THEN 'Estado SUNAT sin aceptación registrada'
                WHEN d.doc_type='credit_note' AND (fo.n IS NULL OR fo.n<>1 OR fo.status NOT IN ('accepted','observed')) THEN 'Estado SUNAT del origen no acreditado'
                WHEN ABS(d.discount_rate)>0.000001 OR ABS(d.discount_value)>0.000001 THEN 'Descuento global sin conciliar'
                WHEN ABS(d.rounding_adjustment)>0.000001 THEN 'Redondeo sin atribuir'
                WHEN d.total_sub<0 OR d.total_tax<0 OR d.total_net<0 OR ABS(d.total_sub+d.total_tax-d.total_net)>0.011 THEN 'Cabecera no conciliada'
                WHEN l.line_count IS NULL OR l.bad_lines>0 OR ABS(l.line_base-d.total_sub)>0.011 THEN 'Líneas no conciliadas'
                ELSE 'Base ERP conciliada' END AS classification
            FROM selected d LEFT JOIN line_totals l ON l.doc_type=d.doc_type AND l.doc_id=d.id
                LEFT JOIN fiscal f ON f.source_id=d.id AND ((d.doc_type='credit_note' AND f.source_type='credit-note') OR (d.doc_type='invoice' AND f.source_type='invoice') OR (d.doc_type='receipt' AND f.source_type='receipt'))
                LEFT JOIN tbl_invoice oi ON d.doc_type='credit_note' AND d.ref_type=1 AND oi.id=d.ref_id
                LEFT JOIN tbl_receipt orx ON d.doc_type='credit_note' AND d.ref_type=2 AND orx.id=d.ref_id
                LEFT JOIN line_totals ol ON d.doc_type='credit_note' AND ol.doc_type=(CASE d.ref_type WHEN 1 THEN 'invoice' WHEN 2 THEN 'receipt' ELSE '' END)
                    AND ol.doc_id=d.ref_id
                LEFT JOIN credit_totals ct ON d.doc_type='credit_note' AND ct.referenced_doc_type_id=d.ref_type
                    AND ct.referenced_doc_id=d.ref_id AND ct.currency={$currency}
                LEFT JOIN fiscal fo ON d.doc_type='credit_note' AND fo.source_id=d.ref_id AND ((d.ref_type=1 AND fo.source_type='invoice') OR (d.ref_type=2 AND fo.source_type='receipt'))) ";
    if ($scopeOnly) return ['sql'=>$cte,'params'=>$params];
    $statement=$pdo->prepare($cte."SELECT COUNT(*) AS total,SUM(classification='Base ERP conciliada') AS covered FROM classified");
    $statement->execute($params);$stats=$statement->fetch();$total=(int)$stats['total'];$covered=(int)$stats['covered'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $sort=$filters['sort']==='oldest'?'doc_date,doc_type,id':'doc_date DESC,doc_type,id DESC';
    $statement=$pdo->prepare($cte."SELECT * FROM classified ORDER BY {$sort} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $statement->execute($params);$rows=$statement->fetchAll();
    foreach ($rows as &$row) {
        $labels=['invoice'=>'Factura','receipt'=>'Boleta','credit_note'=>'Nota de crédito'];
        $row['document']=$labels[$row['doc_type']].' '.$row['series'].'-'.$row['number'];
        $row['document_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>$row['doc_type'],'id'=>$row['id']]);
        $row['date']=$row['doc_date'];$row['currency']=$row['normalized_currency'];
        $row['commercial_status']=app_sales_status_label((int)$row['status']);
        $fiscalLabels=['draft'=>'Borrador','queued'=>'En cola','processing'=>'En proceso','accepted'=>'Aceptado',
            'observed'=>'Aceptado con observaciones','rejected'=>'Rechazado','technical_error'=>'Error técnico','voided'=>'Anulado'];
        $row['fiscal_status']=(int)($row['fiscal_count']??0)>1 ? 'Múltiples registros'
            : ($fiscalLabels[$row['fiscal_status']??'']??'Sin registro');
        $row['source_subtotal']=$row['total_sub'];$row['source_tax']=$row['total_tax'];$row['source_total']=$row['total_net'];
        $row['net_base']=$row['classification']==='Base ERP conciliada'
            ? ((float)$row['total_sub']*($row['doc_type']==='credit_note'?-1:1)) : null;
        if (!app_can('inventory.view')) unset($row['warehouse_id']);
    }
    unset($row);
    $kpis=[['label'=>'Documentos consultados','value'=>$total?:null,'unit'=>'documentos','sample_size'=>$total],
        ['label'=>'Documentos conciliados','value'=>$total?$covered:null,'unit'=>'documentos','sample_size'=>$total],
        ['label'=>'Cobertura de documentos','value'=>$total?round(100*$covered/$total,2):null,'unit'=>'%',
            'numerator'=>$covered,'denominator'=>$total,'sample_size'=>$total]];
    $statement=$pdo->prepare($cte."SELECT normalized_currency AS currency,COUNT(*) AS n,
        SUM(CASE WHEN doc_type='credit_note' THEN -total_sub ELSE total_sub END) AS amount
        FROM classified WHERE classification='Base ERP conciliada' GROUP BY normalized_currency ORDER BY normalized_currency");
    $statement->execute($params);
    foreach ($statement->fetchAll() as $group) $kpis[]=['label'=>'Base neta ERP conciliada','value'=>round((float)$group['amount'],2),
        'unit'=>$group['currency'],'sample_size'=>(int)$group['n']];
    if (!$covered && $total) $kpis[]=['label'=>'Base neta ERP conciliada','value'=>null,'unit'=>'moneda original','sample_size'=>0];
    $charts=[];
    if (!$export && $total) {
        $statement=$pdo->prepare($cte.'SELECT classification AS label,COUNT(*) AS value FROM classified GROUP BY classification ORDER BY label');
        $statement->execute($params);$charts[]=['title'=>'Cobertura de comprobantes','unit'=>'documentos','series'=>$statement->fetchAll()];
        if ($covered) {
            $statement=$pdo->prepare($cte."SELECT doc_date AS label,normalized_currency AS currency,
                SUM(CASE WHEN doc_type='credit_note' THEN -total_sub ELSE total_sub END) AS value
                FROM classified WHERE classification='Base ERP conciliada' GROUP BY normalized_currency,doc_date ORDER BY normalized_currency,doc_date");
            $statement->execute($params);$series=[];
            foreach ($statement->fetchAll() as $point) $series[$point['currency']][]=['label'=>$point['label'],'value'=>round((float)$point['value'],2)];
            foreach ($series as $code=>$points) $charts[]=['title'=>'Base neta por fecha: '.$code,'kind'=>'line',
                'continuous'=>true,'observations'=>true,'unit'=>$code,'series'=>$points];
        }
    }
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>'Original','source_available'=>true,
        'state'=>!$total?'NO_DATA':(!$covered?'NOT_COMPUTABLE':'PARTIAL_COVERAGE')];
    $result['rows']=$rows;$result['charts']=$charts;$result['kpis']=$kpis;
    return $result;
}
