<?php
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../global/config.php';
if (!str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Solo QA local.');
$name='appu_return_'.bin2hex(random_bytes(6)).'_qa';
$admin=new PDO('mysql:host='.SERVER.';charset=utf8mb4',DB_USER,DB_PASSWORD,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$created=false;$previous=getenv('APPU_DB_NAME');
try {
 $admin->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4");$created=true;
 $db=new PDO('mysql:host='.SERVER.';dbname='.$name.';charset=utf8mb4',DB_USER,DB_PASSWORD,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 foreach ([
  'CREATE TABLE tbl_role(id INT PRIMARY KEY,code VARCHAR(30)) ENGINE=InnoDB',
  'CREATE TABLE tbl_user(id INT PRIMARY KEY,role_id INT,active_status INT) ENGINE=InnoDB',
  'CREATE TABLE tbl_product(id INT PRIMARY KEY) ENGINE=InnoDB',
  'CREATE TABLE tbl_warehouse_stock(product_id INT,warehouse_id INT,quantity DECIMAL(12,3),inventory_value DECIMAL(18,4),average_unit_cost DECIMAL(18,6),PRIMARY KEY(product_id,warehouse_id)) ENGINE=InnoDB',
  'CREATE TABLE tbl_invoice_detail(id INT PRIMARY KEY,invoice_id INT,item_id INT,item_quantity DECIMAL(12,3)) ENGINE=InnoDB',
  'CREATE TABLE tbl_invoice(id INT PRIMARY KEY,status INT,warehouse_id INT) ENGINE=InnoDB',
  'CREATE TABLE tbl_credit_note(id INT PRIMARY KEY,status INT,reason VARCHAR(40),referenced_doc_id INT,referenced_doc_type_id INT,warehouse_id INT) ENGINE=InnoDB',
  'CREATE TABLE tbl_credit_note_detail(id INT PRIMARY KEY,credit_note_id INT,item_id INT,item_quantity DECIMAL(12,3)) ENGINE=InnoDB',
  'CREATE TABLE tbl_warehouse_movement(id INT AUTO_INCREMENT PRIMARY KEY,type INT,product_id INT,warehouse_id INT,quantity DECIMAL(12,3),inventory_value_delta DECIMAL(18,4),observation VARCHAR(100),doc_reference VARCHAR(50),source_type VARCHAR(30),source_id INT,user_id INT,document_line_id INT NULL) ENGINE=InnoDB',
 ] as $sql) $db->exec($sql);
 $db->exec("INSERT INTO tbl_role VALUES(1,'admin')");$db->exec('INSERT INTO tbl_user VALUES(97,1,1)');$db->exec('INSERT INTO tbl_product VALUES(420)');
 $db->exec('INSERT INTO tbl_warehouse_stock VALUES(420,40,1,0,0)');$db->exec('INSERT INTO tbl_invoice VALUES(2593,1,40)');$db->exec('INSERT INTO tbl_invoice_detail VALUES(5116,2593,420,60)');
 $db->exec("INSERT INTO tbl_credit_note VALUES(243,1,'DEVOLUCION_ITEM',2593,1,40)");$db->exec('INSERT INTO tbl_credit_note_detail VALUES(500,243,420,1)');
 $insert=$db->prepare('INSERT INTO tbl_warehouse_movement(id,type,product_id,warehouse_id,quantity,inventory_value_delta,source_type,source_id,document_line_id) VALUES(?,?,420,40,?,?,?,?,?)');
 foreach ([[451,1,60,1754.22,'inventory_document',11,1],[456,3,-60,-1754.22,'invoice',2593,5116],[462,1,1,58.475,'inventory_document',12,7],[464,3,-1,-58.475,'receipt',544,1246],[465,4,1,0,'credit_note',243,null]] as $row) $insert->execute($row);
 putenv('APPU_DB_NAME='.$name);
 $run=static function(bool $apply): array {
  $args=[PHP_BINARY,__DIR__.'/../bin/reconcile-direct-return.php','--movement=465','--actor=97'];if($apply)$args[]='--apply';
  $pipes=[];$proc=proc_open($args,[1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__.'/..');
  if(!is_resource($proc))throw new RuntimeException('No inicio el reconciliador.');
  $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($proc),$out,$err];
 };
 [$code,$out]=$run(false);if($code!==0 || (json_decode($out,true)['value_adjustment']??null)!==29.237)throw new RuntimeException('El ensayo no identificó el costo original.');
 if((float)$db->query('SELECT inventory_value FROM tbl_warehouse_stock')->fetchColumn()!==0.0)throw new RuntimeException('El ensayo escribió datos.');
 $db->exec("INSERT INTO tbl_warehouse_movement(id,type,product_id,warehouse_id,quantity,inventory_value_delta,source_type,source_id) VALUES(466,8,420,40,0,0,'qa',1)");
 [$code]=$run(true);if($code===0)throw new RuntimeException('Aceptó un movimiento posterior.');
 $db->exec('DELETE FROM tbl_warehouse_movement WHERE id=466');
 [$code,$out,$err]=$run(true);if($code!==0)throw new RuntimeException('Falló la regularización QA: '.$err);
 $balance=$db->query('SELECT quantity,inventory_value,average_unit_cost FROM tbl_warehouse_stock')->fetch(PDO::FETCH_ASSOC);
 if((float)$balance['quantity']!==1.0 || (float)$balance['inventory_value']!==29.237 || (float)$balance['average_unit_cost']!==29.237)throw new RuntimeException('El saldo corregido no concilia.');
 $m=$db->query("SELECT quantity,inventory_value_delta,source_type FROM tbl_warehouse_movement WHERE id>465")->fetch(PDO::FETCH_ASSOC);
 if((float)$m['quantity']!==0.0 || (float)$m['inventory_value_delta']!==29.237 || $m['source_type']!=='credit_return_value_fix')throw new RuntimeException('Falta ajuste de valor auditable.');
 [$code]=$run(true);if($code===0)throw new RuntimeException('Permitió una regularización duplicada.');
 echo "PASS direct-return reconciliation dry run, original valuation, audit adjustment and replay protection\n";
} finally {
 if($previous===false)putenv('APPU_DB_NAME');else putenv('APPU_DB_NAME='.$previous);
 $db=null;
 if($created && preg_match('/^appu_return_[a-f0-9]{12}_qa$/D',$name))$admin->exec("DROP DATABASE `{$name}`");
}
