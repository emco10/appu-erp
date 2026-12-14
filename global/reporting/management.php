<?php

/** Common presentation for the detailed management reports. Each query defines its grain. */
function app_reporting_management_result(
    PDO $pdo, array $filters, bool $export, string $cte, array $params, string $order,
    array $labels, array $numeric, array $warnings, string $metric='', string $label=''
): array {
    $columns=[];
    foreach ($labels as $key=>$title) {
        $columns[]=['key'=>$key,'label'=>$title,'numeric'=>in_array($key,$numeric,true)];
    }
    $kpis=[];$total=0;
    if ($metric!=='') {
        $q=$pdo->prepare($cte." SELECT currency,COUNT(*) AS n,COUNT({$metric}) AS covered,
            SUM({$metric}) AS amount FROM detail GROUP BY currency ORDER BY currency");
        $q->execute($params);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $count=(int)$g['n'];$total+=$count;
            $unit=$g['currency']?:'Sin moneda';
            $kpis[]=['label'=>$label,'value'=>$g['amount']===null?null:round((float)$g['amount'],2),
                'sample_size'=>(int)$g['covered'],'unit'=>$unit];
            $kpis[]=['label'=>'Cobertura de filas','value'=>round(100*$g['covered']/$count,2),
                'unit'=>'% · '.$unit,'numerator'=>(int)$g['covered'],'denominator'=>$count];
        }
    } else {
        $q=$pdo->prepare($cte.' SELECT COUNT(*) FROM detail');
        $q->execute($params);$total=(int)$q->fetchColumn();
        $kpis[]=['label'=>'Eventos visibles','value'=>$total?:null,'sample_size'=>$total,'unit'=>'eventos'];
    }
    [$page,$size]=app_reporting_page($filters,$total,$export);
    $q=$pdo->prepare($cte." SELECT * FROM detail ORDER BY {$order} LIMIT {$size} OFFSET ".(($page-1)*$size));
    $q->execute($params);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    return ['meta'=>['page'=>$page,'page_size'=>$size,'total_rows'=>$total,'currency'=>$metric?'Original':null,
        'state'=>$total?'PARTIAL_COVERAGE':'NO_DATA'],'columns'=>$columns,'rows'=>$rows,'charts'=>[],'kpis'=>$kpis,'warnings'=>$warnings];
}

function app_reporting_management_catalog(): array
{
    $dates=[
        'date_from'=>['type'=>'date','label'=>'Desde','offset'=>'-89 days'],
        'date_to'=>['type'=>'date','label'=>'Hasta','offset'=>'today']
    ];
    $money=$dates+['currency'=>['type'=>'select','label'=>'Moneda','empty'=>'Todas',
        'options'=>['PEN'=>'PEN','USD'=>'USD','EUR'=>'EUR']]];
    $make=static function(string $title,string $group,array $permissions,string $purpose,string $source,
        array $filters,string $sort): array {
        return ['title'=>$title,'group'=>$group,'permission'=>$permissions[0],'additional_permissions'=>array_slice($permissions,1),
            'purpose'=>$purpose,'source'=>$source,'definition'=>$purpose,'version'=>'1.0','filters'=>$filters,
            'sorts'=>['default'=>$sort],'table_title'=>$title];
    };
    $finance=$money+['aging'=>['type'=>'select','label'=>'Vencimiento actual','empty'=>'Todas',
        'options'=>['current'=>'Por vencer','late'=>'Vencidas','settled'=>'Saldadas','review'=>'Revisar']]];
    return [
        'R19'=>$make('Evolución del costo de recepción','Compras',['purchases.view','reports.cost.view'],
            'Compara el costo por unidad con la recepción anterior del mismo artículo, proveedor, unidad y moneda de valorización.',
            'Recepciones y costos de entrega vigentes',$money+['product_id'=>['type'=>'id','label'=>'Artículo (ID)'],
            'provider_id'=>['type'=>'id','label'=>'Proveedor (ID)']],'Recepción reciente'),
        'R23'=>$make('Actividad de clientes','Ventas',['sales.view','customers.view'],
            'Clasifica clientes identificados por sus ventas conciliadas hasta el fin del período, por moneda.',
            'Comprobantes y notas de R01 por cliente',$money+['inactive'=>['type'=>'select','label'=>'Inactividad desde',
            'empty'=>'90 días','options'=>['30'=>'30 días','60'=>'60 días','180'=>'180 días','365'=>'365 días']]],'Última compra'),
        'R24'=>$make('Concentración de ventas ABC','Ventas',['sales.view','customers.view'],
            'Ordena las bases netas por moneda. La clase depende del acumulado previo a cada cliente.',
            'Ventas conciliadas y notas de R01',$money+['threshold'=>['type'=>'select','label'=>'Límites de A y B',
            'empty'=>'80 % y 95 %','options'=>['70'=>'70 % y 90 %','75'=>'75 % y 95 %']]],'Mayor base neta'),
        'R26'=>$make('Antigüedad de cuentas por cobrar','Finanzas',['finance.view'],
            'Revisa hoy el saldo de las cuentas emitidas en el período y sus cobros aplicados.',
            'Cuentas por cobrar y detalles de cobros',$finance,'Vencimiento'),
        'R27'=>$make('Antigüedad de cuentas por pagar','Finanzas',['finance.view'],
            'Revisa hoy las obligaciones emitidas en el período y los pagos aplicados.',
            'Cuentas por pagar y detalles de pagos',$finance,'Vencimiento'),
        'R34'=>$make('Historial de estados y aprobaciones','Gestión y auditoría',['reports.audit.view'],
            'Consulta las transiciones registradas de los documentos que puedes ver.',
            'Historial de estados y aprobaciones',$dates+['event_source'=>['type'=>'select','label'=>'Registro','empty'=>'Ambos',
            'options'=>['status'=>'Estados','approval'=>'Aprobaciones']],'document_id'=>['type'=>'id','label'=>'Documento (ID)']],'Evento reciente'),
        'R36'=>$make('Informe gerencial','Inteligencia gerencial',['dashboard.view','reports.export'],
            'Reúne indicadores autorizados de gestión, costos y cartera con acceso al detalle de cada fuente.',
            'R32, R19, R26 y R27 bajo una misma lectura',$dates,'Fuente')
    ];
}
