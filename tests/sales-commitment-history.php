<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/sales-commitment-history.php';
if (DB!=='db_appu_qa' || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use db_appu_qa local.');
if (!app_sales_commitment_available($pdo)) throw new RuntimeException('Falta migración de compromisos en QA.');
$user=(int)$pdo->query('SELECT id FROM tbl_user ORDER BY id LIMIT 1')->fetchColumn();
$customer=(int)$pdo->query('SELECT client_id FROM tbl_customer ORDER BY client_id LIMIT 1')->fetchColumn();
$warehouse=(int)$pdo->query('SELECT id FROM tbl_warehouse ORDER BY id LIMIT 1')->fetchColumn();
if (!$user || !$customer || !$warehouse) throw new RuntimeException('Faltan maestros QA.');
$id=0;$pdo->beginTransaction();
try {
    $number='QA-COMMIT-'.bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,issue_date,delivery_date,user_id) VALUES(?,'Pendiente',?,?,CURDATE(),'2026-12-01',?)")->execute([$number,$customer,$warehouse,$user]);
    $id=(int)$pdo->lastInsertId();
    // An old order first observed on edit never gains an invented INITIAL event.
    app_record_sales_commitment($pdo,$id,'2026-12-02',$user,'EDIT','2026-12-01');
    app_record_sales_commitment($pdo,$id,'2026-12-02',$user,'EDIT','2026-12-02');
    $q=$pdo->prepare('SELECT event_type,previous_date,promised_date FROM tbl_sales_order_commitment_event WHERE sales_order_id=?');$q->execute([$id]);$events=$q->fetchAll();
    if (count($events)!==1 || $events[0]['event_type']!=='CHANGE' || $events[0]['previous_date']!=='2026-12-01') throw new RuntimeException('La edición histórica inventó o duplicó un compromiso inicial.');
    app_record_sales_commitment($pdo,$id,'2026-12-01',$user,'DIRECT');
    $pdo->exec('SAVEPOINT commitment_duplicate');
    try { app_record_sales_commitment($pdo,$id,'2026-12-01',$user,'DIRECT'); throw new RuntimeException('Se aceptaron dos compromisos iniciales.'); }
    catch (PDOException $expected) { $pdo->exec('ROLLBACK TO SAVEPOINT commitment_duplicate'); }
    $pdo->rollBack();
    $q=$pdo->prepare('SELECT COUNT(*) FROM tbl_sales_order_commitment_event WHERE sales_order_id=?');$q->execute([$id]);
    if ((int)$q->fetchColumn()!==0) throw new RuntimeException('El rollback dejó eventos de compromiso.');
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO tbl_sales_order(number,status,customer_id,warehouse_id,issue_date,delivery_date,user_id) VALUES(?,'Pendiente',?,?,CURDATE(),'2026-12-01',?)")->execute([$number,$customer,$warehouse,$user]);
    $failedOrder=(int)$pdo->lastInsertId();$failed=false;
    try { app_record_sales_commitment($pdo,$failedOrder,'2026-12-01',2147483647,'DIRECT'); }
    catch (PDOException $expected) { $failed=true;$pdo->rollBack(); }
    if (!$failed) throw new RuntimeException('No se detectó fallo al registrar el usuario inexistente.');
    $q=$pdo->prepare('SELECT COUNT(*) FROM tbl_sales_order WHERE id=?');$q->execute([$failedOrder]);
    if ((int)$q->fetchColumn()!==0) throw new RuntimeException('El fallo del evento dejó una orden parcial.');
    echo "PASS commitment history unknown originals, no-op edit, uniqueness and transaction rollback\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
