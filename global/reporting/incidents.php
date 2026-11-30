<?php

/** R22 initial aggregate: deliberately excludes details, people and document-linked cases. */
function app_reporting_incidents(PDO $pdo, array $filters, bool $export): array
{
    if (!app_can('logistics.view') || !app_can('reports.audit.view')) throw new AppReportingPermissionException('Se requieren permisos de logística y auditoría.');
    $columns=[];
    foreach (['id'=>'ID','occurred_at'=>'Ocurrencia','process_code'=>'Proceso','stage_code'=>'Etapa','type_code'=>'Tipo','severity'=>'Gravedad','status'=>'Estado','resolved_at'=>'Resolución','resolution_hours'=>'Horas hasta resolución'] as $key=>$label) {
        $columns[]=['key'=>$key,'label'=>$label,'numeric'=>$key==='resolution_hours'];
    }
    $result=['meta'=>['page'=>1,'page_size'=>$filters['page_size'],'total_rows'=>0,'currency'=>null,'state'=>'NOT_COMPUTABLE'],
        'columns'=>$columns,'rows'=>[],'charts'=>[],'kpis'=>[], 'warnings'=>[
            'Solo incluye incidencias expresamente registradas sin documento vinculado. No representa todos los eventos del proceso.',
            'Las horas son corridas desde la ocurrencia declarada hasta la resolución actual. Las incidencias reabiertas no tienen tiempo de resolución actual.',
            'Se omiten descripciones, personas y evidencia en esta consulta y su exportación. No se calcula tasa de incidencia ni Pareto sin cobertura validada.',
        ]];
    $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_process_incident'")->fetchColumn();
    if (!$exists) { $result['warnings'][]='La captura de incidencias requiere la migración correspondiente.'; return $result; }
    $where=" FROM tbl_process_incident i WHERE i.document_type IS NULL AND i.occurred_at>=? AND i.occurred_at<DATE_ADD(?,INTERVAL 1 DAY)";
    $params=[$filters['date_from'],$filters['date_to']];
    foreach (['status','process_code','stage_code','type_code'] as $field) {
        if ($filters[$field]!=='') { $where.=" AND i.$field=?"; $params[]=$filters[$field]; }
    }
    $q=$pdo->prepare("SELECT COUNT(*) total, SUM(status IN ('OPEN','IN_PROGRESS')) open_count, SUM(status='RESOLVED') resolved_count, SUM(status='CANCELLED') cancelled_count".$where);
    $q->execute($params);$stats=$q->fetch();$total=(int)$stats['total'];
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $order=$filters['sort']==='oldest'?'i.occurred_at,i.id':'i.occurred_at DESC,i.id DESC';
    $q=$pdo->prepare("SELECT i.id,i.occurred_at,i.process_code,i.stage_code,i.type_code,i.severity,i.status,i.resolved_at,
        CASE WHEN i.status='RESOLVED' AND i.resolved_at>=i.occurred_at THEN ROUND(TIMESTAMPDIFF(SECOND,i.occurred_at,i.resolved_at)/3600,2) ELSE NULL END resolution_hours".$where." ORDER BY $order LIMIT $size OFFSET ".(($page-1)*$size));
    $q->execute($params);$result['rows']=$q->fetchAll();
    if (!$export) foreach ($result['rows'] as &$row) $row['id_path']='/views/logistica/incidencias?id='.(int)$row['id'];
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
