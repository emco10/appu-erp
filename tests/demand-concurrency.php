<?php
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/demand-observation.php';
if (!str_ends_with(DB,'_qa')) throw new RuntimeException('Use una base _qa.');
if (($argv[1] ?? '') === 'worker') {
    try {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->beginTransaction();
        echo "READY\n"; fflush(STDOUT);
        $row=app_record_demand_observation($pdo,[
            'request_key'=>$argv[2], 'product_id'=>$argv[3], 'warehouse_id'=>$argv[4],
            'requested_qty'=>'8', 'disposition'=>'WAIT',
        ],(int)$argv[5]);
        if (($argv[6] ?? '') === 'hold') {
            echo "LOCKED\n"; fflush(STDOUT);
            stream_set_timeout(STDIN,15);
            if (trim((string)fgets(STDIN)) !== 'commit') throw new RuntimeException('No se recibió confirmación.');
        }
        $pdo->commit();
        echo 'ID '.$row['id']."\n";
        exit(0);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fwrite(STDERR,$e->getMessage()."\n");
        exit(1);
    }
}
if (!(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_demand_observation'")->fetchColumn()) {
    echo "SKIP demand concurrency requires QA migration\n";
    exit(0);
}
$key='QA-R11-CONCURRENT-'.bin2hex(random_bytes(6));
$user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
$warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
$workers=[];$product=0;
try {
    $pdo->prepare("INSERT INTO tbl_product(code,brand,name,description,stock_quantity,unit_price,unit_value,active_status) VALUES(?,'QA','QA','',0,0,'UND',1)")->execute([$key]);
    $product=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO tbl_warehouse_stock(warehouse_id,product_id,quantity,reserved_quantity) VALUES(?,?,7,2)')->execute([$warehouse,$product]);
    $start=static function(string $mode) use ($key,$product,$warehouse,$user): array {
        $pipes=[];
        $process=proc_open([PHP_BINARY,__FILE__,'worker',$key,(string)$product,(string)$warehouse,(string)$user,$mode],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('No se inició el proceso.');
        stream_set_timeout($pipes[1],20);
        return ['process'=>$process,'pipes'=>$pipes];
    };
    $workers[]=$start('hold');
    if (trim((string)fgets($workers[0]['pipes'][1]))!=='READY' || trim((string)fgets($workers[0]['pipes'][1]))!=='LOCKED') throw new RuntimeException('Primera transacción no bloqueó.');
    $workers[]=$start('');
    if (trim((string)fgets($workers[1]['pipes'][1]))!=='READY') throw new RuntimeException('Segunda transacción no inició.');
    fwrite($workers[0]['pipes'][0],"commit\n");fflush($workers[0]['pipes'][0]);
    $first=trim((string)fgets($workers[0]['pipes'][1]));
    $second=trim((string)fgets($workers[1]['pipes'][1]));
    if (!preg_match('/^ID [1-9][0-9]*$/D',$first) || $first!==$second) throw new RuntimeException('Los reintentos no devolvieron el mismo registro.');
    $q=$pdo->prepare('SELECT COUNT(*),MAX(shortage_qty) FROM tbl_demand_observation WHERE created_by=? AND request_key=?');
    $q->execute([$user,$key]);$row=$q->fetch(PDO::FETCH_NUM);
    if ((int)$row[0]!==1 || (float)$row[1]!==3.0) throw new RuntimeException('La demanda se duplicó o el faltante es incorrecto.');
    echo "PASS concurrent demand retries use one observation and the same shortage\n";
} finally {
    foreach($workers as $worker) {
        foreach($worker['pipes'] as $pipe) if(is_resource($pipe)) fclose($pipe);
        if(is_resource($worker['process'])) proc_close($worker['process']);
    }
    if($product) {
        $pdo->prepare('DELETE FROM tbl_demand_observation WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_warehouse_stock WHERE product_id=?')->execute([$product]);
        $pdo->prepare('DELETE FROM tbl_product WHERE id=?')->execute([$product]);
    }
}
