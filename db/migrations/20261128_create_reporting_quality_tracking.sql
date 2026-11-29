CREATE TABLE IF NOT EXISTS tbl_reporting_quality_case (
    rule_code VARCHAR(40) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    scope_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    first_detected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    review_status ENUM('OPEN','IN_REVIEW','REVIEWED') NOT NULL DEFAULT 'OPEN',
    assigned_to INT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (rule_code, entity_id, scope_id),
    CONSTRAINT fk_rqc_assignee FOREIGN KEY (assigned_to) REFERENCES tbl_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reporting_quality_event (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rule_code VARCHAR(40) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    scope_id BIGINT UNSIGNED NOT NULL,
    review_status ENUM('OPEN','IN_REVIEW','REVIEWED') NOT NULL,
    assigned_to INT NULL,
    version INT UNSIGNED NOT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rqe_version (rule_code, entity_id, scope_id, version),
    CONSTRAINT fk_rqe_case FOREIGN KEY (rule_code, entity_id, scope_id)
        REFERENCES tbl_reporting_quality_case(rule_code, entity_id, scope_id),
    CONSTRAINT fk_rqe_actor FOREIGN KEY (created_by) REFERENCES tbl_user(id),
    CONSTRAINT fk_rqe_assignee FOREIGN KEY (assigned_to) REFERENCES tbl_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reporting_quality_snapshot (
    rule_code VARCHAR(40) NOT NULL,
    definition_version VARCHAR(16) NOT NULL,
    observation_date DATE NOT NULL,
    evaluated_rows BIGINT UNSIGNED NOT NULL,
    exception_rows BIGINT UNSIGNED NOT NULL,
    created_by INT NOT NULL,
    captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rule_code, definition_version, observation_date),
    CONSTRAINT fk_rqs_actor FOREIGN KEY (created_by) REFERENCES tbl_user(id),
    CONSTRAINT ck_rqs_counts CHECK (exception_rows <= evaluated_rows)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tbl_permission (code,name) VALUES
    ('reports.audit.view','Consultar auditoría de reportes'),
    ('reports.audit.manage','Registrar observaciones y revisiones de calidad');
