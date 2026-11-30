# Plan de pruebas y evidencia técnica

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

### Primera versión local R01

R01 0.1 integra consulta por documento y moneda, estado comercial y fiscal registrado, clasificación de cobertura, base ERP conciliada, indicadores y tendencia por moneda. `tests/reporting-sales-net-http.php` verificó factura PEN 100, boleta PEN 50 y nota PEN 20 → 130; factura USD 50 separada; anticipos, nota de anticipo, anulado, rechazado, falta de estado fiscal, descuento global, líneas inconsistentes y origen ausente. También probó moneda incompatible, origen con descuento, origen de otro período sin líneas conciliables y notas que exceden la base considerando los alias MN/PEN. La suite HTTP completa pasó; la sesión real comprobó permisos de consulta y exportación, y Chromium verificó filtros y adaptación a 1366/390 px. Los datos de prueba se retiraron de QA.

Archivos modificados: `global/reporting/sales-net.php`, `global/reporting/catalog.php`, `global/reporting/query.php`, `global/sidebar-navigation.php`, `tests/reporting-sales-net-http.php`, `tests/run-http-qa.ps1`, `tests/session-auth-http.php` y `tests/reporting.browser.cjs`. R01 es parcial: falta cotejar XML/CDR y ambiente, tratar descuentos y redondeos, detalle por línea con impuestos históricos, filtros y gráficos restantes, comparación de períodos y pruebas de volumen. Los ejemplos no validan SUNAT ni datos reales. Sin cambios productivos.
