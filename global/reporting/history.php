<?php

function app_reporting_history(PDO $pdo,array $filters,bool $export): array
{
    $visible=app_document_flow_visible_catalog();
    if (!app_can('reports.cost.view')) unset($visible['landed_cost']);
    if (!$visible) throw new AppReportingPermissionException('Se requiere acceso a un dominio documental.');
    $parts=[];$params=[];
    $keys=array_keys($visible);
    $placeholders=implode(',',array_fill(0,count($keys),'?'));
    foreach (['status'=>'tbl_document_status_history','approval'=>'tbl_approval_history'] as $kind=>$table) {
        if ($filters['event_source']!=='' && $kind!==$filters['event_source']) continue;
        $actor=app_can('users.view')?'user_id':'NULL';
        $parts[]="SELECT '{$kind}' AS event_source,id,registration_date,document_id,
            CONVERT(document_type USING utf8mb4) COLLATE utf8mb4_unicode_ci AS doc_type,
            CONVERT(previous_status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS prior_state,
            CONVERT(new_status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS new_state,{$actor} AS actor_id
            FROM {$table} WHERE registration_date>=? AND registration_date<DATE_ADD(?,INTERVAL 1 DAY)
            AND document_type IN ({$placeholders})".($filters['document_id']?' AND document_id=?':'');
        array_push($params,$filters['date_from'],$filters['date_to'],...$keys);
        if ($filters['document_id']) $params[]=$filters['document_id'];
    }
    $labels=['registration_date'=>'Registro','event_source'=>'Historial','id'=>'Evento (ID)','document'=>'Documento',
        'document_id'=>'Documento (ID)','prior_state'=>'Estado anterior','new_state'=>'Estado registrado'];
    if (app_can('users.view')) $labels['actor_id']='Usuario (ID)';
    $result=app_reporting_management_result($pdo,$filters,$export,'WITH detail AS ('.implode(' UNION ALL ',$parts).')',
        $params,'registration_date DESC,event_source,id DESC',$labels,[],[
            'Los dos historiales cuentan registros independientes. Una misma operación puede aparecer en ambos.',
            'Se excluyen comentarios, nombres y referencias libres. Solo se muestran estados guardados, sin inferir ediciones de otros campos.'
        ]);
    foreach ($result['rows'] as &$row) {
        $type=$row['doc_type'];
        $row['document']=$visible[$type]['label']??'Documento';
        $row['event_source']=$row['event_source']==='status'?'Estado':'Aprobación';
        $row['prior_state']=$row['prior_state']?:null;
        if (!app_can('users.view')) unset($row['actor_id']);
        if (!$export && isset($visible[$type])) $row['document_path']='/views/trazabilidad/flujo?'.http_build_query(['type'=>$type,'id'=>$row['document_id']]);
    }
    return $result;
}
