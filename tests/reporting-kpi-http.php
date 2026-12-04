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
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$url='/modules/reportes/consulta.php?report=R33';
[$status,$report]=$http->request($url.'&page_size=5');
if ($status!==200 || $report['meta']['total_rows']!==11 || count($report['rows'])!==5 || $report['meta']['state']!=='PARTIAL_COVERAGE') throw new RuntimeException('R33 no entrega la primera página o no advierte cobertura parcial.');
[$status,$second]=$http->request($url.'&page_size=5&page=2');
if ($status!==200 || count($second['rows'])!==5 || $second['rows'][0]['id']===$report['rows'][0]['id']) throw new RuntimeException('La paginación de fichas no es estable.');
[$status,$found]=$http->request($url.'&q=KPI-I01');
if ($status!==200 || $found['meta']['total_rows']!==1 || $found['rows'][0]['report']!=='R10' || $found['rows'][0]['target']!==null || $found['rows'][0]['valid_from']!==null) throw new RuntimeException('La ficha de exactitud inventó un objetivo o no enlaza a su fuente.');
[$status,$all]=$http->request($url.'&versions=all');
if ($status!==200 || $all['meta']['total_rows']!==11) throw new RuntimeException('No se consultan las versiones históricas.');
[$status,$none]=$http->request($url.'&q=NO-EXISTE-EN-QA');
if ($status!==200 || $none['meta']['state']!=='NO_DATA' || $none['meta']['total_rows']!==0) throw new RuntimeException('Una búsqueda vacía debe ser sin datos.');
[$status]=$http->request($url.'&versions=desconocida');
if ($status!==422) throw new RuntimeException('Se aceptó una versión no admitida.');
[$status,,$csv]=$http->request($url.'&q=KPI-I01&format=csv');
if ($status!==200 || !str_contains($csv,'KPI-I01') || !str_contains($csv,'Denominador') || str_contains($csv,'KPI-V01')) throw new RuntimeException('La exportación metodológica no preserva el filtro.');
echo "PASS R33 versioned methodology, pagination, filters, empty state and CSV\n";
