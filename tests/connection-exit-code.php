<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__ . '/../global/config.php';
if (!str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) {
    throw new RuntimeException('La prueba requiere una base QA local.');
}
$previous=getenv('APPU_DB_NAME');
$missing='appu_missing_'.bin2hex(random_bytes(8)).'_qa';
try {
    putenv('APPU_DB_NAME='.$missing);
    $source='require '.var_export(realpath(__DIR__.'/../global/connection.php'),true).';';
    $process=proc_open([PHP_BINARY,'-r',$source],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
    if (!is_resource($process)) throw new RuntimeException('No se inició el proceso de prueba.');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    if ($code!==1 || !str_contains($out,'No fue posible conectar con la base de datos.')) {
        throw new RuntimeException('El proceso sin conexión no informó un fallo CLI inequívoco.');
    }
    echo "PASS connection failure returns nonzero CLI exit\n";
} finally {
    if ($previous===false) putenv('APPU_DB_NAME'); else putenv('APPU_DB_NAME='.$previous);
}
