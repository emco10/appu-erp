<?php
require_once __DIR__ . '/../process-incident.php';

/** R22 aggregate excludes details and people; document-linked cases require domain permission. */
function app_reporting_incidents(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('logistics.view') || !app_can('reports.audit.view')) throw new AppReportingPermissionException('Se requieren permisos de logística y auditoría.');
    $columns=[];
    foreach (['id'=>'ID','occurred_at'=>'Ocurrencia','process_code'=>'Proceso','stage_code'=>'Etapa','type_code'=>'Tipo','document'=>'Documento vinculado','document_state'=>'Referencia documental','severity'=>'Gravedad','status'=>'Estado','resolved_at'=>'Resolución','resolution_hours'=>'Horas hasta resolución'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>$key==='resolution_hours'];
    }
    if (!$export) $columns[]=['key'=>'responsible_id','label'=>'Responsable (ID)','numeric'=>true];
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[], 'warnings'=>[
            'Incluye incidencias registradas sin documento y aquellas vinculadas a tipos de documento autorizados para tu perfil. No representa todos los eventos del proceso.',
            'Las horas son corridas desde la ocurrencia declarada hasta la resolución actual. Las incidencias reabiertas no tienen tiempo de resolución actual.',
            'Se omiten descripciones y evidencia; el ID del responsable solo aparece en pantalla. El CSV conserva identificadores de incidencias y documentos. No se calcula tasa ni Pareto sin cobertura validada.',
        ]];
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
    $q=$pdo->prepare("SELECT COUNT(*) total, SUM(status IN ('OPEN','IN_PROGRESS')) open_count, SUM(status='RESOLVED') resolved_count, SUM(status='CANCELLED') cancelled_count".$where);
    $q->execute($params);$stats=$q->fetch();$total=(int)$stats['total'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest'?'i.occurred_at,i.id':'i.occurred_at DESC,i.id DESC';
    $q=$pdo->prepare("SELECT i.id,i.occurred_at,i.process_code,i.stage_code,i.type_code,i.document_type,i.document_id,i.responsible_id,i.severity,i.status,i.resolved_at,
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
    $result['meta']=['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>null,'state'=>$total?'READY':'NO_DATA'];
    foreach (['open_count'=>'Abiertas o en curso','resolved_count'=>'Resueltas','cancelled_count'=>'Anuladas'] as $key=>$label) {
        $result['kpis'][]=['label'=>$label,'value'=>$total?(int)$stats[$key]:null,'unit'=>'incidencias','sample_size'=>$total];
    }
    if (!$export && $total) {
        $q=$pdo->prepare('SELECT i.type_code label, COUNT(*) value'.$where.' GROUP BY i.type_code ORDER BY value DESC,label');$q->execute($params);
        $result['charts'][]=['title'=>'Incidencias registradas por tipo','unit'=>'incidencias','series'=>$q->fetchAll()];
    }
    return $result;
}
