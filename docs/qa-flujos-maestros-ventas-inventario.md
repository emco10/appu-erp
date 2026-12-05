# Validacion integrada de maestros, ventas e inventario

## Cobertura automatizada local

- `tests/legacy-sales-http.php`: crea un cliente y un articulo por los endpoints de sus maestros, registra una entrada por el documento de inventario y comprueba que stock, costo promedio y valor coinciden antes de continuar. Luego ejercita cotizacion, orden, boleta, nota de credito, factura directa, reintentos y anulaciones.
- `tests/purchase-process-http.php`: crea proveedor y articulo mediante los endpoints de maestros y recorre solicitudes, aprobaciones, orden, recepcion y factura de proveedor (estandar y reserva), con reintentos, saldos y reversiones.
- Los escenarios usan una base local `_qa`, datos temporales y series no habilitadas para SUNAT. La limpieza afecta unicamente a los registros creados para la prueba. No se emitieron comprobantes reales.
- `tests/run-http-qa.ps1 -MasterFlowsOnly` ejecuta ambos recorridos; la suite HTTP completa se ejecuto con ambos cambios.

## Limites y pendientes

La cobertura HTTP no acredita por si sola todas las acciones visuales, todos los permisos o toda la integracion SUNAT. Permanecen pendientes la revision individual de pantallas y las devoluciones sin salida directa identificable descritas en `docs/costo-devoluciones-20261205.md`. Revisar ademas el comportamiento de las asignaciones de lotes y los costos al anular devoluciones luego de movimientos posteriores antes de afirmar integridad total del inventario.
- Revision automatizada Chromium: 100 vistas en 1366 y 390 px, con patrones de interfaz, presencia y ausencia de desbordamiento; incluye Entregas. Es una comprobacion estructural, no una revision de cada boton ni una prueba de SUNAT.
