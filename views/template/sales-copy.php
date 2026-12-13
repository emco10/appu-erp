<?php if (!app_can('sales.view')) return; ?>
<dialog id="sales-copy-dialog" aria-labelledby="sales-copy-title"
        data-endpoint="<?= e($functions->direct_sistema()) ?>/modules/ventas/documento-comercial.php">
    <header class="d-flex align-items-center justify-content-between">
        <h2 id="sales-copy-title" class="h5 mb-0">PDF para el cliente</h2>
        <button type="button" class="btn btn-sm btn-light" id="sales-copy-close" aria-label="Cerrar">Cerrar</button>
    </header>
    <p id="sales-copy-status" role="status" class="my-2"></p>
    <div class="sales-copy-actions" hidden>
        <a class="btn btn-sm btn-outline-primary" id="sales-copy-open" target="_blank" rel="noopener">Abrir PDF</a>
        <a class="btn btn-sm btn-primary" id="sales-copy-download">Descargar PDF</a>
        <button class="btn btn-sm btn-primary" type="button" id="sales-copy-share" hidden>Compartir archivo</button>
    </div>
    <iframe title="Vista previa del documento comercial" hidden></iframe>
</dialog>
<script defer src="<?= e($functions->direct_sistema()) ?>/js/sales-copy.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,2).'/js/sales-copy.js'),0,12) ?>"></script>
