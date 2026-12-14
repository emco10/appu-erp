# Bloques 5, 6 y 7 · Compras, analítica comercial y finanzas

13 de diciembre de 2026. La entrega utiliza las tablas existentes. No introduce migraciones. Todas las consultas se ejecutan en la transacción de solo lectura del despachador. La fecha del filtro pertenece a la empresa en Lima. Cambiar de página no altera la muestra ni las sumas. La descarga requiere permiso de exportación y conserva el límite de 5.000 filas.

## Bloque 5

- **R16 y R33.** La serie KPI-C02 usa el importe pendiente sin IGV de R16 para cada cohorte mensual de emisión y moneda. Cada importe se redondea por línea antes de sumar. Su cobertura compara las líneas con base y cantidad conciliadas con las consultadas. Requiere Compras y costos. Una recepción posterior cambia el saldo vigente de la cohorte. Una orden íntegramente recibida puede medir cero. Sin líneas o sin evidencia suficiente el importe queda N/D.
- **R32.** Añade órdenes, facturas de proveedor y demanda a los servicios autorizados. Un enlace al importe conserva período y moneda. El saldo de stock es actual. La pantalla operativa de Inicio permanece independiente.
- **R35.** La tasa de faltante usa eventos de demanda evaluados. El total se obtiene de los conteos de eventos, sin promediar tasas ni sumar stock entre canales. Los días de cobertura requieren una tasa de consumo sustentada.

## Bloque 6

- **R05.** Por artículo se descuentan de las cantidades brutas las notas de devolución del período con cantidades compatibles con su artículo de origen. Una disminución de valor no mueve unidades. La referencia dudosa o una cantidad excesiva impiden publicar el neto. La fecha corresponde a la emisión y el canal al valor actualmente registrado. La base neta media divide el neto del mes entre ventas conciliadas cuando hay cobertura completa. No mide margen.
- **R07.** Solo con Inventario se calcula la proporción de notas de devolución vigentes cuyos movimientos concilian. Cada nota pesa una vez aun en la vista por líneas. No representa la tasa de devolución sobre ventas.
- **R13.** El último movimiento de cada posición permite contar días sin actividad. Los ajustes y reversos también cuentan. Falta la asignación de salidas a capas de entrada para acreditar la edad física.
- **R17.** Se señalan referencias ausentes y repetidas dentro del proveedor. Este control no acredita validez fiscal. No hay fuente conciliada de notas de proveedor ni cruce de comprobantes con SIRE. Las compras se presentan antes de esas notas.

## Bloque 7

| Informe | Regla y límites | Permisos adicionales a Reportes |
|---|---|---|
| R19 | Costo base de la línea más reparto vigente de costos de entrega. El costo unitario ponderado se compara con la recepción previa del SKU, proveedor, unidad y moneda. Se requiere conversión conciliada cuando aplica. Sin base anterior positiva se omite la variación. | Compras y costos |
| R23 | Fecha de última venta y recurrencia por moneda. El umbral seleccionable parte de 90 días. Las notas reducen la base, sin reactivar al cliente. | Ventas y Clientes |
| R24 | Acumulado previo a cada cliente ordenado por venta neta e ID. Umbrales seleccionables con 80 y 95 por defecto. No se clasifica una moneda con bases negativas, total no positivo o cobertura incompleta. R23 y R24 excluyen al consumidor sin identificación. | Ventas y Clientes |
| R26 y R27 | Antigüedad al día de consulta de obligaciones emitidas en el período. Se compara total, aplicaciones vigentes, estado y saldo por moneda y socio. No se imputan créditos o anticipos ajenos a la obligación. Las aplicaciones anuladas se cuentan por separado. No se reconstruyen cierres históricos. | Finanzas |
| R34 | Historial de estados y aprobaciones por fuente y evento, restringido a dominios autorizados. Los eventos pueden referirse a la misma operación. No contiene comentarios ni nombres. No hay evidencia de cambios campo por campo. | Auditoría y dominio. ID de actor solo con Usuarios |
| R36 | Ejecuta las fuentes de R32 y agrega costos de recepción y cartera bajo el mismo corte y permisos. El PDF reúne las seis columnas del informe. Los saldos representan la cobertura conciliada. | Inicio, exportación y permiso de cada fuente |

## Evidencia reproducible

En la base de pruebas local db_appu_qa ejecutar tests/run-http-qa.ps1 con los modos KpiHttpOnly, PurchaseHttpOnly, SalesNetHttpOnly, ReportingHttpOnly y DemandStockHttpOnly por separado. Para escritorio y móvil en KpiHttpOnly activar APPU_REPORT_MANAGEMENT_BROWSER_QA=1 con Playwright disponible.

La prueba de gestión crea tablas temporales privadas de la sesión. Comprueba la conversión de 10 USD a 30 PEN, un cargo de 4 y su reversión, un cobro parcial de 40 sobre 100, una aplicación anulada, cambios de moneda, concentración 80/15/5, inactividad y exclusiones de perfil. El control HTTP comprueba firmas de CSV, XLSX y PDF para las 15 consultas. La prueba de interfaz verifica anchos de 1366 y 390 px y el enlace de R36 a R26. El ensayo general de volumen sigue en el bloque 10.
