<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
require_once __DIR__.'/../global/reporting/quality-tracking.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
if (!app_reporting_quality_tracking_available($pdo)) throw new RuntimeException('Faltan tablas de calidad en QA.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
$actor=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
if (!$actor) throw new RuntimeException('Falta usuario QA.');
$dates=['1900-01-01','1900-01-03','1900-01-04','1900-01-05'];$inserted=[];
try {
    $exists=$pdo->prepare('SELECT COUNT(*) FROM tbl_reporting_quality_snapshot WHERE rule_code=? AND definition_version=? AND observation_date=?');
    $insert=$pdo->prepare('INSERT INTO tbl_reporting_quality_snapshot(rule_code,definition_version,observation_date,evaluated_rows,exception_rows,created_by) VALUES(?,?,?,?,?,?)');
    foreach ([[$dates[0],APPU_REPORTING_QUALITY_VERSION,10,2],[$dates[1],APPU_REPORTING_QUALITY_VERSION,10,10],
        [$dates[2],APPU_REPORTING_QUALITY_VERSION,0,0],[$dates[3],'0.0',8,0]] as [$date,$version,$evaluated,$exceptions]) {
        $exists->execute(['stock_total',$version,$date]);if ((int)$exists->fetchColumn()!==0) throw new RuntimeException('La fecha de prueba ya está ocupada; no se sobrescribe.');
        $insert->execute(['stock_total',$version,$date,$evaluated,$exceptions,$actor]);$inserted[]=[$version,$date];
    }
    $url='/modules/reportes/consulta.php?report=R33&metric=KPI-G02&series_rule=stock_total&date_from=1900-01-01&date_to=1900-01-05';
    [$status,$series]=$http->request($url);
    if ($status!==200 || count($series['rows'])!==3 || (float)$series['rows'][0]['value']!==80.0
        || $series['rows'][0]['numerator']!==8 || $series['rows'][0]['denominator']!==10
        || (float)$series['rows'][1]['value']!==0.0 || $series['rows'][2]['value']!==null
        || $series['rows'][0]['source_version']!==APPU_REPORTING_QUALITY_VERSION) throw new RuntimeException('La serie mezcló versiones, fechas, cero o N/D.');
    if (count($series['charts'][0]['series']??[])!==2 || empty($series['charts'][0]['observations'])) throw new RuntimeException('La serie graficó un punto sin denominador o conectó días ausentes.');
    [$status,$page]=$http->request($url.'&page_size=1&page=2');
    if ($status!==200 || $page['meta']['total_rows']!==3 || $page['rows'][0]['period_start']!==$dates[1]) throw new RuntimeException('La paginación de observaciones no es estable.');
    [$status,,$csv]=$http->request($url.'&format=csv');
    $stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);$header=false;$exported=[];
    while (($line=fgetcsv($stream,0,';','"',''))!==false) {
        if ($header) $exported[]=$line[0]??'';
        elseif (($line[0]??'')==='Fecha observada' && in_array('Evaluados',$line,true)) $header=true;
    }
    fclose($stream);
    if ($status!==200 || !$header || $exported!==array_slice($dates,0,3)) throw new RuntimeException('El CSV mezcló versiones o no mostró denominadores.');
    [$status,$empty]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-G02&series_rule=stock_total&date_from=1901-01-01&date_to=1901-01-05');
    if ($status!==200 || $empty['meta']['state']!=='NO_DATA' || $empty['rows']!==[]) throw new RuntimeException('La ausencia de capturas no debe convertirse en cero.');
    [$status,$noRule]=$http->request('/modules/reportes/consulta.php?report=R33&metric=KPI-G02');
    if ($status!==200 || $noRule['meta']['state']!=='NOT_COMPUTABLE' || $noRule['rows']!==[]) throw new RuntimeException('Se calculó calidad sin seleccionar una regla.');
    echo "PASS R33 quality snapshots, scope, version, zero, gaps, pagination and CSV\n";
} finally {
    $delete=$pdo->prepare('DELETE FROM tbl_reporting_quality_snapshot WHERE rule_code=? AND definition_version=? AND observation_date=?');
    foreach ($inserted as [$version,$date]) $delete->execute(['stock_total',$version,$date]);
}
