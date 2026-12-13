# Preparación de despliegue de reportería

## Corte ejecutado el 2026-12-04

- Commit desplegado: `c7b3651125d1b9664cad612df50fd65264e67c48`.
- Rama pública aislada en Hostinger: `release/reporting-20261205`.
- Rama anterior conservada como `rollback/reporting-before-20261205` en el commit `31323b545ad8ae5742064294f0f17b5969743fd6`.
- Migraciones aplicadas: 95; pendientes: 0.
- Archivos ajenos no rastreados conservados: `error_log` y los tres diagnósticos locales.
- Ruta protegida sin sesión respondió 302 de autenticación; la API CPE `/health` respondió `ok`.
- No se emitieron CPE/GRE ni se realizaron pruebas transaccionales en producción.

## Verificación exacta posterior

- Confirmado: el HEAD remoto de Hostinger es exactamente `c7b3651125d1b9664cad612df50fd65264e67c48`.
- Confirmado: los cuatro archivos principales de reportería coinciden con los objetos Git del árbol `HEAD` remoto y no tienen diferencias rastreadas.
- Confirmado: la suciedad remota visible son únicamente tres archivos no rastreados conocidos; no hay cambios rastreados sobre c7b3651.
- Los cambios locales posteriores aún sin confirmar no forman parte del despliegue. Si «la versión de Hostinger» significa el worktree completo local actual, no coincide; para incluir esos cambios habría que confirmar un commit y promocionar ese candidato.
- La verificación visual autenticada de sesión sigue pendiente porque no se compartió ni inició una sesión autenticada del navegador.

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

## Hotfix de enrutamiento de reportería - 2026-12-05

- Evidencia: `/views/reportes/analisis?report=R33` conservaba el parámetro en la barra del navegador, pero servía el catálogo. La regla principal de `.htaccess` reemplazaba la query string al añadir `url=$1`.
- Cambio de producción autorizado: solo `.htaccess`, regla principal actualizada a `[QSA,L]`. Se mantuvo modo `644`; el diff remoto contiene únicamente esa línea.
- Hostinger estaba en merge `48a2d4b73457f3bbcc0db2c9133384479e3cc007`. El respaldo previo `.htaccess.backup-20261204-225816` conserva el hash anterior `f65970b33f736bdfb41c2638182d3fb47a60191ecc18348dbc1242f3a8124839`; el archivo publicado coincide con el SHA-256 local `c8ce65af8df3baa6cd9702e2724d573c21c4482e224b5af3843ecaae13d899fa`.
- `git diff --check` en el checkout remoto señaló CRLF como espacio final; al ignorar solo los finales de línea, `git diff` mostró únicamente la regla intencional.
- No se modificaron migraciones, datos comerciales ni otros archivos de producción.
- `tests/security-hardening.php` pasó con la aserción de preservación de parámetros. La respuesta autenticada de R33 tras el hotfix aún requiere confirmación visual; este cambio corrige el enrutamiento, no completa ni acredita los 36 reportes.
# Conciliación pendiente con master — 2026-12-12

La referencia remota obtenida mediante `git fetch --no-tags origin master` es `65dacff91c495fd9a0c31831cbc3144f4177eaa5`; la rama de reportería parte de `c7b3651` y contiene trabajo sin confirmar. La comparación por nombre identifica estos 17 archivos con cambios tanto en master como en el árbol local:

`.htaccess`, `ajax/analisis.js`, `ajax/index.js`, `css/style-appu.css`, `global/reporting/sales-net.php`, `global/sidebar-navigation.php`, `js/sales-document-list.js`, `modules/facturacion/filtrar-doc.php`, `tests/legacy-documents-ui.test.cjs`, `tests/management-ui.test.cjs`, `tests/purchase-process-http.php`, `tests/reporting-sales-net-http.php`, `tests/run-http-qa.ps1`, `tests/security-hardening.php`, `tests/session-auth-http.php`, `views/facturacion/resumen-notas-credito.php` y `views/template/footer.php`.

Esta intersección no constituye una resolución de conflictos ni prueba que todos los cambios sean incompatibles. Deben preservarse los cambios locales y revisar en particular la navegación, los estados fiscales, las notas de crédito, la ficha y el Kardex de movimientos, los estilos, los controles de seguridad y las pruebas agregadas en master. El correctivo fiscal de `1dd3d05` ya fue trasladado y probado focalizadamente; el resto de master aún no está integrado por completo. Preparar una integración reversible, comprobar el resultado contra ambos lados y ejecutar pruebas y revisión de seguridad antes de cualquier propuesta de despliegue. No se realizó despliegue ni migración productiva.

## Ensayo de conciliación de las 17 rutas · 12 de diciembre de 2026

Comparación de tres versiones con `git merge-file -p` sobre copias temporales, normalizando únicamente CRLF a LF. Se comparó el árbol de reportería con R17 0.2 y la referencia local `origin/master` en `65dacff`, usando `c7b3651` como base. Se detectaron 20 bloques de conflicto textual en 12 rutas. La prueba no modificó el índice, las ramas ni los archivos de aplicación.

| Grupo | Rutas | Bloques | Validación en una copia integrada |
|---|---|---:|---|
| Coincidencia | `.htaccess` | 0 | Verificar que se conserva el parámetro de reporte en la ruta. |
| Combinación automática posible | `ajax/analisis.js`, `tests/legacy-documents-ui.test.cjs`, `tests/security-hardening.php`, `tests/session-auth-http.php` | 0 | Revisar el resultado y repetir navegación, descargas y permisos. |
| Pruebas de compras y ejecución | `tests/purchase-process-http.php`, `tests/run-http-qa.ps1` | 6 | Conservar creación y limpieza de proveedores QA y los modos de prueba de ambas versiones. |
| Ventas y notas | `global/reporting/sales-net.php`, `tests/reporting-sales-net-http.php`, `modules/facturacion/filtrar-doc.php` | 4 | Preservar la consulta reutilizada en R05 y R07, probar colaciones, clasificación fiscal y búsqueda por número completo. |
| Menú y permisos | `global/sidebar-navigation.php`, `ajax/index.js`, `tests/management-ui.test.cjs` | 5 | Verificar grupos de Gestión, solicitudes comerciales y navegación de inventario según perfil en ambos anchos. |
| Interfaz de documentos | `css/style-appu.css`, `js/sales-document-list.js`, `views/facturacion/resumen-notas-credito.php`, `views/template/footer.php` | 5 | Revisar clases, acciones y estado fiscal visible de notas junto con la versión de recursos servidos. |

Falta incorporar y comprobar las rutas exclusivas de cada versión y los archivos sin seguimiento. Antes de una integración efectiva hay que repetir la comparación si cambia cualquier referencia. Los resultados de QA de reportería solo corresponden a su árbol local.
