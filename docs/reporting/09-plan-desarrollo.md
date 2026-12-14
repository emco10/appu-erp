# Plan de desarrollo de reportería de APPU ERP

12 de diciembre de 2026 · Rama local `feature/reporting-bi` · Base `c7b3651`

## Punto de partida

El catálogo y el despachador de consultas comparten 21 códigos. Los 15 restantes aún no tienen un servicio en esa ruta. La presencia de un código acredita una conexión local. Su cobertura funcional se evalúa en la [matriz](01-matriz-cobertura.md). La rama conserva trabajo sin confirmar. La referencia local `origin/master` en `65dacff` está 23 commits por delante de HEAD y coincide en 17 rutas modificadas localmente.

## Orden de ejecución

El primer bloque completa una entrega pequeña ya iniciada. Después se prioriza la integridad de los reportes P1. Los tamaños estiman esfuerzo relativo por bloque. Cada bloque termina con evidencia reproducible en QA.

| Bloque | Prioridad y tamaño | Responsable y área | Trabajo y dependencia | Criterio de salida |
|---|---|---|---|---|
| 1 | P2 · M | Compras y QA · R17 | Reutilizar la clasificación de facturas para agrupar por proveedor, moneda y tipo. Evitar diferencias entre el gráfico y las descargas. | Doce proveedores, empate, excepción, filtro por artículo y paginación. La suma coincide con el KPI. Validar CSV, XLSX, PDF y permisos. |
| 2 | P1 · M | Integración y QA · rutas compartidas | Comparar ambas versiones de las 17 rutas de la [lista de integración](05-plan-despliegue.md). Preservar también los archivos nuevos. Ensayar la conciliación en una copia aislada antes de ampliar funciones compartidas. | Explicar cada diferencia y verificar que se conservan las correcciones fiscales, navegación, Kardex y controles de acceso. |
| 3 | P1 · L | Inventario y datos · R08–R11, R30, R31 | Conciliar saldos y movimientos por artículo, almacén y fecha. Revisar reservas, anulaciones, conteos, faltantes y trazabilidad de líneas. | Apertura más movimientos igual a cierre en casos conciliados. Explicar discrepancias, eventos ausentes y denominadores por regla. |
| 4 | P1 · L | Ventas y logística · R01–R04, R20–R22 | Contrastar documentos, conversiones, entregas parciales, compromisos e incidencias con las fuentes del bloque 3. | Sin facturación duplicada. Verificar notas y reversos. Sin fecha original o recepción suficiente, mostrar la cobertura faltante de OTIF. |
| 5 | P1 · L | Compras y analítica · R16, R32, R33, R35 | Usar los saldos y cohortes verificados para reproducir las series y el tablero, con el mismo corte y permisos. | Conciliar detalle, indicador y serie por filtros, moneda y perfil. Distinguir cero, sin datos y cobertura insuficiente. |
| 6 | P2 · L | Analítica comercial · R05, R07, R13, R17 | Completar reportes parciales. Verificar fuentes para unidades netas, devoluciones, antigüedad y notas de proveedor. | Cada dato publicado se rastrea a su documento o movimiento. Documentar las limitaciones sin asignar valores supuestos. |
| 7 | P2 · XL | Finanzas y producto · R19, R23, R24, R26, R27, R34, R36 | Validar costos, segmentación, pagos aplicados, historial y permisos. Construir cada consulta por separado. Generar el informe gerencial al final. | Probar períodos, monedas, pagos parciales y reversos. Excluir datos personales sin autorización. R36 reproduce las cifras de origen. |
| 8 | P2 · XL | Datos y negocio · R06, R12, R14, R18, R28 | Acreditar costo histórico, demanda, políticas, compromiso original y costos atribuibles antes de calcular márgenes y cumplimiento. | Cada fórmula tiene fuente, cobertura y ejemplo conciliado. Registrar como pendiente cualquier captura o cambio de esquema requerido. |
| 9 | P3 · L | Inventario y finanzas · R15, R25, R29 | Revisar lotes y series, parámetros de evaluación de proveedores y saldos bancarios disponibles. | Pruebas con parámetros presentes y ausentes. Separar proyecciones de importes registrados. |
| 10 | P1 · L | QA e integración · entrega | Repetir regresión HTTP, sesión, interfaz, exportaciones y controles de acceso en la versión integrada. Medir tiempos y memoria con volúmenes representativos. | Adjuntar resultados, incidencias abiertas, criterios de reversión y validación por perfil. Mantener la publicación como decisión independiente. |

## Avance de ejecución

- Bloque 1 completado en QA local con R17 0.2. Ver [evidencia por formato y perfil](04-plan-de-pruebas.md). La conciliación fiscal y las notas de crédito permanecen en el bloque 6.
- Bloque 2 publicado por el PR 39, commit `7f80cc2`. Se resolvieron las 17 rutas y se verificaron 96 migraciones aplicadas.
- Bloque 3 publicado en el PR 40, commit `27aab61`. La [conciliación de inventario](10-inventario-trazabilidad.md) documenta los filtros, las reglas, las exclusiones y los casos de QA.
- Bloque 4 verificado en QA. [Ventas y logística](11-ventas-logistica.md) incluye la cobertura por orden, el detalle de recepción declarada y las pruebas de conciliación. Publicado en el PR 41.
- Bloques 5 a 7 verificados en QA. [Compras, analítica y finanzas](12-compras-analitica-finanzas.md) documenta las fuentes, límites y pruebas de los 15 reportes. El catálogo cuenta con 28 códigos. Permanecen pendientes los bloques 8, 9 y la regresión transversal del 10.

## Verificación por entrega

- Registrar la fuente, nivel de detalle, filtros, moneda, permiso y tratamiento de las excepciones en las [reglas](02-reglas-negocio.md).
- Comparar con documentos sintéticos conocidos, incluidas muestras vacías, ceros y datos incompletos. Verificar que cambiar de página no modifica los indicadores.
- Probar las acciones autorizadas y denegadas. Inspeccionar archivos exportados y comprobar escritorio y móvil. Registrar comandos y límites en el [plan de pruebas](04-plan-de-pruebas.md).
- Detener la integración si se pierde una corrección de la rama principal o si cambian importes sin explicación. Conservar la versión anterior y aislar el cambio antes de repetir las pruebas.
