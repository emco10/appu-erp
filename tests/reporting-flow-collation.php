<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../global/connection.php';
require_once __DIR__.'/../global/reporting/flow.php';
if (!str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Use una base QA local.');

// Temporary tables are scoped to this connection and do not change the real QA schema.
foreach ([
    "CREATE TEMPORARY TABLE tmp_flow_order(id INT PRIMARY KEY,number VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,issue_date DATE,status VARCHAR(30) CHARACTER SET latin1 COLLATE latin1_spanish_ci)",
    "CREATE TEMPORARY TABLE tmp_flow_invoice(id INT PRIMARY KEY,series VARCHAR(10) CHARACTER SET latin1 COLLATE latin1_spanish_ci,number VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,date DATE,status INT,document_subtype VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin)",
    'CREATE TEMPORARY TABLE tbl_sales_order_detail(id INT PRIMARY KEY,sales_order_id INT,item_quantity INT,item_id INT)',
    'CREATE TEMPORARY TABLE tbl_invoice_detail(id INT PRIMARY KEY,invoice_id INT,item_quantity INT,item_id INT)',
] as $sql) $pdo->exec($sql);
$pdo->prepare('INSERT INTO tmp_flow_order VALUES(1,?,?,?)')->execute(['OV-Á','2026-11-29','Confirmada']);
$pdo->prepare('INSERT INTO tmp_flow_invoice VALUES(2,?,?,?,?,?)')->execute(['FÁ','Ñ42','2026-11-29',1,'STANDARD']);
$pdo->exec('INSERT INTO tbl_sales_order_detail VALUES(11,1,3,7)');
$pdo->exec('INSERT INTO tbl_invoice_detail VALUES(22,2,3,7)');
$catalog=['sales_order'=>['table'=>'tmp_flow_order'],'invoice'=>['table'=>'tmp_flow_invoice']];
foreach ([false,true] as $lines) {
    $requested=$lines?"SELECT 'sales_order' AS doc_type,1 AS doc_id,11 AS line_id UNION ALL SELECT 'invoice',2,22"
        :"SELECT 'sales_order' AS doc_type,1 AS doc_id,NULL AS line_id UNION ALL SELECT 'invoice',2,NULL";
    $nodes=app_reporting_flow_nodes($catalog,$lines);
    $result=$pdo->query("WITH requested AS ({$requested}), nodes AS ({$nodes}) SELECT doc_type,number,doc_status,subtype,
        COLLATION(doc_type) AS type_collation,COLLATION(number) AS number_collation,
        COLLATION(doc_status) AS status_collation,COLLATION(subtype) AS subtype_collation FROM nodes ORDER BY id")->fetchAll();
    if (count($result)!==2 || $result[0]['number']!=='OV-Á' || $result[1]['number']!=='FÁ-Ñ42') throw new RuntimeException('La unión alteró documentos o caracteres.');
    foreach ($result as $row) foreach (['type_collation','number_collation','status_collation','subtype_collation'] as $field) {
        if ($row[$field]!=='utf8mb4_unicode_ci') throw new RuntimeException('La unión no normaliza colaciones de '.$field.'.');
    }
}
echo "PASS document flow header and line unions preserve text with mixed collations\n";
