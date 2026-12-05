# Reglas de negocio y criterios de medición

## Contabilización física observada en el código

| Escenario | Evento físico único y evidencia | Tratamiento analítico |
|---|---|---|
| Cotización y orden | La cotización no descarga. La orden confirmada puede comprometer stock. | Ver reservas activas y aplicaciones vigentes. Separar conversión y entrega. |
| Factura estándar directa y boleta | El insert de factura estándar con origen documental y el insert de boleta registran salida tipo 3 vía `warehouse_apply_stock_delta`. | Facturar y contabilizar stock coinciden en este escenario. La boleta es una venta, no una orden adicional. |
| Orden con entrega física y factura posterior | `app_post_sales_delivery` crea el movimiento tipo 3 con guía y línea. `app_invoice_from_deliveries` registra origen `DELIVERY` y las aplicaciones de facturación sobre líneas. | La factura reconoce el importe comercial. El costo se asigna desde las líneas de guía facturadas, considerando parcialidad. No se repite la salida. |
| Factura de reserva | La factura no descarga. Guías inventariadas de su origen la descargan por cantidad entregada. | Facturación y cumplimiento se miden por separado. El costo de la cantidad no entregada queda N/D. |
| Anticipo | Factura `ADVANCE` no descarga; la aplicación al comprobante final está registrada aparte. | Excluir anticipo y sus NC directas de la venta neta para evitar doble cómputo. |
| Guía sobre factura estándar o boleta ya contabilizada | La guía no postea el stock en el flujo de `global/sales-fulfillment.php`. | Conservar referencia logística sin duplicar la salida del comprobante. |
| Nota de crédito | Solo `DEVOLUCION_TOTAL` y `DEVOLUCION_ITEM` generan movimiento tipo 4 en la línea base. El costo registrado puede tomar el promedio actual, incluso cero. | Importe elegible con signo negativo. Cantidad física desde el registro tipo 4 y reverso, nunca desde cualquier nota. El costo recuperado requiere trazabilidad. |
| OC y factura de proveedor | Flujo de compra sin entrada hasta recepción. | Tratar orden, factura y recepción como tres etapas del mismo circuito. |
| Recepción | `modules/compras/goods-receipts.php` registra entrada tipo 1 y valor base por línea. | Usar `valuation_exchange_rate` capturado para el costo base si aplica. Mantener separado el costo en moneda del documento. |
| Transferencia | El origen tipo 6 y destino tipo 7 tienen cantidad y valor opuestos por línea. | Efecto global cero, mostrados ambos almacenes. La anulación registra reversos tipo 5. |
| Ajustes, entradas/salidas manuales | `global/inventory-document.php` registra tipos 1/9 con valor de línea. El ingreso legacy conserva movimientos históricos. Costos de entrega registran ajuste tipo 8 sin cantidad. | Separar ajustes de costo y cambios físicos. No contar transferencias o ajustes como compras. |
| Anulación | Los flujos registran reversos tipo 5 y reversiones de aplicaciones cuando aplica. | El Kardex conserva ambos movimientos hasta el corte. Los KPI comerciales y de pendencia excluyen estados terminales del tipo pertinente. |

## Dinero, neto e impuestos

- Separar grupos por moneda normalizada con `global/currency.php`. MN se representa como PEN y ME como USD. Esto conserva la unidad de origen. En conversión, exigir tasa histórica, fecha y fuente con cobertura visible. La tasa de recepción vale para esa recepción, no para una venta ajena.
- R01 y KPI-V01 usan importe comercial sin IGV, con signo según documento y con conciliación de descuento/ajuste de cabecera. Antes de certificar el reparto por línea, verificar `total_sub`, `total_tax`, `total_net`, `discount_value`, redondeo y descuentos en los emisores directos y por entrega. La suma por línea debe explicar exactamente el total de cabecera. No reutilizar el nombre de la métrica del panel legacy como prueba de equivalencia.
- Separar estado documentario del fiscal. Definir política de vigencia por tipo en código y documentar exclusiones, NC cuyo origen está ausente, moneda incoherente y soporte de reserva. Reportar cobertura para el universo que no se puede clasificar.
- Costo histórico por movimiento, en moneda de valoración demostrable, como `ABS(inventory_value_delta/quantity)` si la cantidad no es cero. Cuando un dato es cero y falta evidencia de valoración, marcar N/D. Para márgenes, revelar N elegible/N total y no introducir un costo actual para compensar un histórico ausente.

## Inventario, fechas y cohortes

- R08 tiene grano `warehouse_id,product_id` al corte actual. Disponible = físico menos reservado. Pendiente de recibir se muestra aparte y solo por vínculo y destino comprobables. R09 reconstruye cantidad y valor antes del intervalo y luego aplica movimientos en orden `registration_date,id`. No ocultar la falta de saldo inicial histórico. Filtros de visualización por tipo o usuario se aplican después del cálculo de saldos.
- Para stock, la fecha de corte debe nombrar qué instante representa. Los movimientos tienen registro SQL y algunos documentos fecha operativa. No mezclar las dos escalas dentro de una serie.
- Cotización convertida = vínculo comprobado a destino elegible. Una cotización cuenta una vez, aunque tenga varios destinos. La cohorte se define por fecha de emisión y ventana de maduración. El monto parcial se concilia desde aplicaciones elegibles por línea.
- OTIF usa compromiso original y universo vencido o cerrado. La cantidad entregada proviene de eventos válidos acumulados y la primera entrega se presenta aparte. Un vencido sin entrega incumple si es evaluable. Sin fecha original o entrega real demostrable, indicar exclusión y cobertura. Usar horas corridas en Lima salvo calendario hábil explícito.
- Pago y cobro se miden al grano aplicación, con encabezado vigente y moneda homogénea. Para aging, validar si el saldo puede reconstruirse a la fecha pedida. Una cuenta actual no prueba el saldo en una fecha anterior.

## KPI versionados

| ID | Fórmula / grano | Denominador y estado ante brecha |
|---|---|---|
| KPI-V01 | Suma neta sin IGV de venta válida menos NC elegible, por moneda | N de comprobantes clasificados, faltantes de moneda/origen por separado. |
| KPI-V02 | Cotizaciones convertidas únicas / elegibles de la cohorte | N elegibles maduras. No calculable si N=0. |
| KPI-V03 | Mediana de emisión menos recepción real de la solicitud | N de pares válidos. Sin captura histórica, no medible. |
| KPI-V04 | Mediana de entrega final menos confirmación de orden | N de trazas completas, con parciales acumulados. |
| KPI-I01 | Líneas contadas con diferencia dentro de tolerancia / líneas efectivamente contadas | N evaluado, tolerancia de la sesión. Una sesión cancelada no cuenta. |
| KPI-I02 | Líneas de demanda con faltante / líneas de demanda evaluadas | N de demanda antes de la decisión. Stock cero aislado no cuenta como quiebre. |
| KPI-I03 | Costo de ventas / valor promedio a cortes comparables | N de cortes con valor verificable y cobertura del costo en el período. |
| KPI-L01 | Órdenes íntegramente a tiempo / órdenes evaluables | N vencidas o cerradas con compromiso original, incluyendo abiertas vencidas. |
| KPI-C01 | Líneas completas a tiempo / líneas con obligación vencida | N compromisos originales trazables. |
| KPI-G01 | Relaciones válidas / relaciones examinadas | N de relaciones con validación definida y acceso autorizado. |
| KPI-G02 | Registros conformes / universo evaluado por regla | N independiente por regla. No promediar tasas heterogéneas. |

Los umbrales, objetivos y definiciones 1.0 se validan con la fuente del proceso antes de publicarse. Las pruebas funcionales del prototipo son evidencia del software, nunca evidencia causal de mejora operativa.

### R09 · Kardex y verificación de apertura

La fecha del reporte es `tbl_warehouse_movement.registration_date` en Lima. Selecciona hasta 366 días por consulta en cualquier parte del historial registrado. El orden cronológico es fecha de registro e ID. El saldo acumula todos los movimientos de la posición hasta cada fila, con una apertura que suma las filas anteriores al rango. Los filtros de tipo, usuario y referencia se aplican después del acumulado. La paginación y el orden descendente tampoco cambian el saldo.

El total de todo el historial registrado se contrasta con la existencia vigente en la misma transacción de lectura. Si cantidad o valor difieren se oculta el saldo correspondiente, se conserva el movimiento y se informa cobertura parcial. La igualdad es una conciliación con el dato registrado. La cobertura de inventario anterior a la migración no se puede certificar por esa igualdad. Los movimientos físicos cuyo valor registrado es cero dejan el costo unitario como N/D. La valoración es el efecto registrado en moneda base y requiere permiso. El actor se muestra por ID con permiso de auditoría. La referencia y el enlace se limitan a los tipos documentales permitidos para el perfil.

### R30 · Trazabilidad y verificación

Cada vista usa un grano independiente. Las cabeceras muestran aristas registradas con ambos tipos autorizados. La verificación de cabecera comprueba existencia de ambos extremos. La aplicación de línea comprueba pertenencia de ambas líneas, etapa admitida por el motor, artículo, estado, cantidad registrada y acumulados vigentes por etapa. El mismo destino puede recibir aplicaciones de varios orígenes si su cantidad se respeta.

El saldo vigente descuenta únicamente aplicaciones activas de todos los documentos elegibles de esa etapa. La fecha filtra la creación del vínculo y no convierte el saldo vigente en un saldo histórico. Si el perfil no puede ver todos los tipos necesarios, el saldo no se expone y la validación dependiente se indica como alcance parcial. El porcentaje usa registros verificables como denominador y conserva el tamaño de muestra previo a esa exclusión. Una reversión permanece visible y libera el saldo. Una relación con cabecera huérfana se cuenta como excepción y solo enlaza el extremo existente. Los movimientos se cuentan cuando hay una referencia a la línea destino y permiso de inventario.

### R31 · Calidad e integridad

La consulta evalúa el estado actual de cada regla y muestra una fila por excepción dentro de la regla seleccionada. Su universo considera únicamente entidades verificables bajo los permisos de la sesión. Cada conformidad divide registros sin excepción entre registros evaluados de esa regla. Sin denominador no se calcula porcentaje. Los porcentajes de reglas distintas se muestran por separado y no se promedian.

| Regla | Universo y prueba |
|---|---|
| Stock maestro y almacenes | Artículos registrados, cuya cantidad del maestro se compara con la suma de posiciones por almacén. |
| Saldos fuera de rango | Posiciones artículo–almacén, con físico negativo, reserva negativa o reserva superior al físico. |
| Referencia de movimiento | Movimientos cuyo tipo actual requiere documento, con tipo vacío o de una fuente conocida y autorizada. Las entradas y ajustes legacy pueden carecer de documento. |
| Duplicados | SKU no vacío normalizado con mayúsculas y sin espacios en extremos. Una coincidencia se muestra por artículo involucrado. |
| Clientes y proveedores | Documento y nombre de cliente, código y razón social de proveedor. La identidad técnica de consumidor final queda fuera del universo de identificación del cliente. |
| Compatibilidad de aplicaciones | Aplicaciones que pueden verificarse con el motor y los extremos autorizados. Incluye etapa, pertenencia de líneas, artículo y estado. |
| Cantidades en exceso | Aplicaciones con cantidades comparables y alcance suficiente. Compara cantidad aplicada o acumulado activo contra origen y destino. |
| Monedas de notas de crédito | Notas cuyo comprobante de origen se puede resolver. Usa normalización MN/PEN y ME/USD antes de comparar. |
| Reversiones de inventario | Documentos de inventario anulados con residual físico o de valor por artículo y almacén en el registro de movimientos. |
| Fecha de inventario | Documento de inventario con fecha contable de calendario inválida. |

La hora mostrada corresponde a la detección durante el cálculo actual. Las excepciones se reportan sin corregir ni guardar cambios sobre las fuentes. El estado de revisión, la asignación y la tendencia proceden del registro descrito a continuación.

### Seguimiento de R31

Los cambios de revisión se registran como eventos con autor, fecha, versión, estado y responsable. Cada caso pertenece a una combinación estable de regla, entidad, ID y ámbito. La primera detección se conserva. Guardar se permite solo para una excepción que sigue verificable. Los cambios simultáneos se resuelven con versión y respuesta 409 si otra sesión ya guardó. Revisar una excepción no modifica el ERP ni elimina el hallazgo de los indicadores.

La observación se registra por acción explícita, una vez por día, regla y versión de definición. Los conteos y los casos proceden del mismo snapshot de lectura. Solo los usuarios con acceso a todas las fuentes de la regla pueden guardar y ver su tendencia global. Los días sin captura aparecen como huecos. Cada punto conserva su denominador. La consulta actual funciona sin las tablas nuevas y, en ese caso, informa que el seguimiento requiere la migración.

### R10 · Conteo y exactitud física

La sesión fija existencias, tolerancia, almacén y costo promedio bajo bloqueos cortos sobre los artículos y posiciones. El bloqueo dura la transacción de apertura, no el período entre apertura y recuento. El alcance es un artículo activo o las posiciones activas ya registradas del almacén. Un artículo con lotes conocidos conserva una línea por lote conciliado. Si los lotes no concilian se rechaza su apertura para evitar dobles conteos. La serie se representa por cantidad hasta disponer de una fuente de identidad individual verificable.

Cada captura exige la versión vigente de la línea. Si hubo movimientos físicos registrados después del corte y antes de guardar, se pide un nuevo conteo de esa posición. Un movimiento posterior a una captura válida no modifica la evidencia guardada. El flujo permite revisar y cerrar con líneas pendientes explícitas, o cancelar. Se conserva la autoría y la fecha de captura, revisión y cierre. Ninguna transición aplica ajustes de inventario.

La exactitud divide coincidencias entre líneas contadas. La completitud divide líneas contadas entre todas las líneas del alcance. Las diferencias físicas se agrupan por unidad y las valorizadas por moneda base del corte. El costo desconocido se excluye del total valorizado y se informa su cobertura. La muestra del reporte incluye únicamente sesiones cerradas.

### Conciliación inicial para R01

El cálculo actual de `app_validate_legacy_sales_input` suma bases e IGV antes de aplicar el descuento de cabecera sobre el importe bruto. Por ello, para un documento de base 100, IGV 18 y descuento de 10 %, el total es 106,20 y la base después del descuento es 90. En una prueba local se verificaron también descuento cero, un ajuste documentado de redondeo y el rechazo de totales inconsistentes.

Esta comprobación aún no define un reparto fiscal válido para todos los comprobantes históricos ni para documentos con distintas afectaciones. R01 debe comparar el resultado con el XML y la política fiscal aplicada, preservar los importes fuente y señalar la cobertura antes de atribuir montos por línea.

En la copia local de `appu-sunat-api`, rama `feature/peru-integrations-20261106` en `9f6da6e`, `AppuDocumentMapper.php` envía subtotal, impuesto, descuento y total de cabecera al generador. `GreenterDocumentFactory::assertTotals` compara los totales con las líneas y rechaza un descuento global distinto de cero. Esta evidencia corresponde a esa copia y no acredita la versión activa del servicio en Hostinger. Para R01, el tratamiento fiscal de descuentos globales y de documentos históricos debe apoyarse en el XML y estado fiscal disponibles por comprobante. El estado de envío y la vigencia comercial son dimensiones distintas.

La verificación de solo lectura en Hostinger identificó `current` apuntando a `releases/2e1c4ca`. El archivo activo `src/Service/GreenterDocumentFactory.php`, SHA-256 `6dcf9887a3df7be348f7840b85231a0d37b5ef81bca032818b262e0998adc4e3`, conserva el rechazo de descuento global en `assertTotals`. La tabla `tbl_sunat_document` contiene estado fiscal, referencia interna, ruta de XML, resumen y ruta de CDR. La existencia de esos campos no demuestra que cada comprobante histórico tenga XML disponible ni conciliado.

La versión local R01 0.1 presenta una **base ERP conciliada**, no una validación del XML. Solo incluye en el indicador documentos comercialmente vigentes con un único estado SUNAT registrado `accepted` u `observed`, moneda reconocida, sin descuento global ni ajuste de redondeo, y con cabecera y líneas que concilian. El estado guardado no demuestra por sí mismo el ambiente de emisión ni la autenticidad de un CDR. Los documentos sin evidencia o con conciliación pendiente permanecen visibles y su importe neto aparece N/D. El resultado se agrupa por moneda original, sin tipo de cambio supuesto.

Una nota elegible requiere origen factura o boleta vigente con estado fiscal registrado, moneda equivalente y cabecera y líneas de origen conciliables, aunque la emisión del origen esté fuera del filtro de fechas. Se excluyen anticipos y sus notas. Si la suma de notas vigentes con aceptación registrada de la misma moneda excede la base del origen, se excluyen las notas afectadas. Esa revisión considera el estado actual y notas fuera del período de consulta; no reconstruye la situación histórica al cierre de cada período. La atribución fiscal de descuentos globales, ajustes y líneas, y la comparación con XML siguen pendientes.

## Investigación R02: evidencias y restricciones de conversión

- La conversión desde cotización a orden guarda `quotation_id`, un vínculo `CONVERSION` de cabecera y, si el motor documental está disponible, aplicaciones `CONVERSION` por línea. La migración `20261025_allow_reconversion_after_cancelled_sales_order.sql` permite conservar varias órdenes históricas para una cotización. Es necesario agrupar por cotización y excluir destinos anulados según el dominio de cada tabla.
- La emisión directa de factura o boleta guarda `quotation_id` y relación `DIRECT_CONVERSION`, pero la política actual del motor no incluye cotización a factura o boleta. La ausencia de aplicaciones por línea no demuestra monto convertido cero. No se debe sumar el total de facturas posteriores a una orden como otra conversión de la misma cotización.
- El vínculo de cabecera se registra con `registration_date`; la fecha de emisión del destino tiene otra semántica. Las migraciones o importaciones podrían crear vínculos a posteriori: el reporte debe declarar la fecha usada y tratar secuencias imposibles o sin evidencia como cobertura incompleta.
- La anulación o reversión actual no prueba por sí sola el estado al finalizar una ventana histórica. Para una cohorte madura, definir si se mide conversión vigente al corte actual o histórica al cierre de ventana; la segunda requiere historia suficiente para todos los eventos y no debe inferirse solo del estado actual.
- El importe parcial exige precio y descuento de la línea origen, aplicaciones activas y validación de moneda; descuentos de cabecera, cambios posteriores, ausencia de aplicaciones y conversiones directas precisan conciliación antes de sumar. Presentar N/D y cobertura cuando la evidencia no permita atribución.
- El filtro de maduración debe documentar límite de ventana y zona horaria, separar cotizaciones aún inmaduras, y no añadir al numerador conversiones posteriores al límite si el indicador promete una ventana fija. Las fechas futuras o invertidas son excepciones, no tiempos negativos válidos.

## R20: cobertura inicial, OTIF no medible

La primera vista de R20 tiene una fila por orden e informa la cobertura del compromiso original y su fecha actual, los cambios registrados y el estado de salida física conciliada. La cantidad de cambios solo se muestra cuando la captura inicial está acreditada. Para datos históricos o divergentes el original y su historial de cambios quedan N/D. El indicador OTIF, la primera y la última recepción permanecen N/D: ninguna salida, guía o factura se interpreta como recepción. El despacho interno existente registra estado y hora sobre factura o boleta, pero aún no acredita la cantidad recibida por cada línea de orden.

La vista es parcial: faltan captura y validación de recepción por línea, universo elegible, devoluciones, primera entrega, puntualidad, gráficos de cumplimiento y pruebas de volumen y concurrencia. El acceso requiere reportería, ventas y logística, y la descarga requiere exportación.

## R21: saldos y aplicaciones relacionadas, versión inicial

R21 reutiliza la conciliación y filtros de R03 para obtener una fila por línea de orden; una salida de almacén no demuestra la recepción del cliente. En cada fila lista hasta 20 aplicaciones de cumplimiento, incluidas reversadas, y aclara que la referencia no es validación independiente de la salida. También busca aplicaciones de guías vinculadas por la línea de una factura de reserva. La ruta de trazabilidad permite investigar relaciones adicionales. Una factura generada desde una guía no se suma otra vez como salida. Se requieren simultáneamente permisos de reportería, ventas y logística; el CSV requiere además exportación. El compromiso original y la reserva por línea siguen como N/D si no existe evidencia.

La opción «Aplicaciones de salida» pagina al grano línea–aplicación y conserva una fila para líneas sin aplicaciones. La cantidad aplicada no equivale automáticamente a salida física: el saldo sigue dependiendo de la conciliación. Solicitado, salida y saldo se repiten por cada aplicación y no deben sumarse entre filas. Los enlaces conducen a trazabilidad del documento identificado; las referencias ausentes quedan explícitas.

Al seleccionar un artículo se comparan cantidades solicitadas y salidas físicas verificadas de hasta diez clientes, usando la misma escala y sin sumar SKU diferentes. Solo se incluyen líneas conciliadas, órdenes no anuladas y clientes identificados; cada barra filtra por cliente y conserva el artículo. Los KPI de órdenes conservan la clasificación de la orden completa aun cuando el detalle se filtra por artículo.

La comparación por canal usa únicamente el campo personalizado `canal_venta` de la orden, sin inferirlo de otros documentos. Si no existe definición o valor, agrupa como «Sin asignar»; un valor registrado con ese mismo texto permanece distinguible. Los filtros y enlaces usan el código registrado; valores históricos demasiado largos o con caracteres de control se muestran sin enlace directo. La comparación conserva la restricción de un artículo y líneas conciliadas.

El análisis de atrasos cuenta órdenes únicas confirmadas, con saldo verificable y fecha actual de compromiso anterior a hoy en Lima, en intervalos de 1–7, 8–30 y 31 o más días. Los intervalos filtran la misma población; no son una medida histórica de puntualidad ni prueban recepción. La fecha es mutable y no se presenta como compromiso original.

Esta versión aún no cumple toda la especificación R21: faltan referencias históricas ausentes, evidencia de recepción, compromiso original y pruebas de rendimiento representativas. El reporte no se considera certificado ni listo para producción por esta implementación parcial.

## Investigación R03: cumplimiento y reserva

- La orden tiene estados comerciales `Pendiente`, `Confirmada`, `Atendida` y `Anulada`; `Atendida` se alcanza al completar la facturación y no es sinónimo automático de entrega física. `delivery_status` se recalcula aparte. La orden confirmada reserva por producto y almacén, pero `tbl_warehouse_stock.reserved_quantity` es un saldo agregado: no identifica directamente cuánto corresponde a una línea u orden. No presentar ese saldo como reserva propia de cada línea ni sumarlo repetido por orden. La reserva individual necesita evidencia adicional o mostrarse N/D.
- Las entregas directas desde orden registran aplicaciones activas `FULFILLMENT` a guías; una factura o boleta directa puede registrar `BILLING` y `FULFILLMENT` para la misma cantidad, por lo que sumar etapas duplica. La facturación posterior de una guía es otra etapa y no añade una nueva entrega física. Las aplicaciones revertidas dejan de consumir saldo, y una aplicación activa requiere contrastar el estado y las líneas de ambos extremos.
- Una factura de reserva vinculada a orden puede originar guías y sus aplicaciones tienen como origen la línea de factura, no la orden. Para atribuirlas a la línea de orden se requiere una cadena de aplicaciones verificable, cantidades no sobreaplicadas y artículos coincidentes; no basta hacer coincidir producto y cliente. Sin cadena completa declarar cobertura parcial y saldo N/D cuando sea necesario.
- El indicador de entrega física no debe asumir que una guía vigente posteó inventario: revisar `inventory_posted` y movimientos por línea y sus reversos. Las guías históricas migradas pueden carecer de trazabilidad completa. La fecha de registro de guía y la fecha en que el cliente recibió mercancía son eventos distintos; no confundirlos con entrega al cliente ni OTIF.
- `delivery_date` es la fecha actual de la orden. La captura aditiva registra desde su activación el compromiso al crear y sus cambios. R03/R21 muestran el original solo si el primer evento es de alta y el último concuerda con la fecha vigente; sin registro inicial o ante divergencia queda N/D. No se reconstruyen compromisos históricos y un cambio externo intermedio revertido puede ser indetectable. Esta captura no demuestra recepción ni permite calcular OTIF.
