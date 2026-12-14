<?php
require_once __DIR__ . '/kpi-registry.php';

function app_reporting_kpi_select_versions(array $definitions, bool $all): array
{
    if ($all) return array_values($definitions);
    $latest=[];
    foreach ($definitions as $definition) {
        $id=$definition['id'];
        if (!isset($latest[$id]) || version_compare($definition['version'], $latest[$id]['version'], '>')) $latest[$id]=$definition;
    }
    return array_values($latest);
}

function app_reporting_kpi_authorized_versions(array $definitions, bool $all): array
{
    // A restricted newer version must not make an older one look current.
    $definitions=app_reporting_kpi_select_versions($definitions,$all);
    return array_values(array_filter($definitions, static function (array $definition): bool {
        foreach ($definition['permissions'] as $permission) if (!app_can($permission)) return false;
        return true;
    }));
}

function app_reporting_kpi_series_points(array $rows): array
{
    $points=[];$previous=null;
    foreach ($rows as $index=>$row) {
        if ($row['value']===null) continue;
        $points[]=['label'=>$row['period_start'],'value'=>$row['value'],'numerator'=>$row['numerator'],
            'evaluated_rows'=>$row['numerator']!==null ? $row['denominator'] : ($row['sample_size']??null),
            'break_before'=>$previous!==null && $previous!==$index-1];
        $previous=$index;
    }
    return $points;
}

/** Observations remain distinct: a daily snapshot is not a monthly transaction. */
function app_reporting_kpi_quality_series(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('reports.audit.view')) throw new AppReportingPermissionException('No tienes permiso para consultar auditoría.');
    $rule=$filters['series_rule'];$rules=app_reporting_quality_rules();
    if ($rule!=='' && (!isset($rules[$rule]) || !app_can($rules[$rule]['permission']) || !app_reporting_quality_full_scope($rule))) {
        throw new AppReportingPermissionException('No tienes el alcance completo de esta regla.');
    }
    $labels=['period_start'=>'Fecha observada','value'=>'Conformidad (%)','numerator'=>'Conformes','denominator'=>'Evaluados',
        'exceptions'=>'Excepciones','source_version'=>'Versión de la regla','captured_at'=>'Capturada','source'=>'Fuente'];
    $columns=[];foreach ($labels as $key=>$label) $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['value','numerator','denominator','exceptions'],true)];
    $warnings=['Cada punto es la primera observación guardada del día para una regla y versión; no se suman observaciones ni se interpolan días faltantes.',
        'El universo corresponde a la regla y al alcance completo exigido al capturar. No representa la integridad total de la empresa ni una meta aprobada.',
        'Solo se consulta la versión actual de la regla. Las versiones anteriores no se mezclan; la ausencia de capturas no indica ausencia de excepciones.'];
    if ($rule==='') $warnings[]='Selecciona una regla de calidad para consultar sus observaciones.';
    if ($filters['series_maturity']!=='') $warnings[]='La ventana de cotización no modifica esta serie.';
    if ($filters['series_currency']!=='') $warnings[]='La moneda de ventas no modifica esta serie.';
    $definitions=app_reporting_kpi_authorized_versions(app_reporting_kpi_definitions(),false);
    $definitions=array_values(array_filter($definitions,static fn(array $d): bool=>$d['id']==='KPI-G02'
        && ($filters['domain']==='' || $filters['domain']===$d['domain'])
        && ($filters['q']==='' || mb_stripos($d['id'].' '.$d['name'].' '.$d['objective'],$filters['q'],0,'UTF-8')!==false)));
    $available=app_reporting_quality_tracking_available($pdo);$rows=[];$points=[];
    if ($rule!=='' && $available && $definitions) {
        foreach (app_reporting_quality_observations($pdo,$rule,$filters['date_from'],$filters['date_to']) as $observation) {
            $evaluated=(int)$observation['evaluated_rows'];$exceptions=(int)$observation['value'];
            $valid=$evaluated>0 && $exceptions>=0 && $exceptions<=$evaluated;
            $value=$valid?round(100*($evaluated-$exceptions)/$evaluated,2):null;
            $numerator=$valid?$evaluated-$exceptions:null;
            $rows[]=['period_start'=>$observation['label'],'value'=>$value,'numerator'=>$numerator,'denominator'=>$evaluated,
                'exceptions'=>$exceptions,'source_version'=>app_reporting_quality_rule_version($rule),'captured_at'=>$observation['captured_at'],'source'=>'R31'];
            if ($value!==null) $points[]=['label'=>$observation['label'],'value'=>$value,'numerator'=>$numerator,'evaluated_rows'=>$evaluated];
        }
        $warnings[]='Regla seleccionada: '.$rules[$rule]['label'].'.';
    }
    if (!$available) $warnings[]='La captura de observaciones de calidad no está disponible en este entorno.';
    $total=count($rows);[$page,$size]=app_reporting_page($filters,$total,$export);
    $charts=$points && !$export ? [['title'=>'Conformidad observada por día','unit'=>'%','kind'=>'line','observations'=>true,'series'=>$points]] : [];
    return ['meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,
        'state'=>!$available || $rule===''?'NOT_COMPUTABLE':(!$total?'NO_DATA':'PARTIAL_COVERAGE')],
        'columns'=>$columns,'rows'=>array_slice($rows,($page-1)*$size,$size),'charts'=>$charts,'kpis'=>[],'warnings'=>$warnings];
}

/** Monthly series reuse the source report's aggregate in the caller's read snapshot. */
function app_reporting_kpi_series(PDO $pdo, array $filters, bool $export): array
{
    $id=$filters['metric'];
    if ($filters['series_currency']!=='' && !app_can('sales.view')) throw new AppReportingPermissionException('No tienes permiso para consultar monedas de ventas.');
    if ($filters['series_rule']!=='' && (!app_can('reports.audit.view') || !app_can(app_reporting_quality_rules()[$filters['series_rule']]['permission'])
        || !app_reporting_quality_full_scope($filters['series_rule']))) throw new AppReportingPermissionException('No tienes el alcance completo de esta regla.');
    if ($id==='KPI-G02') return app_reporting_kpi_quality_series($pdo,$filters,$export);
    $sources=['KPI-C02'=>['R16',['purchases.view','reports.cost.view']],'KPI-I01'=>['R10',['inventory.view']],'KPI-I02'=>['R11',['inventory.view']],
        'KPI-V01'=>['R01',['sales.view']],'KPI-V02'=>['R02',['sales.view']],'KPI-V03'=>['R04',['sales.view']],'KPI-L02'=>['R22',['logistics.view','reports.audit.view']],
        'KPI-G01'=>['R30',['reports.audit.view']]];
    if (!isset($sources[$id])) throw new AppReportingPermissionException('No tienes permiso para este indicador.');
    foreach ($sources[$id][1] as $permission) if (!app_can($permission)) throw new AppReportingPermissionException('No tienes permiso para este indicador.');
    if ($id==='KPI-G01' && !app_document_flow_visible_catalog()) throw new AppReportingPermissionException('Necesitas acceso a algún dominio documental para consultar trazabilidad.');
    if ($filters['series_maturity']!=='' && !app_can('sales.view')) throw new AppReportingPermissionException('No tienes permiso para consultar la ventana de cotización.');
    if ($id==='KPI-V01' && $filters['series_currency']==='') throw new InvalidArgumentException('Selecciona una moneda de ventas para consultar la serie.');
    $definitions=app_reporting_kpi_authorized_versions(app_reporting_kpi_definitions(),false);
    $definitions=array_values(array_filter($definitions, static fn(array $d): bool => $d['id']===$id
        && ($filters['domain']==='' || $filters['domain']===$d['domain'])
        && ($filters['q']==='' || mb_stripos($d['id'].' '.$d['name'].' '.$d['objective'],$filters['q'],0,'UTF-8')!==false)));
    $isMedian=in_array($id,['KPI-L02','KPI-V03'],true);
    $purchase=$id==='KPI-C02';
    if ($purchase && $filters['purchase_currency']==='') throw new InvalidArgumentException('Selecciona una moneda de compras.');
    $isAmount=$purchase || $id==='KPI-V01';
    $unit=$isAmount?($purchase?$filters['purchase_currency']:$filters['series_currency']):($isMedian?'horas':'%');
    $labels=['period_start'=>'Desde','period_end'=>'Hasta','value'=>'Valor ('.$unit.')'];
    $labels += $isAmount ? ['sample_size'=>'Documentos conciliados','coverage_numerator'=>'Documentos conciliados','coverage_denominator'=>'Documentos consultados'] : ($isMedian
        ? ['sample_size'=>'Muestra','coverage_numerator'=>'Duraciones válidas','coverage_denominator'=>$id==='KPI-V03'?'Pares vinculados':'Incidencias resueltas']
        : ['numerator'=>'Numerador','denominator'=>'Denominador']);
    if ($id==='KPI-G01') $labels += ['coverage_numerator'=>'Relaciones evaluables','coverage_denominator'=>'Relaciones visibles'];
    if ($purchase) $labels=array_replace($labels,['sample_size'=>'Líneas conciliadas','coverage_numerator'=>'Con base','coverage_denominator'=>'Consultadas']);
    $labels += ['state'=>'Estado','source'=>'Reporte fuente','definition_version'=>'Versión metodológica'];
    $columns=[];foreach ($labels as $key=>$label) $columns[]=['key'=>$key,'label'=>$label,'numeric'=>in_array($key,['value','numerator','denominator','sample_size','coverage_numerator','coverage_denominator'],true)];
    $warnings=['Valores observados dentro del universo registrado; no son metas, simulaciones ni cobertura de toda la operación.',
        'Los períodos siguen el calendario de Lima; el primero y el último pueden ser parciales. La consulta refleja el estado actual de las fuentes, no un cierre histórico inmutable.',
        'La ficha corresponde a la última versión registrada, aún sin vigencia aprobada; el filtro de versiones solo afecta las fichas metodológicas.'];
    if ($purchase) $warnings[]='R16 mide el saldo actual de las órdenes emitidas cada mes. Las recepciones posteriores modifican la serie. La base no incluye IGV.';
    if ($id==='KPI-I01') $warnings[]='R10 usa el corte de sesiones cerradas y líneas efectivamente contadas.';
    if ($id==='KPI-I02') $warnings[]='R11 usa solo demanda evaluada y registrada; las observaciones anuladas se excluyen cuando existe su fuente.';
    if ($id==='KPI-V01') $warnings[]='R01 agrupa por fecha de emisión y moneda seleccionada: bases ERP conciliadas menos notas elegibles, sin IGV ni conversión. La cobertura no incluye monedas no reconocidas y el estado registrado no sustituye XML ni CDR.';
    if ($id==='KPI-V02') $warnings[]='R02 clasifica cohortes por fecha de emisión y ventana desde la emisión. La tasa usa vínculos y estados actuales; excluye cohortes inmaduras o con evidencia inconsistente.';
    if ($id==='KPI-V03') $warnings[]='R04 agrupa por fecha declarada de recepción y mide horas corridas de pares solicitud–cotización válidos; los vínculos ambiguos o fechas inconsistentes quedan fuera. No acredita solicitudes no registradas.';
    if ($id==='KPI-L02') $warnings[]='R22 agrupa por fecha de ocurrencia y usa solo resoluciones actuales con fechas válidas, dentro de los dominios documentales autorizados. La muestra y cobertura no representan todas las incidencias operativas.';
    if ($id==='KPI-G01') $warnings[]='R30 agrupa relaciones de cabecera por fecha de vínculo y verifica solo extremos autorizados. Excluye del denominador casos de alcance parcial o sin evidencia; las reglas no están certificadas.';
    if ($id!=='KPI-V02' && $filters['series_maturity']!=='') $warnings[]='La ventana de cotización no modifica esta serie.';
    if (!$isAmount && $filters['series_currency']!=='') $warnings[]='La moneda de ventas no modifica esta serie.';
    if ($filters['series_rule']!=='') $warnings[]='La regla de calidad solo modifica la serie de calidad por regla.';
    $rows=[];$unavailable=false;
    if ($definitions) {
        $definition=$definitions[0];$source=$sources[$id][0];
        $date=new DateTimeImmutable($filters['date_from']);$end=new DateTimeImmutable($filters['date_to']);
        while ($date<=$end) {
            $periodEnd=$date->modify('last day of this month');if ($periodEnd>$end) $periodEnd=$end;
            $startText=$date->format('Y-m-d');$endText=$periodEnd->format('Y-m-d');
            $sourceInput=['date_from'=>$startText,'date_to'=>$endText,'page_size'=>'1'];
            if ($id==='KPI-V02') $sourceInput['maturity']=$filters['series_maturity'];
            if ($isAmount) $sourceInput['currency']=$unit;
            $sourceFilters=app_reporting_filters($sourceInput,app_reporting_catalog()[$source]);
            $measurement=match ($id) {
                'KPI-I01'=>app_reporting_inventory_count($pdo,$sourceFilters,false,false,true),
                'KPI-I02'=>app_reporting_demand($pdo,$sourceFilters,false,true),
                'KPI-V02'=>app_reporting_quotations($pdo,$sourceFilters,false,true),
                'KPI-C02'=>app_reporting_purchase_orders($pdo,$sourceFilters,false),
                'KPI-V01'=>app_reporting_sales_net($pdo,$sourceFilters,false),
                'KPI-V03'=>app_reporting_sales_cycle($pdo,$sourceFilters,false),
                'KPI-L02'=>app_reporting_incidents($pdo,$sourceFilters,false,true),
                'KPI-G01'=>app_reporting_document_flow($pdo,$sourceFilters,false,true),
            };
            $kpi=$isAmount?null:($measurement['kpis'][0]??null);
            if ($isAmount) foreach ($measurement['kpis'] as $candidate) if ($candidate['label']===($purchase?'Importe pendiente sin IGV':'Base neta ERP conciliada') && $candidate['unit']===$unit) $kpi=$candidate;
            $hasSource=$measurement['meta']['source_available']??($measurement['meta']['state']!=='NOT_COMPUTABLE');
            $unavailable=$unavailable || !$hasSource;
            $value=$kpi['value']??null;
            $numerator=$hasSource && !$isMedian && !$isAmount?(int)($kpi['numerator']??0):null;
            $denominator=$hasSource && !$isMedian && !$isAmount?(int)($kpi['denominator']??0):null;
            $sample=$hasSource?(int)($kpi['sample_size']??$denominator??0):null;
            $coverage=$hasSource && $isMedian?($measurement['kpis'][$id==='KPI-V03'?2:1]??null):null;
            if ($isAmount && $hasSource) foreach ($measurement['kpis'] as $card) {
                if ($card['label']===($purchase?'Cobertura de importes':'Cobertura de documentos')) $coverage=$card;
            }
            if ($id==='KPI-G01' && $hasSource) $coverage=['numerator'=>$denominator,'denominator'=>$sample];
            $rows[]=['period_start'=>$startText,'period_end'=>$endText,'value'=>$value,'numerator'=>$numerator,'denominator'=>$denominator,
                'sample_size'=>$sample,'coverage_numerator'=>$coverage['numerator']??null,'coverage_denominator'=>$coverage['denominator']??null,
                'state'=>!$hasSource?'Fuente no disponible':($value===null
                    ? ($id==='KPI-V02'?'Sin cohorte elegible':($isAmount && ($coverage['denominator']??0)>0?($purchase?'Sin líneas conciliadas':'Sin documentos conciliados'):($id==='KPI-G01' && $sample>0?'Sin relaciones evaluables':'Sin datos'))) : 'Medido'),
                'source'=>$source,'definition_version'=>$definition['version']];
            if (!$export && $hasSource && app_reporting_can_view(app_reporting_catalog()[$source])) {
                $link=['report'=>$source,'linked'=>'1','date_from'=>$startText,'date_to'=>$endText];
                if ($id==='KPI-V02' && $filters['series_maturity']!=='') $link['maturity']=$filters['series_maturity'];
                if ($isAmount) $link['currency']=$unit;
                $rows[array_key_last($rows)]['source_path']='/views/reportes/analisis?'.http_build_query($link);
            }
            $date=$periodEnd->modify('+1 day');
        }
    }
    $points=app_reporting_kpi_series_points($rows);$measured=count($points);
    $total=count($rows);[$page,$size]=app_reporting_page($filters,$total,$export);
    $charts=$points && !$export ? [['title'=>'Serie mensual observada · '.$id,'unit'=>$unit,'kind'=>'line','continuous'=>true,'series'=>$points]] : [];
    return ['meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,
        'state'=>!$total?'NO_DATA':($unavailable?'NOT_COMPUTABLE':($measured?'PARTIAL_COVERAGE':'NO_DATA'))],
        'columns'=>$columns,'rows'=>array_slice($rows,($page-1)*$size,$size),'charts'=>$charts,'kpis'=>[],'warnings'=>$warnings];
}

/** The catalog and measured series are separate views of R33. */
function app_reporting_kpi_catalog(PDO $pdo, array $filters, bool $export): array
{
    if ($filters['metric']!=='') return app_reporting_kpi_series($pdo,$filters,$export);
    $definitions=app_reporting_kpi_authorized_versions(app_reporting_kpi_definitions(),$filters['versions']==='all');
    $definitions=array_values(array_filter($definitions, static function (array $definition) use ($filters): bool {
        if ($filters['domain']!=='' && $definition['domain']!==$filters['domain']) return false;
        return $filters['q']==='' || mb_stripos($definition['id'].' '.$definition['name'].' '.$definition['objective'], $filters['q'], 0, 'UTF-8')!==false;
    }));
    usort($definitions, static fn(array $a, array $b): int => strcmp($a['id'],$b['id']) ?: version_compare($b['version'],$a['version']));
    $total=count($definitions);
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $rows=[];
    foreach (array_slice($definitions,($page-1)*$size,$size) as $definition) {
        unset($definition['permissions']);
        if (!$export && $definition['report']!==null) {
            $entry=app_reporting_catalog()[$definition['report']]??null;
            if ($entry && app_reporting_can_view($entry)) $definition['report_path']='/views/reportes/analisis?report='.rawurlencode($definition['report']);
        }
        $rows[]=$definition;
    }
    $labels=['id'=>'Indicador','name'=>'Nombre','domain'=>'Dimensión','objective'=>'Objetivo','formula'=>'Fórmula',
        'unit'=>'Unidad','grain'=>'Grano','denominator'=>'Denominador','scope'=>'Inclusiones y exclusiones','source'=>'Fuente',
        'owner'=>'Responsable','frequency'=>'Periodicidad','target'=>'Meta aprobada','availability'=>'Disponibilidad y cobertura',
        'version'=>'Versión metodológica','valid_from'=>'Vigencia aprobada desde','report'=>'Reporte relacionado'];
    $columns=[]; foreach ($labels as $key=>$label) $columns[]=['key'=>$key,'label'=>$label,'numeric'=>false];
    return [
        'meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'],
        'columns'=>$columns,'rows'=>$rows,'charts'=>[],'kpis'=>[],
        'warnings'=>['Catálogo metodológico preliminar; esta vista no muestra valores observados, simulaciones ni metas. Selecciona una serie en el filtro Vista.',
            'Responsable, periodicidad, vigencia y metas no se han aprobado y aparecen sin dato. Las definiciones no prueban cobertura operativa.',
            'El acceso y la exportación incluyen únicamente indicadores de dominios autorizados. Los reportes relacionados pueden tener condiciones adicionales.'],
    ];
}
