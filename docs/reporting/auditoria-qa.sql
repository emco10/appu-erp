-- Ejecutar en la base local db_appu_qa. Consultas de solo lectura.
START TRANSACTION READ ONLY;
SELECT VERSION() AS engine, @@session.time_zone AS time_zone;
SELECT TABLE_NAME, TABLE_TYPE FROM INFORMATION_SCHEMA.TABLES
 WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY
 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
 ORDER BY TABLE_NAME, ORDINAL_POSITION;
SHOW CREATE TABLE tbl_warehouse_movement;
SHOW CREATE TABLE tbl_warehouse_stock;
SHOW CREATE TABLE tbl_document_flow;
SHOW CREATE TABLE tbl_document_line_application;
SHOW CREATE TABLE tbl_goods_receipt;
SHOW CREATE TABLE tbl_sales_order;
SHOW CREATE TABLE tbl_invoice;

SELECT 'invoice' AS family, status, document_subtype AS subtype, currency, COUNT(*) AS documents
 FROM tbl_invoice GROUP BY status, document_subtype, currency
UNION ALL SELECT 'receipt', status, '', currency, COUNT(*) FROM tbl_receipt GROUP BY status, currency
UNION ALL SELECT 'credit_note', status, reason, currency, COUNT(*) FROM tbl_credit_note GROUP BY status, reason, currency;

SELECT COUNT(*) AS warehouse_rows,
 SUM(s.quantity<0 OR s.reserved_quantity>s.quantity) AS invalid_available_rows,
 SUM(s.quantity>0 AND s.inventory_value=0) AS positive_stock_zero_value_rows,
 SUM(s.quantity=0 AND s.inventory_value<>0) AS zero_stock_residual_value_rows,
 SUM(CASE WHEN s.quantity<>COALESCE(m.quantity,0) THEN 1 ELSE 0 END) AS ledger_quantity_differences,
 SUM(CASE WHEN s.inventory_value<>COALESCE(m.value_delta,0) THEN 1 ELSE 0 END) AS ledger_value_differences
 FROM tbl_warehouse_stock s
 LEFT JOIN (
   SELECT warehouse_id, product_id, SUM(quantity) AS quantity, SUM(inventory_value_delta) AS value_delta
   FROM tbl_warehouse_movement GROUP BY warehouse_id, product_id
 ) m ON m.warehouse_id=s.warehouse_id AND m.product_id=s.product_id;
SELECT COUNT(*) AS products,
 SUM(CASE WHEN p.stock_quantity<>COALESCE(s.quantity,0) THEN 1 ELSE 0 END) AS master_quantity_differences
 FROM tbl_product p LEFT JOIN (
   SELECT product_id, SUM(quantity) AS quantity FROM tbl_warehouse_stock GROUP BY product_id
 ) s ON s.product_id=p.id;
SELECT COUNT(*) AS movement_rows,
 SUM(type=3 AND quantity<0 AND inventory_value_delta=0) AS unvalued_sales_issues,
 SUM(type=3 AND quantity<0) AS sales_issues,
 SUM(type=3 AND quantity<0 AND document_line_id IS NULL) AS unlinked_sales_issue_lines,
 SUM(type=4 AND quantity>0 AND inventory_value_delta=0) AS unvalued_returns,
 MIN(registration_date) AS first_move, MAX(registration_date) AS last_move
 FROM tbl_warehouse_movement;
SELECT source_type, target_type, stage, status, COUNT(*) AS applications
 FROM tbl_document_line_application GROUP BY source_type, target_type, stage, status;
SELECT definition.entity, COUNT(v.id) AS persisted_channel_values
 FROM tbl_custom_field_definition definition
 LEFT JOIN tbl_custom_field_value v ON v.field_definition_id=definition.id AND v.field_value<>''
 WHERE definition.field_key='canal_venta' GROUP BY definition.entity;
EXPLAIN SELECT id,registration_date,quantity,inventory_value_delta FROM tbl_warehouse_movement
 WHERE product_id=1 AND warehouse_id=1 AND registration_date>='2026-01-01' AND registration_date<'2027-01-01'
 ORDER BY registration_date,id LIMIT 50;
ROLLBACK;
