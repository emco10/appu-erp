INSERT IGNORE INTO tbl_app_value_list (code, name) VALUES
    ('CARGO_EMPLEADO', 'Cargos'),
    ('ESTADO_CIVIL', 'Estado civil'),
    ('GRADO_ESTUDIO', 'Grados de estudios'),
    ('DOC_EMPLEADO', 'Documentos de identidad de empleados'),
    ('MEDIO_PAGO', 'Medios de pago y cobro');

INSERT INTO tbl_app_value_option (list_id, value_code, label, sort_order)
SELECT catalog.id, seed.value_code, seed.label, seed.sort_order
FROM tbl_app_value_list catalog
JOIN (
    SELECT 'CARGO_EMPLEADO' AS list_code, 'GERENTE_GENERAL' AS value_code, 'Gerente General' AS label, 10 AS sort_order
    UNION ALL SELECT 'CARGO_EMPLEADO' AS list_code, 'GERENTE_COMERCIAL' AS value_code, 'Gerente Comercial' AS label, 20 AS sort_order
    UNION ALL SELECT 'CARGO_EMPLEADO' AS list_code, 'VENTAS_CORPORATIVAS' AS value_code, 'Responsable de ventas Corporativas' AS label, 30 AS sort_order
    UNION ALL SELECT 'CARGO_EMPLEADO' AS list_code, 'MARKETPLACES' AS value_code, 'Responsable de Marketplaces' AS label, 40 AS sort_order
    UNION ALL SELECT 'CARGO_EMPLEADO' AS list_code, 'ANALISTA_LOGISTICO' AS value_code, 'Analista Logístico' AS label, 50 AS sort_order
    UNION ALL SELECT 'CARGO_EMPLEADO' AS list_code, 'PRACTICANTE' AS value_code, 'Practicante' AS label, 60 AS sort_order
    UNION ALL SELECT 'ESTADO_CIVIL' AS list_code, 'SOLTERO' AS value_code, 'Soltero' AS label, 10 AS sort_order
    UNION ALL SELECT 'ESTADO_CIVIL' AS list_code, 'CASADO' AS value_code, 'Casado' AS label, 20 AS sort_order
    UNION ALL SELECT 'ESTADO_CIVIL' AS list_code, 'DIVORCIADO' AS value_code, 'Divorciado' AS label, 30 AS sort_order
    UNION ALL SELECT 'ESTADO_CIVIL' AS list_code, 'VIUDO' AS value_code, 'Viudo' AS label, 40 AS sort_order
    UNION ALL SELECT 'GRADO_ESTUDIO' AS list_code, 'TITULADO' AS value_code, 'Titulado' AS label, 10 AS sort_order
    UNION ALL SELECT 'GRADO_ESTUDIO' AS list_code, 'BACHILLER' AS value_code, 'Bachiller' AS label, 20 AS sort_order
    UNION ALL SELECT 'GRADO_ESTUDIO' AS list_code, 'TECNICO' AS value_code, 'Técnico' AS label, 30 AS sort_order
    UNION ALL SELECT 'GRADO_ESTUDIO' AS list_code, 'CURSANDO' AS value_code, 'Actualmente cursando' AS label, 40 AS sort_order
    UNION ALL SELECT 'DOC_EMPLEADO' AS list_code, 'DNI' AS value_code, 'DNI' AS label, 10 AS sort_order
    UNION ALL SELECT 'DOC_EMPLEADO' AS list_code, 'CE' AS value_code, 'Carnet de Extranjería' AS label, 20 AS sort_order
    UNION ALL SELECT 'DOC_EMPLEADO' AS list_code, 'LE' AS value_code, 'Libreta Electoral' AS label, 30 AS sort_order
    UNION ALL SELECT 'MEDIO_PAGO' AS list_code, 'EFECTIVO' AS value_code, 'Efectivo' AS label, 10 AS sort_order
    UNION ALL SELECT 'MEDIO_PAGO' AS list_code, 'TRANSFERENCIA' AS value_code, 'Transferencia' AS label, 20 AS sort_order
    UNION ALL SELECT 'MEDIO_PAGO' AS list_code, 'TARJETA' AS value_code, 'Tarjeta' AS label, 30 AS sort_order
    UNION ALL SELECT 'MEDIO_PAGO' AS list_code, 'CHEQUE' AS value_code, 'Cheque' AS label, 40 AS sort_order
) seed ON seed.list_code = catalog.code
WHERE NOT EXISTS (
    SELECT 1 FROM tbl_app_value_option existing
    WHERE existing.list_id = catalog.id AND existing.value_code = seed.value_code
);
