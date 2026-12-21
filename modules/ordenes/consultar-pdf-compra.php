<?php
require_once __DIR__.'/../../global/connection.php';
require_once __DIR__.'/../../global/commercial-document-response.php';

app_require_permission('purchases.view');
app_send_commercial_pdf($pdo,'purchase_order',['purchase_order']);
