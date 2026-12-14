<?php

/** R05: document-level channel and month, based on the existing R01 classification. */
function app_reporting_sales_channel(PDO $pdo, array $filters, bool $export): array
{
    $columns=[];
    $bySku=$filters['grain']==='sku';
    $labels=['month'=>'Mes de emisión','channel'=>'Canal registrado actualmente','currency'=>'Moneda'];
    if ($bySku) $labels+=['product_code'=>'Artículo','gross_units'=>'Unidades facturadas brutas','returned_units'=>'Unidades en notas de devolución','net_units'=>'Unidades netas documentales'];
    $labels+=['documents'=>'Documentos consultados','covered'=>'Documentos conciliados',
        'gross'=>'Base de ventas conciliada','credits'=>'Base de notas conciliadas','net'=>'Base neta conciliada'];
    if (!$bySku) $labels+=['sales_documents'=>'Comprobantes de venta conciliados','average_base'=>'Base media por comprobante','net_average'=>'Base neta por comprobante de venta','net_share'=>'Participación de base neta (%)'];
    $labels+=['source_view'=>'Comprobantes del mes'];
    foreach ($labels as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['documents','covered','gross','credits','net','gross_units','returned_units','net_units','net_average','sales_documents','average_base','net_share'],true)];
    }
    $warnings=[
        'Los montos son bases ERP sin IGV, agrupadas por moneda original y fecha de emisión; no se convierten ni se suman monedas.',
        'La conciliación fiscal y de importes es la de R01; el estado registrado no acredita ambiente SUNAT ni reemplaza XML y CDR.',
        'El canal es el valor actualmente guardado en factura o boleta. Las notas usan el canal actual del comprobante de origen, aunque se emitan en otro período; no se reconstruye el canal histórico.',
        'Documentos sin canal se muestran como Sin asignar. Los códigos registrados se muestran literalmente, incluso si están inactivos; no se asigna un canal inferido.',
        'Sin documentos conciliados el importe es N/D, no cero. Cobertura significa documentos conciliados sobre consultados por grupo, no cobertura de todas las ventas reales.',
        'Por SKU se restan solo devoluciones documentadas con artículo de origen y cantidad comprobables. Sin cobertura completa o con anulación ambigua se omite el neto. La base neta media incluye las notas del mes aunque correspondan a ventas anteriores.',
        'El enlace a R01 muestra todos los canales de la moneda y período del mes; no filtra el canal de esta fila.',
    ];
    if ($bySku) $warnings[]='El detalle usa el artículo registrado en cada línea y no verifica que el artículo de una nota coincida con el de su origen. Documentos sin líneas o sin artículo identificable se muestran aparte; los conteos de documentos se repiten entre artículos y no se suman. Los KPI y gráficos se calculan una vez por documento. R01 muestra importes del documento completo aunque se filtre por artículo.';
    if ($bySku) $warnings[]='Las unidades facturadas son brutas, solo de facturas y boletas conciliadas; no descuentan notas ni prueban salida física. No se muestra cantidad si no se identifica el artículo y no se acreditan cambios históricos de unidad.';
    if (!$bySku) $warnings[]='La base media por comprobante es la base sin IGV de facturas y boletas conciliadas dividida entre su número; no descuenta notas de crédito y no mide el ticket neto ni pedidos.';
    if (!$bySku) $warnings[]='La participación divide la base neta conciliada del canal entre la base neta conciliada de todos los canales que cumplen los filtros, en el mismo mes y moneda. Si hay un canal neto negativo o el total no es positivo, queda N/D; los documentos no conciliados no forman parte del importe.';
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'kpis'=>[],'charts'=>[],'warnings'=>$warnings];
    $tables=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('tbl_custom_field_definition','tbl_custom_field_value')")->fetchColumn();
    if ($tables!==2) { $result['warnings'][]='No está disponible la fuente de canales personalizados.';return $result; }
    $definitions=(int)$pdo->query("SELECT COUNT(DISTINCT entity) FROM tbl_custom_field_definition WHERE field_key='canal_venta' AND entity IN ('invoice','receipt')")->fetchColumn();
    if ($definitions<2) $warnings[]='La definición de canal falta en facturas o boletas; esos documentos se muestran sin asignar.';
    $sourceFilters=app_reporting_filters(['date_from'=>$filters['date_from'],'date_to'=>$filters['date_to'],'currency'=>$filters['currency']],app_reporting_catalog()['R01']);
    $source=app_reporting_sales_net($pdo,$sourceFilters,false,true);
    if (!isset($source['sql'],$source['params'])) { $result['warnings'][]='No está disponible la fuente fiscal de R01.';return $result; }
    $params=$source['params'];$where='1=1';
    if ($filters['q']!=='') { $where="LOCATE(?,CASE WHEN channel_code='' THEN 'Sin asignar' ELSE channel_code END)>0";$params[]=$filters['q']; }
    $channelCte=$source['sql'].", channel_documents AS (
        SELECT c.*,COALESCE(NULLIF(TRIM(v.field_value),''),'') AS channel_code
        FROM classified c
        LEFT JOIN tbl_invoice oi ON c.doc_type='credit_note' AND c.ref_type=1 AND oi.id=c.ref_id
        LEFT JOIN tbl_receipt ob ON c.doc_type='credit_note' AND c.ref_type=2 AND ob.id=c.ref_id
        LEFT JOIN tbl_custom_field_definition d ON d.field_key='canal_venta' AND d.entity=(CASE
            WHEN c.doc_type='credit_note' AND oi.id IS NOT NULL THEN 'invoice'
            WHEN c.doc_type='credit_note' AND ob.id IS NOT NULL THEN 'receipt'
            WHEN c.doc_type IN ('invoice','receipt') THEN c.doc_type ELSE '' END)
        LEFT JOIN tbl_custom_field_value v ON v.field_definition_id=d.id AND v.entity=d.entity AND v.record_id=(CASE
            WHEN c.doc_type='credit_note' THEN c.ref_id ELSE c.id END)
    ) ";
    $documentCte=$channelCte.", grouped AS (
        SELECT DATE_FORMAT(doc_date,'%Y-%m') AS month,channel_code,normalized_currency AS currency,
        COUNT(*) AS documents,SUM(classification='Base ERP conciliada') AS covered,
        SUM(classification='Base ERP conciliada' AND doc_type<>'credit_note') AS sales_documents,
        SUM(CASE WHEN classification='Base ERP conciliada' AND doc_type<>'credit_note' THEN total_sub ELSE 0 END) AS gross_raw,
        SUM(CASE WHEN classification='Base ERP conciliada' AND doc_type='credit_note' THEN total_sub ELSE 0 END) AS credits_raw
        FROM channel_documents WHERE {$where} GROUP BY DATE_FORMAT(doc_date,'%Y-%m'),channel_code,normalized_currency
    ) ";
    $cte=$documentCte;
    if ($bySku) {
        $cte=$channelCte.", sku_lines AS (
            SELECT 'invoice' AS line_type,invoice_id AS document_id,item_id,item_quantity,item_discounted_total FROM tbl_invoice_detail
            UNION ALL SELECT 'receipt',receipt_id,item_id,item_quantity,item_discounted_total FROM tbl_receipt_detail
            UNION ALL SELECT 'credit_note',credit_note_id,item_id,item_quantity,item_discounted_total FROM tbl_credit_note_detail
        ), return_check AS (
            SELECT n.referenced_doc_type_id AS ref_type,n.referenced_doc_id AS ref_id,d.item_id,
                SUM(d.item_quantity) AS returned,MIN(d.item_quantity) AS minimum_qty
            FROM tbl_credit_note n JOIN tbl_credit_note_detail d ON d.credit_note_id=n.id
            WHERE n.status IN (1,3) AND n.reason IN ('DEVOLUCION_ITEM','DEVOLUCION_TOTAL')
            GROUP BY n.referenced_doc_type_id,n.referenced_doc_id,d.item_id
        ), grouped AS (
            SELECT DATE_FORMAT(c.doc_date,'%Y-%m') AS month,c.channel_code,c.normalized_currency AS currency,
                COALESCE(NULLIF(l.item_id,0),0) AS product_id,
                COUNT(DISTINCT c.doc_type,c.id) AS documents,
                COUNT(DISTINCT CASE WHEN c.classification='Base ERP conciliada' THEN CONCAT(c.doc_type,':',c.id) END) AS covered,
                SUM(CASE WHEN c.classification='Base ERP conciliada' AND c.doc_type<>'credit_note' THEN l.item_quantity ELSE 0 END) AS gross_units_raw,
                SUM(CASE WHEN c.doc_type='credit_note' AND note.reason IN ('DEVOLUCION_ITEM','DEVOLUCION_TOTAL') THEN l.item_quantity ELSE 0 END) AS returned_raw,
                SUM(CASE WHEN c.doc_type<>'credit_note' OR note.reason='DISMINUCION_VALOR' THEN 0
                    WHEN note.reason IN ('DEVOLUCION_ITEM','DEVOLUCION_TOTAL') AND rc.minimum_qty>0 AND rc.returned<=(
                        SELECT SUM(original.item_quantity) FROM sku_lines original WHERE original.document_id=c.ref_id
                        AND original.line_type=IF(c.ref_type=1,'invoice','receipt') AND original.item_id=l.item_id
                    ) THEN 0 ELSE 1 END) AS ambiguous,
                SUM(CASE WHEN c.classification='Base ERP conciliada' AND c.doc_type<>'credit_note' THEN l.item_discounted_total ELSE 0 END) AS gross_raw,
                SUM(CASE WHEN c.classification='Base ERP conciliada' AND c.doc_type='credit_note' THEN l.item_discounted_total ELSE 0 END) AS credits_raw
            FROM channel_documents c LEFT JOIN sku_lines l ON l.line_type=c.doc_type AND l.document_id=c.id
            LEFT JOIN tbl_credit_note note ON c.doc_type='credit_note' AND note.id=c.id
            LEFT JOIN return_check rc ON rc.ref_type=c.ref_type AND rc.ref_id=c.ref_id AND rc.item_id=l.item_id
            WHERE {$where} GROUP BY DATE_FORMAT(c.doc_date,'%Y-%m'),c.channel_code,c.normalized_currency,COALESCE(NULLIF(l.item_id,0),0)
        ) ";
    }
    $query=$pdo->prepare($cte.'SELECT COUNT(*) FROM grouped');$query->execute($params);$total=(int)$query->fetchColumn();
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='month'?'month,channel_code,currency':'channel_code,month,currency';
    $select=$bySku?"SELECT grouped.*,p.code AS current_product_code FROM grouped LEFT JOIN tbl_product p ON p.id=grouped.product_id":"SELECT grouped.*,
        SUM(CASE WHEN covered>0 THEN gross_raw-credits_raw ELSE 0 END) OVER (PARTITION BY month,currency) AS share_total,
        SUM(CASE WHEN covered>0 AND gross_raw-credits_raw<0 THEN 1 ELSE 0 END) OVER (PARTITION BY month,currency) AS share_negative
        FROM grouped";
    $query=$pdo->prepare($cte.$select." ORDER BY {$order}".($bySku?',product_id':'')." LIMIT {$size} OFFSET ".(($page-1)*$size));
    $query->execute($params);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['channel']=$row['channel_code']===''?'Sin asignar':'Canal: '.$row['channel_code'];
        $row['currency']=$row['currency']!==''?$row['currency']:'No reconocida';
        if ($bySku) {
            $row['product_code']=(int)$row['product_id']<=0?'Sin artículo identificado':($row['current_product_code']!==null?$row['current_product_code']:'Artículo no reconocido #'.$row['product_id']);
            $row['gross_units']=$row['current_product_code']!==null && (int)$row['covered']>0?(float)$row['gross_units_raw']:null;
            $valid=$row['gross_units']!==null && $row['covered']==$row['documents'] && !(int)$row['ambiguous'];
            $row['returned_units']=$valid?(float)$row['returned_raw']:null;
            $row['net_units']=$valid?round($row['gross_units']-$row['returned_units'],6):null;
            unset($row['returned_raw'],$row['ambiguous']);
        }
        $row['documents']=(int)$row['documents'];$row['covered']=(int)$row['covered'];
        $row['gross']=$row['covered']?round((float)$row['gross_raw'],2):null;
        $row['credits']=$row['covered']?round((float)$row['credits_raw'],2):null;
        $row['net']=$row['covered']?round((float)$row['gross_raw']-(float)$row['credits_raw'],2):null;
        if (!$bySku) {
            $row['sales_documents']=(int)$row['sales_documents'];
            $row['net_average']=$row['sales_documents'] && $row['covered']===$row['documents']?round($row['net']/$row['sales_documents'],2):null;
            $row['average_base']=$row['sales_documents']?round((float)$row['gross_raw']/$row['sales_documents'],2):null;
            $row['net_share']=$row['covered'] && (float)$row['share_total']>0 && !(int)$row['share_negative']
                ?round(100*((float)$row['gross_raw']-(float)$row['credits_raw'])/(float)$row['share_total'],2):null;
        }
        $row['source_view']='Sin detalle por moneda';
        if (in_array($row['currency'],['PEN','USD','EUR'],true)) {
            $row['source_view']='Ver comprobantes de todos los canales';
            if (!$export) {
                $first=max($filters['date_from'],$row['month'].'-01');
                $last=min($filters['date_to'],(new DateTimeImmutable($row['month'].'-01'))->modify('last day of this month')->format('Y-m-d'));
                $row['source_view_path']='/views/reportes/analisis?'.http_build_query(['report'=>'R01','linked'=>'1',
                    'date_from'=>$first,'date_to'=>$last,'currency'=>$row['currency']]+($bySku && (int)$row['product_id']>0?['product_id'=>(int)$row['product_id']]:[]));
                if ($bySku && (int)$row['product_id']>0) $row['source_view']='Ver comprobantes del artículo, todos los canales';
            }
        }
        unset($row['channel_code'],$row['gross_raw'],$row['credits_raw'],$row['current_product_code'],$row['gross_units_raw'],$row['share_total'],$row['share_negative']);
    }
    unset($row);
    $query=$pdo->prepare($documentCte.'SELECT currency,SUM(documents) AS documents,SUM(covered) AS covered,SUM(gross_raw-credits_raw) AS net FROM grouped GROUP BY currency ORDER BY currency');
    $query->execute($params);$kpis=[];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $group) {
        $currency=$group['currency']!==''?$group['currency']:'No reconocida';$covered=(int)$group['covered'];$documents=(int)$group['documents'];
        $kpis[]=['label'=>'Base neta ERP conciliada','value'=>$covered?round((float)$group['net'],2):null,'unit'=>$currency,'sample_size'=>$covered];
        $kpis[]=['label'=>'Cobertura de documentos','value'=>$documents?round(100*$covered/$documents,2):null,'unit'=>'% · '.$currency,'numerator'=>$covered,'denominator'=>$documents];
    }
    if (!$export && $total) {
        $query=$pdo->prepare($documentCte."SELECT month,currency,SUM(covered) AS covered,SUM(gross_raw-credits_raw) AS net
            FROM grouped WHERE currency IN ('PEN','USD','EUR') GROUP BY month,currency HAVING SUM(covered)>0 ORDER BY currency,month");
        $query->execute($params);$series=[];$previous=[];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $point) {
            $currency=$point['currency'];$month=DateTimeImmutable::createFromFormat('!Y-m',$point['month']);
            $series[$currency][]=['label'=>$point['month'].'-01','value'=>round((float)$point['net'],2),
                'evaluated_rows'=>(int)$point['covered'],'break_before'=>isset($previous[$currency]) && $previous[$currency]->modify('+1 month')->format('Y-m')!==$point['month']];
            $previous[$currency]=$month;
        }
        foreach ($series as $currency=>$points) $result['charts'][]=['title'=>'Evolución de base neta conciliada · '.$currency,
            'kind'=>'line','continuous'=>true,'unit'=>$currency,'series'=>$points];
    }
    $result['rows']=$rows;$result['kpis']=$kpis;$result['warnings']=$warnings;
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>'Original','state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'];
    return $result;
}
