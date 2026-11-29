# Cobertura R01–R36 por reporte

Estado en la línea base `434bd31`. **Parcial** significa que existe un componente o una vista relacionados. **Bloqueado por datos** indica que faltan eventos, evidencias o parámetros para certificar una métrica. El plan incluye captura o configuración donde se pueda obtener información real. Aún no se acredita ningún reporte completo bajo los criterios de la especificación.

La ruta propuesta para cada código es `views/reportes/analisis?report=<código>`. «Superficie actual» identifica reutilización en el ERP. «Acceso» describe el control planificado, además de `reports.view` y del permiso específico de exportación cuando aplica.

| Código | Prioridad | Cobertura | Superficie actual | Fuente y grano por validar | Fórmula o regla | Acceso | Prueba de aceptación |
|---|---|---|---|---|---|---|---|
| R01 | P1 | Parcial | ventas-periodo, Inicio | invoice/receipt/credit_note y detalles | Neto sin IGV por moneda menos NC; importe y unidades con definiciones distintas | Ventas | Monedas, anulada, NC parcial, reserva, anticipo, detalle y KPI |
| R02 | P1 | Pendiente | Cotizaciones, mapa | quotation, document_flow y aplicaciones | ID convertido único / cohorte madura; monto por aplicación | Ventas | Una a varias órdenes, parcial, cancelada, sin origen |
| R03 | P1 | Parcial | Resumen de órdenes de venta | sales_order/detail, aplicaciones y warehouse_stock | Solicitada − entregada válida; reserva separada | Ventas | Pendiente, parcial, sin reserva, compromiso modificado |
| R04 | P1 | Bloqueado por datos | Historial de órdenes y mapa | document_status_history y relaciones; faltan solicitud y preparación | Mediana y p90 de pares válidos por etapa | Ventas | Captura, fechas invertidas, fines de semana, sin fin |
| R05 | P2 | Parcial | ventas-periodo, Gestión de campos | canal_venta UDF definido en migración, comprobantes | Neto por canal, período y moneda; Sin asignar | Ventas | Canal ausente y caso con NC |
| R06 | P2 | Bloqueado por datos | ventas-periodo solo ingresos y unidades | Comprobante/línea y movimiento valorizado vinculable | Neto − COGS histórico; cobertura, margen N/D sin trazas | Ventas + costo + margen | Descuento, deuda histórica, NC física, TC |
| R07 | P2 | Parcial | Maestro/resumen de NC, ventas-periodo | credit_note/detail, movimiento tipo 4 y reversos | Importe elegible y retorno real; frecuencia con N elegible | Ventas | NC financiera, NC parcial, huérfana, anulada |
| R08 | P1 | Parcial | Stock por almacén y lote; reportes/productos | warehouse_stock, product, warehouse; recepción y OC si hay destino | Disponible = físico − reservado; cantidades por unidad | Inventario; costo aparte | Dos almacenes, no duplicar lotes, 0, mín. N/D |
| R09 | P1 | Parcial | Historial de movimientos y reportes/productos | warehouse_movement, source_type/id/line, warehouse_stock | Apertura + deltas; acumulado por fecha/ID y SKU–almacén | Inventario; costo aparte | Apertura incompleta, reversos, empate, 10 mil movimientos |
| R10 | P1 | Bloqueado por datos | Sin sesión de conteo | Captura de conteo y snapshot físico pendientes | Dentro de tolerancia / líneas contadas | Inventario; gestión conteo | 2/3, sesión cancelada, simultaneidad y duplicado |
| R11 | P1 | Bloqueado por datos | Sin captura de demanda denegada | Evento persistido de demanda y disponible al instante | max(requerida − disponible,0); faltantes / evaluadas | Inventario/Ventas; captura | Stock cero sin demanda, faltante repetido, parcial |
| R12 | P2 | Bloqueado por datos | Sin rotación/cobertura verificable | Movimientos con costo, aperturas, demanda, ajustes ABC | COGS/promedio, disp./consumo diario, acumulado ABC | Inventario + costo | Demanda 0, apertura incierta, altos/bajos |
| R13 | P2 | Parcial | reportes/productos, stock por almacén y lote | warehouse_stock/movement y lotes | Valor a corte; edad solo con capa identificada | Inventario + costo | Traslado, falta de trazas, entradas múltiples |
| R14 | P2 | Bloqueado por datos | Alerta fija de resumen | No hay política SKU–almacén ni lead time confirmado | Demanda en plazo + seguridad − disponible y pendiente elegible | Inventario/Compras | Sin parámetro, OC abiertas, demanda cero |
| R15 | P3 | Parcial | Stock por almacén y lote | product_lot, lot_application, serial_number en documentos | Saldo y vencimiento de lote; cobertura real de series | Inventario | Traslado, vencimiento nulo y serie sin saldo |
| R16 | P1 | Parcial | Órdenes, recepciones y mapa de compra | order/detail, goods_receipt/detail y aplicaciones | Solicitada − recibida vigente por línea, importes separados | Compras | Parcial, reserva, anulación, OC facturada no recibida |
| R17 | P2 | Parcial | reportes/gastos-compras | purchase/detail, provider | Compras válidas por proveedor y moneda; segregar servicios | Compras | Misma compra ligada a OC y recepción, moneda, estado |
| R18 | P2 | Bloqueado por datos | Fechas actuales de compra y recepción | order/delivery_date y goods_receipt; falta compromiso original | Completo a tiempo / obligaciones vencidas con compromiso | Compras | Abierta vencida, parcial, reprogramación |
| R19 | P2 | Parcial | Costos de entrega y recepción | goods_receipt/detail + landed_cost/detail y moneda/tasa | Variación en período comparable por SKU, proveedor y base | Compras + costo | Recepción USD y flete en moneda base, vínculo ausente |
| R20 | P1 | Bloqueado por datos | Entregas y estado de orden | Aplicaciones y guías; falta compromiso original y confirmar evento de entrega real | Completo y puntual / pedidos evaluables | Logística/Ventas | Vencido sin entrega, parcial, sin compromiso |
| R21 | P1 | Parcial | Entregas, mapa y orden de venta | sales_order_detail y aplicación FULFILLMENT | Saldo por línea, entregas activas y reservas | Logística/Ventas | Varias entregas, revertida, guía sin facturar |
| R22 | P1 | Bloqueado por datos | Sin captura de incidencia | Evento tipificado pendiente | Abiertas/resueltas y duración; Pareto solo con cobertura | Logística/Auditoría; captura | Cambio auditable, duplicado, minimización de datos |
| R23 | P2 | Parcial | reportes/clientes | customer y comprobantes netos por fecha/moneda | Nuevos/recurrentes/inactivos con umbral configurable | Socios/Ventas; PII aparte | Sin compras previas, consumidor final, NC |
| R24 | P2 | Pendiente | Ranking de clientes en ventas-periodo | Ventas netas elegibles por cliente y moneda | Participación acumulada y ABC con umbrales | Socios/Ventas | NC, top N, moneda no convertible |
| R25 | P3 | Bloqueado por datos | No hay evaluación compuesta | R18/R19, incidencias y parámetros de evaluación | Puntuación con pesos y cobertura exigida | Compras | Sin pesos, sin plazo, cobertura insuficiente |
| R26 | P2 | Parcial | reportes/finanzas y Cuentas por cobrar | accounts_receivable, incoming payments, NC, anticipos | Saldo vigente o reconstruido; aging por moneda | Finanzas | Parcial, NC, anticipo, cancelación, corte histórico |
| R27 | P2 | Parcial | reportes/finanzas y Cuentas por pagar | accounts_payable, purchase y outgoing payments | Saldo por obligación real y aging | Finanzas | Parcial, reverso, compromiso no contabilizado |
| R28 | P2 | Bloqueado por datos | Sin capa de costos variables atribuibles | Resultado R06 más costos atribuibles confirmados | Margen bruto − costos variables; publicar cobertura | Finanzas + costo + margen | Comisión nula vs ausente; costo/moneda inciertos |
| R29 | P3 | Bloqueado por datos | Cajas y bancos solo configuración | Saldo bancario registrado, agenda y escenarios pendientes | Saldo inicial + cobros − pagos esperados por fecha y moneda | Finanzas | Reprogramación, doble registro y monedas |
| R30 | P1 | Parcial | trazabilidad/flujo y reporte legado | document_flow, line_application, estados y movimientos | Aristas/líneas activas y reversadas; conformes / verificadas | Auditoría y permisos de ambos extremos | Huérfano, varias ramas, parcial, roles |
| R31 | P1 | Parcial | Resumen de integridad del reporte de inventario | stock y maestro; reglas nuevas según fuente | Excepciones y conformidad por regla con universo propio | Auditoría | Una anomalía por regla, falso positivo y N=0 |
| R32 | P1 | Parcial | Inicio | Dashboard legado usa consulta de ventas propia | KPI compartidos con R01, R08, R03 y R20 incluidos según datos | Dirección y dominio por tarjeta | Conciliación, carga, permisos y vínculos |
| R33 | P1 | Pendiente | Sin catálogo metodológico de KPI | Definiciones versionadas y servicios por KPI | Ficha, universo, versión y disponibilidad | Lectura por dominio, gestión KPI aparte | Histórico de versiones y datos parciales |
| R34 | P2 | Parcial | Historial documental y aprobaciones | document_status_history, approval_history; falta auditoría de campos | Eventos auditables, antes/después solo cuando registrado | Auditoría | Edición, reversión, redacción y actor |
| R35 | P1 | Bloqueado por datos | Fuentes de ventas/stock fragmentadas | R08, R01, R11, R16 y compromisos; falta demanda denegada | Analítica SKU–canal–almacén sin duplicar ni cruzar cortes | Ventas + Inventario + Compras | Stock multialmacén, demanda no observada, reserva duplicada |
| R36 | P2 | Pendiente | FPDF legacy reutilizable | Servicios R32, ventas, compras, inventario y operación | Informe con mismos KPI, período y ámbitos | Dirección + exportación | Confidencialidad, moneda, corte y vista previa |

**Avance en la rama.** R08 ya tiene ruta de consulta local con paginación, permisos, gráfico por almacén y exportación CSV. Su estado sigue parcial por los campos de mínimo y aprovisionamiento y los formatos pendientes.

**Avance de R09.** Disponible en QA con apertura, acumulados físicos y valorizados, filtros que preservan el saldo, paginación completa del rango, cobertura y CSV. Pendientes XLSX/PDF y validación con volumen de staging.

**Avance de R30.** Disponible en QA por cabecera y línea con grafo de detalle, estado y reversión, cantidades, contador de movimientos relacionados, control de ambos extremos, excepciones y CSV. Pendientes XLSX/PDF y pruebas de rendimiento de staging.

**Avance de R31.** Disponible en QA con 11 controles de lectura, denominadores independientes, resumen por regla, excepciones paginadas, enlaces a registros autorizados, gráfico de recuentos y CSV para la regla seleccionada. Continúan pendientes la revisión/asignación, el historial de detecciones y tendencia, XLSX/PDF y las pruebas en staging.

**Seguimiento R31 en QA.** Se añadieron primera detección registrada, estado, responsable, eventos con autor y tendencia por observaciones. Se conserva el alcance parcial en XLSX/PDF y validación de staging. El gráfico refleja exclusivamente observaciones registradas.

**R10 en QA.** La captura ya abre sesiones con corte, guarda cantidades y revisiones por línea, controla movimientos intermedios y separa los conteos cerrados de los cancelados. El reporte, sus gráficos y el CSV muestran exactitud, completitud y diferencias al corte. Los artículos identificados por serie se cuentan por cantidad mientras el ERP carezca de un padrón de series. Permanecen pendientes XLSX/PDF y validación en staging.
