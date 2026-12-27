# Series y numeración anual

## Especificación mejorada

Permitir que un administrador prepare en Gestión la numeración de los documentos internos por año y tipo de documento. Mostrar el primer número antes de habilitar una o varias series. Al crear un documento, reservar su número dentro de la misma transacción y usar el año de registro en Lima. Conservar ese número en la ficha, los listados y los PDF, incluso después de editar o anular el documento. Mantener independientes las series continuas de comprobantes y guías.

## Cómo preparar otro año

1. Abre **Gestión → Configuración general → Series**. En **Período**, elige el año actual o uno de los cinco siguientes.
2. Pulsa **Preparar** para un año nuevo o **Agregar series** si ya tiene algunos tipos habilitados.
3. Marca los documentos que necesites o usa **Seleccionar todos**. Revisa el prefijo y la vista previa. Se propone el último prefijo programado de cada tipo.
4. Pulsa **Habilitar**. Las series futuras aparecen como **Programada**. Entran en uso automáticamente a las 00:00 del 1 de enero, hora de Lima. El cambio se resuelve al guardar, sin tareas programadas.
5. Usa **Editar** para pausar o reactivar una serie. El prefijo solo se puede cambiar antes de usar la serie y mientras conserve el número inicial. Adelantar el próximo número deja un salto y no se puede deshacer.

| Documento | Primera serie y número de 2026 | Primera serie y número de 2027 |
| --- | --- | --- |
| Oferta de venta | COT2026-260000001 | COT2027-270000001 |
| Orden de venta | OV2026-260000001 | OV2027-270000001 |
| Orden de compra | OC2026-260000001 | OC2027-270000001 |

El número tiene dos dígitos de año y siete de correlativo independiente por tipo. El 1 de enero cambia el año aunque se registre una operación con fecha anterior. Un documento de 2026 que se vuelve a imprimir en 2027 conserva su identificación original.

Una vez iniciada la numeración anual de un tipo, prepara cada año siguiente antes de enero. Una serie inactiva o un año pendiente bloquea las altas de ese tipo para evitar asignar una serie equivocada. Los años cerrados son de solo lectura. En **Período → Series continuas** se administran las numeraciones que no cambian de año.

La migración incorpora el período sin modificar las series existentes. La habilitación se realiza por separado. Para probar el cambio de año en una base de pruebas con sufijo `_qa`, ejecuta `php tests/annual-series.php` tras aplicar las migraciones.
