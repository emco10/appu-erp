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

/** The first R33 increment is a methodology catalog, not a historical measurement series. */
function app_reporting_kpi_catalog(PDO $pdo, array $filters, bool $export): array
{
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
        'warnings'=>['Catálogo metodológico preliminar; no muestra valores observados, series, simulaciones ni metas.',
            'Responsable, periodicidad, vigencia y metas no se han aprobado y aparecen sin dato. Las definiciones no prueban cobertura operativa.',
            'El acceso y la exportación incluyen únicamente indicadores de dominios autorizados. Los reportes relacionados pueden tener condiciones adicionales.'],
    ];
}
