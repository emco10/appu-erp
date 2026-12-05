<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
function qa_smoke_result_ok(int $exitCode, string $output): bool
{
    return $exitCode===0 && str_contains($output,'PASS smoke suite')
        && !str_contains($output,'No fue posible conectar con la base de datos.')
        && !str_contains($output,'APPU database connection error:');
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) {
    $file=$argv[1]??'';$exitCode=filter_var($argv[2]??null,FILTER_VALIDATE_INT);
    if ($exitCode===false || !is_file($file)) { fwrite(STDERR,"Resultado de smoke no disponible.\n"); exit(1); }
    $output=file_get_contents($file);
    if ($output===false || !qa_smoke_result_ok($exitCode,$output)) {
        fwrite(STDERR,"La regresión falló o no pudo acreditar conexión a la base QA.\n");exit(1);
    }
}
