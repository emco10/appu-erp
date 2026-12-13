# Bloque 4 · Ventas y logística

## Lectura del resultado

R20 0.2 conserva una fila por orden. El período corresponde a la emisión de la orden. Las salidas físicas y las declaraciones se leen en su estado vigente. La vista permite cruzar el compromiso original con la recepción declarada y el estado de salida. El gráfico y los filtros usan el conjunto completo, incluso en páginas posteriores.

R21 0.6 conserva el saldo de R03 por línea y muestra por separado la cantidad y última fecha de recepción declarada. El detalle por aplicación omite estos totales. Se exige acceso a reportes, ventas y logística. La descarga exige además exportación. Los reportes omiten observaciones, motivos de anulación y autores de la declaración.

| Estado de R20 | Regla |
|---|---|
| Sin declaración activa | Ninguna declaración vigente de la orden. Se desconoce la cantidad recibida. |
| Declaración parcial | Una o más cantidades declaradas y conciliadas. Queda al menos una línea sin cubrir por completo. |
| Declaración completa | Todas las líneas cubren su cantidad pedida. Cada artículo se compara por separado. |
| Declaración inconsistente | Existe una declaración con vínculo, cantidad, fecha o salida inconsistente. Se omiten fechas y conteos de recepción de la orden. R21 permite revisar la línea. |
| Orden anulada | Se conserva el registro sin atribuirle recepción. |
| Fuente no disponible | Falta el esquema de declaraciones. La cobertura queda sin dato. |

Se agrupan las declaraciones activas por línea de guía antes de sumar por línea de orden. Se exige guía directa entregada, almacén y producto concordantes, aplicación única vigente, cantidad dentro del límite y movimiento conciliado por R03. Se admiten fechas desde la emisión de la guía hasta el día actual. Una factura posterior a la guía conserva la salida original. Las anulaciones retiran la declaración del cálculo.

OTIF sigue N/D. La declaración manual carece de comprobación independiente del cliente. Las guías desde factura de reserva y las salidas directas por comprobante tampoco aportan esa evidencia. El compromiso inicial exige historial concordante. Se mantienen separados el compromiso actual, la fecha original y las fechas declaradas.

## Verificación reproducible

En una base QA local con las migraciones al día, ejecutar `tests/run-http-qa.ps1 -SalesReportingOnly` y después `tests/run-http-qa.ps1 -RealSession`.

| Reportes | Contraste en QA |
|---|---|
| R01 | Moneda, notas de crédito elegibles, exclusiones, cobertura fiscal y paginación. El cotejo tributario externo queda fuera del bloque. |
| R02 | Madurez, conversión única, cancelaciones y destinos duplicados. |
| R03, R20 y R21 | Orden de 10 unidades, guías de 6 y 4, facturación y reversos. Declaraciones de 2, 4 y 4, pérdida temporal del vínculo al movimiento, anulación, filtros y CSV. El saldo físico permanece independiente. |
| R04 | Cronología de solicitudes, fechas del documento, enlaces repetidos, reintentos, auditoría y CSV. |
| R22 | Altas, clasificación, revisión concurrente, mediana, percentil 90, cobertura y muestra vacía. Las incidencias registradas aún no permiten estimar una tasa sobre todas las operaciones. |

La prueba local de volumen usa 500 órdenes de tres artículos, 1 500 líneas y 300 salidas. Se esperan 400 órdenes sin declaración activa, 50 parciales, 49 completas y una con exceso de 0,001. Las dos páginas deben conservar los mismos indicadores y gráficos. Esta muestra sintética sirve para validar los cálculos. El tiempo en producción depende del volumen y los índices.

El bloque utiliza tablas existentes. No modifica el esquema ni los procesos de emisión, inventario o recepción.
