<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$actor=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
if (!$actor) throw new RuntimeException('Falta usuario QA.');
$ids=[];
try {
    $insert=$pdo->prepare("INSERT INTO tbl_process_incident(process_code,stage_code,type_code,symptom,occurred_at,severity,status,resolved_at,created_by) VALUES('LOGISTICA','PREPARACION','RETRASO','Muestra QA','1984-05-15 10:00:00','LOW',?,?,?)");
    foreach ([['RESOLVED','1984-05-15 11:00:00'],['RESOLVED','1984-05-15 13:00:00'],['RESOLVED','1984-05-15 15:00:00'],['RESOLVED','1984-05-15 09:00:00'],['OPEN',null],['CANCELLED',null]] as [$state,$resolved]) {
        $insert->execute([$state,$resolved,$actor]);$ids[]=(int)$pdo->lastInsertId();
    }
    $cost=$pdo->prepare('UPDATE tbl_process_incident SET rework_cost=?, rework_currency=? WHERE id=?');
    $cost->execute(['0.00','PEN',$ids[0]]);$cost->execute(['10.25','PEN',$ids[1]]);$cost->execute(['9.50','USD',$ids[2]]);
    $path='/modules/reportes/consulta.php?report=R22&date_from=1984-05-15&date_to=1984-05-15&stage_code=PREPARACION&page_size=1';
    [$status,$report]=$http->request($path);
    if ($status!==200 || (int)$report['meta']['total_rows']!==6 || count($report['rows'])!==1 || $report['meta']['state']!=='PARTIAL_COVERAGE') throw new RuntimeException('R22 no preservó el universo paginado y la cobertura.');
    $kpis=array_column($report['kpis'],null,'label');
    [$rawStatus,$raw]=$http->request('/modules/reportes/consulta.php?report=R22&date_from=1984-05-15&date_to=1984-05-15');
    [$seriesStatus,$series]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-L02&date_from=1984-05-15&date_to=1984-05-15');
    $sourceKpis=array_column($raw['kpis'],null,'label');$seriesRow=$series['rows'][0]??[];
    if ($rawStatus!==200 || $seriesStatus!==200 || ($seriesRow['value']??null)!==$sourceKpis['Mediana de resolución']['value']
        || $seriesRow['sample_size']!==$sourceKpis['Mediana de resolución']['sample_size']
        || $seriesRow['coverage_numerator']!==$sourceKpis['Cobertura de duración']['numerator']
        || $seriesRow['coverage_denominator']!==$sourceKpis['Cobertura de duración']['denominator']
        || $seriesRow['numerator']!==null || $seriesRow['denominator']!==null || ($series['charts'][0]['unit']??null)!=='horas') throw new RuntimeException('La serie de incidencias no concilia con R22 o usa una unidad incorrecta.');
    [$csvStatus,,$seriesCsv]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-L02&date_from=1984-05-15&date_to=1984-05-15&format=csv');
    if ($csvStatus!==200 || !str_contains($seriesCsv,'Muestra') || !str_contains($seriesCsv,'Duraciones válidas') || str_contains($seriesCsv,'Numerador')) throw new RuntimeException('El CSV de la mediana no refleja su muestra y cobertura.');
    if ((float)$kpis['Mediana de resolución']['value']!==3.0 || (float)$kpis['Percentil 90 de resolución']['value']!==5.0 || (int)$kpis['Mediana de resolución']['sample_size']!==3) throw new RuntimeException('La mediana, p90 o muestra no coinciden.');
    $costKpis=array_values(array_filter($report['kpis'],static fn($k)=>str_starts_with($k['label'],'Costo de reproceso declarado (')));
    $byCurrency=[];foreach ($costKpis as $k) $byCurrency[$k['unit']]=$k;
    $costCoverage=$kpis['Cobertura de costo declarado'];
    if (count($byCurrency)!==2 || (string)$byCurrency['PEN']['value']!=='10.25' || (string)$byCurrency['USD']['value']!=='9.50' || $byCurrency['PEN']['sample_size']!==2 || (float)$costCoverage['value']!==50.0 || $costCoverage['numerator']!==3 || $costCoverage['denominator']!==6) throw new RuntimeException('Los importes por moneda o la cobertura de costo no concilian.');
    [$status,$pen]=$http->request($path.'&cost_coverage=measured&cost_currency=PEN&page_size=50');
    if ($status!==200 || (int)$pen['meta']['total_rows']!==2 || count($pen['rows'])!==2 || count(array_filter($pen['rows'],static fn($row)=>$row['rework_cost']==='0.00'))!==1) throw new RuntimeException('El filtro de costo medido no conserva cero ni concilia por moneda.');
    [$status,$missingCost]=$http->request($path.'&cost_coverage=unmeasured');
    if ($status!==200 || (int)$missingCost['meta']['total_rows']!==3 || $missingCost['meta']['state']!=='PARTIAL_COVERAGE') throw new RuntimeException('Los costos sin medir no concilian.');
    [$status]=$http->request($path.'&cost_currency=XXX');
    if ($status!==422) throw new RuntimeException('Se acepto una moneda de costo invalida.');
    $coverage=$kpis['Cobertura de duración'];
    if ((float)$coverage['value']!==75.0 || (int)$coverage['numerator']!==3 || (int)$coverage['denominator']!==4) throw new RuntimeException('La cobertura no refleja la resolución inválida.');
    if (($kpis['Mediana de resolución']['filter']['resolution_coverage']??null)!=='valid') throw new RuntimeException('La tarjeta no enlaza a las duraciones evaluadas.');
    [$status,,$csv]=$http->request($path.'&format=csv');
    $stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);$seenHeader=false;$exportRows=0;
    while (($line=fgetcsv($stream,0,';','"',''))!==false) {
        if ($seenHeader) $exportRows++;
        elseif (($line[0]??'')==='ID' && in_array('Ocurrencia',$line,true)) $seenHeader=true;
    }
    fclose($stream);
    if ($status!==200 || !$seenHeader || $exportRows!==6) throw new RuntimeException('El CSV no conserva el universo completo del filtro.');
    [$status,$valid]=$http->request($path.'&status=RESOLVED&resolution_coverage=valid&page_size=50');
    if ($status!==200 || (int)$valid['meta']['total_rows']!==3 || $valid['meta']['state']!=='READY') throw new RuntimeException('El filtro de duración válida no concilia.');
    [$status,$invalid]=$http->request($path.'&resolution_coverage=invalid');
    if ($status!==200 || (int)$invalid['meta']['total_rows']!==1 || $invalid['kpis'][4]['value']!==null) throw new RuntimeException('La duración inválida se presentó como medida.');
    [$status]=$http->request($path.'&resolution_coverage=desconocida');
    if ($status!==422) throw new RuntimeException('El reporte aceptó un filtro de cobertura inválido.');
    [$status,$empty]=$http->request('/modules/reportes/consulta.php?report=R22&date_from=1985-05-15&date_to=1985-05-15');
    $emptyKpis=array_column($empty['kpis']??[],null,'label');
    if ($status!==200 || ($emptyKpis['Mediana de resolución']['value']??'missing')!=='missing' || $emptyKpis['Mediana de resolución']['sample_size']!==0 || $emptyKpis['Cobertura de duración']['value']!==null) throw new RuntimeException('El universo vacío no se mostró como N/D.');
    if ($emptyKpis['Cobertura de costo declarado']['value']!==null || $emptyKpis['Cobertura de costo declarado']['denominator']!==0) throw new RuntimeException('La cobertura de costos vacia debe ser N/D.');
    $charts=array_column($report['charts'],null,'title');
    if (($charts['Incidencias registradas por etapa']['series'][0]['filter']['stage_code']??null)!=='PREPARACION') throw new RuntimeException('El gráfico no enlaza al detalle de etapa.');
    $insert->execute(['RESOLVED','1984-05-15 17:00:00',$actor]);$ids[]=(int)$pdo->lastInsertId();
    [$status,$even]=$http->request($path);
    $evenKpis=array_column($even['kpis']??[],null,'label');
    if ($status!==200 || (float)$evenKpis['Mediana de resolución']['value']!==4.0 || (float)$evenKpis['Percentil 90 de resolución']['value']!==7.0 || (float)$evenKpis['Cobertura de duración']['value']!==80.0) throw new RuntimeException('La mediana con muestra par o su cobertura no coinciden.');
    echo "PASS R22 median, p90, valid coverage, drilldown and empty universe\n";
} finally {
    if ($ids) { $delete=$pdo->prepare('DELETE FROM tbl_process_incident WHERE id=?');foreach ($ids as $id) $delete->execute([$id]); }
}
