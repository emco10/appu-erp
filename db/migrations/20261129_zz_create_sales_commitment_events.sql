CREATE TABLE tbl_sales_order_commitment_event (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sales_order_id INT NOT NULL,
    event_type ENUM('INITIAL','CHANGE') NOT NULL,
    initial_marker TINYINT NULL,
    previous_date DATE NULL,
    promised_date DATE NOT NULL,
    source ENUM('DIRECT','QUOTATION','EDIT') NOT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_commitment_initial (sales_order_id,initial_marker),
    KEY idx_sales_commitment_order_time (sales_order_id,created_at,id),
    CONSTRAINT fk_sales_commitment_order FOREIGN KEY (sales_order_id) REFERENCES tbl_sales_order(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sales_commitment_user FOREIGN KEY (created_by) REFERENCES tbl_user(id) ON DELETE RESTRICT,
    CONSTRAINT chk_sales_commitment_kind CHECK (
        (event_type='INITIAL' AND initial_marker IS NOT NULL AND initial_marker=1 AND previous_date IS NULL AND source IN ('DIRECT','QUOTATION')) OR
        (event_type='CHANGE' AND initial_marker IS NULL AND previous_date IS NOT NULL AND source='EDIT')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
