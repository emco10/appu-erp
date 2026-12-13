<?php

require_once __DIR__ . '/../document-flow-query.php';

function app_reporting_flow_nodes(array $catalog, bool $lines): string
{
    $dates = [
        'quotation' => 'date', 'sales_order' => 'issue_date', 'remission_guide' => 'issue_date',
        'invoice' => 'date', 'receipt' => 'date', 'credit_note' => 'date',
        'purchase_request' => 'issue_date', 'order' => 'issue_date', 'purchase' => 'issue_date',
        'goods_receipt' => 'receipt_date', 'incoming_payment' => 'payment_date',
        'outgoing_payment' => 'payment_date', 'landed_cost' => 'cost_date',
    ];
    $parts = [];
    foreach ($catalog as $type => $document) {
        $number = match ($type) {
            'invoice', 'receipt', 'credit_note' => "CONCAT(CONVERT(d.series USING utf8mb4) COLLATE utf8mb4_unicode_ci,'-',CONVERT(d.number USING utf8mb4) COLLATE utf8mb4_unicode_ci)",
            'incoming_payment', 'outgoing_payment' => 'd.payment_number',
            default => 'd.number',
        };
        $subtype = match ($type) {
            'invoice', 'purchase' => 'd.document_subtype',
            'order' => 'CAST(d.type AS CHAR)',
            default => 'NULL',
        };
        // Legacy production tables contain latin1, utf8mb4_unicode_ci and UCA 1400 fields.
        // A UNION needs one explicit collation even when each individual document is valid.
        $number = "CONVERT({$number} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        $subtype = "CONVERT({$subtype} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        $docType = "CONVERT('{$type}' USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        $status = 'CONVERT(CAST(d.status AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci';
        if ($lines) {
            $adapter = app_document_adapter($type);
            $parts[] = "SELECT {$docType} AS doc_type,d.id,{$number} AS number,d.{$dates[$type]} AS doc_date,
                {$status} AS doc_status,{$subtype} AS subtype,n.line_id,
                l.id AS matched_line,l.{$adapter['quantity']} AS original_qty,l.{$adapter['product']} AS product_id
                FROM requested n JOIN {$document['table']} d ON d.id=n.doc_id
                LEFT JOIN {$adapter['lines']} l ON l.id=n.line_id AND l.{$adapter['key']}=d.id
                WHERE n.doc_type='{$type}'";
        } else {
            $parts[] = "SELECT {$docType} AS doc_type,d.id,{$number} AS number,d.{$dates[$type]} AS doc_date,
                {$status} AS doc_status,{$subtype} AS subtype,NULL AS line_id
                FROM requested n JOIN {$document['table']} d ON d.id=n.doc_id WHERE n.doc_type='{$type}'";
        }
    }
    return implode(' UNION ALL ', $parts);
}

function app_reporting_flow_cte(array $catalog, array $scope, bool $lines): string
{
    $date = $lines ? 'f.created_at' : 'f.registration_date';
    $table = $lines ? 'tbl_document_line_application' : 'tbl_document_flow';
    $fields = $lines
        ? 'f.source_line_id, f.target_line_id, f.stage AS relation, f.status AS application_status, f.quantity, f.reversed_at'
        : 'NULL AS source_line_id, NULL AS target_line_id, f.relationship_type AS relation,
           NULL AS application_status, f.quantity_applied AS quantity, NULL AS reversed_at';
    $conditions = implode(' AND ', $scope);
    $nodes = app_reporting_flow_nodes($catalog, $lines);
    $cte = "WITH selected AS (
        SELECT f.id,CONVERT(CASE f.source_type WHEN 'purchase_order' THEN 'order' ELSE f.source_type END USING utf8mb4) COLLATE utf8mb4_unicode_ci AS source_type,
            CONVERT(CASE f.target_type WHEN 'purchase_order' THEN 'order' ELSE f.target_type END USING utf8mb4) COLLATE utf8mb4_unicode_ci AS target_type,
            f.source_id,f.target_id,{$date} AS event_date,f.created_by,{$fields}
        FROM {$table} f WHERE {$conditions}
    ), requested AS (
        SELECT source_type AS doc_type,source_id AS doc_id,source_line_id AS line_id FROM selected
        UNION SELECT target_type,target_id,target_line_id FROM selected
    ), nodes AS ({$nodes})";
    $joins = ' FROM selected e
        LEFT JOIN nodes a ON a.doc_type=e.source_type AND a.id=e.source_id AND a.line_id <=> e.source_line_id
        LEFT JOIN nodes z ON z.doc_type=e.target_type AND z.id=e.target_id AND z.line_id <=> e.target_line_id';
    $lineFields = '';
    $lineChecks = '';
    if ($lines) {
        $policies = app_document_line_policies();
        $valid = $complete = $targetScope = [];
        foreach ($policies as $pair => $stages) {
            [$from, $to] = explode(':', $pair);
            foreach ($stages as $stage) {
                $complete[$from][$stage][] = $to;
                $targetScope[$to][$stage][] = $from;
                $valid[] = "(e.source_type='{$from}' AND e.target_type='{$to}' AND e.relation='{$stage}')";
            }
        }
        $policySql = static function (array $groups, string $side, string $other) use ($catalog): array {
            $completeGroups = $counterparts = [];
            foreach ($groups as $type => $stages) {
                foreach ($stages as $stage => $types) {
                    if (array_diff($types, array_keys($catalog))) {
                        continue;
                    }
                    $group = "(e.{$side}_type='{$type}' AND e.relation='{$stage}')";
                    $completeGroups[] = $group;
                    $storedTypes = in_array('order', $types, true) ? [...$types, 'purchase_order'] : $types;
                    $list = implode("','", $storedTypes);
                    $counterparts[] = "({$group} AND l.{$other}_type IN ('{$list}'))";
                }
            }
            return [$completeGroups ? implode(' OR ', $completeGroups) : '0',
                $counterparts ? implode(' OR ', $counterparts) : '0'];
        };
        [$fullScope, $targetConditions] = $policySql($complete, 'source', 'target');
        [$fullTargetScope, $sourceConditions] = $policySql($targetScope, 'target', 'source');
        $eligible = implode(' OR ', $valid);
        $sum = "(SELECT COALESCE(SUM(l.quantity),0) FROM tbl_document_line_application l
            WHERE l.source_type IN (e.source_type, IF(e.source_type='order','purchase_order',e.source_type))
            AND l.source_id=e.source_id AND l.stage=e.relation AND l.status='ACTIVE' AND l.source_line_id=e.source_line_id
            AND ({$targetConditions}))";
        $targetSum = "(SELECT COALESCE(SUM(l.quantity),0) FROM tbl_document_line_application l
            WHERE l.target_type=e.target_type AND l.target_id=e.target_id AND l.stage=e.relation
            AND l.status='ACTIVE' AND l.target_line_id=e.target_line_id AND ({$sourceConditions}))";
        $open = "CASE WHEN {$fullScope} THEN a.original_qty-{$sum} END";
        $targetOpen = "CASE WHEN {$fullTargetScope} THEN z.original_qty-{$targetSum} END";
        $lineFields = ", a.original_qty, z.original_qty AS target_qty, {$open} AS open_qty";
        $lineChecks = "
            WHEN a.matched_line IS NULL OR z.matched_line IS NULL THEN 'Línea ausente o ajena'
            WHEN NOT ({$eligible}) THEN 'Etapa incompatible'
            WHEN e.application_status NOT IN ('ACTIVE','REVERSED') OR e.quantity<=0 THEN 'Aplicación inválida'
            WHEN e.application_status='REVERSED' AND e.reversed_at IS NULL THEN 'Reversión sin fecha'
            WHEN e.application_status='REVERSED' AND e.reversed_at<e.event_date THEN 'Reversión anterior a la aplicación'
            WHEN e.application_status='ACTIVE' AND e.reversed_at IS NOT NULL THEN 'Aplicación activa con fecha de reversión'
            WHEN e.application_status='ACTIVE' AND (a.doc_status IN ('2','4','Anulada','Anulado','Cancelada','Cancelado')
                OR z.doc_status IN ('2','4','Anulada','Anulado','Cancelada','Cancelado')) THEN 'Aplicación activa sobre documento cerrado'
            WHEN a.product_id IS NULL OR z.product_id IS NULL THEN 'Artículo sin evidencia'
            WHEN a.product_id<>z.product_id THEN 'Artículos incompatibles'
            WHEN e.quantity>z.original_qty+0.000001 THEN 'Cantidad superior al destino'
            WHEN ({$open}) < -0.000001 THEN 'Cantidad superior al origen'
            WHEN ({$targetOpen}) < -0.000001 THEN 'Cantidad acumulada superior al destino'
            WHEN NOT ({$fullScope}) OR NOT ({$fullTargetScope}) THEN 'Alcance parcial'";
    }
    return $cte . ", verified AS (
        SELECT e.*,a.number AS source_number,z.number AS target_number,a.doc_date AS source_date,z.doc_date AS target_date,
            a.doc_status AS source_status,z.doc_status AS target_status,a.subtype AS source_subtype,z.subtype AS target_subtype
            {$lineFields},
            CASE WHEN a.id IS NULL OR z.id IS NULL THEN 'Documento ausente'
                 {$lineChecks}
                 ELSE 'Verificada' END AS integrity
        {$joins}
    ) ";
}

function app_reporting_document_flow(PDO $pdo, array $filters, bool $export, bool $metricsOnly = false): array
{
    $lines = $filters['grain'] === 'line';
    $catalog = app_document_flow_visible_catalog();
    if ($lines) {
        $catalog = array_intersect_key($catalog, array_flip([
            'quotation','sales_order','remission_guide','invoice','receipt','order','purchase','goods_receipt',
        ]));
        app_require_document_engine($pdo);
    }
    if (!$catalog) {
        throw new AppReportingPermissionException('No tienes documentos autorizados para consultar este reporte.');
    }
    $parts = [];
    $params = [];
    $types = app_document_flow_storage_types($catalog);
    $typeCount = count($types);
    foreach (['source_type', 'target_type'] as $key) {
        $parts[] = "f.{$key} IN (" . implode(',', array_fill(0, $typeCount, '?')) . ')';
        array_push($params, ...$types);
    }
    $date = $lines ? 'f.created_at' : 'f.registration_date';
    $parts[] = "{$date} >= ? AND {$date} < DATE_ADD(?, INTERVAL 1 DAY)";
    array_push($params, $filters['date_from'], $filters['date_to']);
    if ($filters['document_id']) {
        $parts[] = '(f.source_id=? OR f.target_id=?)';
        array_push($params, $filters['document_id'], $filters['document_id']);
    }
    $cte = app_reporting_flow_cte($catalog, $parts, $lines);
    $post = $params;
    $search = '';
    if ($filters['q'] !== '') {
        $search = " WHERE LOCATE(?,CONCAT_WS(' ',source_number,target_number,relation))>0";
        $post[] = $filters['q'];
    }

    $summary = $pdo->prepare($cte . 'SELECT integrity,COUNT(*) AS occurrences FROM verified' . $search . ' GROUP BY integrity ORDER BY integrity');
    $summary->execute($post);
    $counts = array_map('intval', $summary->fetchAll(PDO::FETCH_KEY_PAIR));
    $total = array_sum($counts);
    $covered = $total - ($counts['Alcance parcial'] ?? 0) - ($counts['Artículo sin evidencia'] ?? 0);
    $verified = $counts['Verificada'] ?? 0;
    $conformity=['label'=>'Relaciones verificadas','value'=>$covered ? round(100*$verified/$covered, 2) : null,'unit'=>'%',
        'numerator'=>$verified,'denominator'=>$covered,'sample_size'=>$total];
    if ($metricsOnly) return ['meta'=>['state'=>!$total?'NO_DATA':(!$covered?'NOT_COMPUTABLE':($total!==$covered?'PARTIAL_COVERAGE':'READY')),
        'source_available'=>true],'kpis'=>[$conformity]];
    [$page, $size] = app_reporting_page($filters, $total, $export);
    $order = $filters['sort'] === 'oldest' ? 'event_date,id' : 'event_date DESC,id DESC';
    $moves = $lines && app_can('inventory.view')
        ? ', (SELECT COUNT(*) FROM tbl_warehouse_movement m WHERE CONVERT(m.source_type USING utf8mb4) COLLATE utf8mb4_unicode_ci=v.target_type
            AND m.source_id=v.target_id AND m.document_line_id=v.target_line_id) AS movements'
        : '';
    $actor = app_can('reports.audit.view');
    $stmt = $pdo->prepare($cte . "SELECT v.*{$moves} FROM verified v" . $search
        . " ORDER BY {$order} LIMIT {$size} OFFSET " . (($page-1)*$size));
    $stmt->execute($post);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        foreach (['source', 'target'] as $side) {
            $type = $row[$side . '_type'];
            $id = $row[$side . '_id'];
            $status = $row[$side . '_status'];
            $label = match ([$type, $row[$side . '_subtype']]) {
                ['invoice', 'ADVANCE'] => 'Factura de anticipo',
                ['invoice', 'RESERVE'] => 'Factura de reserva',
                ['purchase', 'RESERVE'] => 'Factura de reserva de proveedor',
                ['order', '2'] => 'Orden de servicio',
                default => $catalog[$type]['label'],
            };
            $row[$side . '_document'] = $label . ' ' . ($row[$side . '_number'] ?? ('#' . $id));
            $row[$side . '_status'] = $status !== null && ctype_digit($status) ? app_sales_status_label((int)$status) : $status;
            if ($row[$side . '_number'] !== null) {
                $row[$side . '_document_path'] = '/views/trazabilidad/flujo?' . http_build_query(['type' => $type, 'id' => $id]);
            }
        }
        if (!$actor) {
            unset($row['created_by']);
        }
        // Header relationships may store either a quantity or a monetary application.
        if (!$lines && !in_array($row['relation'], ['DELIVERY'], true)) {
            unset($row['quantity']);
        }
    }
    unset($row);
    $columns = [];
    foreach ([
        'id' => 'ID', 'event_date' => 'Fecha de vínculo', 'relation' => 'Etapa o relación', 'source_document' => 'Origen',
        'source_date' => 'Fecha origen', 'source_status' => 'Estado origen', 'target_document' => 'Destino',
        'target_date' => 'Fecha destino', 'target_status' => 'Estado destino', 'integrity' => 'Verificación',
    ] as $key => $label) {
        $columns[] = ['key' => $key, 'label' => $label, 'numeric' => $key === 'id'];
    }
    if ($lines) {
        foreach (['source_line_id' => 'ID línea origen', 'target_line_id' => 'ID línea destino', 'original_qty' => 'Cantidad original',
            'quantity' => 'Cantidad registrada', 'open_qty' => 'Saldo vigente por etapa', 'application_status' => 'Aplicación',
            'reversed_at' => 'Fecha reversión'] as $key => $label) {
            $columns[] = ['key' => $key, 'label' => $label, 'numeric' => !in_array($key,['application_status','reversed_at'],true)];
        }
        if ($moves !== '') {
            $columns[] = ['key' => 'movements', 'label' => 'Movimientos en línea destino', 'numeric' => true];
        }
    } else {
        $columns[] = ['key' => 'quantity', 'label' => 'Cantidad de entrega', 'numeric' => true];
    }
    if ($actor) {
        $columns[] = ['key' => 'created_by', 'label' => 'Usuario (ID)', 'numeric' => true];
    }
    $charts = !$export && $total ? [[
        'title' => 'Resultados de verificación', 'unit' => 'registros',
        'series' => array_map(static fn ($label, $value) => compact('label','value'), array_keys($counts), array_values($counts)),
    ]] : [];
    if ($lines && $charts) {
        $states = $pdo->prepare($cte . 'SELECT application_status,COUNT(*) AS occurrences FROM verified' . $search
            . ' GROUP BY application_status ORDER BY application_status');
        $states->execute($post);
        $labels = ['ACTIVE'=>'Activas', 'REVERSED'=>'Revertidas'];
        $series = [];
        foreach ($states->fetchAll(PDO::FETCH_KEY_PAIR) as $state => $count) {
            $series[] = ['label' => $labels[$state] ?? $state, 'value' => (int)$count];
        }
        $charts[] = ['title' => 'Estado de las aplicaciones', 'unit' => 'registros', 'series' => $series];
    }
    return [
        'meta' => ['page' => $page, 'page_size' => $size, 'total_rows' => $total, 'currency' => null,
            'state' => !$total ? 'NO_DATA' : (!$covered ? 'NOT_COMPUTABLE' : ($total !== $covered ? 'PARTIAL_COVERAGE' : 'READY'))],
        'columns' => $columns, 'rows' => $rows, 'charts' => $charts,
        'kpis' => [
            ['label' => 'Registros visibles', 'value' => $total ?: null, 'unit' => 'registros', 'sample_size' => $total],
            $conformity,
            ['label' => 'Excepciones', 'value' => $covered ? $covered-$verified : null, 'unit' => 'registros', 'sample_size' => $covered],
        ],
        'warnings' => [
            'Cada vista mide un solo nivel, cabecera o línea. Solo se incluyen relaciones entre tipos autorizados.',
            'Las cabeceras se verifican por existencia de ambos documentos. Los saldos por línea usan aplicaciones activas de la misma etapa.',
            'El saldo se calcula con el estado vigente. Se informa como excepción una reversión sin fecha, anterior al vínculo o registrada en una aplicación activa.',
            'Una aplicación revertida conserva su cantidad registrada y deja de consumir saldo. El porcentaje excluye casos sin evidencia o con alcance parcial.',
        ],
    ];
}
