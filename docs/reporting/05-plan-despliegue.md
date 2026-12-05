# Preparación de despliegue de reportería

Estado: candidato en PR borrador; **todavía no aprobado para promoción técnica**. El usuario pidió llevar a Hostinger lo que ya esté verificado. Este documento registra los pasos y brechas; no afirma que la implementación completa ni el despliegue estén terminados.

## Estado observado

- La lectura SSH del ERP identificó `434bd3176159e880e1e35745178008f7ee9a526d`, 85 migraciones aplicadas y ninguna pendiente en ese checkout. `tests/schema-readiness.php` pasó para 21 tablas existentes.
- Una consulta de `information_schema` confirmó que `tbl_user.id`, `tbl_warehouse.id` y `tbl_product.id` son `int(11)` y que las columnas de `tbl_permission` existen. Ninguna de las ocho tablas nuevas de reportería aparecía en el esquema. Es una fotografía de lectura, no garantiza que el estado siga igual al desplegar.
- Hay dos archivos de diagnóstico no rastreados en el checkout de Hostinger. Se deben conservar; los candidatos actuales no contienen rutas con esos nombres. Revalidar antes de actuar.
- El flujo `.github/workflows/hostinger-migrations.yml` se dispara con cambios de migración en `master`, copia archivos y ejecuta el migrador contra producción. Una fusión a `master` es un cambio de producción, no una simple operación de revisión.

## Migraciones aditivas del candidato

El orden requerido del migrador es: `20261128_create_reporting_quality_tracking.sql`, `20261129_create_demand_observations.sql`, `20261129_create_inventory_counts.sql`, `20261129_z_create_demand_cancellations.sql`, `20261129_zz_create_sales_commitment_events.sql` y `20261129_zzz_create_delivery_receipts.sql`. La cancelación depende de la tabla de observaciones; los compromisos y recepciones dependen de órdenes, líneas, guías y usuarios. En una base QA temporal se probó el migrador real dos veces, con once tablas y dos permisos esperados. Esta prueba usa tablas padre mínimas y un historial simulado; no acredita la aplicación contra datos reales ni un respaldo restaurable. La lectura de Hostinger mencionada arriba fue anterior a las últimas tablas: verificar su ausencia o compatibilidad antes de cualquier promoción.

Los permisos nuevos de auditoría se crean sin asignarlos automáticamente a perfiles. Validar que los perfiles adecuados tengan acceso antes de usar seguimiento de calidad. Las demás capturas usan permisos existentes de inventario.

## Puertas previas a promoción

1. Definir el corte exacto que cumple sus criterios, contrastar sus cambios con `master`, preservar los archivos no rastreados y repetir la lectura del commit y estado de migraciones en Hostinger.
2. Obtener un respaldo consistente y restaurable de base de datos y archivos, fuera del directorio público; comprobar la restauración en un entorno aislado. Proteger las credenciales y el respaldo. Registrar versión y hora del corte.
3. Validar el candidato sobre un esquema representativo sin escribir datos comerciales reales: migraciones, permisos, fechas, conteos de filas, compatibilidad de rutas anteriores y CPE. No ejecutar pruebas de creación de documentos en producción.
4. Completar las pruebas de navegador con datos representativos, revisión de seguridad, análisis de consultas con volumen y `EXPLAIN`, y comprobaciones de GitHub del commit exacto. Mantener las limitaciones de reportes parciales visibles.
5. Preparar y verificar el retorno antes de promover. Tomar en cuenta que el DDL de MariaDB puede confirmar cada sentencia por separado y que un fallo intermedio requiere inspección, no una repetición ciega.

## Retorno y verificación posterior

El retorno de código debe restaurar la versión anterior sin borrar datos ni los dos archivos ajenos. Las tablas nuevas son aditivas: si ya se utilizan, **no eliminarlas** ni restaurar una base antigua encima de transacciones posteriores sin un procedimiento de recuperación acordado. Conservar fuera del área pública una copia exacta de las migraciones nuevas y del migrador: si se vuelve al código antiguo, el verificador de historial no podrá validar las versiones aplicadas si esos archivos desaparecen. Preparar un procedimiento ensayado que preserve tanto el historial como los archivos necesarios para inspeccionarlo.

Tras una promoción autorizada, comparar commit y huellas de los recursos servidos, estado y checksums del historial, accesos por rol, respuestas de sesión, rutas heredadas y disponibilidad del servicio CPE. Revisar los reportes con consultas de solo lectura y documentar el resultado. Si falla una puerta, detener la promoción y aplicar el retorno ensayado; no crear comprobantes de prueba en la base productiva.
