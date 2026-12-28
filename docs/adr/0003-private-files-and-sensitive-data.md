# 0003. Private files and sensitive data

- **Date recorded:** 2026-12-27
- **Status:** in effect in the code
- **Code:** `app/Libraries/GeneradorPDF.php`, `app/Libraries/RutasArchivos.php`, `app/Libraries/RespuestaArchivoPrivado.php`, `app/Filters/DebugToolbarFilter.php`

## Context

Verification photo names used to combine the person's ID, padded to five digits, with the date as `yymmdd`: at least 11 characters. This exposed data and allowed collisions. In the test schema, `asistencias_history.foto_nombre` is `varchar(20)`. Separately, the debug toolbar collects data from every request.

## Decision

1. **Random 11-character names for verification photos.** They keep the minimum length of the old names without encoding the ID or the date. With `.png`, they take up 15 characters.
2. **A new file never overwrites another.** `RutasArchivos::guardarNuevo()` opens files in `xb` mode, so a collision fails instead of replacing the file of another record.
3. **No debug toolbar on requests with sensitive images or credentials.** `DebugToolbarFilter` skips the toolbar and its data collection on those routes.
4. **The content determines the type of a served file.** `RespuestaArchivoPrivado` identifies PNG, JPEG and PDF from the bytes, not from the stored extension. Anything else gets a 404.

## Consequences

- Before making verification photo names longer, check the width of `foto_nombre` in the target database.
- On a collision, the operation returns an error; it does not retry with another name.
- Any new route that receives or serves images or credentials must be added to `DebugToolbarFilter`.
