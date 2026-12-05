<?php
require_once __DIR__ . '/../process-incident.php';

/** R22 aggregate excludes details and people; document-linked cases require domain permission. */
function app_reporting_incidents(PDO $pdo, array $filters, bool $export, bool $metricsOnly = false): array
{
    if (!app_can('logistics.view') || !app_can('reports.audit.view')) throw new AppReportingPermissionException('Se requieren permisos de logística y auditoría.');
    $canCost=app_can('reports.cost.view');
    $columns=[];
    foreach (['id'=>'ID','occurred_at'=>'Ocurrencia','process_code'=>'Proceso','stage_code'=>'Etapa','type_code'=>'Tipo','document'=>'Documento vinculado','document_state'=>'Referencia documental','severity'=>'Gravedad','status'=>'Estado','resolved_at'=>'Resolución','resolution_hours'=>'Horas hasta resolución'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>$key==='resolution_hours'];
    }
    if (!$export) $columns[]=['key'=>'responsible_id','label'=>'Responsable (ID)','numeric'=>true];
    if ($canCost) {
        $columns[]=['key'=>'rework_cost','label'=>'Costo de reproceso declarado','numeric'=>true];
        $columns[]=['key'=>'rework_currency','label'=>'Moneda del costo','numeric'=>false];
    }
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[], 'warnings'=>[
            'Incluye incidencias registradas sin documento y aquellas vinculadas a tipos de documento autorizados para tu perfil. No representa todos los eventos del proceso.',
            'Las horas son corridas desde la ocurrencia declarada hasta la resolución actual. Las incidencias reabiertas no tienen tiempo de resolución actual.',
            'La mediana y el percentil 90 usan solo resoluciones actuales con fechas válidas y no invertidas. El percentil usa rango más cercano; la cobertura se calcula sobre incidencias resueltas del filtro.',
            'Se omiten descripciones y evidencia; el ID del responsable solo aparece en pantalla. El CSV conserva identificadores de incidencias y documentos. No se calcula tasa ni Pareto sin cobertura validada.',
        ]];
    if ($canCost) $result['warnings'][]='El costo de reproceso es una medición declarada, en su moneda original; no se convierten ni suman monedas distintas.';
    $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_process_incident'")->fetchColumn();
    if (!$exists) { $result['warnings'][]='La captura de incidencias requiere la migración correspondiente.'; return $result; }
    $catalog=app_document_flow_visible_catalog();
    $allowedTypes=array_keys($catalog);
    // Match canonical types byte-for-byte; legacy case-insensitive collations must not widen access.
    $referenceScope=$allowedTypes ? ' OR BINARY i.document_type IN ('.implode(',',array_fill(0,count($allowedTypes),'?')).')' : '';
    $where=" FROM tbl_process_incident i WHERE (i.document_type IS NULL$referenceScope) AND i.occurred_at>=? AND i.occurred_at<DATE_ADD(?,INTERVAL 1 DAY)";
    $params=[...$allowedTypes,$filters['date_from'],$filters['date_to']];
    foreach (['status','process_code','stage_code','type_code'] as $field) {
        if ($filters[$field]!=='') { $where.=" AND i.$field=?"; $params[]=$filters[$field]; }
    }
    if (!$canCost && ($filters['cost_coverage']!=='' || $filters['cost_currency']!=='')) throw new AppReportingPermissionException('No tienes permiso para consultar costos.');
    $validCost="(i.rework_cost IS NOT NULL AND i.rework_cost>=0 AND BINARY i.rework_currency IN ('PEN','USD','EUR'))";
    if ($canCost && $filters['cost_coverage']==='measured') $where.=' AND '.$validCost;
    elseif ($canCost && $filters['cost_coverage']==='unmeasured') $where.=' AND NOT COALESCE('.$validCost.',0)';
    if ($canCost && $filters['cost_currency']!=='') { $where.=' AND '.$validCost.' AND BINARY i.rework_currency=?'; $params[]=$filters['cost_currency']; }
    $validDuration="(i.status='RESOLVED' AND TIMESTAMPDIFF(SECOND,i.occurred_at,i.resolved_at)>=0)";
    if ($filters['resolution_coverage']==='valid') $where.=' AND '.$validDuration;
    elseif ($filters['resolution_coverage']==='invalid') $where.=" AND i.status='RESOLVED' AND COALESCE(TIMESTAMPDIFF(SECOND,i.occurred_at,i.resolved_at)>=0,0)=0";
    $q=$pdo->prepare("SELECT COUNT(*) total, SUM(status='OPEN') open_count, SUM(status='IN_PROGRESS') progress_count, SUM(status='RESOLVED') resolved_count, SUM(status='CANCELLED') cancelled_count".$where);
    $q->execute($params);$stats=$q->fetch();$total=(int)$stats['total'];
    $seconds='TIMESTAMPDIFF(SECOND,i.occurred_at,i.resolved_at)';
    $durations=$pdo->prepare("SELECT COUNT(*) sample, AVG(CASE WHEN row_position IN (FLOOR((population_count+1)/2),FLOOR((population_count+2)/2)) THEN duration_seconds END)/3600 AS median_hours,
        MAX(CASE WHEN row_position=CEIL(population_count*0.9) THEN duration_seconds END)/3600 AS p90_hours
        FROM (SELECT $seconds AS duration_seconds,ROW_NUMBER() OVER (ORDER BY $seconds,i.id) AS row_position,COUNT(*) OVER () AS population_count".$where.' AND '.$validDuration.') durations');
    $durations->execute($params);$durationStats=$durations->fetch();$durationCount=(int)$durationStats['sample'];$resolved=(int)$stats['resolved_count'];
    $durationFilter=['status'=>'RESOLVED','resolution_coverage'=>'valid'];
    $medianKpi=['label'=>'Mediana de resolución','value'=>$durationCount?round((float)$durationStats['median_hours'],2):null,'unit'=>'horas','sample_size'=>$durationCount,'filter'=>$durationFilter];
    $coverageKpi=['label'=>'Cobertura de duración','value'=>$resolved?round(100*$durationCount/$resolved,2):null,'unit'=>'%','numerator'=>$durationCount,'denominator'=>$resolved,'sample_size'=>$resolved,'filter'=>$durationFilter];
    if ($metricsOnly) {
        $result['meta']['state']=$total===0?'NO_DATA':($durationCount<$resolved?'PARTIAL_COVERAGE':'READY');
        $result['kpis']=[$medianKpi,$coverageKpi];
        return $result;
    }
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest'?'i.occurred_at,i.id':'i.occurred_at DESC,i.id DESC';
    $costSelect=$canCost ? ',i.rework_cost,i.rework_currency' : '';
    $q=$pdo->prepare("SELECT i.id,i.occurred_at,i.process_code,i.stage_code,i.type_code,i.document_type,i.document_id,i.responsible_id,i.severity,i.status,i.resolved_at$costSelect,
        CASE WHEN i.status='RESOLVED' AND i.resolved_at>=i.occurred_at THEN ROUND(TIMESTAMPDIFF(SECOND,i.occurred_at,i.resolved_at)/3600,2) ELSE NULL END resolution_hours".$where." ORDER BY $order LIMIT $size OFFSET ".(($page-1)*$size));
    $q->execute($params);$result['rows']=$q->fetchAll();
    $presence=app_incident_document_presence($pdo,$result['rows']);
    foreach ($result['rows'] as &$row) {
        $unverifiable=$row['document_type']!==null && isset($presence['unavailable'][$row['document_type']]);
        $available=$row['document_type']!==null && isset($presence['found'][$row['document_type']][(int)$row['document_id']]);
        $row['document']=$row['document_type']!==null ? $catalog[$row['document_type']]['label'].' #'.(int)$row['document_id'] : null;
        $row['document_state']=$row['document_type']===null ? 'Sin vínculo' : ($unverifiable ? 'No verificable' : ($available ? 'Encontrado' : 'No encontrado'));
        if (!$export) {
            $row['id_path']='/views/logistica/incidencias?id='.(int)$row['id'];
            if ($available) $row['document_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>$row['document_type'],'id'=>(int)$row['document_id']]);
        }
        unset($row['document_type'],$row['document_id']);
        if ($export) unset($row['responsible_id']);
    }
    unset($row);
    $state=$total===0 ? 'NO_DATA' : ($durationCount<$resolved ? 'PARTIAL_COVERAGE' : 'READY');
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$state];
    foreach (['open_count'=>['Abiertas','OPEN'],'progress_count'=>['En curso','IN_PROGRESS'],'resolved_count'=>['Resueltas','RESOLVED'],'cancelled_count'=>['Anuladas','CANCELLED']] as $key=>[$label,$status]) {
        $result['kpis'][]=['label'=>$label,'value'=>$total?(int)$stats[$key]:null,'unit'=>'incidencias','sample_size'=>$total,'filter'=>['status'=>$status]];
    }
    $result['kpis'][]=$medianKpi;
    $result['kpis'][]=['label'=>'Percentil 90 de resolución','value'=>$durationCount?round((float)$durationStats['p90_hours'],2):null,'unit'=>'horas','sample_size'=>$durationCount,'filter'=>$durationFilter];
    $result['kpis'][]=$coverageKpi;
    if ($canCost) {
        $cost=$pdo->prepare('SELECT i.rework_currency currency, COUNT(*) measured, SUM(i.rework_cost) amount'.$where.' AND '.$validCost.' GROUP BY BINARY i.rework_currency ORDER BY BINARY i.rework_currency');
        $cost->execute($params); $groups=$cost->fetchAll(); $measured=0;
        foreach ($groups as $group) $measured+=(int)$group['measured'];
        if ($total>0 && $measured<$total) $result['meta']['state']='PARTIAL_COVERAGE';
        $result['kpis'][]=['label'=>'Cobertura de costo declarado','value'=>$total?round(100*$measured/$total,2):null,'unit'=>'%',
            'numerator'=>$measured,'denominator'=>$total,'filter'=>['cost_coverage'=>'measured']];
        foreach ($groups as $group) {
            $result['kpis'][]=['label'=>'Costo de reproceso declarado ('.$group['currency'].')','value'=>$group['amount'],'unit'=>$group['currency'],
                'sample_size'=>(int)$group['measured'],'filter'=>['cost_coverage'=>'measured','cost_currency'=>$group['currency']]];
        }
        $result['warnings'][]='La cobertura de costo usa incidencias registradas del filtro, no el universo operativo; se incluyen estados anulados si no se filtran.';
    }
    if (!$export && $total) {
        foreach (['type_code'=>'Incidencias registradas por tipo','stage_code'=>'Incidencias registradas por etapa'] as $field=>$title) {
            $q=$pdo->prepare('SELECT i.'.$field.' label, COUNT(*) value'.$where.' GROUP BY i.'.$field.' ORDER BY value DESC,label');$q->execute($params);
            $series=$q->fetchAll();$options=app_reporting_catalog()['R22']['filters'][$field]['options'];
            foreach ($series as &$point) if (isset($options[$point['label']])) $point['filter']=[$field=>$point['label']];
            unset($point);$result['charts'][]=['title'=>$title,'unit'=>'incidencias','series'=>$series];
        }
    }
    return $result;
}
