# Costo de devolucion de cliente: diagnostico y regularizacion

Se identifico una devolucion fisica cuyo ingreso uso el costo promedio del almacen vacio. El documento original tiene una salida de 60 unidades por 1.754,22 PEN; el costo de la unidad devuelta resulta 29,237 PEN. Una entrada posterior tiene otro costo y no debe usarse para esta devolucion.

Para nuevas devoluciones vinculadas directamente a factura o boleta, el sistema busca una linea y un movimiento de salida unico, por articulo y almacen, con cantidad y valor conciliados. Calcula el ingreso proporcional al costo de salida, sin usar el precio de venta. Se registra la linea de la nota en el movimiento nuevo.

La herramienta CLI `bin/reconcile-direct-return.php` ensaya por defecto. Con `--apply` agrega un movimiento de ajuste de valor, sin reescribir movimientos anteriores. Exige administrador activo, nota y documento vigentes, una linea y movimiento verificables, ultimo movimiento sin movimientos posteriores, saldo y kardex conciliados y costo original positivo. La repeticion se rechaza. Antes de cualquier aplicacion operativa se requiere respaldo y verificacion del estado actual.

Limitacion: los documentos sin una salida directa unica verificable (incluidas salidas mediante entregas o historicos sin linea trazada) mantienen el comportamiento anterior; la resolucion de sus costos y la representacion explicita de costos no determinados siguen pendientes. No se afirma que toda la valorizacion del ERP este corregida.

QA: `tests/credit-return-cost.php`, `tests/credit-return-reconcile.php` en una base QA desechable con ensayo, aplicacion, rechazo de movimientos posteriores y repeticion. Suite HTTP completa sin regresiones. No se afectaron comprobantes reales durante las pruebas.
