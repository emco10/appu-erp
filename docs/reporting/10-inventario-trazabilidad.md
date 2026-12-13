# Inventario y trazabilidad · Bloque 3

Base de integración `7f80cc2` del 12 de diciembre de 2026. Los cambios amplían consultas y pruebas. No requieren migraciones ni recalculan saldos almacenados.

## Cómo revisar una diferencia

1. En **R08**, seleccionar el artículo y almacén. El disponible es el físico menos la reserva. Una reserva total deja disponible cero. Una reserva excesiva deja visible el valor negativo. Este control de rango no atribuye reservas a pedidos individuales.
2. En **R31**, elegir **Saldo físico y Kardex**. Cada combinación de artículo y almacén se cuenta una vez si tiene movimientos o si su saldo físico registrado es distinto de cero. Un saldo cero sin historial queda fuera del denominador. Se distinguen movimientos sin posición, saldo sin movimientos y diferencia cuantificable. Solo se requiere inventario además de los permisos propios de R31. El control evita exponer costos.
3. Abrir **R09** desde la fila de R08 o la descripción de la excepción en R31. El vínculo inicia los últimos 30 días. Ampliar el período si el movimiento es anterior. El informe solo devuelve filas con movimiento dentro del rango.
4. Comparar el saldo inicial con los movimientos firmados, ordenados por fecha de registro e ID. El cierre corresponde al intervalo seleccionado. La diferencia actual se calcula por separado contra todo el historial, también los movimientos posteriores al cierre.

Por ejemplo, una apertura de 20 unidades, una entrada de 5 y una salida de 7 dan un cierre de 18. Un ajuste de valor con cantidad cero modifica el importe y mantiene las 18 unidades. Los filtros de documento, tipo y usuario reducen las filas visibles sin cambiar los saldos. Apertura, variación y cierre se repiten por posición y no deben sumarse entre filas.

La diferencia es el saldo vigente menos la suma histórica. Si no hay posición se informa N/D. Si la historia no concilia, el informe conserva los movimientos y su variación pero deja sin determinar la apertura, el acumulado y el cierre afectados. La conciliación física y la de valor son independientes. Los importes requieren permiso de costos y moneda base válida. Un saldo conciliado solo acredita consistencia aritmética.

## Cobertura y documentos

| Reporte | Universo y lectura |
|---|---|
| R10 | Solo sesiones cerradas. Exactitud = líneas dentro de tolerancia / contadas. Completitud = contadas / líneas de alcance. Un conteo parcial muestra pendientes. Sin líneas cerradas se informa ausencia de datos. |
| R11 | Las observaciones anuladas se cuentan por fecha original y se excluyen de la tasa. El denominador son las observaciones vigentes. Un período vacío no implica una tasa de cero. |
| R30 | La verificación por línea detecta una reversión sin fecha, una fecha anterior al vínculo o una aplicación activa con fecha de reversión. El saldo por etapa sigue usando las aplicaciones activas. |
| R31 y R33 | La conformidad usa el denominador propio de cada regla. Compatibilidad de aplicaciones y cantidades en exceso pasan a versión 1.1 por el cambio de población verificable. Las demás series conservan su versión y no se mezclan muestras de definiciones distintas. |

## Pruebas reproducibles

Ejecutar desde la raíz de la rama de integración sobre una base local de QA preparada.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run-http-qa.ps1 -InventoryReportingOnly
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/run-http-qa.ps1 -RealSession
```

Usar `APPU_REPORTING_BROWSER_QA=1` en la primera ejecución para incorporar Chromium. La suite focalizada cubre ocho archivos HTTP, con dos almacenes, reservas totales y excesivas, 10 000 movimientos, diferencias históricas de cantidad y valor, posiciones ausentes, conteos incompletos, observaciones anuladas y reversiones incoherentes. Incluye los controles de calidad, las series y las respuestas JSON. Los documentos y movimientos de prueba pertenecen solo a QA.

Para revertir el código se puede revertir la integración en una revisión separada. Las observaciones de calidad capturadas con versión 1.1 deben mantenerse para auditoría. El código anterior no las usa en sus series de versión 1.0.
