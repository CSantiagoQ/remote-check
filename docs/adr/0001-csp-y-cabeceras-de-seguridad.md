# 0001. CSP y cabeceras de seguridad

- **Fecha de registro:** 2026-12-27
- **Estado:** vigente en el código
- **Código:** `app/Filters/CspEnforcementFilter.php`, `app/Filters/PermissionsPolicyFilter.php`, `app/Libraries/SecurityHeadersExceptionHandler.php`

## Contexto

La CSP se emite en sólo reporte y se puede aplicar en un conjunto cerrado de pantallas validadas. La cámara y el micrófono sólo se permiten donde hay captura. Los errores del framework no siempre pasan por `Response::send()`, que es donde CodeIgniter compila y emite la CSP.

## Decisión

1. **Pantallas validadas por ruta resuelta.** `CspEnforcementFilter` compara la ruta que devuelve `getMatchedRoute()`, no prefijos de la URL ni el nombre del controlador.
2. **El filtro sólo cambia el modo.** Llama a `reportOnly(false)`; `Response::send()` compila y emite la política con sus directivas existentes.
3. **Micrófono sólo para el anfitrión de vivacidad.** Esa página necesita cámara y micrófono porque delega ambos al detector, que corre en un iframe del mismo origen.
4. **La captura por enlace se decide por el contenido.** `RegistroRemotoController::captura` presenta con HTTP 200 tanto la captura como los estados y errores del enlace. La cámara se permite sólo si el cuerpo contiene `<video`.
5. **CSP explícita en los errores HTML.** El manejador de CodeIgniter imprime la vista HTML sin llamar a `Response::send()`, por lo que `SecurityHeadersExceptionHandler` finaliza la CSP y envía las cabeceras antes de delegar. Para otros formatos no lo hace, porque ahí `send()` ya se encarga.

## Consecuencias

- Una pantalla nueva no pasa a modo de bloqueo hasta agregar su ruta exacta a `PANTALLAS_VALIDADAS`.
- Si la vista de captura deja de usar `<video>`, la cámara quedará denegada en esa página.
- Al actualizar CodeIgniter hay que comprobar que `ExceptionHandler` siga separando así las respuestas HTML de las demás.
