# 0003. Archivos privados y datos sensibles

- **Fecha de registro:** 2026-12-27
- **Estado:** vigente en el código
- **Código:** `app/Libraries/GeneradorPDF.php`, `app/Libraries/RutasArchivos.php`, `app/Filters/DebugToolbarFilter.php`

## Contexto

Los nombres anteriores de los antecedentes se formaban con el ID de la persona, completado a cinco dígitos, y la fecha `aammdd`: 11 caracteres como mínimo. Eso exponía datos y permitía colisiones. En el esquema de prueba, `asistencias_history.foto_nombre` es `varchar(20)`. Por otra parte, la barra de depuración recopila los datos de cada solicitud.

## Decisión

1. **Nombre aleatorio de 11 caracteres para los antecedentes.** Conserva la longitud mínima del nombre anterior sin codificar el ID ni la fecha. Con `.png` ocupa 15 caracteres.
2. **Un archivo nuevo nunca sobrescribe otro.** `RutasArchivos::guardarNuevo()` abre con el modo `xb`, de modo que una colisión falla en lugar de reemplazar el archivo de otro registro.
3. **Sin barra de depuración en solicitudes con imágenes o credenciales sensibles.** `DebugToolbarFilter` omite la barra y su recopilación en esas rutas.

## Consecuencias

- Antes de alargar los nombres de antecedentes hay que comprobar el ancho de `foto_nombre` en la base de destino.
- Ante una colisión, la operación devuelve un error; no se reintenta con otro nombre.
- Una ruta nueva que reciba o entregue imágenes o credenciales debe agregarse a `DebugToolbarFilter`.
