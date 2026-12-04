<?php

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/stock.php';
require_once __DIR__ . '/kardex.php';
require_once __DIR__ . '/flow.php';
require_once __DIR__ . '/quality.php';
require_once __DIR__ . '/counts.php';
require_once __DIR__ . '/demand.php';
require_once __DIR__ . '/quotations.php';
require_once __DIR__ . '/sales-orders.php';
require_once __DIR__ . '/delivery-balances.php';
require_once __DIR__ . '/delivery-otif.php';
require_once __DIR__ . '/sales-net.php';
require_once __DIR__ . '/incidents.php';
require_once __DIR__ . '/kpi-catalog.php';
require_once __DIR__ . '/../reporting.php';

const APPU_REPORT_EXPORT_LIMIT = 5000;

class AppReportingPermissionException extends RuntimeException {}

function app_reporting_page(array $filters, int $totalRows, bool $export): array
{
    if ($export && $totalRows > APPU_REPORT_EXPORT_LIMIT) {
        throw new InvalidArgumentException('La descarga admite hasta 5000 filas. Reduce el universo con los filtros.');
    }
    $size = $export ? APPU_REPORT_EXPORT_LIMIT : $filters['page_size'];
    return [$export ? 1 : min($filters['page'], max(1, (int) ceil($totalRows / $size))), $size];
}

function app_reporting_integer(array $input, string $key, int $default, int $maximum): int
{
    if (!isset($input[$key]) || $input[$key] === '') {
        return $default;
    }
    $value = filter_var($input[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maximum]]);
    if ($value === false) {
        throw new InvalidArgumentException('Valor inválido para ' . $key . '.');
    }
    return $value;
}

function app_reporting_filters(array $input, array $report): array
{
    $keys = array_merge(['report', 'format', 'page', 'page_size', 'sort'], array_keys($report['filters']));
    if (array_diff(array_keys($input), $keys)) {
        throw new InvalidArgumentException('La consulta contiene filtros desconocidos.');
    }
    $sort = $input['sort'] ?? array_key_first($report['sorts']);
    if (!is_string($sort) || !isset($report['sorts'][$sort])) {
        throw new InvalidArgumentException('Ordenamiento inválido.');
    }

    $filters = [
        'page' => app_reporting_integer($input, 'page', 1, 10000),
        'page_size' => app_reporting_integer($input, 'page_size', 50, 100),
        'sort' => $sort,
    ];
    foreach ($report['filters'] as $key => $filter) {
        if ($filter['type'] === 'text') {
            $value = $input[$key] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 100 || preg_match('/[[:cntrl:]]/', $value)) {
                throw new InvalidArgumentException('La búsqueda debe tener hasta 100 caracteres de texto.');
            }
            $filters[$key] = trim($value);
        } elseif ($filter['type'] === 'date') {
            $filters[$key] = ($input[$key] ?? '') === '' ? app_reporting_default_date($filter['offset']) : $input[$key];
        } elseif ($filter['type'] === 'select') {
            $value = $input[$key] ?? '';
            if (!is_string($value) || ($value !== '' && !isset($filter['options'][$value]))) {
                throw new InvalidArgumentException('Selección inválida para ' . $key . '.');
            }
            $filters[$key] = $value;
        } else {
            $filters[$key] = app_reporting_integer($input, $key, 0, 2147483647);
        }
    }
    if (isset($filters['date_from'], $filters['date_to'])) {
        app_report_date_range($filters['date_from'], $filters['date_to']);
        if ((new DateTimeImmutable($filters['date_from']))->diff(new DateTimeImmutable($filters['date_to']))->days > 365
            || $filters['date_from'] < '1000-01-01' || $filters['date_to'] >= '9999-12-31') {
            throw new InvalidArgumentException('Consulta un intervalo de hasta 366 días.');
        }
    }
    return $filters;
}

function app_reporting_run(PDO $pdo, string $code, array $report, array $filters, bool $export = false): array
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();

    try {
        $cutoff = new DateTimeImmutable((string) $pdo->query('SELECT NOW(6)')->fetchColumn(), new DateTimeZone('America/Lima'));
        $data = match ($code) {
            'R33' => app_reporting_kpi_catalog($pdo, $filters, $export),
            'R01' => app_reporting_sales_net($pdo, $filters, $export),
            'R02' => app_reporting_quotations($pdo, $filters, $export),
            'R03' => app_reporting_sales_orders($pdo, $filters, $export),
            'R20' => app_reporting_delivery_otif($pdo, $filters, $export),
            'R21' => app_reporting_delivery_balances($pdo, $filters, $export),
            'R22' => app_reporting_incidents($pdo, $filters, $export),
            'R08' => app_reporting_stock($pdo, $filters, $export, app_can('reports.cost.view')),
            'R09' => app_reporting_kardex($pdo, $filters, $export, app_can('reports.cost.view')),
            'R10' => app_reporting_inventory_count($pdo, $filters, $export, app_can('reports.cost.view')),
            'R11' => app_reporting_demand($pdo, $filters, $export),
            'R30' => app_reporting_document_flow($pdo, $filters, $export),
            'R31' => app_reporting_quality($pdo, $filters, $export),
        };
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    $data['meta'] += [
        'report_code' => $code,
        'source' => $report['source'],
        'definition' => $report['definition'],
        'definition_version' => $report['version'],
        'generated_at' => (new DateTimeImmutable('now', $cutoff->getTimezone()))->format(DATE_ATOM),
        'data_as_of' => $cutoff->format(DATE_ATOM),
        'timezone' => $cutoff->getTimezone()->getName(),
        'filters' => $filters,
    ];
    return $data;
}

function app_reporting_csv_cell(mixed $value, bool $numeric = false): string
{
    $text = (string) ($value ?? '');
    if ($numeric && preg_match('/^-?\d+(?:\.\d+)?$/D', $text)) {
        return $text;
    }
    return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\x00-\x1F])/D', $text) ? "'" . $text : $text;
}

function app_reporting_export_csv(array $result): void
{
    $meta = $result['meta'];
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ([
        'Reporte' => $meta['report_code'], 'Versión' => $meta['definition_version'], 'Fuente' => $meta['source'],
        'Criterio' => $meta['definition'], 'Corte' => $meta['data_as_of'], 'Generado' => $meta['generated_at'],
        'Zona' => $meta['timezone'], 'Moneda' => $meta['currency'], 'Filas' => count($result['rows']),
        'Filtros' => json_encode($meta['filters'], JSON_UNESCAPED_UNICODE),
        'Cobertura' => $meta['state'], 'Limitaciones' => implode(' ', $result['warnings']),
    ] as $label => $value) {
        fputcsv($out, [$label, app_reporting_csv_cell($value)], ';', '"', '');
    }
    if (isset($meta['selected_rule'])) {
        fputcsv($out, ['Regla efectiva', app_reporting_csv_cell($meta['selected_rule'] . ' ' . $meta['selected_rule_label'])], ';', '"', '');
        fputcsv($out, ['Evaluados', $meta['tested_rows']], ';', '"', '');
    }
    fputcsv($out, array_column($result['columns'], 'label'), ';', '"', '');
    foreach ($result['rows'] as $row) {
        $values = [];
        foreach ($result['columns'] as $column) {
            $values[] = app_reporting_csv_cell($row[$column['key']] ?? null, $column['numeric'] ?? false);
        }
        fputcsv($out, $values, ';', '"', '');
    }
    fclose($out);
}
