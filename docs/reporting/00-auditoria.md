# Fase 0 · Auditoría técnica de reportería

## Estado de reauditoría actual

- Reauditoría realizada el 2026-12-04 sobre el worktree aislado `feature/reporting-bi`, sin modificar producción ni datos comerciales.
- HEAD observado: `c7b3651` con cambios locales pendientes en 8 archivos rastreados y 6 archivos nuevos relacionados con la captura del ciclo comercial. La rama se mantiene separada del worktree principal.
- PHP CLI: 8.1.4. El lint de todo el árbol PHP terminó sin errores de sintaxis.
- Entorno local configurado: servidor local, pero la base activa no termina en `_qa`; las pruebas HTTP y de migraciones se bloquearon antes de conectar.
- No se realizó una migración ni escritura de QA en esta reauditoría. Las pruebas pendientes requieren `db_appu_qa` u otra base explicitamente etiquetada `_qa`.
- Fase 1 verificable cerrada el 2026-12-04: suite HTTP QA, sesión real, Chromium, lint PHP y migraciones aisladas pasaron. Los checks PHP/Node/Semgrep/CodeQL del PR borrador #32 están verdes. No hubo despliegue ni intervención en producción.
- Fase 2 verificable cerrada en QA el 2026-12-04 para R10 y R11: conteos, faltantes, concurrencia y reportes pasan. R08, R09, R30 y R31 continúan parciales por formatos, volumen y cobertura operativa.
- Funcionalidad verificable existente: catálogo R33, R01, R02, R20, R21, R22, R08–R11, R30, R31 y servicios asociados, con estados parciales documentados. No se considera completo ningún reporte bajo los criterios de R01–R36.
- Cambios locales pendientes no forman parte de esta conclusión de auditoría hasta ser probados y registrados: catálogo KPI, navegación de filtros, migración de ciclo comercial y pruebas asociadas.

## Línea base y alcance

- Código comparado con `origin/master` en `434bd3176159e880e1e35745178008f7ee9a526d`. Rama de trabajo `feature/reporting-bi` en un clon separado. La copia original estaba en `feature/identity-autofill-20261107` con cuatro archivos rastreados modificados y archivos nuevos. Se preservó.
- Especificación maestra v1.0 del 28 de noviembre de 2026, leída desde la copia adjunta en Descargas. No estaba en la raíz del repositorio auditado.
- Esquema local `db_appu_qa`, MariaDB 10.4.24, zona SQL `-05:00`, PHP CLI 8.1.4 y Node 26.13.0. El entorno de integración continua usa PHP 8.3 y Node 22. La verificación se limita a QA, sin efectos en Hostinger.
- La aplicación es PHP/PDO y páginas Bootstrap/AdminLTE con jQuery y DataTables locales. FPDF se incluye en `plugins/fpdf`. No se encontró Chart.js ni un paquete XLSX explícito. Apache sirve las rutas limpias por plantilla en `views/template/main.php`. Los alias de navegación se resuelven en `global/sidebar-navigation.php`. La sesión, el control CSRF y los permisos efectivos de módulos pasan por `global/connection.php` y `global/authorization.php`. Se buscan las funciones existentes antes de incorporar dependencias.

## Fuentes y claves confirmadas

Las columnas y los índices se verificaron con `INFORMATION_SCHEMA` y `SHOW CREATE TABLE` en QA. Las consultas están en [auditoria-qa.sql](auditoria-qa.sql).

| Dominio | Entidad y clave | Campos y unión de reportería | Observación |
|---|---|---|---|
| Identidad y permisos | `tbl_user.id`, `tbl_role.id`, `tbl_permission.id`, `tbl_role_permission`, `tbl_employee.id` | `user.role_id`, `user.employee_id`, permisos por rol | Exponer solo campos de actor aprobados. |
| Artículos | `tbl_product.id`, código único | `code`, `brand`, `name`, `unit_value`, `tracking_type`, `stock_quantity` | Maestro no reemplaza saldos por almacén. Categoría y mínimos aún sin fuente confirmada. |
| Socios | `tbl_customer.client_id`, `tbl_provider.id`, `vw_business_partner` | `customer_id` o `provider_id`; contactos y direcciones en tablas propias | Excluir correo, DNI/RUC personal, direcciones y datos bancarios del catálogo general. |
| Canal | `tbl_custom_field_definition.id`, `tbl_custom_field_value`, `tbl_app_value_list`, `tbl_app_value_option` | `field_key='canal_venta'`, `field_definition_id`, `entity`, `record_id`, `field_value` | Confirmar propagación de UDF por flujo y mostrar «Sin asignar». |
| Cotización | `tbl_quotation.id`, `tbl_quotation_detail.id` | `quotation_id`, `date`, `customer_id`, `seller_id`, `currency`, `total_sub`, `total_net` | Unir conversiones verificadas, con grano cotización. |
| Orden de venta | `tbl_sales_order.id`, `tbl_sales_order_detail.id` | `sales_order_id`, `issue_date`, `delivery_date`, `warehouse_id`, `item_quantity`, `status`, `delivery_status` | El compromiso original no se deduce del campo mutable. |
| Entregas y guías | `tbl_remission_guide.id`, `tbl_remission_guide_detail.id`, legado `tbl_delivery` | `source_type/source_id`, `source_detail_id`, `inventory_posted`, `transfer_date`, `quantity` | El nombre de guía por sí solo no prueba salida física ni entrega real al cliente. |
| Facturación | `tbl_invoice.id`, `tbl_receipt.id`, `tbl_credit_note.id` y sus tablas `_detail` | `invoice_id`, `receipt_id`, `credit_note_id`, `item_id`; `date`, `status`, `currency`, `total_sub`, `total_tax`, `total_net`, descuentos; NC con `referenced_doc_type_id/referenced_doc_id`; factura con `document_subtype`, `inventory_origin` | Los identificadores de distintos tipos de documento pueden coincidir. |
| Compras | `tbl_purchase_request.id`, `tbl_order.id`, `tbl_purchase.id` con sus detalles | `request_id`, `order_id`, `purchase_id`; `order.purchase_request_id`, `purchase.purchase_order_id`, `type`, `status`, `issue_date`, `delivery_date` | OC, factura y servicio son fuentes distintas. Plazo original por confirmar. |
| Recepciones y costos | `tbl_goods_receipt.id`, `tbl_goods_receipt_detail.id`, `tbl_landed_cost.id`, `tbl_landed_cost_detail.id` | `goods_receipt_id`, `base_document_type/base_document_id`, `base_line_id`, `product_id`, `receipt_date`, `valuation_currency/exchange_rate`, `base_inventory_value` | La recepción registra la entrada física. Costos de entrega se aplican como ajuste. |
| Inventario | `tbl_warehouse.id`, `tbl_warehouse_stock(warehouse_id,product_id)`, `tbl_warehouse_movement.id` | `quantity`, `reserved_quantity`, `average_unit_cost`, `inventory_value`; movimiento `type`, `registration_date`, `inventory_value_delta`, `source_type/source_id/document_line_id` | Saldo vigente y registro histórico tienen granos distintos. |
| Lotes y series | `tbl_product_lot.id`, `tbl_inventory_lot_application.id` | `warehouse_id`, `product_id`, `lot_number`, `expiration_date`, `quantity`, reservas; serial en línea comercial | No consta un maestro de saldo unitario por número de serie ni fecha de recepción inequívoca del saldo por lote. |
| Traslados e inventario manual | `tbl_inventory_transfer.id`, `tbl_inventory_transfer_detail.id`, `tbl_inventory_document.id`, `tbl_inventory_document_detail.id` | `transfer_id`, almacenes origen/destino, `inventory_document_id`, qty/valor, fechas de contabilización | Traslados antiguos pueden tener solo cabecera. Usar sus movimientos para valoración. |
| Trazabilidad | `tbl_document_flow.id`, `tbl_document_line_application.id`, `tbl_document_status_history.id`, `tbl_approval_history.id` | extremos tipo/id; líneas origen/destino, etapa, estado, `quantity`, `created_at/reversed_at`; registro de estado anterior/nuevo, acción, actor y fecha | Usar aplicaciones para cantidad y flujo para grafo. Historial de estados no contiene todos los cambios de campos. |
| Finanzas | `tbl_accounts_receivable.id`, `tbl_accounts_payable.id`, `tbl_incoming_payment.id`, `tbl_outgoing_payment.id` y detalles; `tbl_financial_account.id`, `tbl_account_payment`, `tbl_sales_advance_application` | `document_type/document_id`, estado, emisión/vencimiento, moneda, saldo vigente, `applied_amount`, estado de pago | No consta saldo bancario verificado ni programación de caja completa. |
| Fiscal | `tbl_sunat_document`, `tbl_sunat_document_event`, `tbl_document_series`, `tbl_company_settings` | referencia interna, entorno fiscal, alcance de sede/company singleton, moneda base | La validez administrativa y el estado fiscal son dimensiones independientes. |

## Reutilización y discrepancias

| Superficie | Lo verificado en HEAD | Acción compatible |
|---|---|---|
| Navegación | Menú Reportes en `global/sidebar-navigation.php`; acceso rápido en header. `reportes/flujo-documental` es alias del mapa transversal. | Conservar entradas antiguas y sumar rutas con un renderizador por reporte. |
| Ventas | `modules/reportes/cargar-reporte-ventas-x-periodo.php` y `views/home.php` repiten la unión de facturas, boletas y NC. El importe llamado neto usa `total_net` con impuestos. Excluyen anticipo y NC sobre anticipo. El resumen por producto resta unidades de todas las NC. | Conservar contrato legacy. Centralizar una definición versionada sin IGV y distinguir unidades documentales de devoluciones físicas. |
| Compras y finanzas | Reporte de compras lee facturas de proveedor por estado y moneda. Finanzas consulta aging actual con `CURDATE()` y pagos agrupados. Ambos cargan detalle completo. | Reusar política de estados y fuentes de aplicaciones. Paginar y distinguir corte operativo de corte histórico verificable. |
| Stock | `modules/reportes/inventario.php`: 500 filas de stock, 100 movimientos en 90 días y 100 vencimientos. `modules/inventory/stock-query.php` expone lotes positivos o el saldo general. | R08 con grano artículo-almacén. R09 con todo el historial paginado. R15 con cobertura de lote declarada. |
| Trazabilidad | `modules/reportes/flujo-documental.php` limita a 500 cabeceras. `global/document-flow-query.php` sí arma el mapa contextual y filtra por permiso cuando se le solicita. | Usar servicio contextual para navegación. Paginación y control de ambos extremos en catálogo. |
| Autorización | Los endpoints en `modules/reportes/` reciben `reports.view` por middleware, incluso cuando no se declara en el controlador. No hay asignaciones finas `reports.*` instaladas aparte de `reports.view`. | Mantener contratos legacy y limitar el acceso nuevo por dominio, finalidad y formato. Auditar PII y costo histórico antes de abrir ámbitos. |
| Exportación | FPDF legacy exporta ventas por cliente, unidades y top productos. Las pantallas nuevas requieren contrato uniforme y coherencia con filtros y permisos. | CSV acotado y neutralización de fórmulas. XLSX/PDF verificables en las fases correspondientes. |

## Riesgos y migración

1. **Alto. Costo histórico incompleto.** El Kardex se reconstruye a partir de los movimientos registrados. Las salidas valorizadas hoy aplican el promedio móvil de ese momento pero el esquema guarda cantidad y variación de valor, no una moneda por movimiento ni un marcador de costo confirmado. Una devolución tipo 4 usa el promedio actual en esta línea base. No atribuir margen o costo recuperado cuando no se pueda demostrar su origen.
2. **Alto. Historial y aperturas.** La migración inicial pobló saldo por almacén desde el maestro, sin garantizar un movimiento de apertura por artículo. Un saldo actual reconciliado no demuestra por sí solo que toda ventana pasada sea reconstruible.
3. **Alto. Denominadores operativos.** No aparecen capturas de conteo, faltante, incidencia, solicitud comercial ni historial específico del compromiso de entrega en el inventario de QA. Diseñar captura futura mínima y derivar métricas solo de registros válidos. Sin backfill inferido.
4. **Alto. Fugas por agregación y detalle.** Control previo a métricas, lectura y exportación. Reusar catálogo de permisos por documento. Una autorización de la arista no autoriza el documento del otro extremo.
5. **Medio. Rendimiento.** El movimiento tiene índices por producto y fecha y por fuente. Flujo y aplicaciones tienen índices de ambos extremos. Evaluar un índice SKU–almacén–fecha–ID con datos representativos y EXPLAIN antes de añadirlo. Los documentos de ventas no tienen una clave compuesta general fecha–moneda en las tablas revisadas. En lotes el vencimiento no prueba antigüedad.
6. Primera entrega sin migraciones de negocio. Los cambios de esquema posteriores serán aditivos, con script de staging, prueba de repetición o rollback lógico según runner, compatibilidad y plan de retorno. Ninguna intervención productiva está autorizada en este objetivo.

## Evidencia y pruebas

Ver [04-plan-de-pruebas.md](04-plan-de-pruebas.md) para comandos y resultados. Las comprobaciones de esquema y de código pertenecen a la Fase 0. Las filas de prueba pertenecen a QA y no estiman resultados operativos de APPUCORP.
