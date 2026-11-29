<?php

require_once dirname(__DIR__, 2) . '/global/reporting/catalog.php';

$catalog = array_filter(app_reporting_catalog(), 'app_reporting_can_view');
$selected = $_GET['report'] ?? '';
$report = is_string($selected) ? ($catalog[$selected] ?? null) : null;
if ($selected !== '' && !$report) {
    http_response_code(is_string($selected) && isset(app_reporting_catalog()[$selected]) ? 403 : 404);
}
$base = $functions->direct_sistema();
?>

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <h1 class="h4"><?= e($report['title'] ?? 'Catálogo de reportes') ?></h1>
            <?php if ($report): ?>
                <p class="text-muted mb-0"><?= e($report['purpose']) ?></p>
            <?php endif; ?>
        </div>
    </div>
    <section class="content">
        <div class="container-fluid">
            <?php if (!$report): ?>
                <?php if ($selected !== ''): ?>
                    <p role="status" class="alert alert-warning">El reporte solicitado no está disponible para tu perfil.</p>
                <?php endif; ?>
                <?php if ($catalog === []): ?>
                    <p role="status" class="text-muted">Tu perfil no tiene reportes de análisis disponibles.</p>
                <?php endif; ?>
                <ul class="list-group">
                    <?php foreach ($catalog as $code => $entry): ?>
                        <li class="list-group-item">
                            <a href="<?= e($base . '/views/reportes/analisis?report=' . $code) ?>"><?= e($entry['title']) ?></a>
                            <span class="text-muted d-block"><?= e($entry['purpose']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div id="appu-report" data-report="<?= e($selected) ?>" data-base="<?= e($base) ?>">
                    <a href="<?= e($base . '/views/reportes/analisis') ?>" class="d-inline-block mb-2">Catálogo de reportes</a>
                    <section class="card">
                        <div class="card-body">
                            <form id="appu-report-filters" class="form-row align-items-end">
                                <?php foreach ($report['filters'] as $name => $filter): ?>
                                    <?php if (!isset($filter['label']) || (isset($filter['permission']) && !app_can($filter['permission']))) continue; ?>
                                    <div class="col-md form-group mb-2">
                                        <label for="<?= e('appu-report-' . $name . '-filter') ?>"><?= e($filter['label']) ?></label>
                                        <?php if ($filter['type'] === 'text'): ?>
                                            <input id="<?= e('appu-report-' . $name . '-filter') ?>" name="<?= e($name) ?>"
                                                   type="search" maxlength="100" class="form-control">
                                        <?php elseif ($filter['type'] === 'date'): ?>
                                            <input id="<?= e('appu-report-' . $name . '-filter') ?>" name="<?= e($name) ?>"
                                                   type="date" value="<?= e(app_reporting_default_date($filter['offset'])) ?>" class="form-control">
                                        <?php elseif ($filter['type'] === 'id'): ?>
                                            <input id="<?= e('appu-report-' . $name . '-filter') ?>" name="<?= e($name) ?>"
                                                   type="number" min="1" max="2147483647" class="form-control">
                                        <?php else: ?>
                                            <select id="<?= e('appu-report-' . $name . '-filter') ?>" name="<?= e($name) ?>" class="form-control">
                                                <option value=""><?= e($filter['empty']) ?></option>
                                                <?php if ($filter['type'] === 'warehouse'): ?>
                                                    <?php foreach ($pdo->query('SELECT id, code, name FROM tbl_warehouse ORDER BY name, id') as $warehouse): ?>
                                                        <option value="<?= e($warehouse['id']) ?>"><?= e($warehouse['code'] . ' - ' . $warehouse['name']) ?></option>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <?php foreach ($filter['options'] as $value => $label): ?>
                                                        <?php if (isset($filter['option_permissions'][$value]) && !app_can($filter['option_permissions'][$value])) continue; ?>
                                                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </select>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                <div class="col-md-auto form-group mb-2">
                                    <label for="appu-report-sort">Ordenar por</label>
                                    <select id="appu-report-sort" name="sort" class="form-control">
                                        <?php foreach ($report['sorts'] as $value => $label): ?>
                                            <option value="<?= e($value) ?>"><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-auto form-group mb-2">
                                    <button type="submit" class="btn btn-primary">Consultar</button>
                                    <button type="reset" class="btn btn-light">Limpiar</button>
                                </div>
                            </form>
                        </div>
                    </section>
                    <p class="text-muted mb-2" id="appu-report-source"><?= e($report['source']) ?></p>
                    <div id="appu-report-status" role="status" aria-live="polite"></div>
                    <div id="appu-report-results" hidden>
                        <div id="appu-report-kpis" class="row"></div>
                        <section id="appu-report-chart" class="card" hidden></section>
                        <section id="appu-report-rule-summary" class="card" hidden></section>
                        <section class="card" aria-labelledby="appu-report-table-title">
                            <header class="card-header d-flex align-items-center justify-content-between">
                                <h2 class="h6 mb-0" id="appu-report-table-title"><?= e($report['table_title']) ?></h2>
                                <?php if (app_can('reports.export')): ?>
                                    <a class="btn btn-sm btn-outline-primary ml-auto" id="appu-report-export" hidden>Exportar CSV</a>
                                <?php endif; ?>
                            </header>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm mb-0">
                                    <thead></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                            <footer class="card-footer d-flex flex-wrap align-items-center">
                                <button type="button" class="btn btn-sm btn-light mr-2" id="appu-report-previous">Anterior</button>
                                <span id="appu-report-position" class="mr-2" aria-live="polite"></span>
                                <button type="button" class="btn btn-sm btn-light" id="appu-report-next">Siguiente</button>
                            </footer>
                        </section>
                        <details class="mb-3">
                            <summary>Definición y cobertura</summary>
                            <p class="mt-2 mb-1"><?= e($report['definition']) ?></p>
                            <ul id="appu-report-warnings" class="mb-0"></ul>
                        </details>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
