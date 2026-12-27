# Catálogos de Gestión

En Gestión → Configuración general → Formularios → Catálogos, selecciona una lista, escribe el nombre y el orden y pulsa **Agregar opción**. Editar conserva el código. Desactivar retira la opción de las nuevas selecciones. Se puede volver a activar. Actualiza las fichas abiertas después de guardar el catálogo.

## Campos disponibles

| Catálogo | Uso |
| --- | --- |
| CARGO_EMPLEADO | Cargo de empleado |
| ESTADO_CIVIL | Estado civil de empleado |
| GRADO_ESTUDIO | Grado de estudios |
| DOC_EMPLEADO | Documento de identidad de empleado, independiente de SUNAT |
| MEDIO_PAGO | Cobros y pagos |
| CANAL_VENTA | Campo personalizado de canal de ventas |

Los cinco primeros guardan el texto elegido en la ficha o el pago. Renombrar una opción conserva los textos anteriores. Para actualizar una ficha existente, selecciona el nuevo valor y guarda. Las fichas con valores anteriores permiten mantenerlos sin habilitarlos para otros empleados.

## Extensión

Para un dato nuevo, crea una lista en **Crear otro catálogo**, agrega las opciones y vincúlala en **Campos → Nuevo campo → Lista de opciones** a una entidad compatible. Los campos personalizados guardan el código de la opción. Las listas se consultan con management.view y se modifican con management.manage.

Para conectar otro campo nativo se debe comprobar el tipo de columna, la longitud, los valores anteriores y las reglas de negocio. Agrega la semilla aditiva de la lista y sus opciones, registra los límites en global/managed-catalogs.php, usa app_catalog_labels y app_catalog_options en la vista y valida los valores activos en el servidor dentro de la transacción. Incluye pruebas de desactivación, reactivación y conservación del histórico. Los estados del flujo, códigos fiscales y unidades con conversiones requieren su propia validación.

La migración 20261226_seed_managed_catalogs.sql agrega 5 listas y 21 opciones a las tablas existentes. En QA sin historial de migraciones se aplica este archivo después de cargar el esquema y antes de las pruebas HTTP.
