ALTER TABLE tbl_process_incident
    ADD COLUMN rework_cost DECIMAL(12,2) NULL,
    ADD COLUMN rework_currency CHAR(3) NULL,
    ADD CONSTRAINT chk_incident_rework_cost CHECK (
        (rework_cost IS NULL AND rework_currency IS NULL) OR
        (rework_cost IS NOT NULL AND rework_currency IS NOT NULL AND rework_cost >= 0 AND rework_currency IN ('PEN','USD','EUR'))
    );

ALTER TABLE tbl_process_incident_event
    MODIFY COLUMN event_type ENUM('CREATED','STATUS_CHANGED','INVESTIGATION_UPDATED','ASSIGNMENT_CHANGED','REFERENCE_CHANGED','COST_CHANGED') NOT NULL;

-- Capabilities are created without assigning them to existing roles.
INSERT IGNORE INTO tbl_permission (code, name) VALUES
    ('reports.cost.view', 'Consultar costos de reportes'),
    ('reports.export', 'Exportar reportes');
