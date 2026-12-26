<?php
require '../../global/connection.php';
require_once '../../global/validation.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
app_require_permission('sales.view');
$conditions = [];
$params = [];
$quotationNumber = trim($_POST['cotiz_nroo'] ?? '');
$customer = trim($_POST['cotiz_client'] ?? '');
$dateFrom = trim($_POST['cotiz_fini'] ?? '');
$dateTo = trim($_POST['cotiz_ffin'] ?? '');

if ($quotationNumber !== '') {
    $conditions[] = 'tc.number LIKE :quotation_number';
    $params['quotation_number'] = '%' . $quotationNumber . '%';
}
if ($customer !== '') {
    $conditions[] = 'tc.name LIKE :customer';
    $params['customer'] = '%' . $customer . '%';
}
$status = $_POST['cotiz_estado'] ?? '';
if (!in_array($status, ['', '1', '2'], true) ||
    ($dateFrom !== '' && !app_valid_date($dateFrom)) || ($dateTo !== '' && !app_valid_date($dateTo)) ||
    ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo)) {
    http_response_code(422);
    echo json_encode(['message'=>'Revisa el estado y las fechas de emisión.']);
    exit;
}
if ($status !== '') {
    $conditions[] = 'tc.status = :status';
    $params['status'] = (int)$status;
}
if ($dateFrom !== '') {
    $conditions[] = 'tc.date >= :date_from';
    $params['date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $conditions[] = 'tc.date <= :date_to';
    $params['date_to'] = $dateTo;
}

$COND_COMP = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

$sqlStatement = $pdo->prepare("SELECT tc.id AS IDCOTIZ, tc.number AS NUMCOTIZ, tc.status AS ESTCOTIZ, tc.customer_id AS CLIID, tc.ruc AS CLIRUC, tc.name AS CLINOM, tc.address AS CLIADD, tc.reference AS CLIREF, tc.payment_days AS PAYDAYS, tc.delivery_date AS DELDATE, tc.currency AS CURRENCY, tc.discount_rate AS DESCRATE, tc.discount_value AS DESCVAL, tc.total_sub AS TOTSUB, tc.total_tax AS TOTTAX, tc.total_net AS TOTNETO, tc.seller_id AS SELLERID, tc.date AS FECHA,
    (EXISTS (SELECT 1 FROM tbl_sales_order o WHERE o.quotation_id=tc.id AND o.status<>'Anulada')
     OR EXISTS (SELECT 1 FROM tbl_document_flow f JOIN tbl_sales_order o ON o.id=f.target_id
        WHERE f.source_type='quotation' AND f.source_id=tc.id AND f.target_type='sales_order' AND o.status<>'Anulada')
     OR EXISTS (SELECT 1 FROM tbl_invoice i WHERE i.quotation_id=tc.id AND i.status NOT IN(2,4))
     OR EXISTS (SELECT 1 FROM tbl_receipt r WHERE r.quotation_id=tc.id AND r.status NOT IN(2,4))) AS LINKED
    FROM tbl_quotation tc $COND_COMP ORDER BY tc.id DESC");
$sqlStatement->execute($params);
$rowsNumber = $sqlStatement->rowCount();
$json_data = array();
if ($rowsNumber > 0) {
    foreach ($sqlStatement as $ROW) {
        $ROWDATA['CLIENTRUC'] = $ROW["CLIRUC"];
        $ROWDATA['LINKED'] = (bool)$ROW['LINKED'];
        $ROWDATA['CODIGOID'] = $ROW["IDCOTIZ"];
        $ROWDATA['CODIGO'] = $ROW["NUMCOTIZ"];
        $ROWDATA['ESTADO'] = $ROW["ESTCOTIZ"];
        $ROWDATA['ESTADO_VAL'] = $ROW["ESTCOTIZ"] == 1 ? "Vigente" : "Anulado";
        $ROWDATA['CLIENTNAME'] = $ROW["CLINOM"];
        $ROWDATA['CLIENTADDR'] = $ROW["CLIADD"];
        $ROWDATA['CLIENTREFER'] = $ROW["CLIREF"];
        $ROWDATA['PAY_DAYS'] = $ROW["PAYDAYS"];
        $ROWDATA['DELIV_DATE'] = date("d/m/Y", strtotime($ROW["DELDATE"]));
        $ROWDATA['CURRENCY'] = $ROW["CURRENCY"];
        $ROWDATA['DESC_RATE'] = $ROW["DESCRATE"];
        $ROWDATA['DESC_VAL'] = $ROW["DESCVAL"];
        $ROWDATA['TOTAL_SUB'] = $ROW["TOTSUB"];
        $ROWDATA['TOTAL_TAX'] = $ROW["TOTTAX"];
        $ROWDATA['TOTAL_NET'] = $ROW["TOTNETO"];
        $ROWDATA['USER_ID'] = $ROW["SELLERID"];
        $ROWDATA['FECREG'] = date("d/m/Y", strtotime($ROW["FECHA"]));
        array_push($json_data, $ROWDATA);
    }
}
echo json_encode($json_data);
