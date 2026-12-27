<?php

require_once __DIR__ . '/annual-series.php';

/** Reserve the number in the same transaction as the document. */
function app_next_document_number(PDO $pdo, string $documentType, string $fallbackPrefix, ?string $selectedSeries = null, ?DateTimeImmutable $now = null): string
{
    if (!$pdo->inTransaction()) throw new LogicException('La numeración requiere una transacción.');
    $documentType = strtoupper(trim($documentType));
    $year = app_series_year($now);
    $query = $pdo->prepare('SELECT * FROM tbl_document_series WHERE document_type=? ORDER BY id FOR UPDATE');
    $query->execute([$documentType]);
    $rows = $query->fetchAll();
    // Existing installations without a plan retain a sequential series, never a timestamp.
    if (!$rows && !$selectedSeries && isset(APP_ANNUAL_PREFIXES[$documentType])) {
        $code = APP_ANNUAL_PREFIXES[$documentType];
        $create = $pdo->prepare('INSERT INTO tbl_document_series(document_type,series,next_number,number_padding) VALUES (?,?,1,7) ON DUPLICATE KEY UPDATE id=id');
        $create->execute([$documentType,$code]);
        $query->execute([$documentType]);
        $rows = $query->fetchAll();
    }
    $series = app_series_select($rows, $year, $selectedSeries);
    if (!$series) {
        throw new DomainException("No hay una serie habilitada para este documento en $year. Revisa Gestión → Series.");
    }
    $seriesCode = $series['series'];
    $nextNumber = max(1, (int)$series['next_number'], app_series_last_number($pdo, $documentType, $seriesCode) + 1);
    if (!empty($series['series_year'])) app_series_check_year($year, $nextNumber, (int)$series['number_padding']);
    $number = $seriesCode . '-' . str_pad((string)$nextNumber, (int)$series['number_padding'], '0', STR_PAD_LEFT);
    if ($nextNumber >= 2147483647 || (in_array($documentType, ['ORDER', 'SERVICE_ORDER'], true) && strlen($number) > 20)) {
        throw new DomainException('Se alcanzó el límite de la serie. Revisa Gestión → Series.');
    }
    $pdo->prepare('UPDATE tbl_document_series SET next_number = ? WHERE id = ?')->execute([$nextNumber + 1, (int)$series['id']]);
    return $number;
}

function app_series_last_number(PDO $pdo, string $documentType, string $seriesCode): int
{
    $tableMap = [
        'QUOTATION' => 'tbl_quotation',
        'SALES_ORDER' => 'tbl_sales_order',
        'PURCHASE' => 'tbl_purchase',
        'PURCHASE_REQUEST' => 'tbl_purchase_request',
        'ORDER' => 'tbl_order',
        'SERVICE_ORDER' => 'tbl_order',
        'GOODS_RECEIPT' => 'tbl_goods_receipt',
        'REMISSION_GUIDE' => 'tbl_remission_guide',
        'INCOMING_PAYMENT' => 'tbl_incoming_payment',
        'OUTGOING_PAYMENT' => 'tbl_outgoing_payment',
        'STOCK_TRANSFER' => 'tbl_inventory_transfer',
        'LANDED_COST' => 'tbl_landed_cost',
        'INVENTORY_ENTRY' => 'tbl_inventory_document',
        'INVENTORY_ISSUE' => 'tbl_inventory_document',
    ];
    if (!isset($tableMap[$documentType])) return 0;
    $column = in_array($documentType, ['INCOMING_PAYMENT','OUTGOING_PAYMENT'], true) ? 'payment_number' : 'number';
    // Only count exact series + digits. Old timestamp/random IDs must not advance the counter.
    $stmt = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX($column, '-', -1) AS UNSIGNED)),0)
        FROM {$tableMap[$documentType]}
        WHERE $column LIKE ? AND CONVERT($column USING utf8mb4) COLLATE utf8mb4_unicode_ci REGEXP ?");
    $stmt->execute([$seriesCode . '-%', '^' . str_replace('\\-', '-', preg_quote($seriesCode, '/')) . '-[0-9]+$']);
    return (int)$stmt->fetchColumn();
}
