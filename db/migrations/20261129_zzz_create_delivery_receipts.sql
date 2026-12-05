CREATE TABLE tbl_delivery_receipt_confirmation (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    guide_id INT NOT NULL,
    sales_order_id INT NOT NULL,
    received_date DATE NOT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('ACTIVE','CANCELLED') NOT NULL DEFAULT 'ACTIVE',
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by INT NULL,
    cancelled_at DATETIME NULL,
    cancellation_reason VARCHAR(500) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_delivery_receipt_guide (guide_id,status,id),
    KEY idx_delivery_receipt_order (sales_order_id,status,received_date),
    CONSTRAINT fk_delivery_receipt_guide FOREIGN KEY (guide_id) REFERENCES tbl_remission_guide(id) ON DELETE RESTRICT,
    CONSTRAINT fk_delivery_receipt_order FOREIGN KEY (sales_order_id) REFERENCES tbl_sales_order(id) ON DELETE RESTRICT,
    CONSTRAINT fk_delivery_receipt_creator FOREIGN KEY (created_by) REFERENCES tbl_user(id) ON DELETE RESTRICT,
    CONSTRAINT fk_delivery_receipt_canceller FOREIGN KEY (cancelled_by) REFERENCES tbl_user(id) ON DELETE RESTRICT,
    CONSTRAINT chk_delivery_receipt_cancellation CHECK (
        (status='ACTIVE' AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_reason='') OR
        (status='CANCELLED' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND CHAR_LENGTH(cancellation_reason)>=5)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tbl_delivery_receipt_confirmation_line (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    confirmation_id BIGINT UNSIGNED NOT NULL,
    guide_line_id INT NOT NULL,
    order_line_id INT NOT NULL,
    received_qty DECIMAL(12,3) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_delivery_receipt_line (confirmation_id,guide_line_id),
    KEY idx_delivery_receipt_guide_line (guide_line_id,confirmation_id),
    CONSTRAINT fk_delivery_receipt_line_header FOREIGN KEY (confirmation_id) REFERENCES tbl_delivery_receipt_confirmation(id) ON DELETE RESTRICT,
    CONSTRAINT fk_delivery_receipt_line_guide FOREIGN KEY (guide_line_id) REFERENCES tbl_remission_guide_detail(id) ON DELETE RESTRICT,
    CONSTRAINT fk_delivery_receipt_line_order FOREIGN KEY (order_line_id) REFERENCES tbl_sales_order_detail(id) ON DELETE RESTRICT,
    CONSTRAINT chk_delivery_receipt_qty CHECK (received_qty>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
