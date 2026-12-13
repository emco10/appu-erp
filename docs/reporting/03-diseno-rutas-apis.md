# Arquitectura, rutas y acceso

## Estado de Fase 0

El HEAD `c7b3651` mantiene una ruta común `views/reportes/analisis?report=<código>` y un endpoint `modules/reportes/consulta.php`. El catálogo y el contrato son incrementales: el endpoint puede declarar `READY`, `NO_DATA`, `NOT_COMPUTABLE` o `PARTIAL_COVERAGE`, pero la vista solo habilita reportes presentes en el catálogo. Los cambios locales de ciclo comercial no modifican el endpoint legacy ni deben ejecutarse contra producción.

## Diseño incremental

1. Registro interno por código, con permiso, filtros, fuente, grano, versión y ruta. Una vista recibe el código y renderiza filtros, KPIs con unidad, gráfico, tabla y explicaciones. El registro solo enlaza reportes con servicio disponible. Los accesos contextuales por módulo apuntan a la misma ruta.
2. Endpoint GET de solo lectura bajo `modules/reportes/`, sesión y lista blanca. Servicio separado de vista y transporte. Repositorios por dominio con PDO, condiciones parametrizadas y ordenamiento desde un mapa constante. Exportación solicita la misma consulta y ámbito. Cada vista nueva se integra con el layout autenticado y sus estados de carga.
3. Grano, valor y elegibilidad se definen una vez por servicio. Reportes, exportación y dashboard reutilizan las mismas métricas. Los endpoints legacy conservan rutas y forma de respuesta, con adaptadores cuando la definición sea equivalente.
4. Propuesta de ruta `views/reportes/analisis?report=R08` y catálogo `views/reportes/analisis`. La regla del front controller en `.htaccess` debe conservar la query original con `QSA`; sin ello Apache descarta `report` y deja la vista en el catálogo, aunque la URL conserve el parámetro. El endpoint GET `modules/reportes/consulta.php?report=R08` responde para un único reporte. La misma ruta con `format=csv` exporta. Exportar exige permiso adicional. R30 enlaza al grafo contextual existente tras aplicar permisos de los documentos.
5. Consultas acotadas por fechas y paginación estable. Contador, KPIs y página comparten universo y transacción de lectura cuando haga falta un snapshot. Para Kardex, fecha + ID como desempate y filtros de visibilidad posteriores al saldo. Evitar memoria de navegador proporcional a todo el historial.

## Contrato objetivo

| Clave | Semántica |
|---|---|
| `meta` | Código, versión, fuente, zona horaria de negocio, generado y corte, filtros efectivos, página/tamaño/total, estado de cobertura y limitaciones. |
| `kpis` | Identificador, valor o null, unidad, moneda, estado, numerador, denominador y N cuando aplique. Enlace con filtros equivalentes. |
| `charts` | Datos reales de una agrupación conciliada con la tabla. Etiquetas seguras, leyenda y alternativa tabular. |
| `rows` | Página de registros con ID estable y referencias autorizadas. |
| `warnings` | Exclusiones, falta de fuentes, incompatibilidad temporal o de tipo de cambio. No expone diagnóstico interno. |

Estados `READY`, `NO_DATA`, `NOT_COMPUTABLE` y `PARTIAL_COVERAGE`. HTTP 401 sin sesión, 403 sin permisos, 422 para filtros inválidos, 500 con mensaje saneado. La sesión y renovaciones se conservan por el middleware. CSV UTF-8 con control de fórmulas, límites y metadatos de generación. FPDF se reutiliza cuando conserve texto y tablas. XLSX real queda sujeto a una implementación compatible y verificable.

## Permisos y transiciones

- Consultas nuevas requieren `reports.view` más permiso de dominio. Agregar permisos finos en migración aditiva con concesiones explícitas. Hasta contar con esos permisos, el acceso a valores sensibles requiere una concesión efectiva y falla cerrado por defecto. `reports.cost.view`, `reports.margin.view`, `reports.audit.view`, `reports.pii.view`, `reports.export` y `reports.kpi.manage` son decisiones de acceso independientes.
- El catálogo debe mostrar solo las funciones autorizadas. Filtrar el universo antes de obtener filas, agregaciones, detalle y exportación. Las filas del grafo requieren autorización de origen y destino. En los enlaces documentales se revalida la ruta destino.
- Separar captura de análisis en permisos nuevos y POST protegido por CSRF. Evitar rutas de captura que escriban saldos o CPE por efecto lateral. Los registros de auditoría y exportación conservan códigos, fechas y filtros permitidos, con minimización de datos personales.
- No asumir que existen permisos por empresa, por usuario o por almacén. Si se añade un ámbito asignado, debe aplicarse por servidor al universo completo y probarse entre usuarios. Mantener el acceso operativo legacy y comprobar roles al desplegar en staging.

## Fases

| Fase | Resultado verificable antes de avanzar |
|---|---|
| 0 | Inventario confirmado, cinco documentos técnicos, pruebas de referencia y brechas aptas para ejecución. |
| 1 | Núcleo de consulta, filtros estrictos, acceso y exportación reutilizables, con compatibilidad legacy. |
| 2 | R08, R09, R30, R31 y luego captura/reportes R10–R11. Conciliar saldo y aplicaciones con pruebas de volumen. |
| 3 | R01–R04, R20–R22 y captura faltante. Conciliar el flujo comercial y cohortes. |
| 4 | R16, R35, R33 y R32, con KPI compartidos y reconciliados. |
| 5 | R05–R07, R12–R14, R17–R19, R23–R24, R26–R28, R34, R36. |
| 6 | R15, R25, R29. Validar trazabilidad y parámetros especializados. |
| 7 | Auditoría de seguridad, rendimiento y calidad, manual, evidencias, respaldo y plan de rollback. |

## Primera integración en QA

La ruta propuesta de catálogo y el endpoint de consulta ya sirven R08. La configuración en `global/reporting/catalog.php` controla filtros, orden y títulos. La vista `views/reportes/analisis.php` y `ajax/analisis.js` comparten patrón de consulta, estado vacío, paginación, gráfico por almacén y descarga con los filtros activos. El repositorio de existencias usa `tbl_warehouse_stock` y agrupa las posiciones del mismo universo.

La entrada de catálogo exige `reports.view`. La ficha y el endpoint de R08 exigen además `inventory.view`. El costo exige `reports.cost.view` y el CSV exige `reports.export`. Con el esquema actual los dos últimos se satisfacen por la capacidad administrativa existente. Las concesiones detalladas se incorporarán en una migración de permisos tras verificar perfiles y staging. No hubo migraciones ni escrituras fuera de QA.

R08 sigue parcial. Falta ligar el aprovisionamiento pendiente a un destino comprobable, definir mínimos reales y completar exportaciones XLSX y PDF. El reporte acota su alcance a saldos registrados en el corte de consulta y muestra los límites. La consulta antigua y su contrato siguen vigentes.

## Kardex R09 en QA

R09 reutiliza la vista de análisis y el endpoint de consulta/exportación. Añade filtros de fechas, SKU, almacén, tipo, referencia y usuario autorizado. Ordena y pagina en SQL. Muestra movimientos, costo histórico cuando hay evidencia, apertura y saldo acumulado. Incluye gráficos de composición y de saldo por fecha cuando hay una única posición conciliada. El enlace a la fuente se habilita mediante el catálogo documental y permisos efectivos. Las posiciones con diferencias de apertura conservan el movimiento y muestran saldo N/D.

R09 permanece parcial por el alcance de XLSX/PDF y de la verificación a volumen de staging. No se alteraron movimientos, documentos ni esquema de producción. Se mantiene el módulo legacy de auditoría de movimientos.

## Trazabilidad R30 en QA

La consulta de R30 utiliza las relaciones y aplicaciones originales. Reutiliza el catálogo de documentos, el grafo y las reglas de etapas del motor. Los datos se consultan por período y se paginan en la base. La exportación conserva el nivel y los filtros. El reporte no contabiliza saldos ni modifica vínculos.

El endpoint de lista legacy conserva su formato. Su universo ahora incluye solo los vínculos cuyos extremos están autorizados para la sesión. El identificador de actor requiere permiso de auditoría. Las vistas de documento y el grafo conservan sus rutas.

## Calidad R31 en QA

Entrada en Gestión y catálogo de reportes. El acceso requiere `reports.view` y `reports.audit.view`. Cada regla se restringe además al dominio que le corresponde. Las métricas documentales reutilizan la verificación de R30 y su control de ambos extremos. El servicio trabaja sobre una vista consistente de lectura y exporta únicamente el detalle de la regla seleccionada con su denominador.

Para revisión y tendencia se requiere un registro de observaciones separado del libro transaccional, con identidad estable de regla, entidad e ID. Las anotaciones y capturas históricas usan un permiso de gestión separado y registran autor y fecha. El GET es de solo lectura y se conserva el historial aunque el hallazgo deje de aparecer en la consulta actual.

La migración aditiva `20261128_create_reporting_quality_tracking.sql` incorpora casos, eventos y observaciones de R31. Crea los permisos `reports.audit.view` y `reports.audit.manage` sin concederlos a roles existentes. El POST `modules/reportes/seguimiento-calidad.php` usa los controles de sesión y CSRF y exige permiso base, de auditoría, gestión y el dominio de la regla. El GET de reportería mantiene independencia del esquema de seguimiento. La migración solo se ejecutó en QA local. En staging se debe verificar la asignación de permisos y el historial de migraciones antes de aplicarla.

## Conteos físicos y R10

`views/productos/conteos-fisicos` es la ficha de captura y consulta. `modules/inventory/counts.php` usa `inventory.view` para GET, `inventory.manage` y CSRF para POST. La apertura requiere clave de solicitud y reutiliza el control de reintentos del ERP. El número de versión de cada línea controla recuentos concurrentes. El POST guarda explícitamente la sesión y su evidencia. R10 consulta sesiones cerradas usando el servicio común de reportería.

La migración aditiva `20261129_create_inventory_counts.sql` añade sesión, posiciones y eventos de captura. La apliqué en QA local con verificación de repetición. La ventana de corte se apoya en el registro físico por producto y almacén. No requiere cambios al mecanismo de contabilización de almacenes.
