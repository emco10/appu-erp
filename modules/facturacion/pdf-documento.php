<?php
require_once __DIR__.'/../../global/connection.php';
require_once __DIR__.'/../../global/electronic-document-pdf.php';
header('Cache-Control: private, no-store');
header('Vary: Sec-Fetch-Dest, Accept');
try {
    $type=is_string($_GET['type']??null)?trim($_GET['type']):'';
    $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Selecciona un documento válido.');
    $d=appu_load_electronic_document($pdo,$type,$id);
    $number=preg_replace('/[^A-Z0-9-]/i','',$d['document']['series'].'-'.$d['document']['number']);
    // A PDF has no HTML head. Keep the raw response for embeds, downloads and API clients.
    $navigation=($_SERVER['HTTP_SEC_FETCH_DEST']??'document')==='document'
        && str_contains($_SERVER['HTTP_ACCEPT']??'','text/html');
    if ($navigation && in_array($type,['invoice','receipt'],true) && !isset($_GET['raw'])) {
        $title=$d['label'].' '.$number.' · APPU';
        $source='pdf-documento.php?'.http_build_query(['type'=>$type,'id'=>$id,'raw'=>1]);
        header('Content-Type: text/html; charset=utf-8');
        require __DIR__.'/../../views/template/electronic-pdf-viewer.php';
        exit;
    }
    $pdf=new AppuElectronicDocumentPdf($d['company'],$d['document'],$d['label'],realpath(__DIR__.'/../../img/appu-logo-oficial.jpg')?:'');
    $pdf->render($d['lines'],$d['taxes'],$d['sunat']);
    $pdf->Output('I',$number.'.pdf');
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException?422:404);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e instanceof InvalidArgumentException?'Selecciona un documento válido.':'No se pudo abrir el comprobante.';
}
