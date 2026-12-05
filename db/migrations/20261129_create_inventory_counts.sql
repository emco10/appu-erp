CREATE TABLE IF NOT EXISTS tbl_inventory_count (
    id INT NOT NULL AUTO_INCREMENT,
    warehouse_id INT NOT NULL,
    status ENUM('IN_PROGRESS','REVIEWED','CLOSED','CANCELLED') NOT NULL DEFAULT 'IN_PROGRESS',
    cutoff_at DATETIME(6) NOT NULL,
    tolerance_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
    currency VARCHAR(10) NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    created_by INT NOT NULL,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    finished_by INT NULL,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_count_warehouse_date (warehouse_id,cutoff_at,id),
    CONSTRAINT fk_ic_wh FOREIGN KEY (warehouse_id) REFERENCES tbl_warehouse(id),
    CONSTRAINT fk_ic_creator FOREIGN KEY (created_by) REFERENCES tbl_user(id),
    CONSTRAINT fk_ic_review FOREIGN KEY (reviewed_by) REFERENCES tbl_user(id),
    CONSTRAINT fk_ic_finish FOREIGN KEY (finished_by) REFERENCES tbl_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_inventory_count_line (
    id INT NOT NULL AUTO_INCREMENT,
    count_id INT NOT NULL,
    product_id INT NOT NULL,
    lot_id INT NOT NULL DEFAULT 0,
    lot_number VARCHAR(50) NOT NULL DEFAULT '',
    product_code VARCHAR(100) NOT NULL,
    product_name VARCHAR(300) NOT NULL,
    unit VARCHAR(100) NOT NULL,
    tracking_type ENUM('NONE','LOT','SERIAL') NOT NULL,
    snapshot_qty DECIMAL(12,3) NOT NULL,
    snapshot_unit_cost DECIMAL(16,6) NULL,
    movement_watermark INT NOT NULL DEFAULT 0,
    counted_qty DECIMAL(12,3) NULL,
    count_note VARCHAR(500) NOT NULL DEFAULT '',
    counted_by INT NULL,
    counted_at DATETIME(6) NULL,
    version INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_icl_position (count_id,product_id,lot_id),
    CONSTRAINT fk_icl_session FOREIGN KEY (count_id) REFERENCES tbl_inventory_count(id),
    CONSTRAINT fk_icl_counter FOREIGN KEY (counted_by) REFERENCES tbl_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_inventory_count_capture (
    line_id INT NOT NULL,
    version INT UNSIGNED NOT NULL,
    counted_qty DECIMAL(12,3) NOT NULL,
    count_note VARCHAR(500) NOT NULL DEFAULT '',
    counted_by INT NOT NULL,
    counted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (line_id,version),
    CONSTRAINT fk_icc_line FOREIGN KEY (line_id) REFERENCES tbl_inventory_count_line(id),
    CONSTRAINT fk_icc_actor FOREIGN KEY (counted_by) REFERENCES tbl_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
