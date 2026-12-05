<?php
require_once __DIR__ . '/../modules/inventory/stock.php';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE tbl_invoice_detail(id INTEGER,invoice_id INTEGER,item_id INTEGER,item_quantity REAL)');
$pdo->exec('CREATE TABLE tbl_receipt_detail(id INTEGER,receipt_id INTEGER,item_id INTEGER,item_quantity REAL)');
$pdo->exec('CREATE TABLE tbl_warehouse_movement(type INTEGER,source_type TEXT,source_id INTEGER,product_id INTEGER,warehouse_id INTEGER,document_line_id INTEGER,quantity REAL,inventory_value_delta REAL)');
$pdo->exec("INSERT INTO tbl_invoice_detail VALUES(5116,2593,420,60)");
$pdo->exec("INSERT INTO tbl_warehouse_movement VALUES(3,'invoice',2593,420,40,5116,-60,-1754.22)");
$value=warehouse_direct_return_value($pdo,'invoice',2593,420,40,1);
if ($value !== 29.237) throw new RuntimeException('La devolucion no recupero el costo de la salida original.');
if (warehouse_direct_return_value($pdo,'invoice',2593,420,41,1)!==null) throw new RuntimeException('Se acepto movimiento de otro almacen.');
if (warehouse_direct_return_value($pdo,'invoice',2593,420,40,61)!==null) throw new RuntimeException('Se acepto una devolucion mayor a la salida.');
$pdo->exec("INSERT INTO tbl_warehouse_movement VALUES(3,'invoice',2593,420,40,5116,-1,-58.475)");
if (warehouse_direct_return_value($pdo,'invoice',2593,420,40,1)!==null) throw new RuntimeException('Una salida ambigua se tomo como costo comprobado.');
echo "PASS direct return value uses linked historical issue and rejects ambiguous provenance\n";
