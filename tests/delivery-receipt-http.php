<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/qa-http-client.php';
require_once __DIR__.'/../global/delivery-receipt.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
if (($argv[1]??'')==='worker') {
    try {
        $pdo->beginTransaction();$pdo->query('SELECT COUNT(*) FROM tbl_delivery_receipt_confirmation')->fetchColumn();
        echo "READY\n";fflush(STDOUT);
        app_delivery_receipt_create($pdo,['guide_id'=>(int)$argv[2],'received_date'=>date('Y-m-d'),
            'lines'=>[['guide_line_id'=>(int)$argv[3],'quantity'=>$argv[4]]]],(int)$argv[5]);
        if (($argv[6]??'')==='hold') { echo "RECORDED\n";fflush(STDOUT);stream_set_timeout(STDIN,15);if(trim((string)fgets(STDIN))!=='commit')throw new RuntimeException('Falta señal de commit.'); }
        $pdo->commit();echo "COMMITTED\n";exit(0);
    } catch (DomainException $e) { if($pdo->inTransaction())$pdo->rollBack();echo 'REJECTED '.$e->getMessage()."\n";exit(0); }
    catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'ERROR '.$e->getMessage()."\n");exit(2); }
}
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8765',DB);
function receiptHttpAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function receiptWorker(int $guide,int $line,string $qty,int $actor,string $hold=''):array {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'worker',(string)$guide,(string)$line,$qty,(string)$actor,$hold],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('No inició proceso de concurrencia.');
    stream_set_timeout($pipes[1],20);stream_set_timeout($pipes[2],5);return ['handle'=>$process,'pipes'=>$pipes];
}
$key='QARH'.bin2hex(random_bytes(8));$order=$orderLine=$guide=$guideLine=$product=0;$failed=false;$workers=[];
try {
    $user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
    $customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
    $warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
    if (!$user || !$customer || !$warehouse) throw new RuntimeException('Faltan maestros QA.');
    $today=date('Y-m-d');$pdo->beginTransaction();
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','Recepción HTTP QA','',0,1,'NIU',1)")->execute([$key]);$product=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,issue_date,delivery_date,user_id) VALUES(?,'Confirmada',?,?,?,?,?)")->execute([$key,$customer,$warehouse,$today,$today,$user]);$order=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_sales_order_detail(sales_order_id,item_id,item_code,item_name,item_quantity,item_unit_price,item_total) VALUES(?,?,?,?,10,1,10)')->execute([$order,$product,$key,'Recepción HTTP QA']);$orderLine=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_remission_guide(number,status,source_type,source_id,warehouse_id,issue_date,transfer_date,created_by,inventory_posted) VALUES(?,'Entregada','sales_order',?,?,?,?,?,1)")->execute([$key,$order,$warehouse,$today,$today,$user]);$guide=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_remission_guide_detail(remission_guide_id,source_detail_id,product_id,quantity) VALUES(?,?,?,10)')->execute([$guide,$orderLine,$product]);$guideLine=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tbl_document_line_application(source_type,source_id,source_line_id,target_type,target_id,target_line_id,stage,quantity,status,created_by) VALUES('sales_order',?,?,'remission_guide',?,?,'FULFILLMENT',10,'ACTIVE',?)")->execute([$order,$orderLine,$guide,$guideLine,$user]);
    $pdo->prepare("INSERT INTO tbl_warehouse_movement(type,product_id,warehouse_id,quantity,inventory_value_delta,observation,source_type,source_id,document_line_id,user_id) VALUES(3,?,?,-10,0,'QA','remission_guide',?,?,?)")->execute([$product,$warehouse,$guide,$guideLine,$user]);$pdo->commit();
    $path='/modules/logistica/recepciones-cliente.php';
    [$status,$snapshot]=$http->request($path.'?guide_id='.$guide);
    receiptHttpAssert($status===200 && (float)$snapshot['lines'][0]['received_qty']===0.0,'No se consultó la guía.');
    $hostile='<img src=x onerror=alert(1)>';
    $input=['action'=>'create','request_key'=>$key.'-create','guide_id'=>$guide,'received_date'=>$today,'lines'=>json_encode([['guide_line_id'=>$guideLine,'quantity'=>'4']]),'note'=>$hostile];
    [$status,$created,,$headers]=$http->request($path,$input);receiptHttpAssert($status===200 && ($created['confirmation_id']??0)>0,'No se registró la recepción: '.json_encode($created));
    $headers=strtolower(implode("\n",$headers));
    receiptHttpAssert(str_contains($headers,'content-type: application/json') && str_contains($headers,'x-content-type-options: nosniff'),'La API no protege el tipo JSON.');
    [$status,$snapshot]=$http->request($path.'?guide_id='.$guide);
    receiptHttpAssert($status===200 && $snapshot['confirmations'][0]['note']===$hostile,'La API no preservó el texto hostil como dato JSON.');
    [$status,$replay]=$http->request($path,$input);receiptHttpAssert($status===200 && $replay===$created,'El reintento duplicó la recepción.');
    $changed=$input;$changed['note']='Otro contenido';[$status]=$http->request($path,$changed);receiptHttpAssert($status===409,'Una clave aceptó datos distintos.');
    $over=$input;$over['request_key']=$key.'-over';$over['lines']=json_encode([['guide_line_id'=>$guideLine,'quantity'=>'7']]);
    [$status]=$http->request($path,$over);receiptHttpAssert($status===409,'No se rechazó el exceso recibido.');
    $cancel=['action'=>'cancel','request_key'=>$key.'-cancel','confirmation_id'=>$created['confirmation_id'],'reason'=>'Corrección QA'];
    [$status,$cancelled]=$http->request($path,$cancel);receiptHttpAssert($status===200,'No se anuló la confirmación.');
    [$status,$replay]=$http->request($path,$cancel);receiptHttpAssert($status===200 && $replay===$cancelled,'El reintento de anulación no fue idempotente.');
    [$status,$snapshot]=$http->request($path.'?guide_id='.$guide);
    receiptHttpAssert($status===200 && (float)$snapshot['lines'][0]['received_qty']===0.0 && $snapshot['confirmations'][0]['status']==='CANCELLED','No se conservó la anulación y el saldo.');
    $workers[]=receiptWorker($guide,$guideLine,'6',$user,'hold');$first=$workers[0];
    receiptHttpAssert(trim((string)fgets($first['pipes'][1]))==='READY' && trim((string)fgets($first['pipes'][1]))==='RECORDED','No se bloqueó la primera recepción.');
    $workers[]=receiptWorker($guide,$guideLine,'5',$user);$second=$workers[1];
    receiptHttpAssert(trim((string)fgets($second['pipes'][1]))==='READY','No se inició la segunda recepción concurrente.');
    fwrite($first['pipes'][0],"commit\n");fflush($first['pipes'][0]);
    receiptHttpAssert(trim((string)fgets($first['pipes'][1]))==='COMMITTED','La primera recepción no confirmó.');
    $outcome=trim((string)fgets($second['pipes'][1]));
    receiptHttpAssert(str_starts_with($outcome,'REJECTED') && str_contains($outcome,'supera el saldo'),'Se aceptó una recepción concurrente con saldo obsoleto: '.$outcome);
    foreach($workers as &$worker){foreach($worker['pipes'] as $pipe)fclose($pipe);$code=proc_close($worker['handle']);$worker['handle']=null;receiptHttpAssert($code===0,'Falló un proceso de concurrencia.');}unset($worker);
    $q=$pdo->prepare("SELECT COUNT(*) FROM tbl_warehouse_movement WHERE source_type='remission_guide' AND source_id=?");$q->execute([$guide]);
    receiptHttpAssert((int)$q->fetchColumn()===1,'La recepción alteró inventario.');
    echo "PASS HTTP receipt capture, retries, overreceipt, audited cancellation and concurrent stale snapshot\n";
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'FAIL receipt HTTP: '.$e->getMessage().PHP_EOL);$failed=true; }
finally {
    foreach($workers as $worker)if(is_resource($worker['handle'])){proc_terminate($worker['handle']);foreach($worker['pipes'] as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($worker['handle']);}
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM tbl_document_request WHERE request_key LIKE ?")->execute([$key.'%']);
    if ($guide) {
        $pdo->prepare('DELETE l FROM tbl_delivery_receipt_confirmation_line l JOIN tbl_delivery_receipt_confirmation h ON h.id=l.confirmation_id WHERE h.guide_id=?')->execute([$guide]);
        $pdo->prepare('DELETE FROM tbl_delivery_receipt_confirmation WHERE guide_id=?')->execute([$guide]);
        $pdo->prepare("DELETE FROM tbl_document_line_application WHERE target_type='remission_guide' AND target_id=?")->execute([$guide]);
        $pdo->prepare("DELETE FROM tbl_warehouse_movement WHERE source_type='remission_guide' AND source_id=?")->execute([$guide]);
        $pdo->prepare('DELETE FROM tbl_remission_guide_detail WHERE remission_guide_id=?')->execute([$guide]);
        $pdo->prepare('DELETE FROM tbl_remission_guide WHERE id=?')->execute([$guide]);
    }
    if ($order) { $pdo->prepare('DELETE FROM tbl_sales_order_detail WHERE sales_order_id=?')->execute([$order]);$pdo->prepare('DELETE FROM tbl_sales_order WHERE id=?')->execute([$order]); }
    if ($product) $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
    $pdo->commit();
}
if ($failed) exit(1);
