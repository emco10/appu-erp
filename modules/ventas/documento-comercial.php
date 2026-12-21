<?php
require_once __DIR__.'/../../global/connection.php';
require_once __DIR__.'/../../global/commercial-document-response.php';

app_require_permission('sales.view');
app_send_commercial_pdf($pdo,$_GET['type']??null,['quotation','sales_order']);
