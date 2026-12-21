<?php
require_once __DIR__.'/sales-copy.php';
require_once __DIR__.'/sales-copy-pdf.php';

function app_send_commercial_pdf(PDO $pdo, mixed $type, array $allowed): never
{
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    if ($_SERVER['REQUEST_METHOD']!=='GET') {
        header('Allow: GET');
        http_response_code(405);
        exit;
    }
    try {
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !is_string($type) || !in_array($type,$allowed,true)) throw new InvalidArgumentException();
        $copy=app_commercial_copy($pdo,$type,$id);
        $bytes=(new AppSalesCopyPdf($copy))->render($copy['lines']);
        if (!str_starts_with($bytes,'%PDF-') || !str_ends_with(rtrim($bytes),'%%EOF')) {
            throw new UnexpectedValueException('Salida PDF incompleta');
        }
        $mode=($_GET['download']??'')==='1'?'attachment':'inline';
        header('Content-Type: application/pdf');
        header('Content-Disposition: '.$mode.'; filename="'.$copy['filename'].'"');
        header('Content-Length: '.strlen($bytes));
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");
        file_put_contents('php://output',$bytes);
        exit;
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        $message='Selecciona un documento válido.';
    } catch (OutOfBoundsException $e) {
        http_response_code(404);
        $message='No se encontró el documento guardado.';
    } catch (DomainException $e) {
        http_response_code(409);
        $message=$e->getMessage();
    } catch (Throwable $e) {
        http_response_code(500);
        error_log('Error al preparar el documento comercial '.get_class($e));
        $message='No se pudo preparar el PDF. Vuelve a consultar el documento.';
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}
