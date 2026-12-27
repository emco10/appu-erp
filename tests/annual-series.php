<?php
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/document-numbering.php';
if (!str_ends_with(DB, '_qa')) exit('Usa una base de QA.');
function seriesAssert(bool $ok): void
{
    if (!$ok) throw new RuntimeException('Validación de serie fallida en línea '.debug_backtrace()[0]['line']);
}
function expectBlocked(callable $action): void
{
    try { $action(); } catch (DomainException $e) { return; }
    throw new RuntimeException('La operación debía bloquearse.');
}
$year = app_series_year();
$next = $year + 1;
$before = new DateTimeImmutable("$next-01-01 04:59:59 UTC");
$after = $before->modify('+1 second');
seriesAssert(app_series_year($before) === $year && app_series_year($after) === $next);
$pdo->beginTransaction();
try {
    $pdo->exec("DELETE FROM tbl_document_series WHERE series_year BETWEEN $year AND ".($next+1));
    $continuous = 'SELECT id,next_number FROM tbl_document_series WHERE series_year IS NULL ORDER BY id';
    $original = $pdo->query($continuous)->fetchAll();
    expectBlocked(fn()=>app_series_plan($pdo, $year, ['INVOICE'=>'F']));
    expectBlocked(fn()=>app_series_plan($pdo, $year-1, APP_ANNUAL_PREFIXES));
    expectBlocked(fn()=>app_series_check_year($next, app_series_first_number($year), 9));
    foreach ([$year,$next] as $y) seriesAssert(app_series_plan($pdo, $y, APP_ANNUAL_PREFIXES) === 13);
    try {
        app_series_plan($pdo, $next, ['QUOTATION'=>'XYZ']);
        throw new RuntimeException('Se duplicó el año.');
    } catch (PDOException $e) { seriesAssert($e->errorInfo[1] === 1062); }
    $pdo->exec('SAVEPOINT start_numbers');
    foreach (APP_ANNUAL_PREFIXES as $type=>$prefix) {
        $number = app_next_document_number($pdo, $type, $prefix, null, $before);
        seriesAssert($number === $prefix.$year.'-'.substr((string)$year,-2).'0000001');
    }
    $pdo->exec('ROLLBACK TO SAVEPOINT start_numbers');
    $quote = fn($when)=>app_next_document_number($pdo, 'QUOTATION', 'COTZ', null, $when);
    foreach ([$before,$after] as $time) {
        $y = app_series_year($time);
        $base = 'COT'.$y.'-'.substr((string)$y,-2);
        seriesAssert($quote($time) === $base.'0000001');
        seriesAssert($quote($time) === $base.'0000002');
    }
    $pdo->exec("UPDATE tbl_document_series SET active_status=0 WHERE document_type='QUOTATION' AND series_year=$next");
    expectBlocked(fn()=>$quote($after));
    expectBlocked(fn()=>$quote($after->modify('+1 year')));
    seriesAssert($pdo->query($continuous)->fetchAll() === $original);
    echo "PASS annual numbering, rollover Lima, rollback, duplicate, disabled, continuous counters\n";
} finally {
    $pdo->rollBack();
}
