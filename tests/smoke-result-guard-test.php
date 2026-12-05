<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/smoke-result-guard.php';
if (!qa_smoke_result_ok(0,"PASS fixture\nPASS smoke suite\n")
    || qa_smoke_result_ok(1,"PASS smoke suite\n")
    || qa_smoke_result_ok(0,"No fue posible conectar con la base de datos.\nPASS smoke suite\n")
    || qa_smoke_result_ok(0,"APPU database connection error: disconnected\nPASS smoke suite\n")
    || qa_smoke_result_ok(0,"PASS fixture\n")) {
    throw new RuntimeException('El guardián de resultados aceptó una ejecución incompleta.');
}
echo "PASS smoke guard rejects connection errors and incomplete results\n";
