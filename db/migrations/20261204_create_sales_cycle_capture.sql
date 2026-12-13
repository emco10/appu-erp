CREATE TABLE tbl_sales_cycle_request (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    received_at DATETIME NOT NULL,
    external_reference VARCHAR(100) NOT NULL DEFAULT '',
    customer_id INT NULL,
    status ENUM('OPEN','CANCELLED') NOT NULL DEFAULT 'OPEN',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sales_cycle_received (received_at,id),
    KEY idx_sales_cycle_customer (customer_id,received_at),
    CONSTRAINT fk_sales_cycle_customer FOREIGN KEY (customer_id) REFERENCES tbl_customer(client_id) ON DELETE RESTRICT,
    CONSTRAINT fk_sales_cycle_creator FOREIGN KEY (created_by) REFERENCES tbl_user(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tbl_sales_cycle_quotation (
    request_id BIGINT UNSIGNED NOT NULL,
    quotation_id INT NOT NULL,
    issued_at DATETIME NOT NULL,
    status ENUM('ACTIVE','REMOVED') NOT NULL DEFAULT 'ACTIVE',
    PRIMARY KEY (request_id,quotation_id),
    KEY idx_sales_cycle_quote (quotation_id,status),
    CONSTRAINT fk_sales_cycle_link_request FOREIGN KEY (request_id) REFERENCES tbl_sales_cycle_request(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sales_cycle_link_quote FOREIGN KEY (quotation_id) REFERENCES tbl_quotation(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tbl_sales_cycle_event (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    event_type ENUM('CREATED','QUOTE_LINKED','QUOTE_REMOVED','CANCELLED') NOT NULL,
    quotation_id INT NULL,
    issued_at DATETIME NULL,
    reason VARCHAR(500) NOT NULL DEFAULT '',
    actor_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_cycle_revision (request_id,revision),
    CONSTRAINT fk_sales_cycle_event_request FOREIGN KEY (request_id) REFERENCES tbl_sales_cycle_request(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sales_cycle_event_quote FOREIGN KEY (quotation_id) REFERENCES tbl_quotation(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sales_cycle_event_actor FOREIGN KEY (actor_id) REFERENCES tbl_user(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
