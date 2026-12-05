# Revision de seguridad de Gestion - 2026-12-05

Fuente revisada: commit 78335c9e6d1594d91e518d98cfb5d7c6c1f10f81. Analisis Semgrep CE completo: run 47528649940. Se revisaron las 14 ocurrencias en `ajax/index.js`: las plantillas codifican los valores variables con `esc()`/`appuEscapeHtml` o convierten identificadores a numeros; el resto inserta nodos o literales. Las opciones del selector de perfil se crean con `.text()`. Las pruebas de Gestion inyectan HTML hostil en nombres y permisos y comprueban que no se creen imagenes ni atributos ejecutables.

Se sustituyeron dos selectores dinamicos en los editores de cuentas y precios por `form.elements.namedItem`, por lo que se retiraron las dos revisiones correspondientes. Los hashes del archivo, del ayudante, endpoint, pruebas y evidencia estan vinculados a cada ocurrencia en el manifiesto. Esta revision no garantiza ausencia de toda vulnerabilidad y debe repetirse si cambian las fuentes vinculadas.
