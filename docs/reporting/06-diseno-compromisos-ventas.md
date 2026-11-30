# Diseño pendiente: compromiso y entrega para R20

## Hallazgos verificados

`tbl_sales_order.delivery_date` es una fecha mutable. Una orden directa se crea y edita en `app_save_sales_order_document`; la conversión de cotización crea otra orden en `modules/ventas/ordenes.php`. Ambos caminos se ejecutan dentro de transacciones. La edición directa bloquea la orden y usa una versión optimista; solo permite editar órdenes pendientes. La conversión copia la fecha de la cotización. Hay que cubrir ambos caminos: instrumentar solo el formulario directo dejaría conversiones sin captura.

Los movimientos y aplicaciones que usa R03 acreditan una salida física reconciliada, no necesariamente la recepción por el cliente. Una guía registrada o en tránsito tampoco acredita por sí sola esa recepción. No es válido calcular OTIF real a partir de la fecha de creación, de traslado o de facturación como sustituto.

Existe `tbl_delivery`, con transición manual a estado 4 y `delivered_at`, pero cada despacho se asocia a una factura o boleta y no guarda cantidad recibida por línea de orden. Debe evaluarse su reutilización como evidencia operativa, con vínculos, alcance y trazabilidad verificables; su mera existencia no demuestra que toda la orden o todas sus líneas fueron recibidas.

## Captura inicial implementada en QA

La migración aditiva `20261129_zz_create_sales_commitment_events.sql` y `global/sales-commitment-history.php` registran alta directa, conversión y cambios de fecha, dentro de la transacción de orden. Si la tabla aún no existe, la operación existente continúa sin registro; si existe y falla la inserción, la transacción falla. No se rellenan fechas históricas. Las órdenes sin evento inicial siguen sin compromiso original. R03/R21 solo muestran la fecha capturada si el primer evento es inicial y el último coincide con la fecha actual; una alteración externa intermedia que termine en la misma fecha no es detectable. El historial impide borrar físicamente la orden mediante clave foránea; las pruebas QA eliminan sus eventos de prueba explícitamente.

Este código está en revisión; falta validar producción, reversiones operativas y escenarios representativos. No registra recepción real ni permite calcular OTIF.

## Diseño adicional a implementar y validar

La captura manual agrega confirmaciones y líneas vinculadas directamente a una guía de orden de venta. Exige guía marcada entregada, salida y aplicación conciliadas, cantidades no superiores a la guía y fecha no futura. Permite anular con motivo y conserva el registro; no mueve inventario. La API usa permisos de logística, CSRF y claves de reintento. La vista de consulta de guías incluye el formulario y el historial, con modo de solo lectura por permiso. Es una declaración operativa de una persona, no una prueba independiente de recepción. Todavía no se utiliza para calcular OTIF; no cubre guías desde facturas de reserva ni comprobantes de salida directa. Estas limitaciones deben resolverse antes de activar el cálculo.

- Registrar transaccionalmente el primer compromiso observado al crear una orden, en ambas rutas, junto con fecha/hora de registro, actor y origen. La captura debe fallar junto con la operación cuando el esquema está habilitado y no puede guardar el evento; no aceptar un compromiso ficticio.
- Conservar cada modificación de fecha como evento con fecha anterior, nueva, actor y momento, usando el mismo bloqueo y transacción que la edición. Un reintento idempotente no debe crear eventos repetidos; sin cambio de fecha, no crear evento de modificación.
- Para órdenes anteriores al inicio de captura, mantener el compromiso original como desconocido, incluso cuando después se observe una modificación. La primera fecha conocida en una edición histórica no demuestra que sea el compromiso original.
- Diseñar registro explícito de recepción por el cliente, sus correcciones y reversiones, con autorización, evidencia y cantidades por línea. Hasta entonces mantener OTIF no medible y publicar la cobertura por separado.
- Adoptar migración aditiva y prueba del migrador en esquema aislado, además de pruebas de creación directa, conversión, edición, concurrencia, reversión transaccional, ausencia de migración y compatibilidad de flujo existente. Definir preservación del historial y procedimiento de retorno antes de su uso productivo.

Este documento es un diseño, no evidencia de implementación ni de despliegue. Validar todos los puntos de escritura de la fecha nuevamente antes de habilitar la captura; una escritura externa o manual sin historial debe excluirse de métricas certificadas.
