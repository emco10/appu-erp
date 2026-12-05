<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
require_once __DIR__.'/../global/reporting/kpi-registry.php';
require_once __DIR__.'/../global/reporting/kpi-catalog.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
$frozen=json_decode(file_get_contents(__DIR__.'/fixtures/kpi-definition-fingerprints.json'),true,512,JSON_THROW_ON_ERROR);
$seen=[];
foreach (app_reporting_kpi_definitions() as $definition) {
    $key=$definition['id'].'@'.$definition['version'];
    if (isset($seen[$key])) throw new RuntimeException('La versión metodológica está duplicada.');
    $seen[$key]=hash('sha256',json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
}
foreach ($frozen as $key=>$digest) if (!isset($seen[$key]) || !hash_equals($digest,$seen[$key])) throw new RuntimeException('Una definición versionada cambió o fue eliminada: '.$key);
$old=app_reporting_kpi_definitions()[0];$new=$old;$new['version']='0.2';$new['formula']='Fórmula hipotética de prueba';
$history=app_reporting_kpi_select_versions([$old,$new],true);$current=app_reporting_kpi_select_versions([$old,$new],false);
if (count($history)!==2 || $history[0]!==$old || count($current)!==1 || $current[0]!==$new) throw new RuntimeException('El cambio de versión reescribió el histórico o no seleccionó la última.');
$savedUser=$_SESSION['loggedInUser']??null;$_SESSION['loggedInUser']=['ROLE_CODE'=>'qa','PERMISSIONS'=>['sales.view']];
$new['permissions'][]='reports.cost.view';
if (app_reporting_kpi_authorized_versions([$old,$new],false)!==[] || app_reporting_kpi_authorized_versions([$old,$new],true)!==[$old]) throw new RuntimeException('Una versión antigua apareció como vigente cuando la nueva fue restringida.');
if ($savedUser===null) unset($_SESSION['loggedInUser']); else $_SESSION['loggedInUser']=$savedUser;
$points=app_reporting_kpi_series_points([
    ['period_start'=>'2000-01-01','value'=>0,'numerator'=>0,'denominator'=>2],
    ['period_start'=>'2000-02-01','value'=>null,'numerator'=>0,'denominator'=>0],
    ['period_start'=>'2000-03-01','value'=>50,'numerator'=>1,'denominator'=>2],
]);
if (count($points)!==2 || $points[0]['value']!==0 || !$points[1]['break_before']) throw new RuntimeException('La serie confundió cero y N/D o conectó un intervalo sin medición.');
$coveragePoint=app_reporting_kpi_series_points([['period_start'=>'2000-01-01','value'=>50,'numerator'=>1,'denominator'=>2,'sample_size'=>5]])[0];
if ($coveragePoint['evaluated_rows']!==2) throw new RuntimeException('El gráfico atribuyó al porcentaje un denominador distinto al evaluado.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$url='/modules/reportes/consulta.php?report=R33';
[$status,$report]=$http->request($url.'&page_size=5');
if ($status!==200 || $report['meta']['total_rows']!==12 || count($report['rows'])!==5 || $report['meta']['state']!=='PARTIAL_COVERAGE') throw new RuntimeException('R33 no entrega la primera página o no advierte cobertura parcial.');
[$status,$second]=$http->request($url.'&page_size=5&page=2');
if ($status!==200 || count($second['rows'])!==5 || $second['rows'][0]['id']===$report['rows'][0]['id']) throw new RuntimeException('La paginación de fichas no es estable.');
[$status,$found]=$http->request($url.'&q=KPI-I01');
if ($status!==200 || $found['meta']['total_rows']!==1 || $found['rows'][0]['report']!=='R10' || $found['rows'][0]['target']!==null || $found['rows'][0]['valid_from']!==null) throw new RuntimeException('La ficha de exactitud inventó un objetivo o no enlaza a su fuente.');
[$status,$all]=$http->request($url.'&versions=all');
if ($status!==200 || $all['meta']['total_rows']!==12) throw new RuntimeException('No se consultan las versiones históricas.');
[$status,$none]=$http->request($url.'&q=NO-EXISTE-EN-QA');
if ($status!==200 || $none['meta']['state']!=='NO_DATA' || $none['meta']['total_rows']!==0) throw new RuntimeException('Una búsqueda vacía debe ser sin datos.');
[$status]=$http->request($url.'&versions=desconocida');
if ($status!==422) throw new RuntimeException('Se aceptó una versión no admitida.');
[$status,,$csv]=$http->request($url.'&q=KPI-I01&format=csv');
if ($status!==200 || !str_contains($csv,'KPI-I01') || !str_contains($csv,'Denominador') || str_contains($csv,'KPI-V01')) throw new RuntimeException('La exportación metodológica no preserva el filtro.');
[$status,$emptySeries]=$http->request($url.'&metric=KPI-I01&date_from=1984-01-15&date_to=1984-03-04');
if ($status!==200 || count($emptySeries['rows'])!==3 || $emptySeries['rows'][0]['period_start']!=='1984-01-15'
    || $emptySeries['rows'][1]['period_end']!=='1984-02-29' || $emptySeries['rows'][2]['period_end']!=='1984-03-04'
    || $emptySeries['rows'][0]['value']!==null || $emptySeries['rows'][0]['denominator']!==0 || $emptySeries['charts']!==[]) throw new RuntimeException('Los meses parciales o sin datos de la serie son incorrectos.');
[$status,,$csv]=$http->request($url.'&metric=KPI-I01&date_from=1984-01-15&date_to=1984-03-04&format=csv');
if ($status!==200 || !str_contains($csv,'1984-02-29') || !str_contains($csv,'Denominador')) throw new RuntimeException('El CSV no contiene los períodos de la serie.');
[$status]=$http->request($url.'&metric=KPI-I01&date_from=2020-01-01&date_to=2022-01-01');
if ($status!==422) throw new RuntimeException('La serie aceptó más de un año.');
[$status]=$http->request($url.'&metric=KPI-V02&series_maturity=15');
if ($status!==422) throw new RuntimeException('La serie aceptó una ventana de cotización no admitida.');
echo "PASS R33 versioned methodology, pagination, filters, empty state and CSV\n";
