CREATE TABLE IF NOT EXISTS tbl_demand_observation_cancellation (
    observation_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(300) NOT NULL,
    cancelled_by INT NOT NULL,
    cancelled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (observation_id),
    CONSTRAINT fk_doc_observation FOREIGN KEY (observation_id) REFERENCES tbl_demand_observation(id),
    CONSTRAINT fk_doc_user FOREIGN KEY (cancelled_by) REFERENCES tbl_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
