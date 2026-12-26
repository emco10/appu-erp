<?php
require '../../global/connection.php';
require_once '../../global/validation.php';
require_once '../../global/currency.php';

$tipoDoc = $_POST['TIPO_DOC'] ?? '';
$defaultLoad = (int) ($_POST['defaultLoad'] ?? 0);
$FACT_NRO = trim($_POST['fact_nroo'] ?? '');
$FACT_CLIENT = trim($_POST['fact_client'] ?? '');
$docStatus = $_POST['fact_estado'] ?? '';
//$docVendedor = $_POST["fact_vendedor"];

$FACT_FINI = "";
$FACT_FFIN = "";

if (!empty($_POST['fact_fini'])) {
    $FACT_FINI = $_POST['fact_fini'];
}
if (!empty($_POST['fact_ffin'])) {
    $FACT_FFIN = $_POST['fact_ffin'];
}

$conditions = [];
$params = [];

if (($FACT_FINI !== '' && !app_valid_date($FACT_FINI)) || ($FACT_FFIN !== '' && !app_valid_date($FACT_FFIN)) || ($FACT_FINI !== '' && $FACT_FFIN !== '' && $FACT_FINI > $FACT_FFIN)) {
    http_response_code(422);
    echo json_encode(['message' => 'Revisa el rango de fechas de emisión.']);
    exit;
}

if ($FACT_NRO !== '') {
    $conditions[] = "(ti.series LIKE :document_series OR ti.number LIKE :document_number OR CONCAT(ti.series, '-', ti.number) LIKE :document_full)";
    $params['document_series'] = '%' . $FACT_NRO . '%';
    $params['document_number'] = '%' . $FACT_NRO . '%';
    $params['document_full'] = '%' . $FACT_NRO . '%';
}

if ($FACT_CLIENT !== '') {
    $conditions[] = 'ti.name LIKE :customer';
    $params['customer'] = '%' . $FACT_CLIENT . '%';
}

if ($FACT_FINI !== '') {
    $conditions[] = 'ti.date >= :date_from';
    $params['date_from'] = $FACT_FINI;
}
if ($FACT_FFIN !== '') {
    $conditions[] = 'ti.date <= :date_to';
    $params['date_to'] = $FACT_FFIN;
}

if ($docStatus !== '') {
    $validatedStatus = filter_var($docStatus, FILTER_VALIDATE_INT);
    if (!in_array($validatedStatus, [1,2,3,4], true)) {
        http_response_code(422);
        echo json_encode([]);
        exit;
    }
    $conditions[] = 'ti.status = :status';
    $params['status'] = $validatedStatus;
}

$COND_COMP = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

$table = "";

if ($tipoDoc == "INVOICE"){
    $table = "tbl_invoice";
}else if($tipoDoc == "RECEIPT"){
    $table = "tbl_receipt";
}else if($tipoDoc == "CREDIT_NOTE"){
    $table = "tbl_credit_note";
}else{
    echo false;
    return;
}

$limitString = "";

if ($defaultLoad == 1){
    $limitString = "LIMIT 50";
}

$fiscalAvailable = $tipoDoc === 'CREDIT_NOTE' && (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sunat_document'")->fetchColumn() === 1;
$fiscalSelect = $fiscalAvailable ? ", (SELECT COUNT(*) FROM tbl_sunat_document sd WHERE sd.source_type='credit-note' AND sd.source_id=ti.id) AS FISCAL_COUNT, (SELECT MIN(sd.status) FROM tbl_sunat_document sd WHERE sd.source_type='credit-note' AND sd.source_id=ti.id) AS FISCAL_STATUS" : '';
$sqlStatement = $pdo->prepare("SELECT ti.id AS DOC_ID, ti.series AS DOC_SERIES, ti.number AS DOC_NUMBER, ti.status AS DOC_STATUS_ID, ti.customer_id AS CUSTOMER_ID, ti.name AS CUSTOMER_NAME, ti.date AS DOC_DATE, ti.currency AS DOC_CURRENCY, ti.total_net AS DOC_TOTAL_NET, ti.seller_id AS SELLER_ID, (SELECT CONCAT(e.last_name_1, ' ', e.last_name_2, ', ', e.name) FROM tbl_user u JOIN tbl_employee e ON u.employee_id = e.id WHERE u.id = ti.seller_id) AS SELLER_NAME" . $fiscalSelect . " FROM " . $table . " ti " . $COND_COMP . " ORDER BY ti.id DESC " . $limitString);

$sqlStatement->execute($params);

$rowsNumber = $sqlStatement->rowCount();
$json_data = array();

if ($rowsNumber > 0) {
    foreach ($sqlStatement as $ROW) {

        $DOC = ['STATUS' => 'Sin estado', 'CURRENCY' => app_currency_code((string)$ROW['DOC_CURRENCY'])];
        $DOC['ID'] = $ROW["DOC_ID"];
        $DOC['SERIES_NUMBER'] = $ROW["DOC_SERIES"] . "-" . $ROW["DOC_NUMBER"];
        $DOC['DATE'] = date("d/m/Y", strtotime($ROW["DOC_DATE"]));
        $DOC['CUSTOMER'] = $ROW["CUSTOMER_NAME"];
        $DOC['TOTAL_NET'] = number_format($ROW["DOC_TOTAL_NET"], 2, '.','');

        $STATUS_ID = $ROW["DOC_STATUS_ID"];
        $DOC['STATUS_ID'] = (int) $STATUS_ID;
        
        if ($STATUS_ID == 1){
            $DOC['STATUS'] = "Vigente";
        }elseif($STATUS_ID == 2){
            $DOC['STATUS'] = "Anulado";
        }elseif($STATUS_ID == 3){
            $DOC['STATUS'] = "Pendiente de Pago";
        }elseif($STATUS_ID == 4){
            $DOC['STATUS'] = "Cancelado";
        }

        $DOC['SELLER_NAME'] = $ROW["SELLER_NAME"];
        if ($tipoDoc === 'CREDIT_NOTE') {
            $state = !$fiscalAvailable ? 'unavailable' : ((int)$ROW['FISCAL_COUNT']===0 ? 'missing' : ((int)$ROW['FISCAL_COUNT']!==1 ? 'multiple' : (string)$ROW['FISCAL_STATUS']));
            $labels = ['accepted'=>'Aceptado','observed'=>'Aceptado con observaciones','rejected'=>'Rechazado','voided'=>'Anulado',
                'draft'=>'Borrador','queued'=>'En cola','processing'=>'En proceso','technical_error'=>'Error técnico',
                'missing'=>'Sin registro','multiple'=>'Múltiples registros','unavailable'=>'No disponible'];
            if (!isset($labels[$state])) $state='unavailable';
            $DOC['SUNAT_STATE']=$state;$DOC['SUNAT_LABEL']=$labels[$state];
        }
        
        /*
        $DOC['SELLER_ID'] = $ROW["SELLERID"];
        $DOC['CUSTOMER_ID'] = $ROW["CUSTOMER_ID"];
        */

        array_push($json_data, $DOC);
    }
}

echo json_encode($json_data);
