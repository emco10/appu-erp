<?php
if (PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';
require __DIR__.'/qa-http-client.php';
if (DB!=='db_appu_qa' || !in_array(SERVER,['localhost','127.0.0.1'],true)) throw new RuntimeException('Solo QA local');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
foreach (['R05','R07','R13','R16','R17','R19','R23','R24','R26','R27','R32','R33','R34','R35','R36'] as $code) {
    $url='/modules/reportes/consulta.php?report='.$code.($code==='R33'?'&metric=KPI-C02&purchase_currency=PEN':'');
    [$status,$result]=$http->request($url);
    if ($status!==200 || ($result['meta']['report_code']??null)!==$code) throw new RuntimeException($code.' JSON '.$status);
    foreach (['csv'=>"\xEF\xBB\xBF",'xlsx'=>'PK','pdf'=>'%PDF-'] as $format=>$prefix) {
        [$status,,$bytes]=$http->request($url.'&format='.$format);
        if ($status!==200 || !str_starts_with($bytes,$prefix)) throw new RuntimeException($code.' '.$format.' '.$status);
        if ($format==='csv' && !str_contains($bytes,$code)) throw new RuntimeException($code.' CSV');
    }
    echo 'PASS '.$code." JSON CSV XLSX PDF\n";
}
