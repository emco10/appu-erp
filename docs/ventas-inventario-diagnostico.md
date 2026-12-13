# Ventas e Inventario · Diagnóstico de arquitectura y experiencia de uso

13 de diciembre de 2026 · Revisión de flujos de APPU ERP

## Qué resuelve esta entrega

El vendedor puede generar un documento individual desde una oferta u orden guardada, revisar lo que va a compartir y enviar el archivo con las aplicaciones de su equipo. Quien consulta inventario puede separar la cantidad disponible de la vigencia de un lote y abrir el Kardex de la posición elegida.

### Cómo entregar el PDF

1. En **Ventas → Ofertas de venta** guarda la oferta o abre una existente. En **Ventas → Órdenes de venta** abre la orden guardada. Si usaste Guardar y nuevo, vuelve al listado y selecciona la fila anterior.
2. Pulsa **PDF para cliente** en la ficha o **PDF** en la fila. **PDF del listado** exporta la tabla de consulta y tiene otro propósito.
3. Abre la copia y comprueba razón social, RUC o DNI, número, estado, moneda, líneas, descuentos, entrega y total. Si hay un error, cierra la copia, corrige el documento cuando su estado lo permita y vuelve a generarlo.
4. Cuando aparezca **Compartir archivo**, elige correo o WhatsApp en el selector del dispositivo, selecciona al destinatario y confirma el envío. Si el equipo no admite compartir archivos desde el navegador, usa **Descargar PDF** y adjúntalo como documento en el chat o correo.
5. Comparte el archivo. La ruta del ERP requiere una sesión autorizada. El PDF es una copia comercial del registro en el momento de generarlo. No reemplaza una factura, una boleta ni una guía.

## Diagnóstico y decisiones aplicadas

| Prioridad | Hallazgo y efecto | Cambio aplicado | Cómo comprobarlo |
|---|---|---|---|
| Alta | La acción PDF de la consulta descargaba el listado. Confundirlo con la oferta podía revelar operaciones de otros clientes. | Separar exportación de tabla y documento por fila. Reutilizar la misma acción en las fichas de oferta y orden. | Descargar dos documentos de números distintos y verificar un único cliente por archivo. |
| Alta | En creación y edición puede haber cantidades o precios todavía sin guardar. | La ficha solo habilita el PDF en consulta. Un servicio de lectura toma cabecera y líneas guardadas en una misma transacción y verifica los importes. | Editar una oferta, comprobar que se oculta la acción, guardar y volver a abrir. Un total incoherente bloquea el PDF. |
| Alta | Un documento operativo contiene datos internos que el comprador no necesita. | Selección explícita de campos comerciales. Se omiten costos, centros de costo, proyectos, notas internas y usuarios. El PDF identifica estado, moneda e impuestos. | Revisar la copia y comparar con el detalle. El acceso requiere lectura de Ventas. |
| Alta | La consulta de inventario entregaba costos a perfiles con lectura de inventario. | La consulta SQL omite costos y valoración sin el permiso de costos. La vista y la exportación respetan el mismo alcance. | Verificar la respuesta JSON, las columnas y los controles con un rol limitado. |
| Alta | El límite superior de vencimiento incluía lotes ya vencidos. La fecha se comparaba también en UTC en el navegador. | Separar vencidos del período desde hoy hasta el límite inclusive. Fechas relativas calculadas por la base. El acceso desde Inicio solicita 30 días con saldo libre. | Lotes de ayer, hoy, día 30 y día 31. El de ayer aparece solo entre vencidos, y el día 31 queda fuera del plazo. |
| Media | Tras una consulta fallida o lenta se podía leer o exportar una selección anterior. | Invalidar vista y exportación al cambiar filtros. Cancelar la solicitud anterior y mostrar estados de carga, error y cero resultados. | Modificar un filtro y verificar que los datos solo reaparecen después de consultar. |
| Media | La pantalla separaba existencias e historial en dos contenedores y exigía repetir filtros para investigar movimientos. | Una sola vista, indicadores, accesos rápidos, 25 filas por página, detalle móvil, historial desplegable y vínculo al Kardex con artículo y almacén. | Abrir el Kardex desde una fila y comparar ambos filtros. El detalle histórico cubre los últimos 30 días. |

## Lectura correcta de Inventario

- **Físico** es la cantidad registrada. **Disponible** corresponde a físico menos reservado. Una cifra positiva puede pertenecer a un lote vencido. La vigencia se muestra aparte y se debe revisar antes de prometer entrega.
- **Por vencer con saldo** exige saldo libre positivo. El filtro numérico de días utilizado por sí solo considera todos los lotes del plazo, incluidos los reservados. Cero días corresponde a hoy.
- Las tarjetas distinguen artículos únicos, filas sin disponible y lotes. Un artículo puede aparecer en varios almacenes o lotes. No se agregan unidades de productos distintos.
- El CSV refleja todas las filas consultadas, también las de otras páginas. El historial muestra hasta 200 salidas activas del artículo y almacén. Los filtros de vencimiento y disponibilidad se aplican al saldo presente.
- El Kardex requiere permiso de Reportes. La fila enlaza al artículo y almacén. Para investigar un lote concreto se conserva la sección de salidas trazadas.

## Límites y prioridades posteriores

La revisión cubre la preparación y entrega comercial y la consulta de existencias. No se modificaron asientos, reservas, valorización, movimientos, emisión tributaria ni el proceso de confirmación de pedidos.

1. **Promesa de entrega.** La disponibilidad física por sí sola resulta insuficiente para aceptar un pedido. Conviene acordar una política de lotes vencidos, vida útil mínima y reserva concurrente. La prueba de aceptación sería simular dos vendedores compitiendo por el mismo saldo sin sobreasignar unidades.
2. **Seguimiento comercial.** Compartir con el sistema operativo no permite acreditar que el cliente recibió o aceptó la oferta. Si se necesita esa trazabilidad, se debe definir cómo conservar versiones, destinatario y evidencia de entrega. El sistema actual no marca envíos ni aceptación automáticamente.
3. **Volumen.** La paginación de pantalla limita el trabajo de renderizado. La consulta de stock todavía trae el conjunto filtrado completo. Antes de trasladar paginación y exportación al servidor conviene medir con volúmenes representativos y verificar que tarjetas, páginas y descarga usen el mismo corte.
4. **Documentos históricos.** Los datos del cliente y líneas se toman del documento. El emisor usa la configuración actual de empresa. Un cambio posterior de razón social o dirección puede modificar la cabecera de una copia regenerada. Si se necesita reproducción exacta de versiones previas, se requiere un archivo documental versionado.

## Pruebas reproducibles

En la base local de QA se habilita `APPU_COMMERCIAL_BROWSER_QA=1` al ejecutar `tests/run-http-qa.ps1 -ReportingHttpOnly`. Se crean y retiran registros de prueba de ambos tipos y cuatro lotes. Se comprueban estados, fechas, importes incoherentes, filtros y descargas. El navegador simula el selector de compartir y verifica nombre, tipo y firma PDF. No se contactan destinatarios. Las pruebas de escritorio y móvil usan anchos de 1366 y 390 píxeles.
