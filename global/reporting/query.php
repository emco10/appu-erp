<?php

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/stock.php';

const APPU_REPORT_EXPORT_LIMIT = 5000;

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
    return $filters;
}

function app_reporting_run(PDO $pdo, string $code, array $report, array $filters, bool $export = false): array
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();

    try {
        $cutoff = new DateTimeImmutable((string) $pdo->query('SELECT NOW(6)')->fetchColumn(), new DateTimeZone('America/Lima'));
        $data = match ($code) {
            'R08' => app_reporting_stock($pdo, $filters, $export, app_can('reports.cost.view')),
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
