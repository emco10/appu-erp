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
require_once __DIR__ . '/sales-channel.php';
require_once __DIR__ . '/credit-notes.php';
require_once __DIR__ . '/incidents.php';
require_once __DIR__ . '/kpi-catalog.php';
require_once __DIR__ . '/sales-cycle.php';
require_once __DIR__ . '/purchase-orders.php';
require_once __DIR__ . '/purchase-invoices.php';
require_once __DIR__ . '/executive.php';
require_once __DIR__ . '/receipt-cost.php';
require_once __DIR__ . '/customers.php';
require_once __DIR__ . '/aging.php';
require_once __DIR__ . '/history.php';
require_once __DIR__ . '/demand-stock.php';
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
    if (!app_reporting_can_view($report) || ($export && !app_can('reports.export'))) {
        throw new AppReportingPermissionException('No tienes acceso a esta consulta.');
    }
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();

    try {
        $cutoff = new DateTimeImmutable((string) $pdo->query('SELECT NOW(6)')->fetchColumn(), new DateTimeZone('America/Lima'));
        $data = match ($code) {
            'R19' => app_reporting_receipt_cost($pdo,$filters,$export),
            'R23', 'R24' => app_reporting_customers($pdo,$filters,$export,$code==='R24'),
            'R26', 'R27' => app_reporting_aging($pdo,$filters,$export,$code==='R26'),
            'R34' => app_reporting_history($pdo,$filters,$export),
            'R36' => app_reporting_executive($pdo,$filters,$export,true),
            'R32' => app_reporting_executive($pdo, $filters, $export),
            'R35' => app_reporting_demand_stock($pdo, $filters, $export),
            'R33' => app_reporting_kpi_catalog($pdo, $filters, $export),
            'R01' => app_reporting_sales_net($pdo, $filters, $export),
            'R02' => app_reporting_quotations($pdo, $filters, $export),
            'R03' => app_reporting_sales_orders($pdo, $filters, $export),
            'R04' => app_reporting_sales_cycle($pdo, $filters, $export),
            'R05' => app_reporting_sales_channel($pdo, $filters, $export),
            'R07' => app_reporting_credit_notes($pdo, $filters, $export),
            'R16' => app_reporting_purchase_orders($pdo, $filters, $export),
            'R17' => app_reporting_purchase_invoices($pdo, $filters, $export),
            'R20' => app_reporting_delivery_otif($pdo, $filters, $export),
            'R21' => app_reporting_delivery_balances($pdo, $filters, $export),
            'R22' => app_reporting_incidents($pdo, $filters, $export),
            'R08' => app_reporting_stock($pdo, $filters, $export, app_can('reports.cost.view')),
            'R13' => app_reporting_stock($pdo, $filters, $export, app_can('reports.cost.view'), true),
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

function app_reporting_xlsx_text(mixed $value): string
{
    $text = (string) ($value ?? '');
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';
    return htmlspecialchars(mb_substr($text, 0, 32767), ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function app_reporting_xlsx_cell(int $row, int $column, mixed $value, bool $numeric = false): string
{
    $coordinate = '';
    for ($number = $column; $number > 0; $number = intdiv($number - 1, 26)) {
        $coordinate = chr(65 + (($number - 1) % 26)) . $coordinate;
    }
    $coordinate .= $row;
    if ($numeric && is_numeric($value) && is_finite((float) $value) && preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $value)) {
        return '<c r="' . $coordinate . '"><v>' . (string) $value . '</v></c>';
    }
    return '<c r="' . $coordinate . '" t="inlineStr"><is><t xml:space="preserve">'
        . app_reporting_xlsx_text($value) . '</t></is></c>';
}

function app_reporting_export_xlsx(array $result): void
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('La extensión ZIP no está disponible para generar XLSX.');
    }
    $path = tempnam(sys_get_temp_dir(), 'appu-report-');
    if ($path === false) {
        throw new RuntimeException('No se pudo preparar la descarga XLSX.');
    }
    try {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo XLSX.');
        }
        $meta = $result['meta'];
        $rows = [];
        foreach ([
            ['Reporte', $meta['report_code']], ['Versión', $meta['definition_version']],
            ['Fuente', $meta['source']], ['Definición', $meta['definition']],
            ['Generado', $meta['generated_at']], ['Corte', $meta['data_as_of']],
            ['Zona horaria', $meta['timezone']], ['Moneda', $meta['currency'] ?? 'N/D'],
            ['Estado de cobertura', $meta['state']], ['Filas exportadas', count($result['rows'])],
            ['Filtros', json_encode($meta['filters'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
            ['Limitaciones', implode(' ', $result['warnings'])],
        ] as $entry) {
            $rows[] = [[$entry[0], false], [$entry[1], false]];
        }
        $rows[] = [['Indicador', false], ['Valor', false], ['Unidad', false], ['Numerador', false], ['Denominador', false], ['N', false]];
        foreach ($result['kpis'] as $kpi) {
            $value = $kpi['value'] ?? 'N/D';
            $rows[] = [
                [$kpi['label'], false], [$value, is_numeric($value)], [$kpi['unit'], false],
                [$kpi['numerator'] ?? 'N/D', is_numeric($kpi['numerator'] ?? null)],
                [$kpi['denominator'] ?? 'N/D', is_numeric($kpi['denominator'] ?? null)],
                [$kpi['sample_size'] ?? 'N/D', is_numeric($kpi['sample_size'] ?? null)],
            ];
        }
        foreach ($result['charts'] as $chart) {
            $rows[] = [['Gráfico', false], [$chart['title'], false]];
            $rows[] = [['Tipo', false], [$chart['kind'], false]];
            $rows[] = [['Serie', false], ['Valor', false], ['Unidad', false], ['Numerador', false], ['Denominador', false]];
            if ($chart['kind'] === 'stacked') {
                foreach ($chart['series'] as $period) {
                    foreach ($period['segments'] as $segment) {
                        $rows[] = [
                            [$period['label'] . ' · ' . $segment['label'], false],
                            [$segment['value'], is_numeric($segment['value'])], [$chart['unit'], false],
                            [$segment['numerator'] ?? 'N/D', is_numeric($segment['numerator'] ?? null)],
                            [$segment['evaluated_rows'] ?? 'N/D', is_numeric($segment['evaluated_rows'] ?? null)],
                        ];
                    }
                }
            } else {
                foreach ($chart['series'] as $point) {
                    $rows[] = [
                        [$point['label'], false], [$point['value'] ?? 'N/D', is_numeric($point['value'] ?? null)],
                        [$chart['unit'], false], [$point['numerator'] ?? 'N/D', is_numeric($point['numerator'] ?? null)],
                        [$point['evaluated_rows'] ?? 'N/D', is_numeric($point['evaluated_rows'] ?? null)],
                    ];
                }
            }
        }
        $rows[] = [];
        $rows[] = array_map(static fn(array $column): array => [$column['label'], false], $result['columns']);
        foreach ($result['rows'] as $record) {
            $line = [];
            foreach ($result['columns'] as $column) {
                $line[] = [$record[$column['key']] ?? null, (bool) ($column['numeric'] ?? false)];
            }
            $rows[] = $line;
        }
        $sheetRows = '';
        foreach ($rows as $rowIndex => $row) {
            $cells = '';
            foreach ($row as $columnIndex => [$value, $numeric]) {
                $cells .= app_reporting_xlsx_cell($rowIndex + 1, $columnIndex + 1, $value, $numeric);
            }
            $sheetRows .= '<row r="' . ($rowIndex + 1) . '">' . $cells . '</row>';
        }
        $lastColumn = max(6, count($result['columns']));
        $dimensionEnd = '';
        for ($number = $lastColumn; $number > 0; $number = intdiv($number - 1, 26)) {
            $dimensionEnd = chr(65 + (($number - 1) % 26)) . $dimensionEnd;
        }
        $dimension = 'A1:' . $dimensionEnd . max(1, count($rows));
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="'
                . $dimension . '"/><sheetData>' . $sheetRows . '</sheetData></worksheet>',
        ];
        foreach ($files as $name => $contents) {
            if (!$zip->addFromString($name, $contents)) {
                throw new RuntimeException('No se pudo completar el archivo XLSX.');
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('No se pudo finalizar el archivo XLSX.');
        }
        readfile($path);
    } finally {
        if (is_file($path) && !unlink($path)) {
            error_log('APPU reporting: temporary XLSX file could not be removed.');
        }
    }
}

function app_reporting_pdf_text(mixed $value): string
{
    $text = (string) ($value ?? 'N/D');
    $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
    return $encoded === false ? '?' : $encoded;
}

/** Split encoded text to fit the actual PDF cell width, including unbroken identifiers. */
function app_reporting_pdf_lines(FPDF $pdf, mixed $value, float $width): array
{
    $text = str_replace(["\r\n", "\r"], "\n", app_reporting_pdf_text($value));
    $lines = [];
    foreach (explode("\n", $text) as $paragraph) {
        $line = '';
        foreach (preg_split('/\s+/', trim($paragraph)) as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $pdf->GetStringWidth($candidate) > $width - 2.1) {
                $lines[] = $line;
                $line = '';
            }
            if ($line !== '') { $line .= ' ' . $word; continue; }
            foreach (str_split($word) as $character) {
                if ($line !== '' && $pdf->GetStringWidth($line . $character) > $width - 2.1) {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= $character;
            }
        }
        $lines[] = $line;
    }
    return $lines;
}

function app_reporting_export_pdf(array $result): void
{
    require_once dirname(__DIR__, 2) . '/plugins/fpdf/fpdf.php';
    if (!class_exists('AppuReportingPdf', false)) {
        class AppuReportingPdf extends FPDF
        {
            public string $reportTitle = 'APPU Reporte';
            public string $generatedAt = '';

            public function Header(): void
            {
                $this->SetFont('Arial', 'B', 12);
                $this->Cell(0, 8, app_reporting_pdf_text($this->reportTitle), 0, 1, 'L');
                $this->SetFont('Arial', '', 7);
                $this->Cell(0, 5, app_reporting_pdf_text('Generado: ' . $this->generatedAt), 0, 1, 'L');
                $this->Ln(2);
            }

            public function Footer(): void
            {
                $this->SetY(-12);
                $this->SetFont('Arial', 'I', 8);
                $this->Cell(0, 8, app_reporting_pdf_text('Página ' . $this->PageNo()), 0, 0, 'C');
            }
        }
    }
    $pdf = new AppuReportingPdf('L', 'mm', 'A4');
    $manager=$result['meta']['report_code']==='R36';
    $pdf->reportTitle = $manager?'APPU   /   Informe gerencial     '.$result['meta']['filters']['date_from'].'   -   '.$result['meta']['filters']['date_to']:$result['meta']['report_code'] . ' · ' . $result['meta']['source'];
    $pdf->generatedAt = (string) $result['meta']['generated_at'];
    $pdf->SetMargins(8, 10, 8);
    $pdf->SetAutoPageBreak(true, 14);
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 8);
    $metaLines = [
        'Definición: ' . $result['meta']['definition'],
        'Corte: ' . $result['meta']['data_as_of'] . ' · Zona: ' . $result['meta']['timezone'],
        'Cobertura: ' . $result['meta']['state'] . ' · Filtros: ' . json_encode($result['meta']['filters'], JSON_UNESCAPED_UNICODE),
    ];
    if ($manager) {
        $metaLines=[$metaLines[1]];
        // R36 already contains its indicators in the table with source and coverage.
        $result['kpis']=[];
        $result['charts']=[];
    }
    foreach (array_merge($metaLines, $result['warnings']) as $line) {
        $pdf->MultiCell(0, 4, app_reporting_pdf_text($line));
    }
    foreach ($result['kpis'] as $kpi) {
        $detail = isset($kpi['numerator'], $kpi['denominator'])
            ? ' · ' . $kpi['numerator'] . ' de ' . $kpi['denominator']
            : ' · N=' . ($kpi['sample_size'] ?? 'N/D');
        $pdf->Cell(0, 5, app_reporting_pdf_text($kpi['label'] . ': ' . ($kpi['value'] ?? 'N/D') . ' ' . $kpi['unit'] . $detail), 0, 1);
    }
    foreach ($result['charts'] as $chart) {
        $pdf->Ln(1);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell(0, 5, app_reporting_pdf_text($chart['title'] . ' (' . $chart['unit'] . ')'), 0, 1);
        $pdf->SetFont('Arial', '', 7);
        if ($chart['kind'] === 'stacked') {
            foreach ($chart['series'] as $period) {
                foreach ($period['segments'] as $segment) {
                    $pdf->MultiCell(0, 4, app_reporting_pdf_text($period['label'] . ' · ' . $segment['label'] . ': '
                        . $segment['value'] . ' ' . $chart['unit']));
                }
            }
        } else {
            foreach ($chart['series'] as $point) {
                $sample = isset($point['numerator'], $point['evaluated_rows'])
                    ? ' · ' . $point['numerator'] . ' de ' . $point['evaluated_rows']
                    : '';
                $pdf->MultiCell(0, 4, app_reporting_pdf_text($point['label'] . ': ' . ($point['value'] ?? 'N/D')
                    . ' ' . $chart['unit'] . $sample));
            }
        }
    }
    $pdf->Ln(2);
    $pageWidth = $pdf->GetPageWidth() - 16;
    // Repeat the first column as a row identifier in each band of a wide report.
    $allColumns = $result['columns'];
    $bands = !$manager && count($allColumns) > 5
        ? array_map(static fn(array $rest) => array_merge([$allColumns[0]], $rest), array_chunk(array_slice($allColumns, 1), 4))
        : [$allColumns];
    foreach ($bands as $bandIndex => $columns) {
        if (!$columns) continue;
        if ($bandIndex > 0) $pdf->AddPage();
        $columnWidth = $pageWidth / count($columns);
        $draw = null;
        $draw = static function (array $values, bool $header) use ($pdf, $columns, $columnWidth, &$draw): void {
            $pdf->SetFont('Arial', $header ? 'B' : '', 7);
            $cells = [];
            foreach ($columns as $index => $column) {
                $cells[] = app_reporting_pdf_lines($pdf, $values[$index], $columnWidth);
            }
            $remaining = max(array_map('count', $cells));
            $offset = 0;
            $available = (int) floor(($pdf->GetPageHeight() - 15 - $pdf->GetY()) / 4);
            // Keep ordinary rows together; only exceptionally tall rows span pages.
            if (!$header && $remaining > $available && $remaining <= 35) {
                $pdf->AddPage();
                $draw(array_column($columns, 'label'), true);
                $pdf->SetFont('Arial', '', 7);
            }
            while ($remaining > 0) {
                $available = (int) floor(($pdf->GetPageHeight() - 15 - $pdf->GetY()) / 4);
                if ($available < 1) {
                    $pdf->AddPage();
                    if (!$header) {
                        $draw(array_column($columns, 'label'), true);
                        $pdf->SetFont('Arial', '', 7);
                    }
                    $available = (int) floor(($pdf->GetPageHeight() - 15 - $pdf->GetY()) / 4);
                }
                $take = min($remaining, $available);
                $height = $take * 4;
                $x = $pdf->GetX(); $y = $pdf->GetY();
                foreach ($cells as $index => $lines) {
                    $pdf->Rect($x + $index * $columnWidth, $y, $columnWidth, $height);
                    $pdf->SetXY($x + $index * $columnWidth, $y);
                    $pdf->MultiCell($columnWidth, 4, implode("\n", array_slice($lines, $offset, $take)), 0,
                        !$header && !empty($columns[$index]['numeric']) ? 'R' : 'L');
                }
                $pdf->SetXY($x, $y + $height);
                $offset += $take; $remaining -= $take;
            }
        };
        $draw(array_column($columns, 'label'), true);
        foreach ($result['rows'] as $row) {
            $values = array_map(static fn(array $column) => $row[$column['key']] ?? 'N/D', $columns);
            $draw($values, false);
        }
    }
    $document = $pdf->Output('S');
    if (!str_starts_with($document, '%PDF-') || !str_contains($document, '%%EOF')) {
        throw new RuntimeException('No se pudo completar el documento PDF.');
    }
    echo $document;
}
