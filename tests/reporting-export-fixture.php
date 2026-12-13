<?php
// Synthetic fixture for inspecting both export formats; never connects to a database.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_dir($argv[1])) exit(2);
require_once __DIR__ . '/../global/reporting/query.php';
$columns = [];
for ($i = 1; $i <= 6; $i++) $columns[] = ['key' => 'c' . $i, 'label' => 'Columna ' . $i];
$rows = [];
for ($i = 1; $i <= 90; $i++) {
    $rows[] = ['c1' => 'FILA-' . $i, 'c2' => 'Descripción extensa con acentos y suficiente texto para ocupar varias líneas completas sin truncarse.',
        'c3' => '=FORMULA-INOFENSIVA', 'c4' => 'Dato cuatro', 'c5' => 'Dato cinco', 'c6' => 'Final íntegro de la fila ' . $i];
}
$result = [
    'meta' => ['report_code' => 'QA', 'definition_version' => '1', 'source' => 'Datos sintéticos',
        'definition' => 'Prueba visual de exportación', 'generated_at' => '2026-12-05', 'data_as_of' => '2026-12-05',
        'timezone' => 'America/Lima', 'currency' => 'PEN', 'state' => 'QA', 'filters' => []],
    'warnings' => [], 'kpis' => [], 'charts' => [], 'columns' => $columns, 'rows' => $rows,
];
foreach (['pdf', 'xlsx'] as $format) {
    ob_start();
    ('app_reporting_export_' . $format)($result);
    $data = ob_get_clean();
    if (file_put_contents($argv[1] . DIRECTORY_SEPARATOR . 'report.' . $format, $data) !== strlen($data)) exit(3);
}
