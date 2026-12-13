<?php

/** All services execute within app_reporting_run's read-only snapshot. */
function app_reporting_executive(PDO $pdo, array $filters, bool $export): array
{
    $catalog=app_reporting_catalog();$rows=[];$cards=[];$charts=[];$limitations=[];
    $specs=[
        'R01'=>['Base neta ERP conciliada','Cobertura de documentos'],
        'R03'=>['Órdenes abiertas verificables','Vencidas según compromiso actual'],
        'R08'=>['Inventario valorizado','Posiciones sin stock'],
        'R20'=>['OTIF'],
    ];
    foreach ($specs as $code=>$wanted) {
        if (!app_reporting_can_view($catalog[$code])) continue;
        $input=in_array($code,['R01','R03','R20'],true)?['date_from'=>$filters['date_from'],'date_to'=>$filters['date_to']]:[];
        $sourceFilters=app_reporting_filters($input,$catalog[$code]);
        $source=match($code) {
            // Source KPIs cover their complete filtered universes; only the dashboard rows are exported.
            'R01'=>app_reporting_sales_net($pdo,$sourceFilters,false),
            'R03'=>app_reporting_sales_orders($pdo,$sourceFilters,false),
            'R08'=>app_reporting_stock($pdo,$sourceFilters,false,app_can('reports.cost.view')),
            'R20'=>app_reporting_delivery_otif($pdo,$sourceFilters,false),
        };
        foreach ($source['warnings']??[] as $warning) $limitations[]=$code.': '.$warning;
        $sourceKpis=$source['kpis'];
        if ($code==='R01' && !array_filter($sourceKpis,static fn($kpi)=>$kpi['label']==='Base neta ERP conciliada')) {
            $sourceKpis[]=['label'=>'Base neta ERP conciliada','value'=>null,'unit'=>'moneda original','sample_size'=>0];
        }
        foreach ($sourceKpis as $kpi) {
            if (!in_array($kpi['label'],$wanted,true)) continue;
            $row=['indicator'=>$kpi['label'],'value'=>$kpi['value'],'unit'=>$kpi['unit'],
                'sample_size'=>$kpi['sample_size']??$kpi['denominator']??null,'source'=>$code,
                'coverage'=>$source['meta']['state']];
            $detailInput=$input+($kpi['filter']??[]);
            if ($code==='R01' && in_array($kpi['unit'],['PEN','USD','EUR'],true)) $detailInput['currency']=$kpi['unit'];
            if ($code==='R08' && isset($kpi['position'])) $detailInput['position']=$kpi['position'];
            if (!$export) $row['indicator_path']='/views/reportes/analisis?'.http_build_query(['report'=>$code,'linked'=>'1']+$detailInput);
            $rows[]=$row;
            $cards[]=['label'=>$kpi['label'],'value'=>$kpi['value'],'unit'=>$kpi['unit'],
                'sample_size'=>$kpi['sample_size']??$kpi['denominator']??null];
        }
        if (!$export && $code==='R01') {
            foreach ($source['charts'] as $chart) {
                if (str_starts_with($chart['title'],'Base neta por fecha: ') && count($charts)<2) $charts[]=$chart;
            }
        }
    }
    if (app_reporting_can_view($catalog['R31'])) {
        $rules=app_reporting_quality_rules();
        foreach (['stock_total','negative_stock','credit_currency'] as $ruleCode) {
            $rule=$rules[$ruleCode];
            if (!app_can($rule['permission']) || !app_reporting_quality_full_scope($ruleCode)) continue;
            [$cte,$dataset,$params]=app_reporting_quality_dataset($ruleCode);
            $stats=app_reporting_quality_counts($pdo,$cte,$dataset,$params);
            if (!$stats['exceptions']) continue;
            $row=['indicator'=>'Excepciones: '.$rule['label'],'value'=>$stats['exceptions'],'unit'=>'registros',
                'sample_size'=>$stats['universe'],'source'=>'R31','coverage'=>'Evaluación actual por regla'];
            if (!$export) $row['indicator_path']='/views/reportes/analisis?'.http_build_query(['report'=>'R31','linked'=>'1','rule'=>$ruleCode]);
            $rows[]=$row;
        }
        $limitations[]='R31: se listan excepciones actuales de las reglas autorizadas de stock y moneda de notas, independientemente del período; otras reglas se consultan en Calidad e integridad.';
    }
    $total=count($rows);[$page,$size]=app_reporting_page($filters,$total,$export);
    return ['meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>'Original','state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'],
        'columns'=>[['key'=>'indicator','label'=>'Indicador'],['key'=>'value','label'=>'Valor','numeric'=>true],
            ['key'=>'unit','label'=>'Unidad o moneda'],['key'=>'sample_size','label'=>'Muestra','numeric'=>true],
            ['key'=>'source','label'=>'Reporte fuente'],['key'=>'coverage','label'=>'Cobertura']],
        'rows'=>array_slice($rows,($page-1)*$size,$size),'kpis'=>$cards,'charts'=>$charts,
        'warnings'=>array_merge(['Los indicadores se calculan con sus servicios fuente y están limitados por los permisos del perfil.',
            'Ventas y órdenes usan el período seleccionado. Inventario refleja el saldo al momento de la consulta, no al cierre de ese período.',
            'Los resultados tienen cobertura parcial; el OTIF no es medible sin evidencia de recepción por línea. No se suman monedas.'],$limitations)];
}
