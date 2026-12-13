<?php

/** One row per quote. Dates measure registration, never a guessed historical state. */
function app_reporting_quotations(PDO $pdo, array $filters, bool $export, bool $metricsOnly = false): array
{
    $days = $filters['maturity'] === '' ? 30 : (int) $filters['maturity'];
    $where = 'q.date >= ? AND q.date < DATE_ADD(?, INTERVAL 1 DAY)';
    $params = [$filters['date_from'], $filters['date_to']];
    if ($filters['q'] !== '') {
        $where .= " AND LOCATE(?, CONCAT_WS(' ',q.number,q.name,q.ruc)) > 0";
        $params[] = $filters['q'];
    }
    if ($filters['seller_id']) {
        $where .= ' AND q.seller_id = ?';
        $params[] = $filters['seller_id'];
    }
    // A direct foreign key is evidence too; UNION removes duplicate evidence per document.
    $targets = [];
    $exceptions = [];
    foreach ([
        'sales_order'=>['tbl_sales_order', "t.status IN ('Pendiente','Confirmada','Atendida')", "t.status IN ('Pendiente','Confirmada','Atendida','Anulada')", 'CONVERSION'],
        'invoice'=>['tbl_invoice', 't.status IN (1,3)', 't.status IN (1,2,3,4)', 'DIRECT_CONVERSION'],
        'receipt'=>['tbl_receipt', 't.status IN (1,3)', 't.status IN (1,2,3,4)', 'DIRECT_CONVERSION'],
    ] as $type => [$table,$active,$known,$relation]) {
        $targets[] = "SELECT q.id AS quote_id,'{$type}' AS target_type,t.id AS target_id,t.registration_date AS observed_at
            FROM cohort q JOIN {$table} t ON t.quotation_id=q.id WHERE {$active}";
        $targets[] = "SELECT q.id,'{$type}',t.id,f.registration_date
            FROM cohort q JOIN tbl_document_flow f ON f.source_type='quotation' AND f.source_id=q.id
            AND f.target_type='{$type}' AND f.relationship_type='{$relation}'
            JOIN {$table} t ON t.id=f.target_id AND (t.quotation_id IS NULL OR t.quotation_id=0 OR t.quotation_id=q.id)
            WHERE {$active}";
        $exceptions[] = "SELECT q.id AS quote_id, CASE
                WHEN t.status IS NULL OR NOT ({$known}) THEN 'Estado de destino desconocido'
                ELSE 'Registro de destino anterior a la emisión o sin fecha' END AS issue
            FROM cohort q JOIN {$table} t ON t.quotation_id=q.id
            WHERE t.status IS NULL OR NOT ({$known}) OR t.registration_date IS NULL
                OR t.registration_date < q.date";
        $exceptions[] = "SELECT q.id AS quote_id, CASE
                WHEN t.id IS NULL THEN 'Destino ausente'
                WHEN t.quotation_id IS NOT NULL AND t.quotation_id<>0 AND t.quotation_id<>q.id THEN 'Origen contradictorio'
                WHEN f.relationship_type<>'{$relation}' THEN 'Tipo de relación desconocido'
                WHEN t.status IS NULL OR NOT ({$known}) THEN 'Estado de destino desconocido'
                ELSE 'Registro de relación anterior a la emisión o sin fecha' END AS issue
            FROM cohort q JOIN tbl_document_flow f ON f.source_type='quotation' AND f.source_id=q.id
                AND f.target_type='{$type}' LEFT JOIN {$table} t ON t.id=f.target_id
            WHERE t.id IS NULL OR (t.quotation_id IS NOT NULL AND t.quotation_id<>0 AND t.quotation_id<>q.id)
                OR f.relationship_type<>'{$relation}' OR t.status IS NULL OR NOT ({$known})
                OR f.registration_date IS NULL OR f.registration_date < q.date";
    }
    $targetSql = implode(' UNION ', $targets);
    $exceptionSql = implode(' UNION ', $exceptions);
    $stateConditions = [
        'eligible' => "classification IN ('Convertida','Sin conversión vigente en ventana')",
        'converted' => "classification='Convertida'",
        'not_converted' => "classification='Sin conversión vigente en ventana'",
        'inconsistent' => "classification='Evidencia inconsistente'",
        'immature' => "classification='Cohorte inmadura'",
        'cancelled' => "classification='Anulada o cancelada'",
        'unknown' => "classification='Estado desconocido'",
    ];
    $stateScope = $stateConditions[$filters['cohort_state']] ?? '1=1';
    // A day window includes the issue date and the following N calendar dates in Lima.
    $cte = "WITH cohort AS (SELECT q.id,q.number,q.date,q.name,q.ruc,q.seller_id,q.status,q.currency,q.total_net
                FROM tbl_quotation q WHERE {$where}),
        candidates AS ({$targetSql}),
        exceptions AS ({$exceptionSql}),
        issues AS (SELECT quote_id, GROUP_CONCAT(DISTINCT issue ORDER BY issue SEPARATOR '; ') AS evidence_issue
            FROM exceptions GROUP BY quote_id),
        per_quote AS (SELECT q.id, MIN(CASE WHEN c.observed_at >= q.date
            AND c.observed_at < DATE_ADD(DATE_ADD(q.date,INTERVAL {$days} DAY),INTERVAL 1 DAY)
            THEN c.observed_at END) AS first_conversion
            FROM cohort q LEFT JOIN candidates c ON c.quote_id=q.id GROUP BY q.id),
        results AS (SELECT q.*,p.first_conversion,i.evidence_issue,
            CASE WHEN q.status IN (2,4) THEN 'Anulada o cancelada'
                 WHEN q.status NOT IN (1,3) OR q.status IS NULL THEN 'Estado desconocido'
                 WHEN DATE_ADD(q.date,INTERVAL {$days} DAY) >= CURDATE() THEN 'Cohorte inmadura'
                 WHEN i.evidence_issue IS NOT NULL THEN 'Evidencia inconsistente'
                 WHEN p.first_conversion IS NOT NULL THEN 'Convertida'
                 ELSE 'Sin conversión vigente en ventana' END AS classification
            FROM cohort q JOIN per_quote p ON p.id=q.id LEFT JOIN issues i ON i.quote_id=q.id),
        filtered AS (SELECT * FROM results WHERE {$stateScope}) ";
    $statement = $pdo->prepare($cte . "SELECT COUNT(*) AS total,
        SUM(classification IN ('Convertida','Sin conversión vigente en ventana')) AS eligible,
        SUM(classification='Convertida') AS converted,
        SUM(classification='Evidencia inconsistente') AS inconsistent,
        AVG(CASE WHEN classification='Convertida' THEN TIMESTAMPDIFF(SECOND,date,first_conversion)/86400 END) AS mean_days
        FROM filtered");
    $statement->execute($params);
    $stats = $statement->fetch();
    $total = (int)$stats['total'];
    $eligible = (int)$stats['eligible'];
    $converted = (int)$stats['converted'];
    $rateKpi=['label'=>'Tasa observada','value'=>$eligible ? round(100*$converted/$eligible,2) : null,'unit'=>'%',
        'numerator'=>$converted,'denominator'=>$eligible,'sample_size'=>$eligible,'filter'=>['cohort_state'=>'eligible']];
    if ($metricsOnly) return ['meta'=>['state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'],'kpis'=>[$rateKpi]];
    $lines = $filters['grain'] === 'line';
    $lineEngine = !$lines || app_document_engine_available($pdo);
    $tableTotal = $total;
    if ($lines) {
        $statement = $pdo->prepare($cte . 'SELECT COUNT(*) FROM filtered q JOIN tbl_quotation_detail l ON l.quotation_id=q.id');
        $statement->execute($params);
        $tableTotal = (int)$statement->fetchColumn();
    }
    [$page,$size] = app_reporting_page($filters,$tableTotal,$export);
    $order = $filters['sort'] === 'oldest' ? 'q.date,q.id' : 'q.date DESC,q.id DESC';
    if (!$lines) {
        $statement = $pdo->prepare($cte . "SELECT q.* FROM filtered q ORDER BY {$order} LIMIT {$size} OFFSET " . (($page-1)*$size));
    } else {
        $lineFields = "NULL AS applied_qty, 'Motor de aplicaciones no disponible' AS line_evidence";
        if ($lineEngine) {
            $lineFields = "CASE WHEN q.status NOT IN (1,3) OR q.status IS NULL OR a.invalid_count>0 OR a.applied_qty>l.item_quantity+0.000001
                    OR q.evidence_issue IS NOT NULL THEN NULL ELSE a.applied_qty END AS applied_qty,
                CASE WHEN q.evidence_issue IS NOT NULL THEN 'Cabecera con evidencia inconsistente'
                    WHEN a.app_count IS NOT NULL AND (q.status NOT IN (1,3) OR q.status IS NULL) THEN 'Cotización no vigente con aplicaciones activas'
                    WHEN a.invalid_count>0 THEN 'Aplicación de línea inconsistente'
                    WHEN a.applied_qty>l.item_quantity+0.000001 THEN 'Cantidad aplicada supera el origen'
                    WHEN a.app_count IS NULL THEN 'Sin aplicaciones activas por línea'
                    ELSE 'Aplicaciones activas verificadas' END AS line_evidence";
            $cte .= ", target_consumption AS (SELECT target_id,target_line_id,SUM(quantity) AS quantity
                FROM tbl_document_line_application WHERE target_type='sales_order' AND stage='CONVERSION'
                    AND status='ACTIVE' GROUP BY target_id,target_line_id),
                line_apps AS (SELECT a.source_id,a.source_line_id,COUNT(*) AS app_count,
                    SUM(CASE WHEN a.status<>'ACTIVE' OR a.target_type<>'sales_order' OR a.stage<>'CONVERSION'
                        OR a.quantity<=0 OR o.id IS NULL OR o.status NOT IN ('Pendiente','Confirmada','Atendida')
                        OR (COALESCE(o.quotation_id,0)<>q.id AND NOT EXISTS
                            (SELECT 1 FROM tbl_document_flow f WHERE f.source_type='quotation' AND f.source_id=q.id
                             AND f.target_type='sales_order' AND f.target_id=o.id AND f.relationship_type='CONVERSION'
                             AND COALESCE(o.quotation_id,0)=0))
                        OR l.item_id IS NULL OR l.item_id<=0 OR l.item_quantity<=0 OR d.id IS NULL
                        OR d.item_id IS NULL OR d.item_id<=0 OR d.item_id<>l.item_id OR a.quantity>d.item_quantity+0.000001
                        OR tc.quantity>d.item_quantity+0.000001 THEN 1 ELSE 0 END) AS invalid_count,
                    SUM(a.quantity) AS applied_qty
                FROM tbl_document_line_application a JOIN filtered q ON q.id=a.source_id
                    JOIN tbl_quotation_detail l ON l.id=a.source_line_id AND l.quotation_id=q.id
                    LEFT JOIN tbl_sales_order o ON a.target_type='sales_order' AND o.id=a.target_id
                    LEFT JOIN tbl_sales_order_detail d ON d.id=a.target_line_id AND d.sales_order_id=o.id
                    LEFT JOIN target_consumption tc ON tc.target_id=a.target_id AND tc.target_line_id=a.target_line_id
                WHERE a.source_type='quotation' AND a.status<>'REVERSED'
                GROUP BY a.source_id,a.source_line_id) ";
        }
        $join = $lineEngine ? ' LEFT JOIN line_apps a ON a.source_id=q.id AND a.source_line_id=l.id' : '';
        $statement = $pdo->prepare($cte . "SELECT q.*,l.id AS line_id,l.item_id,l.item_name,l.item_description,
            l.item_quantity,l.item_unit_price,l.item_discounted_total,{$lineFields}
            FROM filtered q JOIN tbl_quotation_detail l ON l.quotation_id=q.id{$join}
            ORDER BY {$order},l.id LIMIT {$size} OFFSET " . (($page-1)*$size));
    }
    $statement->execute($params);
    $rows = $statement->fetchAll();
    foreach ($rows as &$row) {
        $row['quotation'] = $row['number'];
        $row['quotation_path'] = '/views/trazabilidad/flujo?' . http_build_query(['type'=>'quotation','id'=>$row['id']]);
        $row['status'] = app_sales_status_label((int)$row['status']);
        $row['converted_amount'] = null;
    }
    unset($row);
    $columns = [];
    foreach (['quotation'=>'Cotización','date'=>'Emisión','name'=>'Cliente','seller_id'=>'Vendedor (ID)',
        'status'=>'Estado actual','currency'=>'Moneda','total_net'=>'Importe cotizado (incluye IGV)',
        'classification'=>'Clasificación','evidence_issue'=>'Incidencia de evidencia','first_conversion'=>'Primer registro observado en ventana',
        'converted_amount'=>'Importe convertido'] as $key=>$label) {
        if ($lines && $key === 'total_net') continue; // A header amount repeated per line is not additive.
        $columns[] = ['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['seller_id','total_net','converted_amount'],true)];
    }
    if ($lines) {
        foreach (['line_id'=>'ID línea','item_id'=>'Artículo (ID)','item_name'=>'Artículo','item_description'=>'Descripción',
            'item_quantity'=>'Cantidad cotizada','item_unit_price'=>'Precio unitario original',
            'item_discounted_total'=>'Total de línea registrado','applied_qty'=>'Cantidad aplicada observada',
            'line_evidence'=>'Evidencia de línea'] as $key=>$label) {
            $columns[] = ['key'=>$key,'label'=>$label,'numeric'=>in_array($key,
                ['line_id','item_id','item_quantity','item_unit_price','item_discounted_total','applied_qty'],true)];
        }
    }
    $charts = [];
    if (!$export && $total) {
        $charts[] = ['title'=>'Embudo de cotizaciones observadas','unit'=>'documentos','series'=>[
            ['label'=>'Emitidas en el período','value'=>$total],
            ['label'=>'Elegibles para la tasa','value'=>$eligible,'filter'=>['cohort_state'=>'eligible']],
            ['label'=>'Convertidas en ventana','value'=>$converted,'filter'=>['cohort_state'=>'converted']],
        ]];
        $chart = $pdo->prepare($cte . "SELECT DATE_FORMAT(date,'%Y-%m-01') AS label,
            COUNT(*) AS evaluated_rows,SUM(classification='Convertida') AS numerator,
            ROUND(100*SUM(classification='Convertida')/COUNT(*),2) AS value FROM filtered
            WHERE classification IN ('Convertida','Sin conversión vigente en ventana')
            GROUP BY DATE_FORMAT(date,'%Y-%m-01') ORDER BY label");
        $chart->execute($params);
        $series = $chart->fetchAll();
        $previousMonth = null;
        foreach ($series as &$point) {
            $point['break_before'] = $previousMonth !== null && (new DateTimeImmutable($previousMonth))->modify('+1 month')->format('Y-m-d') !== $point['label'];
            $previousMonth = $point['label'];
        }
        unset($point);
        if ($series) $charts[] = ['title'=>'Tasa observada por mes de emisión','kind'=>'line','continuous'=>true,
            'unit'=>'%','series'=>$series];
        $chart = $pdo->prepare($cte . "SELECT seller_id,COUNT(*) AS evaluated_rows,
            SUM(classification='Convertida') AS numerator,
            ROUND(100*SUM(classification='Convertida')/COUNT(*),2) AS value FROM filtered
            WHERE classification IN ('Convertida','Sin conversión vigente en ventana')
            GROUP BY seller_id ORDER BY evaluated_rows DESC,seller_id LIMIT 12");
        $chart->execute($params);
        $series = $chart->fetchAll();
        foreach ($series as &$point) {
            $point['label'] = (int)$point['seller_id'] > 0 ? 'Vendedor #' . $point['seller_id'] : 'Sin vendedor asignado';
            if ((int)$point['seller_id'] > 0) $point['filter'] = ['seller_id'=>(int)$point['seller_id']];
        }
        unset($point);
        if ($series) $charts[] = ['title'=>'Tasa por vendedor (hasta 12, ordenados por muestra)',
            'unit'=>'%','maximum'=>100,'series'=>$series];
    }
    return [
        'meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$tableTotal,'currency'=>null,
            'state'=>$total ? 'PARTIAL_COVERAGE' : 'NO_DATA'],
        'columns'=>$columns,'rows'=>$rows,'charts'=>$charts,
        'kpis'=>[
            ['label'=>'Cotizaciones emitidas','value'=>$total ?: null,'unit'=>'documentos','sample_size'=>$total],
            ['label'=>'Cohorte madura vigente','value'=>$total ? $eligible : null,'unit'=>'documentos','sample_size'=>$total,
                'filter'=>['cohort_state'=>'eligible']],
            ['label'=>'Conversiones vigentes en ventana','value'=>$eligible ? $converted : null,'unit'=>'documentos','sample_size'=>$eligible,
                'filter'=>['cohort_state'=>'converted']],
            $rateKpi,
            ['label'=>'Tiempo medio observado','value'=>$converted ? round((float)$stats['mean_days'],2) : null,
                'unit'=>'días corridos','sample_size'=>$converted,'filter'=>['cohort_state'=>'converted']],
            ['label'=>'Cohortes maduras con evidencia inconsistente','value'=>$total ? (int)$stats['inconsistent'] : null,
                'unit'=>'documentos','sample_size'=>$total,'filter'=>['cohort_state'=>'inconsistent']],
        ],
        'warnings'=>[
            "Ventana: día de emisión y {$days} días calendario adicionales; se considera madura desde el día siguiente, en hora de Lima.",
            'La tasa usa estado actual de cotización y destino: no reconstruye anulaciones históricas. Se cuenta una cotización una sola vez.',
            'Las cotizaciones maduras con destino ausente, origen contradictorio, estado o relación desconocidos o fecha anterior a emisión se excluyen del denominador.',
            'Se usa la fecha de registro del vínculo o, para una clave directa, la de creación del destino; esta última no demuestra cuándo se asignó la clave. Vínculos ausentes o incorporados a posteriori afectan la cobertura.',
            'El importe convertido no se calcula: las conversiones directas y descuentos no siempre tienen aplicaciones por línea conciliables. La moneda e importe cotizados son originales.',
            ...($lines ? ['La tabla muestra líneas; los indicadores y gráficos mantienen grano cotización. El total de línea es el importe registrado, no necesariamente el importe neto fiscal de la operación. La cantidad aplicada refleja solo aplicaciones activas de orden verificadas a la fecha de consulta, sin limitarse a la ventana. Sin aplicaciones se muestra N/D; las conversiones directas pueden no tenerlas.'] : []),
        ],
    ];
}
