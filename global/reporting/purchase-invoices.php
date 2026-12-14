<?php

/** R17: base por factura de proveedor; órdenes y recepciones no se suman. */
function app_reporting_purchase_invoices(PDO $pdo, array $filters, bool $export): array
{
    $byProvider=$filters['grain']==='provider';
    $byLine=$filters['grain']==='line';
    $labels=['document'=>'Factura de proveedor','supplier_reference'=>'Referencia de proveedor','date'=>'Emisión',
        'provider'=>'Proveedor','purchase_type'=>'Tipo','subtype'=>'Modalidad','status'=>'Estado','currency'=>'Moneda original',
        'coverage'=>'Cobertura','base'=>'Base conciliada sin IGV','tax'=>'Impuesto registrado','total'=>'Total registrado'];
    if ($byLine) {
        unset($labels['tax'],$labels['total']);
        $labels['base']='Base de línea conciliada sin IGV';$labels['item_code']='Código registrado';
        $labels['item_description']='Artículo o servicio registrado';$labels['item_unit']='Unidad registrada';
        $labels['item_quantity']='Cantidad registrada';$labels['item_price']='Precio unitario registrado';
        $labels['item_discount']='Descuento (%)';$labels['project']='Proyecto';$labels['cost_center']='Centro de costo';
    }
    if ($byProvider) {
        $labels=['provider_code'=>'Código de proveedor','provider'=>'Proveedor','position'=>'Puesto','currency'=>'Moneda original',
            'purchase_type'=>'Tipo','documents'=>'Facturas','covered'=>'Conciliadas','exceptions'=>'Excepciones',
            'base'=>'Base conciliada sin IGV','first_date'=>'Primera emisión','last_date'=>'Última emisión'];
    }
    if (!$byProvider) $labels+=['reference_check'=>'Control de referencia','fiscal_check'=>'Validación fiscal','provider_credits'=>'Notas de proveedor'];
    $columns=[];foreach ($labels as $key=>$label) $columns[]=['key'=>$key,'label'=>$label,
        'numeric'=>in_array($key,['position','documents','covered','exceptions','base','tax','total','item_quantity','item_price','item_discount'],true)];
    $warnings=[
        'Se consideran las facturas de proveedor por fecha de emisión y moneda original. Órdenes y recepciones no se suman como compras.',
        'El importe se incluye solo con estado aprobado o recibido, proveedor identificable, tipo y moneda reconocidos y cabecera y líneas conciliadas. Las excepciones quedan visibles con importe N/D.',
        'Las facturas de reserva se cuentan como documentos registrados, no como recepción física. Los servicios se identifican según el tipo de documento.',
        'No se comprueba el comprobante del proveedor contra SUNAT ni se descuentan notas de crédito de proveedor; no representa gasto contable definitivo.',
        'El ranking muestra hasta diez proveedores por moneda y tipo, con nombre actual del maestro; incluye solo bases conciliadas.',
    ];
    if ($byProvider) {
        $warnings[]='La tabla incluye todos los proveedores por moneda y tipo. El puesto se calcula por base conciliada de mayor a menor, con desempate por ID. Sin facturas conciliadas, el puesto y la base quedan sin valor.';
        $warnings[]='Las fechas y el recuento incluyen las excepciones. El orden por emisión usa la primera fecha para el orden antiguo y la última para el reciente.';
    }
    if ($byLine) $warnings[]='Las filas representan líneas registradas, no recepciones físicas. Los KPI y gráficos cuentan facturas una sola vez. La base por línea se muestra solo si toda la factura está conciliada; no se atribuye impuesto por línea.';
    if ($filters['product_id']) $warnings[]='El filtro selecciona facturas que contienen el artículo; las cifras y el detalle incluyen la factura completa y sus demás líneas.';
    $currency=app_report_currency_sql('p.currency');
    $where='p.issue_date>=? AND p.issue_date<DATE_ADD(?,INTERVAL 1 DAY)';$params=[$filters['date_from'],$filters['date_to']];
    if ($filters['currency']!=='') { $where.=" AND {$currency}=?";$params[]=$filters['currency']; }
    if ($filters['purchase_type']!=='') { $where.=' AND p.type=?';$params[]=$filters['purchase_type']==='goods'?1:2; }
    if ($filters['provider_id']) { $where.=' AND p.provider_id=?';$params[]=$filters['provider_id']; }
    if ($filters['product_id']) { $where.=' AND EXISTS (SELECT 1 FROM tbl_purchase_detail matched WHERE matched.purchase_id=p.id AND matched.item_id=?)';$params[]=$filters['product_id']; }
    if ($filters['q']!=='') { $where.=" AND LOCATE(?,CONCAT_WS(' ',p.number,p.supplier_reference,v.code,v.business_name))>0";$params[]=$filters['q']; }
    $cte="WITH selected AS (SELECT p.*,v.business_name AS provider_name,v.code AS provider_code,{$currency} AS normalized_currency
        FROM tbl_purchase p LEFT JOIN tbl_provider v ON v.id=p.provider_id WHERE {$where}),
        detail_totals AS (SELECT d.purchase_id,COUNT(*) AS line_count,SUM(d.item_discounted_total) AS line_base,
            SUM(d.item_quantity IS NULL OR d.item_unit_price IS NULL OR d.item_discount_rate IS NULL OR d.item_discounted_total IS NULL
                OR d.item_quantity<=0 OR d.item_unit_price<0 OR d.item_discount_rate<0 OR d.item_discount_rate>100
                OR d.item_discounted_total<0 OR ABS(d.item_discounted_total-ROUND(d.item_quantity*d.item_unit_price*(1-d.item_discount_rate/100),2))>0.011) AS bad_lines
            FROM tbl_purchase_detail d JOIN selected p ON p.id=d.purchase_id GROUP BY d.purchase_id),
        classified AS (SELECT p.*,CASE
            WHEN p.status NOT IN ('Aprobado','Parcial','Atendido') OR p.status IS NULL THEN 'Documento no aprobado o no vigente'
            WHEN p.type NOT IN (1,2) OR p.type IS NULL THEN 'Tipo no reconocido'
            WHEN p.document_subtype NOT IN ('STANDARD','RESERVE') OR p.document_subtype IS NULL THEN 'Modalidad no reconocida'
            WHEN p.provider_name IS NULL THEN 'Proveedor no identificado'
            WHEN p.normalized_currency NOT IN ('PEN','USD','EUR') OR p.normalized_currency IS NULL THEN 'Moneda no reconocida'
            WHEN p.total_purchase IS NULL OR p.total_tax IS NULL OR p.total_net IS NULL OR p.total_purchase<0 OR p.total_tax<0 OR p.total_net<0
                OR ABS(p.total_purchase+p.total_tax-p.total_net)>0.011 THEN 'Cabecera no conciliada'
            WHEN d.line_count IS NULL OR d.bad_lines>0 OR ABS(d.line_base-p.total_purchase)>0.011 THEN 'Líneas no conciliadas'
            ELSE 'Base ERP conciliada' END AS coverage
        FROM selected p LEFT JOIN detail_totals d ON d.purchase_id=p.id) ";
    // Tabla y gráfico usan los mismos puestos antes de paginar o limitar a diez.
    $providerCte=$cte.", provider_totals AS (
        SELECT provider_id,provider_code,provider_name,normalized_currency AS currency,type,
            MIN(issue_date) AS first_date,MAX(issue_date) AS last_date,COUNT(*) AS documents,
            SUM(coverage='Base ERP conciliada') AS covered,
            SUM(CASE WHEN coverage='Base ERP conciliada' THEN total_purchase END) AS base
        FROM classified GROUP BY provider_id,provider_code,provider_name,normalized_currency,type
    ), ranked AS (
        SELECT provider_totals.*,CASE WHEN covered>0 THEN
            ROW_NUMBER() OVER (PARTITION BY currency,type ORDER BY base DESC,provider_id)
        END AS row_number_value FROM provider_totals
    ) ";
    if ($byProvider) {
        $q=$pdo->prepare($providerCte.'SELECT COUNT(*) FROM ranked');
        $q->execute($params);
        $total=(int)$q->fetchColumn();
        [$page,$size]=app_reporting_page($filters,$total,$export);
        $order=match ($filters['sort']) {
            'oldest'=>'first_date,', 'newest'=>'last_date DESC,', default=>'',
        };
        $order.='currency,type,row_number_value IS NULL,row_number_value,provider_id';
        $q=$pdo->prepare($providerCte."SELECT * FROM ranked ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
        $q->execute($params);
        $rows=[];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $covered=(int)$item['covered'];
            $rows[]=[
                'position'=>$covered?(int)$item['row_number_value']:null,
                'provider_code'=>$item['provider_code'],'provider'=>$item['provider_name']??'Proveedor no identificado',
                'currency'=>$item['currency']?:'No reconocida',
                'purchase_type'=>match ((int)$item['type']) {1=>'Mercancías',2=>'Servicios',default=>'No reconocido'},
                'documents'=>(int)$item['documents'],'covered'=>$covered,'exceptions'=>(int)$item['documents']-$covered,
                'base'=>$covered?round((float)$item['base'],2):null,
                'first_date'=>$item['first_date'],'last_date'=>$item['last_date'],
            ];
        }
    } else {
        $lineJoin=$byLine?' LEFT JOIN tbl_purchase_detail line ON line.purchase_id=c.id ':'';
        $q=$pdo->prepare($cte.($byLine?'SELECT COUNT(*) FROM classified c '.$lineJoin:'SELECT COUNT(*) FROM classified'));$q->execute($params);$total=(int)$q->fetchColumn();
        [$page,$size]=app_reporting_page($filters,$total,$export);
        $order=$filters['sort']==='oldest'?'c.issue_date,c.id':'c.issue_date DESC,c.id DESC';
        if ($byLine) $order.=',line.id';
        $lineSelect=$byLine?',line.id AS detail_id,line.item_code,line.item_description,line.item_unit_value,line.item_quantity,line.item_unit_price,line.item_discount_rate,line.item_discounted_total,line.project_code,line.cost_center_code':'';
        $q=$pdo->prepare($cte."SELECT c.*,CASE
            WHEN TRIM(COALESCE(c.supplier_reference,''))='' THEN 'Sin referencia'
            WHEN EXISTS(SELECT 1 FROM tbl_purchase other WHERE other.provider_id=c.provider_id
                AND other.id<>c.id AND UPPER(TRIM(other.supplier_reference))=UPPER(TRIM(c.supplier_reference))) THEN 'Repetida para el proveedor'
            ELSE 'Referencia única' END AS reference_check {$lineSelect} FROM classified c {$lineJoin} ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));$q->execute($params);
        $rows=[];foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $covered=$item['coverage']==='Base ERP conciliada';
            $row=['reference_check'=>$item['reference_check'],'fiscal_check'=>'Sin cotejo con SUNAT',
                'provider_credits'=>null,'document'=>$item['number'],'supplier_reference'=>$item['supplier_reference'],'date'=>$item['issue_date'],
                'provider'=>$item['provider_name']??'Proveedor no identificado',
                'purchase_type'=>match ((int)$item['type']) {1=>'Mercancías',2=>'Servicios',default=>'No reconocido'},
                'subtype'=>match ($item['document_subtype']) {'STANDARD'=>'Estándar','RESERVE'=>'Reserva',default=>'No reconocida'},
                'status'=>$item['status'],'currency'=>$item['normalized_currency']?:'No reconocida','coverage'=>$item['coverage'],
                'base'=>$covered?round((float)$item['total_purchase'],2):null,
                'tax'=>$covered?round((float)$item['total_tax'],2):null,'total'=>$covered?round((float)$item['total_net'],2):null];
            if ($byLine) {
                $hasLine=$item['detail_id']!==null;
                $row['base']=$covered && $hasLine && $item['item_discounted_total']!==null?round((float)$item['item_discounted_total'],2):null;
                $row['item_code']=$hasLine?($item['item_code']?:'Sin código registrado'):'Sin línea registrada';
                $row['item_description']=$hasLine?($item['item_description']?:'Sin descripción registrada'):'Sin línea registrada';
                $row['item_unit']=$hasLine?($item['item_unit_value']?:'Sin unidad registrada'):null;
                $row['item_quantity']=$hasLine && $item['item_quantity']!==null?(float)$item['item_quantity']:null;
                $row['item_price']=$hasLine && $item['item_unit_price']!==null?(float)$item['item_unit_price']:null;
                $row['item_discount']=$hasLine && $item['item_discount_rate']!==null?(float)$item['item_discount_rate']:null;
                $row['project']=$hasLine?($item['project_code']?:'Sin asignar'):null;
                $row['cost_center']=$hasLine?($item['cost_center_code']?:'Sin asignar'):null;
                unset($row['tax'],$row['total']);
            }
            if (!$export) $row['document_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>'purchase','id'=>(int)$item['id']]);
            $rows[]=$row;
        }
    }
    $q=$pdo->prepare($cte."SELECT normalized_currency AS currency,type,COUNT(*) AS total,
        SUM(coverage='Base ERP conciliada') AS covered,SUM(CASE WHEN coverage='Base ERP conciliada' THEN total_purchase ELSE 0 END) AS base
        FROM classified GROUP BY normalized_currency,type ORDER BY normalized_currency,type");$q->execute($params);
    $kpis=[];foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $group) {
        $unit=($group['currency']?:'No reconocida').' · '.match ((int)$group['type']) {1=>'Mercancías',2=>'Servicios',default=>'Tipo no reconocido'};
        $covered=(int)$group['covered'];$count=(int)$group['total'];
        $kpis[]=['label'=>'Base de facturas conciliadas','value'=>$covered?round((float)$group['base'],2):null,'unit'=>$unit,'sample_size'=>$covered];
        $kpis[]=['label'=>'Cobertura de facturas','value'=>$count?round(100*$covered/$count,2):null,'unit'=>'% · '.$unit,'numerator'=>$covered,'denominator'=>$count];
    }
    $charts=[];
    if (!$export && $total) {
        $q=$pdo->prepare($cte."SELECT DATE_FORMAT(issue_date,'%Y-%m') AS month,normalized_currency AS currency,type,
            COUNT(*) AS covered,SUM(total_purchase) AS base FROM classified WHERE coverage='Base ERP conciliada'
            GROUP BY DATE_FORMAT(issue_date,'%Y-%m'),normalized_currency,type ORDER BY normalized_currency,type,month");
        $q->execute($params);$series=[];$previous=[];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $point) {
            $group=$point['currency'].' · '.((int)$point['type']===1?'Mercancías':'Servicios');
            $month=DateTimeImmutable::createFromFormat('!Y-m',$point['month']);
            $series[$group][]=['label'=>$point['month'].'-01','value'=>round((float)$point['base'],2),
                'evaluated_rows'=>(int)$point['covered'],'break_before'=>isset($previous[$group]) && $previous[$group]->modify('+1 month')->format('Y-m')!==$point['month']];
            $previous[$group]=$month;
        }
        foreach ($series as $unit=>$points) $charts[]=['title'=>'Base conciliada · '.$unit,'kind'=>'line','continuous'=>true,'unit'=>$unit,'series'=>$points];
        $q=$pdo->prepare($providerCte."SELECT * FROM ranked WHERE row_number_value<=10 ORDER BY currency,type,row_number_value");
        $q->execute($params);$rankings=[];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $point) {
            $kind=(int)$point['type']===1?'goods':'service';$label=$kind==='goods'?'Mercancías':'Servicios';
            $unit=$point['currency'].' · '.$label;
            $rankingPoint=['label'=>trim((string)$point['provider_code'].' · '.(string)$point['provider_name']),
                'value'=>round((float)$point['base'],2),'evaluated_rows'=>(int)$point['covered']];
            if ((int)$point['provider_id']>0) $rankingPoint['filter']=['provider_id'=>(int)$point['provider_id'],'currency'=>$point['currency'],'purchase_type'=>$kind];
            $rankings[$unit][]=$rankingPoint;
        }
        foreach ($rankings as $unit=>$points) $charts[]=['title'=>'Proveedores por base conciliada (hasta 10) · '.$unit,'unit'=>$unit,'series'=>$points];
    }
    return ['meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>'Original','state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'],
        'columns'=>$columns,'rows'=>$rows,'kpis'=>$kpis,'charts'=>$charts,'warnings'=>$warnings];
}
