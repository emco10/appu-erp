<?php

// Internal documents use one schedule per type. Electronic and guide series are managed separately.
const APP_ANNUAL_PREFIXES = [
    'QUOTATION'=>'COT', 'SALES_ORDER'=>'OV', 'PURCHASE_REQUEST'=>'SC', 'ORDER'=>'OC',
    'SERVICE_ORDER'=>'OS', 'PURCHASE'=>'CP', 'GOODS_RECEIPT'=>'EM', 'LANDED_COST'=>'CE',
    'INVENTORY_ENTRY'=>'EI', 'INVENTORY_ISSUE'=>'SI', 'STOCK_TRANSFER'=>'TR',
    'INCOMING_PAYMENT'=>'COB', 'OUTGOING_PAYMENT'=>'PAG',
];

function app_series_year(?DateTimeImmutable $instant = null): int
{
    return (int)($instant ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('America/Lima'))->format('Y');
}

function app_series_select(array $rows, int $year, ?string $selected = null): ?array
{
    $continuous = null;
    $annualStarted = false;
    foreach ($rows as $row) {
        $period = (int)($row['series_year'] ?? 0);
        $matches = !$selected || $selected === $row['series'];
        if ($period === $year) return $matches && (int)$row['active_status'] ? $row : null;
        if ($period > 0 && $period < $year) $annualStarted = true;
        if (!$period && $matches && (int)$row['active_status'] && !$continuous) $continuous = $row;
    }
    return $annualStarted ? null : $continuous;
}

function app_series_first_number(int $year): int
{
    return ($year % 100) * 10000000 + 1;
}

function app_series_check_year(int $year, int $number, int $digits): void
{
    $first = app_series_first_number($year);
    if ($digits !== 9 || $number < $first || $number > $first + 9999998) {
        throw new DomainException("Correlativo fuera del rango de $year. Usa dos dígitos de año y siete de correlativo.");
    }
}

function app_series_code(string $prefix, int $year): string
{
    if (!preg_match('/^[A-Z][A-Z0-9]{0,5}$/D', $prefix)) {
        throw new DomainException('El prefijo admite de 1 a 6 letras o números y debe comenzar por una letra.');
    }
    return $prefix . $year;
}

function app_series_numbers(array $data): array
{
    $next = filter_var($data['next_number'] ?? null, FILTER_VALIDATE_INT);
    $digits = filter_var($data['number_padding'] ?? null, FILTER_VALIDATE_INT);
    $active = filter_var($data['active_status'] ?? null, FILTER_VALIDATE_INT);
    if (!$next || $next < 1 || $next >= 2147483647 || !$digits || $digits < 1 || $digits > 12 || !in_array($active, [0,1], true)) {
        throw new DomainException('Revisa el siguiente número, los dígitos y el estado de la serie.');
    }
    return [$next, $digits, $active];
}

function app_series_validate_size(string $type, string $series, int $next, int $digits): void
{
    if (in_array($type, ['ORDER','SERVICE_ORDER'], true) && strlen($series) + 1 + max(strlen((string)$next), $digits) > 20) {
        throw new DomainException('El número completo de la orden admite hasta 20 caracteres.');
    }
}

/** Caller owns the transaction. An annual plan never replaces existing counters. */
function app_series_plan(PDO $pdo, int $year, array $items): int
{
    if (!$pdo->inTransaction()) throw new LogicException('La programación requiere una transacción.');
    $current = app_series_year();
    if ($year < $current || $year > $current + 5 || !$items) {
        throw new DomainException('Selecciona el año actual o uno de los próximos cinco y al menos un documento.');
    }
    $insert = $pdo->prepare('INSERT INTO tbl_document_series (document_type, series, series_year, next_number, number_padding, active_status, sunat_enabled) VALUES (?,?,?,?,9,1,0)');
    ksort($items);
    foreach ($items as $type => $prefix) {
        if (!isset(APP_ANNUAL_PREFIXES[$type]) || !is_string($prefix)) throw new DomainException('Solo se pueden programar documentos internos.');
        $code = app_series_code(strtoupper(trim($prefix)), $year);
        app_check_shared_series($pdo, $type, $code);
        $insert->execute([$type,$code,$year,app_series_first_number($year)]);
    }
    return count($items);
}

function app_check_shared_series(PDO $pdo, string $type, string $code): void
{
    foreach ([['ORDER','SERVICE_ORDER'],['INVENTORY_ENTRY','INVENTORY_ISSUE']] as $pair) {
        if (!in_array($type, $pair, true)) continue;
        $query = $pdo->prepare('SELECT id FROM tbl_document_series WHERE document_type IN (?,?) AND series=? FOR UPDATE');
        $query->execute([$pair[0],$pair[1],$code]);
        if ($query->fetchColumn()) throw new DomainException("La serie $code ya se utiliza en el mismo registro. Elige otro prefijo.");
    }
}
