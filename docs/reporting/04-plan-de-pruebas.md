# Plan de pruebas y evidencia técnica

## Evidencia de reauditoría Fase 0 — 2026-12-04

| Comprobación | Resultado | Implicación |
|---|---|---|
| Estado de rama/worktree | HEAD `c7b3651`, rama `feature/reporting-bi`, cambios locales aislados | Revisión sin mezclar el worktree principal ni cambios ajenos |
| Lint PHP de todo el árbol | Exit 0; PHP 8.1.4; sin errores de sintaxis reportados | Base de código sintácticamente válida |
| Configuración QA | Base activa no termina en `_qa`; servidor local confirmado | Las pruebas de reportería exigieron una base `_qa` y rechazaron la ejecución |
| `tests/reporting-migration-order.php` | Bloqueado antes de crear tablas por la protección `_qa` | Sin migraciones ni escrituras de prueba |
| `tests/reporting-http.php` | Bloqueado por exigir `db_appu_qa` | Sin HTTP ni datos de prueba |
| `tests/reporting-kpi-http.php` | Bloqueado por exigir `db_appu_qa` | Sin validación de KPI en esta reauditoría |
| Producción | Sin conexión ni cambio ejecutado | No hay evidencia de despliegue atribuida a este trabajo |

## Evidencia de cierre de Fase 2 — 2026-12-04

| Comprobación | Resultado |
|---|---|
| R10 conteos físicos | `reporting-counts-http.php` aprobó corte, lotes, reintento, conflicto de movimiento, exactitud, cancelación y CSV |
| R11 demanda observada | `demand-concurrency.php` aprobó reintentos concurrentes sobre una sola observación y el faltante calculado |
| R09 Kardex | Suite HTTP aprobó apertura, acumulados, reversos, 10 000 movimientos y paginación |
| R30 trazabilidad | Suite HTTP aprobó cabeceras, líneas, reversos y control de ambos extremos |
| R31 calidad | Suite HTTP aprobó denominadores independientes, controles, paginación y revisión |
| Despliegue Hostinger | Commit `c7b3651125d1b9664cad612df50fd65264e67c48` activo en rama `release/reporting-20261205` |
| Migraciones Hostinger | 95 aplicadas y 0 pendientes; las 4 migraciones de incidencias se aplicaron en el corte |
| Respaldo base | Archivo privado creado y restauración auxiliar no comprobada por falta de privilegio CREATE en el usuario de hosting |
| Producción | Sin CPE/GRE ni cambios transaccionales de ventas/inventario realizados por las pruebas |

## Evidencia de cierre de Fase 1 — 2026-12-04

| Comprobación | Resultado |
|---|---|
| Suite HTTP completa QA | Exit 0: 51 rutas, historial, maestros, ventas, compras, inventario, finanzas, reportería, incidencias y R33 |
| Sesión real y autorización | Exit 0: login, CSRF, concesión/revocación de permisos y sesión inactiva |
| Chromium reportería | Exit 0: catálogo, filtros, limpieza, estado vacío y desktop/móvil |
| Migraciones de reportería | `reporting-migration-order.php` pasó sobre una base aislada y aplicó/reintentó sin efecto sobre producción |
| Lint PHP | Exit 0: todos los archivos `.php` sin errores de sintaxis |
| R33 versión metodológica | Se corrigió la prueba de `versions=all` a 13 versiones totales frente a 12 vigentes |
| GitHub PR #32 | PR borrador abierto, checks PHP, Node, Semgrep y CodeQL exitosos para el HEAD observado |
| Hostinger | Lectura solo: commit `31323b545ad8ae5742064294f0f17b5969743fd6`, 91 migraciones aplicadas y 0 pendientes |
| Producción | Sin migraciones, escrituras, CPE/GRE ni despliegue ejecutados |

Durante la preparación del despliegue se restauró un respaldo de Hostinger en MariaDB 11.8.9 aislado. La consulta R30 falló por colaciones mezcladas en un `UNION`. Se normalizaron explícitamente tipos, números, estados y subtipos a `utf8mb4_unicode_ci`, conservando los caracteres. `tests/reporting-flow-collation.php` ejercita las uniones por cabecera y línea con tablas temporales de colaciones distintas; también se verificaron ambas consultas de solo lectura sobre el esquema real. La validación integral del candidato en una copia restaurada debe repetirse después de esta corrección.

## Línea base en QA

| Validación | Comando o evidencia | Resultado |
|---|---|---|
| Esquema y motor | `docs/reporting/auditoria-qa.sql` y esquema local `db_appu_qa` | MariaDB 10.4.24, zona `-05:00`. Se inventariaron las tablas y columnas, con SHOW CREATE de las fuentes críticas. |
| Regresión completa previa | `tests/run-all-qa.ps1` | Exit 0. Esquema, smoke, 145 pruebas JS, 46 rutas HTTP, 15 acciones de historial, flujos principales y sesión real con CSRF, concesión y revocación. |
| Contrato legacy de reportes | `php tests/reports-http.php` con `tests/document-workbench.php` | Exit 0. Monedas PEN/MN y USD/ME, cancelaciones, anticipos, PDF, fechas inválidas, ingresos comparados con Inicio y valoración por lote. La expectativa legacy usa su importe anterior y no certifica todavía neto sin IGV. |
| TC y valoración | `php tests/inventory-valuation-http.php` con el mismo servidor QA | Exit 0. Recepciones parciales USD con valor base PEN, tipo de cambio guardado, flete valorizado en base y reversión. |
| Cobertura espontánea en QA | Auditoría de solo lectura tras limpiar fixtures | Sin filas de movimiento ni de stock y sin comprobantes en las fuentes consultadas. Un producto maestro y ninguna diferencia de cantidad en ese universo. La definición de `canal_venta` está en la migración del repositorio, pero no se halló en las filas de definiciones de esta base. Verificar semillas/migraciones antes de usarla en integración. |
| EXPLAIN exploratorio | Consulta producto–almacén–fecha, límite 50 | Plan `range` con `idx_warehouse_product_date`. Sin volumen para afirmar rendimiento o aprobar índices. |

Todos los fixtures descritos son de prueba y se ejecutan contra `db_appu_qa`.

## Estrategia por fase

- **Fase 1.** Pruebas de fecha imposible, rango máximo, números, formatos y lista blanca de orden. Visitante 401, falta de permiso 403 coherente entre consulta/exportación y filtrado de ámbito. Páginas anterior/siguiente, total estable, un mismo filtro para KPI, tabla y CSV. CSV UTF-8 con neutralización de fórmulas. Compatibilidad de rutas legacy.
- **Fase 2.** R08 saldo físico y reservas reversadas, dos almacenes y un solo saldo por SKU. R09 apertura de 20 + 5 − 7 = 18, con ajuste sin cantidad, reversos, empate de segundo, corte y 10 mil movimientos. Una apertura sin evidencia obliga a indicar cobertura. R30 fases, aplicaciones, extremos no autorizados y reversos. R31 una excepción por regla y denominadores independientes. Conteo 2/3 con tolerancia y concurrencia. Faltante de 3 cuando se requieren 8 con 5 disponibles. Stock cero sin demanda crea cero eventos.
- **Fase 3.** R01 factura sin IGV 100 y NC parcial 20 → 80, boleta, reserva, anulación, anticipo, moneda, ajuste y líneas conciliadas. R02 conversión única con dos destinos y cortes de maduración. R03/R21 orden de 10 con entregas de 4 y 3 deja saldo de 3. Reversar la de 3 deja saldo de 6. R04 eventos válidos, mediana/p90 y N. R20 compromiso original, abierto vencido y cobertura. R22 incidencia y estado auditables.
- **Fases 4–6.** Recepción parcial frente a facturación, pedidos vencidos, conciliación independiente de tablero, costo histórico invariable con cambios del promedio actual, finanzas con parciales y cortes no reconstruibles, catálogo de KPI versionado, edad verificable, proyecciones y ranking sin datos suficientes.
- **Fase 7.** E2E por rol en escritorio/móvil, teclas, filtros persistidos y reset, estados vacío/error/carga, drilldown y exportación fila a fila, QA de volumen y EXPLAIN con distribuciones realistas, lint y controles de seguridad de CI. Trazas de fórmula con dato fuente, criterio, resultado esperado, real, referencia de commit y límites.

Registrar por reporte código de prueba, grano, estado, corte, permisos, muestra y evidencia en la matriz. No atribuir efectos operativos a la existencia del prototipo.

## Evidencia de la primera integración

- `tests/reporting-http.php` verifica dos almacenes, deduplicación por SKU, reservas, costo total, estado vacío, filtros no escalares, tamaño de página, orden rechazado, estabilidad de página, gráfico y CSV filtrado con neutralización de fórmulas.
- `tests/session-auth-http.php` con autenticación real acredita JSON 401, acceso 403 sin permiso base o sin inventario, vista denegada y falta de costo/exportación en el perfil de consulta.
- `tests/reporting.browser.cjs` abre el catálogo y R08 a 1366 y 390 px. Verifica búsqueda vacía, limpieza, estado visible y ausencia de desbordamiento horizontal o errores JS. La comprobación del detalle con filas positivas pertenece a la prueba HTTP.
- `tests/run-all-qa.ps1` terminó con código 0. El runner ahora incluye las tres regresiones separadas de reportes, TC y reportería. Se conservaron las rutas existentes.

## Evidencia R09

- `tests/reporting-kardex-http.php` pasó en MariaDB QA. Se verificaron apertura 20, entrada 5, salida 7, cierre 18, ajuste de valor sin alterar cantidad, reversión posterior, devolución sin costo, dos movimientos en el mismo segundo y apertura incompleta. La última página de 100 filas sobre 10 000 movimientos respondió en 0,54 s en la regresión local. También se verificaron páginas contiguas, límite CSV, filtro combinado y último saldo diario.
- El caso de sesión real verifica que los campos de costo y usuario están ausentes para el perfil de inventario y que el filtro por usuario requiere permiso de auditoría.
- El recorrido Chromium a 1366 y 390 px revisó acceso desde el catálogo, fechas por defecto, rango invertido, restablecimiento y ausencia de desborde horizontal. Las series pobladas se verificaron en el contrato HTTP.
- La regresión completa `tests/run-all-qa.ps1` pasó. Los tiempos de QA local no son una estimación de capacidad de Hostinger.

## Evidencia R30

- `tests/reporting-flow-http.php` reconcilia cabeceras y aplicaciones por separado. Cubre entrega uno a muchos, facturación muchos a uno, reversión que libera saldo, movimiento enlazado por línea, un documento huérfano sin enlace, exceso acumulado al destino, paginación y CSV filtrado.
- `tests/session-auth-http.php` comprueba con un perfil de ventas que un vínculo con extremo logístico se excluye en el reporte y en la lista anterior, que el actor se reserva a auditoría y que la exportación deniega al perfil de consulta.
- Chromium a 1366 y 390 px verificó el cambio de nivel y su respuesta HTTP, las columnas que corresponden a líneas y la ausencia de desborde. El grafo contextual y los flujos transaccionales conservan sus pruebas anteriores.
- La regresión completa terminó con código 0, incluidas 47 rutas HTTP, 15 historiales, R08/R09 y el flujo con sesión real. No se ejecutaron migraciones.

## Evidencia R31

- `tests/reporting-quality-http.php` comprueba nueve controles con datos sintéticos de QA. Incluye stock maestro discrepante, saldo negativo, reserva excesiva, movimientos sin referencia válida, SKU normalizado duplicado, maestro incompleto, moneda incompatible, anulación con residual y fecha imposible. Valida también casos conformes, universo vacío, CSV con denominador, exclusión de datos del proveedor, paginación y ausencia de escritura en las fuentes.
- `tests/reporting-flow-http.php` cubre los otros dos controles con una aplicación incompatible y un exceso acumulado al destino. Los escenarios previos de relaciones válidas y reversión siguen pasando.
- `tests/session-auth-http.php` valida que el perfil de inventario sin permiso de auditoría no puede abrir el endpoint de R31 y no ve su entrada de menú.
- Chromium comprueba la pantalla, el resumen, la selección de regla y el estado sin datos a 1366 y 390 px. No hubo migraciones ni cambios en producción.
- Regresión completa con código 0, 145 pruebas JS, 47 rutas HTTP y 15 acciones de historial. Una prueba CLI adicional confirmó que un auditor de inventario sin acceso a ventas no recibe los metadatos de la regla de moneda y no puede solicitarla directamente.

## Evidencia del seguimiento de R31

- Apliqué la migración objetivo dos veces mediante el separador SQL del proyecto, con la conexión comprobada contra `db_appu_qa`. La segunda ejecución conservó las tablas y permisos.
- Las pruebas HTTP comprobaron una captura repetida, cifras recalculadas por el servidor, casos registrados tanto para un control de stock como para uno de aplicaciones documentales, tendencia, cambio de estado, asignación, autoría, conflicto de edición 409 y validaciones de excepción y usuario. La sesión real verifica respuestas 419 sin CSRF y 403 sin permiso.
- Chromium pasó en escritorio y móvil. Una prueba adicional en móvil usó un artículo sintético de QA para guardar una revisión y verificar que el estado persistía al recargar el detalle.
- La regresión completa pasó con código 0. Las observaciones y los datos de prueba se retiraron de QA. Hostinger no se modificó.

## Evidencia R10

- `tests/reporting-counts-http.php` comprobó apertura y reintento, corte con dos lotes, captura con tolerancia, conflicto de versión y de movimiento intermedio, ajuste posterior al conteo, cierre y cancelación. La exactitud observada en el caso de QA fue 2/3 y la completitud 3/4. Las pruebas también verifican la diferencia valorizada, el registro de captura, CSV y ausencia de ajustes a existencias.
- La sesión real verifica que un perfil de inventario de solo lectura no puede crear conteos.
- Chromium móvil recorrió apertura, captura de cero, revisión, cierre, consulta R10 y enlace al conteo. Los registros sintéticos se retiraron de QA.
- Captura y reporte verificados a 1366 y 390 px. La regresión completa de PHP, JavaScript, HTTP y sesión real terminó con código 0 con la migración aplicada en QA.

## Avance de R11

La migración de observaciones se aplicó dos veces en la base local QA. Una transacción de prueba verificó demanda de 8, disponibilidad de 5 y faltante de 3, recuperación por la misma clave y rechazo de demanda cero. Se revirtió el dato sintético. Faltan la captura desde la interfaz, la vinculación documental, el reporte, los permisos y las pruebas de concurrencia y de extremo a extremo.

R11 incorpora una consulta analítica inicial. En QA se probaron dos evaluaciones filtradas, una con faltante de tres unidades, y el resultado fue una tasa de 50 %. La tabla y el CSV comparten universo. Quedan pendientes la interfaz de captura, referencias documentales, estados de cancelación, gráficos, controles de acceso más finos y pruebas HTTP y de concurrencia.

La captura inicial de R11 cuenta con formulario en Inventario. En QA, la prueba HTTP registró una demanda de 8 con 5 disponibles, confirmó el reintento y verificó el reporte filtrado. La interfaz conserva la clave de solicitud al reintentar el mismo formulario. Pendientes la asociación documental, cancelación, gráficos, pruebas de concurrencia y validación visual.

R11 incluye gráficos de evaluaciones con faltante por fecha, artículo y canal. En QA se verificó que dos evaluaciones filtradas, una con faltante y canal vacío, producen un caso en cada gráfico y muestran «Sin asignar». La consulta de exportación conserva el detalle sin gráficos. Pendientes los enlaces interactivos, la asociación documental, la cancelación y las pruebas visuales y de concurrencia.

R11 permite asociar opcionalmente una oferta u orden existente que contenga el artículo y almacén. En QA se comprobó el guardado con orden y el conflicto al reintentar con otro origen. El enlace al mapa exige permiso de ventas. Quedan pendientes la anulación de eventos, las pruebas HTTP y visuales, concurrencia y las exportaciones adicionales.

R11 permite anular una evaluación desde el reporte con motivo obligatorio. En QA se comprobó la validación del motivo, la conservación del autor y la exclusión de la evaluación anulada del universo del reporte. La migración de cancelaciones se aplicó únicamente en QA. Permanecen pendientes las pruebas de concurrencia y visuales, además de exportaciones adicionales.

R11 pasó la revisión de navegación en Chromium a 1366 y 390 px. Una sesión real confirmó el rechazo de anulación sin CSRF y de un perfil de inventario de solo lectura. Queda pendiente una prueba con dos solicitudes concurrentes.

La prueba `tests/demand-concurrency.php` ejecutó dos procesos sobre la misma solicitud. Ambos recuperaron el mismo ID, quedó una sola evaluación y el faltante fue 3 para demanda 8 y disponibilidad 5. Se incorporó al conjunto de regresión con una omisión explícita si falta la migración en QA.

## Investigación adicional R02

Casos identificados antes de certificar la tasa: dos órdenes históricas, una anulada; factura directa sin aplicaciones por línea; relación de cabecera y clave directa al mismo destino sin doble conteo; factura derivada de orden sin contar dos conversiones; vínculo registrado después de la ventana; anulación posterior al fin de ventana; evento con fecha anterior a emisión; descuento de cabecera y moneda distinta. Verificar que las cohortes inmaduras no entren en el denominador y que el importe con trazabilidad incompleta aparezca como N/D. La evidencia ejecutada se detalla a continuación; los demás casos siguen pendientes.

### Avance local R02, versión 0.1

`tests/reporting-quotations-http.php` pasó en `db_appu_qa` para dos destinos activos en una cotización, un destino anulado, cotización anulada, cohorte inmadura, evento fuera de ventana, factura directa por clave, paginación, CSV y selección inválida. `tests/run-http-qa.ps1` pasó la regresión HTTP completa; `-RealSession` verificó permisos de ventas y de exportación para R02. La prueba de navegador se amplió, pero su ejecución no quedó verificada: el entorno bloqueó el comando de inicio del servidor QA. No se aplicaron cambios en producción.

Archivos de implementación: `global/reporting/quotations.php`, `global/reporting/catalog.php`, `global/reporting/query.php`, `global/sidebar-navigation.php`; pruebas: `tests/reporting-quotations-http.php`, `tests/run-http-qa.ps1`, `tests/session-auth-http.php` y `tests/reporting.browser.cjs`. La ficha es parcial: faltan monto convertido conciliado, canal y motivo si existen, pruebas adicionales de integridad e histórico de cambios de estado, y revisión visual efectiva. La fecha de creación del destino usada con clave directa es un proxy y no acredita el momento de asignación de una clave modificada posteriormente. La tasa observada emplea estados actuales, no reconstruye la vigencia histórica al cierre de la ventana.

### R02, versión 0.2

La consulta detecta destino inexistente, origen contradictorio, tipo de relación o estado de destino desconocido, y fecha de registro anterior a la emisión. Las cotizaciones maduras afectadas se identifican con el motivo y se excluyen del denominador; el indicador sigue siendo de cobertura parcial, porque la ausencia completa de un vínculo no siempre es detectable. `tests/reporting-quotations-http.php` pasó en QA con esas excepciones, límite inclusivo de la ventana de 30 días, evento un segundo después, y una consulta con ventana de siete días. Pasó también la suite HTTP completa. Archivos modificados: `global/reporting/quotations.php`, `global/reporting/catalog.php` y `tests/reporting-quotations-http.php`. Se mantienen los pendientes de la versión 0.1 y la necesidad de probar en navegador.

### Gráficos y acceso al detalle R02

Se añadieron embudo de emitidas/elegibles/convertidas, tendencia mensual de la tasa y desglose de hasta 12 vendedores ordenados por tamaño de muestra. La tendencia no une meses sin cohorte evaluable; la tasa por mes y vendedor expone numerador y denominador. El selector de clasificación y los accesos desde tarjetas y barras consultan la misma definición SQL y permiten reproducir el detalle. La suite HTTP completa pasó en `db_appu_qa`; la prueba R02 concilia embudo, mes y vendedor con los KPI y comprueba filtros de convertidas e inconsistencias, incluyendo tasa N/D sin elegibles. Se amplió la prueba de navegador, todavía pendiente de ejecución. Archivos modificados: `global/reporting/quotations.php`, `global/reporting/catalog.php`, `ajax/analisis.js`, `tests/reporting-quotations-http.php` y `tests/reporting.browser.cjs`. No se modificó producción.

### Detalle por línea R02

La nueva opción de grano pagina líneas de cotización; indicadores y gráficos conservan grano de cabecera. Se oculta el total de cabecera en las columnas de línea para evitar sumas duplicadas. La cantidad aplicada observada usa aplicaciones activas hacia órdenes y verifica origen, destino, producto y límites de cantidad. Las revertidas no se suman; ausencia de aplicaciones, inconsistencia o sobreaplicación da N/D. La cantidad no acredita cobertura completa y corresponde al momento actual, no necesariamente a la ventana de conversión. Los importes de línea son los guardados, sin atribuirles una conciliación fiscal o de conversión. Si falta el motor de aplicaciones se mantiene el detalle y se informa N/D.

La suite HTTP completa pasó en QA. La prueba R02 cubre dos aplicaciones activas (3 + 2), producto incompatible, reversión, aplicación activa de cotización anulada, ausencia de aplicaciones en factura directa, sobreaplicación (11 sobre 10), paginación, CSV y KPI sin duplicación. Archivos modificados: `global/reporting/quotations.php`, `global/reporting/catalog.php`, `tests/reporting-quotations-http.php` y `tests/reporting.browser.cjs`. Pendientes: comprobación visual, caso sin migración del motor, pruebas de volumen/EXPLAIN y conciliación de importe convertido; ningún cambio de producción.

### Corrección de estado «Atendida» en R02 y análisis R03

La auditoría de R03 detectó que la facturación puede pasar una orden de `Confirmada` a `Atendida`. R02 la clasificaba erróneamente como estado desconocido. Se corrigió tanto el reconocimiento de la conversión como la verificación de sus aplicaciones de línea. La prueba HTTP ahora cambia una orden con aplicaciones activas a `Atendida` y verifica que permanece convertida y conserva cantidad 5; pasó la suite HTTP completa en QA. Archivos modificados: `global/reporting/quotations.php`, `tests/reporting-quotations-http.php` y documentación de reglas. El informe R03 sigue pendiente; se documentaron sus rutas de cumplimiento y la limitación de reservas agregadas antes de implementar cálculos.

### R21: primera versión parcial de saldos y referencias

Antes de completar OTIF, R20 expone cobertura por orden y mantiene N/D las fechas de recepción y el indicador. QA comprueba original capturado, ausencia de captura cuando difiere de la fecha vigente, filtro de cobertura, permisos por sesión y descarga, y diseño en escritorio/móvil. No prueba recepción real ni acredita cumplimiento histórico.

La base local de declaraciones de recepción agrega dos tablas, una API y una sección en la consulta de guías, todavía sin integración de cálculo con R20. La migración aislada contempla seis archivos y once tablas. Las pruebas QA cubren declaración parcial, exceso, guía no entregada, movimiento no conciliado, anulación, fecha futura y que no se generen movimientos de inventario; la API se verifica con reintentos y controles de autorización y CSRF. Dos procesos con una lectura anterior intentan registrar 6 y 5 sobre 10; el segundo se rechaza tras confirmar el primero. En DOM y Chromium a 1366/390 se probaron registro, anulación, solo lectura, respuesta tardía de otra guía, reintentos y texto hostil representado como texto. Chromium usa respuestas simuladas; la API se prueba por separado en HTTP real contra QA. La recepción es declarada por el operador, no constituye por sí sola prueba independiente; aún faltan cobertura de otras rutas, más casos concurrentes y validación integral antes de su uso.

El análisis Semgrep `46328977498` detectó revisiones desactualizadas por cambios en la ruta de órdenes y su dependencia. Se compararon las tres salidas JSON exactas, sus cabeceras y el nuevo registro transaccional parametrizado con las pruebas de alta, conversión, reintento y rollback. Se actualizaron únicamente esas revisiones y la evidencia de sesión extendida para R20. El filtro pasó localmente con el SARIF de esa ejecución anterior; el código nuevo de R20 requiere su propio análisis en GitHub.

La prueba de flujo HTTP en base QA comprueba una orden de 10, guía parcial de 6 sin facturar, facturación posterior sin duplicación, segunda guía de 4 y reversión de ambas. Verifica también que una aplicación sin movimiento concordante no produce saldo supuesto. La prueba transaccional de factura de reserva comprueba la referencia a la guía a través de la factura. La prueba con sesión real comprueba que R21 requiere Ventas y Logística y que descargar requiere exportación; la revisión detectó y corrigió la denegación tardía de la página antes de renderizar. Chromium comprobó la página y el ancho en 1366 y 390 píxeles. Las pruebas no acreditan cobertura histórica ni rendimiento de R21 con datos productivos.

Archivos: `global/reporting/delivery-balances.php`, catálogo y despachador de reportería, menú, endpoint, plantilla de página y pruebas `sales-fulfillment-http.php`, `reserve-invoice-lifecycle.php`, `session-auth-http.php` y `reporting.browser.cjs`. Se reutiliza la regla R03; no se cambió el registro transaccional. La cobertura restante figura en la matriz y reglas de negocio.

La segunda versión añade vista paginada por aplicación: se prueban línea sin aplicación, inconsistencia de movimiento, dos entregas con paginación, reversiones y vínculo de reserva. La regla de formato de saldos se comparte con R03. Se advierte que cantidades de línea repetidas no se pueden sumar; la fecha de aplicación es de registro, no fecha comprobada de recepción. Se mantiene pendiente la medición de volumen y concurrencia.

La siguiente versión añade filtros de cliente y artículo y comparación por cliente para un solo SKU. La prueba HTTP verifica 10 solicitadas frente a 6 y luego 10 salidas, exclusión de una línea sin movimiento verificable, filtro del cliente del gráfico y aislamiento de otro SKU. No prueba todavía una muestra masiva ni la comparación por canal.

La comparación por canal utiliza el valor de la orden o «Sin asignar», conserva el detalle filtrable y no supone el canal de documentos relacionados. La prueba HTTP cubre definición ausente, asignación `MARKETPLACE`, un canal literalmente llamado `Sin asignar`, saldo parcial y filtros de canal; incorpora una cadena SQL como dato. La prueba crea la definición en QA si no existe y la elimina al terminar. En la muestra local de 500 órdenes, 1 500 líneas y 300 aplicaciones, R21 filtró un SKU y concilió 500 solicitadas y 100 salidas en 1 134 ms. Esta prueba de un solo usuario no representa carga, cardinalidades ni el plan real de Hostinger; quedan pendientes concurrencia, volumen y cobertura histórica representativos.

El análisis de atraso actual usa órdenes únicas, no líneas. La prueba HTTP comprueba los límites de 0, 1, 7, 8, 30 y 31 días, la navegación por intervalo y la exclusión de una orden con movimiento no conciliado. No se usa para OTIF ni para afirmar recepción del cliente.

La captura aditiva de compromisos se probó en QA con alta directa, conversión de cotización, edición y reintento sin duplicación. `tests/sales-commitment-history.php` comprueba que una edición histórica no genera un inicial, que una edición sin cambio no agrega evento, que existe un solo inicial y que un rollback revierte el historial; R03 muestra la fecha capturada y oculta el original si la fecha actual no concuerda. El migrador se ejecutó dos veces en base temporal y se comprobó que, antes de instalar la tabla opcional, la captura no impide la operación. Quedan pendientes concurrencia específica, datos reales representativos y recepción por el cliente.

Seguridad: el análisis Semgrep de la versión anterior señaló revisiones desactualizadas tras añadir permisos previos al renderizado y a la respuesta. Se cotejaron las tres ubicaciones exactas del análisis `46303650390`: el control de rutas y resolución de recursos de la plantilla, y la serialización JSON con sus cabeceras se mantienen; la prueba de sesión real verifica la nueva denegación. Se actualizaron únicamente esas tres referencias y huellas al código `46fe8f6`, conservando dependencias y pruebas existentes. El mismo resultado SARIF pasó localmente con 258 hallazgos revisados y cero sin revisar. El análisis del siguiente commit aún debe ejecutarse y no se considera acreditado por ese resultado anterior.

### Primera versión local R03

El reporte pagina líneas de órdenes, muestra compromiso actual, salida física y saldo solo cuando las aplicaciones y movimientos concuerdan, y mantiene N/D para compromiso original y reserva individual. Disponibilidad agregada del almacén requiere `inventory.view`. Una aplicación o movimiento incoherentes, documentos sin líneas o sin aplicación y aplicaciones huérfanas se señalan como evidencia incompleta; no se atribuyen cantidades. Las guías facturadas no se suman dos veces. La fecha del comprobante no se presenta como recepción del cliente.

`tests/sales-fulfillment-http.php` pasó con orden de 10, salida de 6, facturación de la guía sin duplicación, salida adicional de 4, reversión de ambas, factura directa, movimiento sin línea, aplicación ausente y factura de reserva sin cadena reconstruida. La suite HTTP completa pasó; `tests/session-auth-http.php` con sesión real verificó permisos de ventas, de exportación y que no se muestre disponibilidad sin inventario. Archivos: `global/reporting/sales-orders.php`, `global/reporting/catalog.php`, `global/reporting/query.php`, `global/sidebar-navigation.php`, `tests/sales-fulfillment-http.php`, `tests/session-auth-http.php` y `tests/reporting.browser.cjs`.

R03 permanece parcial: faltan captura del compromiso original y sus modificaciones, tratamiento de datos históricos con vínculos ausentes, KPI de vencimiento/cumplimiento, agrupación por estado y período, pruebas adicionales de varias líneas, volumen y EXPLAIN, revisión visual y prueba sin migración. Las pruebas descritas no prueban cobertura histórica completa. No se modificó producción.

### R03: trazabilidad de factura de reserva

La consulta admite la cadena orden → aplicación `BILLING` → línea de factura de reserva → aplicación `FULFILLMENT` → línea de guía → movimiento físico. Exige que la factura de reserva vigente cubra las líneas de la orden, una aplicación verificable por línea de factura, artículos y almacén concordantes y cantidades sin sobreaplicación. Mapeos repartidos, vínculos huérfanos, documentos sin líneas y movimientos faltantes permanecen N/D. No se usa la coincidencia de producto como sustituto de una aplicación, ni se suman etapas de facturación como entrega.

`tests/reserve-invoice-lifecycle.php` ejecutado en `db_appu_qa` comprobó reserva sin aplicación, aplicación parcial, aplicación de guía huérfana, mapeo de una línea de factura repartido entre dos líneas de orden, reserva válida sin salida, entregas de 4 y 6, movimiento sin vínculo y reversión de cada guía. La suite HTTP completa también pasó. Archivos modificados: `global/reporting/sales-orders.php`, `tests/reserve-invoice-lifecycle.php` y esta documentación. La cobertura sigue siendo parcial para históricos o combinaciones que no conserven una cadena completa; falta revisión visual y prueba de volumen. Sin cambios en producción.

### R03: indicadores y períodos

Las órdenes se clasifican por sus líneas como sin salida, parciales, completas, anuladas o sin evidencia suficiente. Los indicadores de abiertas, parciales, completas y vencidas cuentan órdenes únicas; el vencimiento usa solo el compromiso actual, órdenes confirmadas y saldos verificables. La barra semanal agrupa por fecha de emisión, conserva el rango consultado y permite abrir el detalle. Las pruebas HTTP cubrieron vencimiento, exclusión por evidencia insuficiente, parcial, completa, anulada, filtros y límites semanales; el ciclo de reserva comprobó que una orden con dos líneas cuenta una sola vez. Pasó la suite HTTP. La revisión visual y el compromiso original siguen pendientes.

### Preverificación de migraciones para Hostinger

La lectura por SSH identificó ERP `434bd3176159e880e1e35745178008f7ee9a526d`, 85 migraciones registradas y ninguna pendiente en ese árbol. Existen dos archivos de diagnóstico no rastreados que deben preservarse. Se detectó que la migración de anulaciones de demanda ordenaba antes que la creación de observaciones; se renombró a `20261129_z_create_demand_cancellations.sql` antes de cualquier aplicación en producción. `tests/reporting-migration-order.php` creó una base local temporal con las tablas padre y el historial anterior simulado, ejecutó el migrador real con las cuatro migraciones nuevas, verificó ocho tablas y dos permisos, y repitió la ejecución sin cambios. La base temporal se eliminó al terminar. La prueba también se añadió a `tests/run-smoke-qa.cmd`.

Esta prueba de dependencia no sustituye una verificación de esquema de Hostinger, respaldo restaurable, QA visual, revisión de desempeño ni plan de reversión. No se han ejecutado las migraciones ni desplegado la reportería en producción.

### Protección del resultado de QA ante caída de conexión

Una ejecución con MariaDB local apagada mostró que `global/connection.php` terminaba un proceso CLI con código 0 incluso cuando la conexión fallaba; el lote podía seguir y mostrar `PASS`. Esa ejecución se descartó. Se restableció el archivo de conexión original para preservar sus controles de seguridad revisados. `tests/run-smoke-qa.cmd` captura la salida y exige fin exitoso, marcador de suite completa y ausencia de errores de conexión; `tests/smoke-result-guard-test.php` comprueba esos criterios con casos válidos e inválidos. La prueba de migración también se ejecuta antes de la suite. Se inició el servidor local de QA y se volvió a ejecutar la regresión.

La segunda ejecución, con conexión operativa y los nuevos controles al comienzo, terminó con `PASS smoke suite`; pasaron también el caso aislado de migraciones y el nuevo test DOM `tests/reporting-stacked-ui.test.cjs`, que verifica escape de texto y filtros del gráfico semanal. La suite previa de interfaz tenía 145 pruebas aprobadas; el test DOM nuevo se ejecutó por separado. Las pruebas DOM no sustituyen la revisión visual en navegador.

### Revisión de alertas de seguridad

El análisis inicial de GitHub identificó llamadas de construcción de interfaz y respuestas JSON para revisión. Se cambió la inserción de varios elementos por `appendChild` sobre nodos existentes y se repararon textos con caracteres dañados. `tests/reporting-stacked-ui.test.cjs` comprueba que el contenido hostil de encabezados y filas queda como texto y que los filtros del gráfico se conservan. `tests/reporting-security-http.php` ejercita los cuatro endpoints de inventario/reportes con texto hostil en QA y comprueba que las respuestas sean JSON con `X-Content-Type-Options: nosniff`. La suite HTTP completa pasó. Archivos: `ajax/analisis.js`, `global/reporting/demand.php`, `modules/inventory/demand-observation.php`, `tests/qa-http-client.php`, `tests/reporting-security-http.php`, `tests/reporting-stacked-ui.test.cjs` y `tests/run-http-qa.ps1`.

Las pruebas aportan evidencia para la revisión, no son una aprobación automática de hallazgos. El escaneo y la identificación exacta de las alertas pendientes deben repetirse sobre el commit definitivo antes de plantear cualquier publicación.

En el escaneo `46300456258` las llamadas de interfaz corregidas dejaron de aparecer y quedaron cinco observaciones de `echoed-request` en respuestas JSON. Se revisaron su contexto, cabeceras, permisos y consumidores en `docs/security/reporting-json-review-20261129.md`. Se registraron únicamente esas cinco identidades exactas con hashes de código, dependencias y pruebas; el verificador ejecutado contra el artefacto de ese escaneo informó 258 revisiones exactas y cero hallazgos sin revisar. Esto no elimina los resultados del informe ni acredita ausencia de vulnerabilidades. Queda por verificar el siguiente escaneo de GitHub con el manifiesto actualizado.

### Revisión de navegador recuperada

Se localizó la instalación existente de Playwright y Chromium y se incorporó la opción `APPU_REPORTING_BROWSER_QA=1` al ejecutor HTTP, que controla el ciclo de vida del servidor QA. La suite HTTP completa y `tests/reporting.browser.cjs` pasaron en 1366 y 390 px: catálogo, filtros, limpieza, estado vacío, R02 con selección de ventana y detalle por línea, R03, Kardex, trazabilidad, calidad y demanda, sin errores JavaScript ni desbordamiento de página. El gráfico semanal con datos y su filtrado se comprobaron por separado en DOM; esta ejecución de navegador no acredita su apariencia con una muestra real de órdenes. No se utilizó producción.

### Volumen inicial de R03

`tests/reporting-orders-volume.php` creó en una transacción de QA 500 órdenes confirmadas con tres líneas cada una y verificó 1 500 líneas, 500 órdenes únicas, dos páginas y la conciliación del gráfico semanal. Una primera muestra sin entregas tardó 533 y 539 ms. En una segunda muestra se añadieron 100 guías con 300 aplicaciones y 300 movimientos: la consulta identificó 400 órdenes abiertas y 100 completas y tardó 1 032 y 1 057 ms en dos páginas. Cada transacción se revirtió y la prueba quedó incorporada al smoke QA. No es una medición de Hostinger ni cubre todavía volumen de facturas de reserva o concurrencia; siguen pendientes límites operativos antes de desplegar.

En otra ejecución de la misma muestra mixta, las dos páginas tardaron 1 157 y 1 054 ms. `EXPLAIN FORMAT=JSON` de la consulta real de resumen de R03 mostró 189 accesos a tablas en el plan, 175 con clave seleccionada y 14 exploraciones completas, incluyendo tablas derivadas. Estos conteos son del plan local y no equivalen a 189 tablas distintas. La expansión y la repetición de consultas requieren revisión de rendimiento antes de promoción; faltan perfiles con muchas facturas de reserva, concurrencia y un plan representativo del servidor de destino.

Se redujo la repetición del resumen calculando los indicadores de órdenes en una sola agregación y reutilizando la misma agrupación semanal para ambos gráficos. En tres ejecuciones posteriores de la misma prueba local, las páginas tardaron 726/744, 780/739 y 911/912 ms; `EXPLAIN` del resumen mostró 77 accesos, 70 con clave y 7 exploraciones completas, incluyendo derivadas. La prueba verifica el número de órdenes, líneas, aplicaciones, movimientos y totales del gráfico. Las mediciones pueden estar afectadas por otras pruebas locales y no son una garantía de capacidad: siguen faltando facturas de reserva a volumen, concurrencia controlada y plan de Hostinger.

### Regresión consolidada y espera de navegador

Se ejecutó `tests/run-http-qa.ps1` completo contra `db_appu_qa`, con `APPU_REPORTING_BROWSER_QA=1` y `APPU_SALES_CYCLE_BROWSER_QA=1`: **PASS** para rutas, maestros, ventas, compras, inventario, finanzas, R01/R02, Kardex de 10 000 movimientos, R03/R21 con volumen, R04, R10/R11, R22/R30/R31/R33 e incidencias. La muestra más reciente de R03/R21 tuvo 500 órdenes, 1 500 líneas y 300 aplicaciones/movimientos; las páginas observadas tardaron 804/833 ms y R21 916 ms. El plan de resumen reportó 79 accesos a tablas, 72 con clave y 7 escaneos completos, incluidas derivadas. Son mediciones locales de una muestra sintética de QA, no un benchmark de Hostinger ni evidencia de cobertura productiva.

La primera repetición agotó el timeout de navegación del browser QA. Las pruebas ahora esperan `domcontentloaded` en lugar de la carga completa de recursos externos; al repetir la suite consolidada, Chromium aprobó catálogo, filtros, limpieza, estado vacío y diseño adaptable, además del ciclo comercial en escritorio y móvil. No se modificó el código de producción ni se usó producción para la validación. R04 también aprobó fecha de emisión discordante con el documento, vínculo ambiguo, reintento, cobertura, auditoría y CSV. La integración visual no certifica por sí sola el cálculo de todos los reportes ni elimina sus brechas de cobertura registradas en la matriz.

## Auditoría de estandarización frente a los requisitos

| Requisito | Estado | Evidencia y brecha |
|---|---|---|
| Una página nativa con patrón común | Parcial | `views/reportes/analisis.php` y `ajax/analisis.js` reutilizan encabezado, filtros, KPIs, gráficos, tabla, paginación, estados y permisos para los 14 códigos registrados; faltan 22 de R01–R36. |
| Contrato, filtros y acceso comunes | Parcial | `modules/reportes/consulta.php` usa GET, sesión, permiso de dominio y exportación; `global/reporting/query.php` restringe filtros, fecha (máximo 366 días), selección, orden y paginación, ejecuta lectura `REPEATABLE READ` y emite metadatos. La cobertura de pruebas pertenece solo a los servicios existentes, no a los 36 reportes. |
| KPI explicables y detalle | Parcial | El patrón muestra unidad, muestra/denominador cuando el servicio lo proporciona y estados N/D/cobertura. R02 permite abrir el detalle desde las tarjetas de conversión y duración aplicando los filtros de cohorte; no se ha demostrado navegación al detalle para todos los KPI de los 14 reportes. |
| Exportaciones estándar | Implementado en el patrón común; validación documental parcial | CSV, XLSX y PDF usan la consulta común y mantienen filtros, alcance y límites; `reporting-http.php` prueba CSV, estructura ZIP/OOXML, neutralización de fórmulas y estructura básica/firma PDF. No se ha comprobado apertura completa en Excel/LibreOffice ni legibilidad visual de PDF para todos los anchos y volúmenes. R36 y reportes aún no conectados siguen pendientes. |
| Catálogo funcional | Incompleto | El catálogo y el dispatcher tienen 14/36 servicios: R01–R04, R08–R11, R20–R22, R30–R31 y R33. Pendientes: R05–R07, R12–R19, R23–R29, R32 y R34–R36. El estado individual y sus dependencias constan en `01-matriz-cobertura.md`; no se declara completa ninguna cobertura parcial. |
| Manuales/entregable final | Pendiente | No existen todavía `docs/reporting/README.md` ni `docs/reporting/resultado-final.md`, exigidos por la especificación. |
| Verificación productiva | Parcial y solo visual | En la pestaña autenticada compartida se leyó `/views/reportes/analisis?report=R02`: carga el reporte seleccionado, filtros, corte/fuente, estado de cobertura parcial, tabla paginada, enlace al documento y CSV. La muestra visible tiene una cotización en cohorte inmadura; conversión y duración aparecen N/D con muestra 0, no como métricas exitosas. No se enviaron formularios, no se descargó CSV ni se verificaron los otros reportes en producción. |

**Conclusión de estandarización:** el armazón común está probado en QA para los reportes conectados y R02 ya se observa seleccionado en la sesión productiva compartida; la iniciativa todavía **no cumple la aceptación integral**. Permanecen la cobertura de 22 reportes, los enlaces de detalle incompletos, exportaciones XLSX/PDF, manual y checklist final, más verificación autenticada por reporte, permisos y formatos. No se hizo ninguna escritura, exportación ni cambio de producción en esta revisión.

**Nota cronológica pendiente:** `05-plan-despliegue.md` y `Downloads/Avance.md` registran el hotfix del enrutamiento como 2026-12-05, fecha posterior al corte declarado de este registro (2026-12-04). La pantalla actual acredita que R02 está seleccionado, pero no resuelve por sí sola la fecha exacta ni el procedimiento de publicación; reconciliar esos registros antes de cerrar el expediente de despliegue.

### Estandarización de perfiles y regresión visual - 2026-12-05

- En Gestión, los permisos por categoría ahora se presentan en una grilla CSS adaptable con tarjetas, opciones alineadas y foco visible; en escritorio se distribuyen en columnas y en móvil se apilan sin desbordamiento. La selección por módulo y el contador existente permanecen funcionales.
- `management-ui.test.cjs`: PASS para grupos, opciones, selección por categoría y contador.
- `npm --prefix tests test`: PASS, 148/148 pruebas UI.
- `tests/run-http-qa.ps1` con Browser QA de reportería: PASS; incluye regresión HTTP, Chromium a 1366 y 390 px, y aserciones de grilla y desbordamiento en Gestión.
- `tests/run-http-qa.ps1 -RealSession`: PASS para inicio de sesión, CSRF, permisos concedidos/revocados y sesión inactiva.
- Alcance local QA únicamente. No se desplegó, no se cambió la base de producción ni se ejecutaron operaciones transaccionales.
- Esto homologa la pantalla de perfiles/permisos, no certifica que todas las pantallas del ERP compartan ya el mismo patrón visual. La cobertura funcional sigue en 14/36 reportes y la validación visual completa de XLSX/PDF continúa pendiente.

### Primera versión local R01

R01 0.1 integra consulta por documento y moneda, estado comercial y fiscal registrado, clasificación de cobertura, base ERP conciliada, indicadores y tendencia por moneda. `tests/reporting-sales-net-http.php` verificó factura PEN 100, boleta PEN 50 y nota PEN 20 → 130; factura USD 50 separada; anticipos, nota de anticipo, anulado, rechazado, falta de estado fiscal, descuento global, líneas inconsistentes y origen ausente. También probó moneda incompatible, origen con descuento, origen de otro período sin líneas conciliables y notas que exceden la base considerando los alias MN/PEN. La suite HTTP completa pasó; la sesión real comprobó permisos de consulta y exportación, y Chromium verificó filtros y adaptación a 1366/390 px. Los datos de prueba se retiraron de QA.

Archivos modificados: `global/reporting/sales-net.php`, `global/reporting/catalog.php`, `global/reporting/query.php`, `global/sidebar-navigation.php`, `tests/reporting-sales-net-http.php`, `tests/run-http-qa.ps1`, `tests/session-auth-http.php` y `tests/reporting.browser.cjs`. R01 es parcial: falta cotejar XML/CDR y ambiente, tratar descuentos y redondeos, detalle por línea con impuestos históricos, filtros y gráficos restantes, comparación de períodos y pruebas de volumen. Los ejemplos no validan SUNAT ni datos reales. Sin cambios productivos.

### QA de exportaciones comunes - 2026-12-05

- PDF: se ajustan celdas al ancho, se dividen tablas anchas en grupos con identificador repetido, se conserva el texto completo, se repiten encabezados y se usa la fecha de generacion de los metadatos. Las filas ordinarias se mantienen juntas.
- `tests/reporting-export-inspect.py`: PASS, con fixture sintetica de 90 filas, seis columnas y diez paginas; abre XLSX con openpyxl, confirma cadenas tipo formula y valores acentuados; abre PDF con PyMuPDF y verifica paginas, encabezados, contenido y limites de pagina. Se inspecciono visualmente la hoja de contacto completa y la primera y ultima pagina ampliadas.
- `tests/run-http-qa.ps1`: PASS despues de la modificacion, incluida exportacion por HTTP y regresion de los flujos existentes. Estos resultados son locales y no acreditan rendimiento de produccion ni todos los posibles datos, informes y permisos.

### Continuación R04 en QA - 2026-12-05

- Implementado en la rama local: enlace desde cada cotización existente del reporte R04 a su grafo de trazabilidad, mediante la misma ruta usada en R02. Las filas sin cotización no reciben un enlace ficticio. La navegación sigue sujeta a los permisos de destino y no forma parte de la exportación.
- `tests/reporting-sales-cycle-http.php` comprueba una solicitud con dos cotizaciones: duraciones de 1 y 3 horas dan mediana 2, p90 3 y muestra de dos pares; la cobertura de solicitudes cuenta una solicitud vinculada entre dos abiertas. Verifica también los enlaces reales y conserva los casos de fecha inconsistente, duplicación y reintento.
- `tests/run-http-qa.ps1 -SalesCycleHttpOnly`: PASS, tanto antes como después del enlace. Con `APPU_SALES_CYCLE_BROWSER_QA=1` pasó la revisión de captura, vínculo y vista adaptable. La suite `tests/run-http-qa.ps1` completa pasó en QA, incluida la regresión de ventas, compras e inventario y el Kardex sintético de 10 000 movimientos. `tests/reporting-export-inspect.py`: PDF de diez páginas y XLSX abiertos y comprobados.
- Cada tarjeta de R04 lleva a la población correspondiente mediante el filtro validado `cycle_scope`; tabla, KPIs, gráficos y CSV reflejan la selección. HTTP QA prueba pares válidos y ambiguos, denominador cero, varios pares por solicitud, exportación y rechazo de selección no válida. Chromium comprueba la interacción de tarjetas en escritorio y móvil. La suite HTTP general citada arriba se ejecutó antes de esta última modificación; el cambio posterior se comprobó con la prueba focalizada HTTP y de navegador.
- Archivos de este avance: `global/reporting/sales-cycle.php`, `global/reporting/catalog.php`, `tests/reporting-sales-cycle-http.php`, `tests/sales-cycle.browser.cjs`, reglas y este plan. Sin migraciones nuevas ni cambios en producción. El reporte continúa parcial: faltan otras etapas del ciclo, revisión de seguridad y conciliación de la rama con el master vigente antes de cualquier integración o despliegue.

### Primera versión local R16 - 2026-12-05

- Se conectó el seguimiento de órdenes de compra al catálogo y al menú. Reutiliza el cálculo de recepciones del ERP, conservando el grano por línea y mostrando N/D ante ambigüedades o recepción inválida. Ahora hay 15 servicios conectados; ninguno queda certificado integralmente solo por existir.
- `tests/run-http-qa.ps1 -PurchaseHttpOnly`: PASS para recepción parcial 4/10, factura de proveedor, recepción restante, reversión, SKU repetido, recepción negativa sintética y CSV filtrado. `-RealSession`: PASS para acceso autorizado y denegación sin permisos de compras o exportación. `APPU_REPORTING_BROWSER_QA=1` con modo focalizado de compras: PASS para catálogo y vista adaptable a 1366/390. La suite HTTP completa pasó antes de añadir la última verificación negativa y el CSV; el modo focalizado se repitió después de esos cambios.
- Archivos: `global/reporting/purchase-orders.php`, catálogo, consulta, navegación, pruebas de compras, sesión, navegador y ejecutor QA, matriz y reglas. No hay migraciones nuevas ni cambios productivos. Pendientes: importes y monedas, almacén destino, compromiso original, órdenes vencidas, pruebas de datos históricos huérfanos, XLSX/PDF y volumen, revisión de seguridad y conciliación con master. La asignación indirecta por SKU no prueba trazabilidad completa en históricos.

**Ampliación posterior:** R16 contrasta cada recepción activa atribuible con los movimientos de entrada por documento, artículo y almacén; las diferencias producen N/D. Añade tarjetas y filtros para órdenes con alguna línea pendiente verificable y órdenes vencidas según fecha prevista actual, con días de atraso por línea. `-PurchaseHttpOnly` pasó con movimiento alterado y restaurado en QA, recepción parcial, fecha vencida sintética y filtro inválido; Chromium comprobó el filtro de tarjeta a 1366/390. La suite completa anterior no se repitió después de esta ampliación. Siguen pendientes compromiso original y OTIF, importes, destino, históricos huérfanos, volumen, XLSX/PDF, seguridad y conciliación de rama.

**Importes monetarios:** con `reports.cost.view`, R16 muestra importe pendiente proporcional sin IGV por línea y lo agrupa por moneda original, con cobertura de líneas. Compara la base de la cabecera con todas las líneas y valida cantidades, precios y descuentos; si la base, la moneda o el saldo no son verificables devuelve N/D. `-PurchaseHttpOnly` pasó para PEN y USD separados, base discrepante, moneda desconocida y coincidencia indicador/detalle. `-RealSession` pasó para lectura sin costo, autorización de costo y exportación sin costo. Archivos adicionales: servicio R16, `tests/purchase-process-http.php`, `tests/session-auth-http.php` y reglas. El saldo monetario no es una cuenta por pagar y depende de la cobertura física ya documentada; faltan pruebas de volumen, históricos, XLSX/PDF y revisión de seguridad antes de integrar o desplegar.

Después de incorporar los importes se ejecutó `tests/run-http-qa.ps1` completo: PASS de ventas, compras, inventario, finanzas y servicios de reportería existentes en base QA. No demuestra rendimiento o conciliación con los datos de producción.

La revisión de Chromium posterior a los importes pasó en escritorio y móvil; verifica navegación, filtro y ausencia de desbordamiento de página, no todos los valores monetarios visuales.

### Tablero ejecutivo R32 local - 2026-12-05

- Inicio utiliza la vista de R32 y el mismo endpoint que el catálogo; para perfiles sin `reports.view` se muestra una bienvenida sin indicadores. Se retiró la consulta independiente de ventas y las tarjetas de dominios no autorizados del inicio anterior.
- R32 combina servicios R01/R03/R08/R20 en una misma transacción de lectura, aplicando permisos por dominio y de costos. El rango corresponde a ventas y órdenes; inventario es actual. Las limitaciones de cada fuente acompañan el resultado. OTIF permanece N/D cuando R20 no acredita recepción.
- `tests/reporting-sales-net-http.php`: PASS de conciliación de indicadores de R32 con R01 y R08, fuentes y CSV. `-RealSession`: PASS para ausencia de permisos, inventario sin costos, inicio restringido y exportación. Chromium a 1366/390 verificó que Inicio carga R32 y el corte. La suite HTTP general pasó tras integrar el inicio; las comprobaciones focalizadas posteriores cubrieron el CSV y la versión final. Cambios: `views/home.php`, vista común, `global/reporting/executive.php`, catálogo, consulta, navegación y pruebas.
- Pendiente: canales y excepciones accionables, cobertura integral de KPI, rendimiento representativo, validación de XLSX/PDF, revisión de seguridad y reconciliación de la rama con el master actual. El cambio de Inicio es local y no se desplegó.

**Excepciones de R31:** el tablero lista las reglas autorizadas con excepciones para stock maestro, saldos fuera de rango y moneda de notas, con enlace a cada regla y universo propio. Comparten la función de conteo de R31. `tests/reporting-quality-http.php` comprobó conciliación de las tres reglas, vínculo y exportación sin IDs de detalle; la suite HTTP completa pasó. `-RealSession` verificó una excepción sintética visible con permisos de inventario y auditoría, su ausencia sin auditoría y la exclusión de reglas de ventas. Es una selección de reglas actuales, no un historial filtrado por período ni un certificado de integridad total. Quedan pendientes el resto de reglas, pruebas con volumen representativo y revisión de seguridad.

### Primera versión local R35 - 2026-12-05

- Se agregó el cruce parcial de demanda observada y stock actual por SKU–almacén–canal, reutilizando el alcance de R11 y sin agregar saldos repetidos entre canales. Las posiciones sin demanda y las observaciones sin posición de stock conservan N/D donde corresponda. Ventas, pedidos, compras abiertas, cobertura y cuadrantes siguen pendientes.
- `tests/reporting-demand-stock-http.php`: PASS para dos almacenes, dos canales, reintento, anulación, SKU sin demanda, demanda sin posición de stock, reserva compartida, filtros, ordenamiento inválido, detalle R11 y CSV. `-RealSession`: PASS para permisos de ventas e inventario y restricción de exportación. Chromium a 1366/390 verificó R35 y restauración de filtros de enlaces R11/R31. La suite HTTP completa con Chromium pasó antes de corregir los enlaces; luego se repitieron las pruebas focalizadas y navegador.
- Se corrigió la restauración validada de filtros en los enlaces de R32 y R35; la lista permitida por reporte conserva los enlaces de series R33. Archivos: servicios `demand-stock.php` y `demand.php`, catálogo, consulta, navegación, `ajax/analisis.js`, pruebas y documentación. Sin migración nueva ni despliegue. Pendientes además XLSX/PDF, volumen, seguridad y conciliación con master.

**Pendientes de órdenes:** R35 reutiliza la clasificación por línea de R03 para órdenes vigentes emitidas hasta hoy, sin limitarse al período de las observaciones. El pendiente por SKU–almacén se comparte entre canales y queda N/D si hay alguna línea inconsistente. Se añadió un alcance explícito equivalente a R03 y filtros de SKU/almacén para el detalle. `-DemandStockHttpOnly` comprobó una orden anterior al período, salida parcial, movimiento inconsistente, orden anulada y conciliación con R03; sesión real y Chromium también pasaron. `tests/reporting-orders-volume.php` pasó con 500 órdenes y 1 500 líneas; R35 tardó 1 190 ms en esa muestra sintética local, no es una garantía de rendimiento en producción. Pendientes ventas, compras abiertas, históricos sin identificar, cobertura/cuadrantes, seguridad y volumen representativo.

**Compras sin destino:** R35 reutiliza el alcance por línea R16 de OC vigentes hasta hoy cuando el usuario tiene permiso de compras; agrupa por SKU y no asigna almacén ni canal. Muestra una fila sin destino si no existe posición conocida y deja N/D el SKU ante líneas inconsistentes. R16 marca como inconsistente el estado atendido con recepción incompleta. La suite HTTP completa pasó en QA con órdenes antiguas, canales/almacenes múltiples y 500 órdenes de venta; `-PurchaseHttpOnly` comprobó ausencia de destino, recepción parcial, factura de reserva, reversión, duplicados y conciliación con R16. `-RealSession` comprobó la denegación sin permiso de compras. Los 1 319 ms observados en la muestra de volumen no incluyen un volumen representativo de OC. Pendientes ventas, cobertura, umbrales, revisión de seguridad y pruebas de escala reales; no se modificó producción.

Chromium verificó posteriormente el enlace R35 → R16 con alcance y SKU restaurados en escritorio y móvil; `-PurchaseHttpOnly` se repitió con la comprobación de que la fila sin destino no inventa tampoco un pendiente de venta por almacén. Ambas pruebas pasaron en QA.

**Volumen facturado bruto:** R35 reutiliza la clasificación de R01 para facturas y boletas, agrupa unidades por SKU y almacén registrado y cuenta por separado las líneas de comprobantes no conciliados. No resta notas de crédito ni afirma ventas netas o salidas físicas. `-SalesNetHttpOnly` pasó con comprobantes aceptados, observados, rechazados, anulados, anticipos, descuentos y notas; comprobó también que dos canales no multiplican el volumen y que R01 abre con el SKU y almacén. `-RealSession` confirmó que R01 no expone identificadores ni permite filtrar almacén sin permiso de inventario. La suite HTTP completa y Chromium 1366/390 pasaron; en la muestra sintética de 500 órdenes y 1 500 líneas R35 tardó 2 315 ms, sin volumen representativo de comprobantes ni OC. Pendientes ventas netas por línea, cobertura, cuadrantes, escala y revisión de seguridad. Sin despliegue productivo.

**Devoluciones físicas:** R35 presenta separadamente notas por motivo de devolución con evidencia de movimientos conciliada; las notas financieras no cuentan. Las pruebas HTTP pasaron en QA con nota financiera, devolución compatible, dos canales, filtro por almacén, nota fiscal rechazada, cantidad incompatible, movimiento faltante y movimiento de artículo ajeno. La suite HTTP completa y Chromium 1366/390 pasaron; la muestra de 500 órdenes y 1 500 líneas tardó 3 006 ms en R35, sin volumen representativo de notas ni movimientos. No acredita lote ni saldo de origen y no calcula ventas netas. Falta revisión de seguridad y escala. Sin cambios productivos.

**Detalle Kardex:** R35 añade un vínculo R09 por SKU y almacén reconocido, conservando las fechas. `-DemandStockHttpOnly` comprueba el enlace, su alcance y un movimiento real de salida en QA. Chromium a 1366/390 confirmó que el formulario restaura y envía los filtros; durante la prueba se corrigió la ausencia del campo de artículo en R09. R09 usa fecha de registro, diferente de la fecha de emisión del comprobante; se muestra la advertencia. No se cambió el cálculo de saldos ni se desplegó.

**Serie R33 de respuesta de cotización:** `-SalesCycleHttpOnly` verificó en QA la mediana y muestra mensuales contra R04, cobertura por pares vinculados, versión metodológica 0.2 y CSV. `-RealSession` confirmó acceso por ventas, ocultación de la opción sin permiso, N/D sin datos y bloqueo de exportación sin `reports.export`. Chromium a 1366/390 verificó la selección de la serie y el enlace al período de R04. No se midió rendimiento con volumen representativo ni se acreditó cobertura histórica completa. Sin cambios en producción.

**Serie R33 de ventas:** `-SalesNetHttpOnly` concilió cada moneda con R01, comprobó moneda obligatoria/inválida, CSV y un período con comprobante rechazado que debe quedar N/D. `-RealSession` verificó la denegación sin ventas, que el selector no se expone y que un perfil autorizado puede consultar una serie vacía. Chromium a 1366/390 comprobó la selección de USD y el enlace a R01 con fechas y moneda. Los estados fiscales se toman del ERP y no acreditan XML/CDR; falta volumen representativo. Sin producción.

**R05 por canal:** `-SalesNetHttpOnly` verificó en QA bases por PEN/USD, nota aplicada al canal del origen, nota emitida en mes distinto con signo negativo, ausencia de canal y código literal «Sin asignar», cobertura y detalle R01 ampliado a todos los canales. Comprobó CSV y firmas de archivos XLSX/PDF; no se inspeccionó visualmente cada exportación. `-RealSession` verificó permisos de ventas y exportación; Chromium a 1366/390 revisó filtros y diseño adaptable. Faltan unidades netas, pedidos, ticket, margen, pruebas de escala y conciliación de canales históricos. Sin producción.

**R05 por artículo:** la opción de detalle agrupa bases de línea por SKU, canal, mes y moneda. `-SalesNetHttpOnly` pasó con dos SKU, nota de crédito, SKU repetido en una factura y línea sin artículo; confirmó que KPI y gráfico siguen el universo documental y que el detalle R01 recibe el ID. Chromium a 1366/390 comprobó el selector. La línea de nota no se concilia con una línea específica del origen; cantidades netas, pedidos, ticket, margen y escala representativa siguen pendientes. Sin despliegue.

El mismo caso HTTP comprobó las unidades facturadas brutas: suma las líneas de factura repetidas, no resta la nota y deja N/D si falta artículo. El historial de unidades de medida y las unidades netas continúan sin acreditar.

### Conciliación de corrección fiscal R01 - 2026-12-06

- Se incorporó a la rama local la corrección ya publicada de comparación de tipos y relaciones fiscales de facturas, boletas y notas (cambio de referencia `1dd3d05`). El objetivo es evitar que R01 y los reportes que usan su fuente pierdan la aceptación de una nota por diferencias de intercalación. Archivos: `global/reporting/sales-net.php` y `tests/reporting-sales-net-http.php`.
- QA local `tests/run-http-qa.ps1 -SalesNetHttpOnly`: PASS. La prueba fuerza `utf8mb4_unicode_ci` en la conexión y verifica con y sin filtro de tipo que la nota aceptada de prueba se concilie con su factura de origen y tenga base neta -20. La suite focalizada también comprueba R05 y otros consumidores de R01. No acredita todos los esquemas, colaciones o condiciones reales.
- No se aplicaron migraciones ni se desplegó. La rama sigue sin conciliar por completo con la versión productiva; la revisión de seguridad, volumen y aceptación de los reportes permanece pendiente.

### Comprobación adicional de R05 y conciliación de rama - 2026-12-12

- `tests/run-http-qa.ps1 -SalesNetHttpOnly`: PASS en QA después de ampliar `tests/reporting-sales-net-http.php`. Con la conexión en `utf8mb4_unicode_ci`, tanto el detalle de canal/mes como el detalle por SKU deben conservar dos documentos conciliados, la nota de 20 y la base neta de 80. La primera ejecución de la prueba nueva rechazó un valor de filtro inventado (`document`); se corrigió para usar la opción vacía real del catálogo y se repitió exitosamente.
- La misma suite verifica la base media de comprobantes, excluyendo las notas del promedio; participación por moneda y mes, su denominador antes de paginación y N/D para grupos con saldo neto negativo. Son cifras de documentos conciliados, no ticket neto ni participación de toda la operación.
- La ejecución general iniciada el 6 de diciembre emitió resultados parciales favorables, pero su sesión ya no está disponible y no se recuperó su código de salida. No se acredita como suite completa aprobada después del último cambio. No se ejecutó esta vez una prueba visual, de sesión real ni de seguridad completa.
- `git fetch --no-tags origin master` confirmó `origin/master` en `65dacff91c495fd9a0c31831cbc3144f4177eaa5` y HEAD local en `c7b3651`. Hay 17 archivos modificados a la vez en el árbol local y en los cambios de master; véase `05-plan-despliegue.md`. No se mezclaron ni sobrescribieron cambios y no se actuó en producción.
# R07: primera versión local — 2026-12-12

- Se agregó reporte por nota y menú, reutilizando clasificación R01, con motivo, comprobante de origen, estados, importe por moneda, cobertura, tendencia y enlace al grafo documental. No registra operaciones ni modifica existencias. Archivos nuevos o modificados: `global/reporting/credit-notes.php`, catálogo, consulta común, navegación, `tests/reporting-sales-net-http.php`, `tests/session-auth-http.php` y `tests/reporting.browser.cjs`.
- `-SalesNetHttpOnly`: PASS para nota conciliada de 20, origen ausente, nota de anticipo, gráfico, enlace y CSV; datos sintéticos locales. La primera ejecución tuvo un error en el propio test por leer la posición JSON en vez del cuerpo CSV; corregido y repetido. `-RealSession`: PASS, incluyendo denegación de página y endpoint sin ventas y de CSV sin permiso de exportación, y consulta autorizada vacía.
- La prueba completa de navegador llegó a la pantalla R07 a 1366 px y comprobó el estado vacío y ausencia de desbordamiento, pero **falló más adelante** con errores JavaScript `Cannot read properties of undefined (reading 'define')` y `select2 is not a function`. Una solicitud independiente a la URL CDN de Select2 devolvió HTTP 200; eso no prueba que el navegador lo haya cargado correctamente. No se determinó la causa ni se completó la vuelta móvil; no afirmar validación visual completa. No se ejecutó la suite HTTP general ni revisión de seguridad completas después de añadir R07.
- Pendientes: evidencia de devolución física, identificación de SKU y línea de origen, tasa y frecuencia sobre ventas, drilldown de KPI, pruebas de paginación y volumen, validación visual completa y seguridad. Sin migración ni despliegue; no se da R07 por terminado.

**Ampliación de evidencia:** R07 compara por nota y artículo las líneas y movimientos de devolución, con acceso `inventory.view`; no suma unidades diferentes ni afirma conciliación de lote u origen. `-SalesNetHttpOnly`: PASS para nota financiera, movimiento ausente, compatible, rechazo fiscal, artículo ajeno y cantidad distinta, contrastando con R35. La primera ejecución encontró el alias SQL reservado `lines`; se corrigió y repitió. `-RealSession`: PASS para ocultación de la columna sin permiso de inventario. Archivos: `global/reporting/credit-notes.php`, `tests/reporting-sales-net-http.php` y `tests/session-auth-http.php`. Pendientes detalle por SKU, prueba de duplicidad, autorización de exportación con evidencia, cobertura de lote y rendimiento; no se repitió la validación visual ni la suite general. Sin producción.

**Duplicidad y exportación:** `-SalesNetHttpOnly` pasó con un segundo movimiento del mismo artículo y una segunda línea del mismo artículo; ambos casos quedan «Sin conciliar». En la misma prueba el CSV autorizado conservó el estado «Movimientos conciliados». `-RealSession` pasó al verificar que un usuario con ventas y exportación no recibe la columna de evidencia sin inventario, y que sí la recibe al concederle inventario. Se añadió instrumentación de errores y solicitudes fallidas a la prueba de navegador para investigar Select2; su resultado debe registrarse aparte. No acredita lote, línea de origen ni datos reales.

**Repetición de navegador:** `APPU_REPORTING_BROWSER_QA=1` con `-SalesNetHttpOnly` terminó PASS para el recorrido de reportería a 1366 y 390 px, incluyendo R07, búsqueda sin resultados y ausencia de desbordamiento. En esta ejecución no se reprodujeron los errores Select2; su causa anterior permanece sin determinar. El caso visual no verifica una devolución con datos reales ni sustituye las pruebas de seguridad y rendimiento.

**Detalle por línea:** se añadió selector opcional, columnas con código, nombre, cantidad y base registrada, paginación y CSV; conserva KPI y gráfico a nivel de nota. `-SalesNetHttpOnly`: PASS para nota con dos líneas y base 12+8=20, igualdad de indicadores y gráfico con la vista por nota, paginación, exportación y nota sin líneas. Una primera aserción falló por comparación estricta de entero JSON contra flotante y se corrigió. `-RealSession`: PASS para CSV de líneas sin exponer evidencia de inventario a un perfil sin ese permiso. Chromium a 1366/390 pasó el selector y estado vacío. La revisión visual se hizo antes de añadir el caso HTTP de línea ausente, que no modifica interfaz. Pendientes atribución verificable al origen/lote, unidades físicas, tasas, filtros de SKU, seguridad y volumen. Sin despliegue.

**Filtro de artículo:** se agregó selección por ID de artículo contenido reutilizando R01; tanto la cabecera como el detalle, KPI y gráfico conservan la nota completa, con aviso explícito. `-SalesNetHttpOnly`: PASS con dos artículos en una nota, selección del segundo, ambas líneas presentes, suma 20, mismo KPI y rechazo HTTP 422 para ID negativo. La primera ejecución falló al pasar el cero interno del filtro ausente al validador R01; se corrigió omitiendo el parámetro cuando no hay selección y se repitió. `-RealSession`: PASS para filtro con permiso de ventas sin revelar evidencia de inventario. Chromium a 1366/390 pasó la selección de artículo y detalle en estado vacío. Archivos: catálogo, servicio R07, pruebas HTTP, sesión y navegador. Pendientes pruebas de exportación con filtro, origen/lote, tasas, seguridad y volumen. Sin producción.

**Cobertura e indicadores navegables:** R07 permite seleccionar notas conciliadas o excepciones, con el mismo alcance en tabla, KPI, gráfico y exportaciones. Las tarjetas de monedas reconocidas aplican moneda y cobertura a la consulta; no se inventa una opción de moneda no reconocida. `-SalesNetHttpOnly`: PASS para una nota conciliada y dos excepciones, CSV por cobertura, ID de artículo con CSV filtrado y rechazo de cobertura inválida. Chromium a 1366/390 pasó la navegación de una tarjeta con KPI sintético de prueba y el filtro combinado de artículo/cobertura. No se probaron los controles con datos reales ni se repitió la suite general o la revisión completa de seguridad. Archivos: catálogo, servicio R07, pruebas HTTP y navegador; sin migración ni despliegue.

**Motivos registrados:** R07 incorpora filtro y gráfico de conteo por motivo, con seis códigos del formulario y grupos separados para ausente y no reconocido. `-SalesNetHttpOnly`: PASS con tres notas de motivos «OTROS», vacío y código histórico `DESCUENTO`, comprobando grupos independientes, detalle, CSV filtrado y rechazo de selección inválida. `-RealSession`: PASS con filtro autorizado. Chromium a 1366/390 verificó la interacción de barra/filtro mediante datos sintéticos. No se infiere causa investigada ni devolución física y el conteo incluye excepciones y anulados si el usuario no restringe cobertura. Archivos: catálogo, servicio R07, pruebas HTTP, sesión y navegador; sin migración ni despliegue. Pendientes tasas, conciliación con origen/lote, rendimiento y revisión completa de seguridad.

**Acceso directo al origen:** la columna de comprobante de origen enlaza a la ficha de factura o boleta cuando se encuentra la cabecera del tipo y ID registrados; una referencia huérfana no produce enlace. La nota conserva el enlace al grafo documental. `-SalesNetHttpOnly`: PASS de enlaces con IDs de factura y boleta sintéticas, ausencia de enlace huérfano y respuesta HTTP 200 de la página de boleta. `-RealSession`: PASS de denegación de ambas fichas sin permiso de ventas. Chromium 1366/390 verificó el enlace renderizado con fila sintética; no se verificó la carga del registro real en la ficha mediante navegación de navegador. Archivos: servicio R07 y pruebas HTTP, sesión y navegador. Pendientes prueba E2E con el documento seleccionado, cobertura de origen por línea, seguridad y rendimiento; sin despliegue.

**Navegación E2E al origen:** con `APPU_REPORTING_ORIGIN_BROWSER_QA=1` y `-SalesNetHttpOnly` pasó Chromium de escritorio contra el servidor local y la base terminada en `_qa`. La prueba crea notas, factura y boleta sintéticas, filtra cada nota en R07, pulsa el enlace real y comprueba que la ficha carga el ID y número esperados; las fixtures se retiran en `finally`. Archivos: `tests/reporting-origin.browser.cjs` y `tests/reporting-sales-net-http.php`. No se comprobó este recorrido en móvil ni con datos productivos; permanecen pendientes conciliación de líneas/lotes, tasas, seguridad y rendimiento. Sin despliegue.
# R13: primera versión local — 2026-12-12

- Se conectó R13 al catálogo y al menú reutilizando `app_reporting_stock` de R08. Consulta el valor actual, añade filtro de stock positivo con valor no positivo, gráfico por almacén y antigüedad N/D. Se requiere `inventory.view` y `reports.cost.view`; no se aplica ninguna migración ni se modifica inventario productivo.
- La suite `tests/run-http-qa.ps1` terminó PASS después del ajuste para evitar gráficos engañosos ante valor negativo. `tests/reporting-http.php` comprobó dos almacenes, valor total 52 coincidente con R08, tres posiciones con edad N/D, filtro y CSV con stock positivo sin valor y advertencia ante valor negativo. Datos sintéticos locales.
- `-RealSession`: PASS para denegación sin costos, ocultación del catálogo, acceso con inventario y costos y bloqueo de exportación sin permiso. Este resultado se obtuvo antes del ajuste posterior que solo afecta al gráfico negativo. Chromium 1366/390 pasó el selector y la advertencia de antigüedad mediante el recorrido de reportería tras el ajuste.
- Archivos: `global/reporting/stock.php`, catálogo, consulta y navegación, `tests/reporting-http.php`, `tests/session-auth-http.php` y `tests/reporting.browser.cjs`. Pendientes cortes históricos, trazabilidad de capas/lotes, visualización con datos representativos, rendimiento y revisión completa de seguridad. No se considera R13 terminado ni se ha desplegado.

**Detalle hacia Kardex:** R13 enlaza cada posición a R09 con artículo, almacén y últimos 30 días por fecha de registro; muestra la limitación y no genera ruta para identificadores inválidos. `-ReportingHttpOnly`: PASS en QA con comprobación del enlace por posición y consulta del destino. `APPU_REPORTING_BROWSER_QA=1` con ese modo pasó en Chromium 1366/390, incluyendo clic y restauración de filtros mediante una fila sintética. Se añadió el modo focalizado al ejecutor de QA. La prueba de navegador no usa una posición real con historial ni certifica todo el valor; no se repitió la suite general tras el enlace. Archivos: `global/reporting/stock.php`, `tests/reporting-http.php`, `tests/reporting.browser.cjs` y `tests/run-http-qa.ps1`. Sin despliegue.

# R17: primera versión local — 2026-12-12

- Se conectó al catálogo y menú la consulta por factura de proveedor con clasificación de cabecera y líneas, segregación de mercancías/servicios y monedas, tendencia mensual y enlace al grafo. Órdenes y recepciones no se suman. Archivos: `global/reporting/purchase-invoices.php`, catálogo, consulta, navegación y pruebas de compras, sesión y navegador.
- `-PurchaseHttpOnly`: PASS con factura estándar y reserva vinculadas a orden/recepción, base 100 contada una vez, CSV y cabecera discrepante excluida. La segregación de servicio/USD se verificó cambiando temporalmente tipo y moneda de una factura sintética de mercancías en QA: no sustituye una prueba de creación real de servicio. `-RealSession`: PASS para acceso condicionado a compras y costos, y denegación de exportación sin permiso.
- Chromium 1366/390 pasó la vista y los filtros de moneda/tipo en el recorrido general. No se ejecutó una suite HTTP general después de añadir R17 ni se inspeccionaron XLSX/PDF del reporte. Pendientes detalle de líneas y SKU, notas de crédito de proveedor, conciliación fiscal, flujo real de servicios, seguridad y volumen; no se considera completo. Sin migraciones ni cambios en producción.

**Detalle de compras:** R17 incorpora nivel por línea, datos registrados de artículo/servicio, cantidad, precio, descuento, proyecto y centro de costo, sin repetir impuesto ni total de cabecera. El filtro de artículo selecciona facturas completas y lo advierte; KPI y gráfico continúan por factura. `-PurchaseHttpOnly`: PASS para factura sintética de dos artículos con base 50+50=100, filtros, CSV, indicador/gráfico sin duplicidad y rechazo de ID inválido. `-RealSession`: PASS para lectura autorizada del detalle. Chromium 1366/390 pasó filtros de tipo, moneda, línea y artículo en el recorrido de reportería. No se probó un servicio real, una factura sin líneas, XLSX/PDF ni volumen representativo; no se repitió suite general ni revisión de seguridad. Sin producción.

**Factura de servicio y línea ausente:** `-PurchaseHttpOnly` pasó con una factura sintética creada y aprobada mediante los endpoints reales de compra y aprobación en la base QA. R17 mostró el servicio y su base 100 conciliada. Luego se retiró el detalle de esa fixture y el reporte mostró la factura como «Líneas no conciliadas», sin base y con «Sin línea registrada»; la limpieza final eliminó el documento y sus efectos de QA. Archivo: `tests/purchase-process-http.php`. No se verificó un documento real de APPUCORP ni se modificó producción; siguen pendientes notas de proveedor, XLSX/PDF, seguridad y volumen.

**Ranking de proveedores:** se agregó filtro por ID y gráfico de hasta diez proveedores por moneda y tipo usando las bases de facturas conciliadas y datos actuales del maestro. `-PurchaseHttpOnly`: PASS para un proveedor PEN/mercancía, filtro que reproduce su detalle, proveedor inexistente e ID inválido; también se comprobó el filtro de una clasificación USD/servicio simulada. Chromium 1366/390 pasó la barra interactiva con proveedor sintético. Archivos: catálogo, servicio R17 y pruebas de compras y navegador. Falta probar orden y límite con varios proveedores, exportación del agregado, volumen, seguridad y conciliación con notas de proveedor; no se repitió la suite general ni se desplegó.

## R17 por proveedor · 12 de diciembre de 2026

Se verificó el bloque 1 del [plan de desarrollo](09-plan-desarrollo.md) en la rama local con documentos sintéticos de QA. La vista se abre desde Compras por proveedor y período, en el selector Detalle, opción Por proveedor.

| Prueba | Resultado y alcance |
|---|---|
| `tests/run-http-qa.ps1 -PurchaseHttpOnly` | Aprobada. Doce proveedores de servicios PEN, once conciliados por 650 PEN, uno pendiente por 1000 PEN excluido del importe. El empate en 100 se resuelve por ID. Diez barras, once puestos y doce filas. La página 11 de tamaño uno conserva los indicadores y el orden. |
| Agrupación y artículo | Aprobada. Un grupo de dos facturas conciliadas y una pendiente muestra tres documentos y base 30. Una factura de mercancías de dos líneas de 50 conserva la base 100 al filtrar el segundo artículo. |
| Exportaciones | Aprobadas con el mismo filtro desde la página 2 de tamaño uno. CSV y XLSX mantienen los doce códigos o nombres en orden, los importes y las celdas vacías. PDF conserva los códigos en las tres páginas, el total del indicador y la excepción N/D. Se comprobaron límites de texto por página. |
| `tests/run-http-qa.ps1 -RealSession` | Aprobada. Un perfil de compras sin costos recibe 403. Con costos se comprobó el acceso a un período vacío. Sin permiso de exportación se rechazaron CSV, XLSX y PDF. |
| `tests/reporting.browser.cjs` | Chromium a 1366 y 390 px pasó el recorrido. Se usó una barra sintética y se verificaron selección de proveedor, conservación de filtros, encabezado, advertencia, enlace de descarga y ancho. Las cifras de doce proveedores se validaron por HTTP. |
| Interfaz y sintaxis | 150 de 150 pruebas Node aprobadas en `tests` con `node --test --test-reporter=tap --test-concurrency=1 *.test.cjs`. PHP lint y `node --check` sin errores en el código modificado. |

Para reproducir las comprobaciones de contenido y navegador, ejecutar en una sesión local de PowerShell con la base de QA preparada, Chromium de Playwright, Python, openpyxl y PyMuPDF disponibles.

```powershell
$env:APPU_QA_INSPECT_R17 = '1'
$env:APPU_REPORTING_BROWSER_QA = '1'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run-http-qa.ps1 -PurchaseHttpOnly
```

La inspección opcional recibe los bytes de las descargas por entrada estándar. Para validar permisos ejecutar `-RealSession` por separado. El lector de la prueba CSV admite terminadores LF y CRLF. Falta repetir la suite HTTP general, medir volumen representativo y comprobar la versión integrada. Sin validación fiscal de proveedor, notas de crédito de compras ni cambios productivos.

### Bloque 4 · Ventas y logística

El modo `-SalesReportingOnly` comprueba los siete reportes de ventas y logística, el flujo documental y los saldos. Ver [casos, cantidades esperadas y límites](11-ventas-logistica.md). Ejecutar también `-RealSession` para probar permisos y revocación.
