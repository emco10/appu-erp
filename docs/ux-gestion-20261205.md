# Gestion y navegacion: revision UX

## Diagnostico

- Los enlaces de seccion desplazaban sobre una sola pagina extensa; todas las fichas competian por atencion.
- Todos los perfiles y permisos aparecian a la vez, dificultando relacionar una autorizacion con su perfil y modulo.
- Las columnas de listas y campos reducian el espacio disponible y partian acciones en varias lineas.
- Los accesos de analisis se intercalaban con transacciones en Gestion, Ventas e Inventario.

## Cambio y alcance

- Se muestra una seccion de Gestion a la vez; los enlaces admiten URL con fragmento, atras/adelante y conservan los formularios sin desmontarlos.
- El selector muestra un perfil a la vez; cada modulo se despliega por separado con un contador de permisos seleccionados. Cambiar de perfil conserva las ediciones locales. Guardar sigue usando el formulario y las autorizaciones existentes.
- Listas y campos disponen de todo el ancho de la ficha; los accesos rapidos solo se muestran en Empresa.
- Se agrupan los analisis existentes bajo sus modulos, sin cambiar las rutas ni las verificaciones de acceso. Se refuerza el contraste de enlaces del menu.
- No se cambiaron reglas de autorizacion, datos, migraciones ni flujos transaccionales.

## Comprobacion

- 148 pruebas de interfaz en ejecucion secuencial; suite HTTP completa; sesion real y contrato de seguridad: aprobados.
- Chromium con datos sinteticos: secciones, seleccion de perfiles, conservacion de permisos, opciones por modulo y ausencia de desbordamiento a 1366 y 390 px. Capturas revisadas.
- Persisten pendientes la revision de todos los formularios y de cada modulo, asi como la validacion visual autenticada despues del despliegue. Las pruebas no acreditan la totalidad del ERP.
- Al salir o recargar con cambios pendientes se solicita confirmacion del navegador; la navegacion entre secciones conserva los formularios.
