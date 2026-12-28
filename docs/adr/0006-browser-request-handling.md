# 0006. Browser request handling

- **Date recorded:** 2026-12-28
- **Status:** in effect in the code
- **Code:** `public/js/httpGlobalHandlers.js`, `public/js/fotoUsuario.js`, `public/js/verificacionLocal.js`, `public/js/login-validation.js`, `public/js/listadoPersonal.js`, `app/Controllers/ListadoPersonalController.php`

## Context

Several screens send requests that change state on the server. A response can be lost or arrive late, so the browser does not always know whether the server processed the request. Requests are also made in three ways: `fetch`, jQuery and DataTables.

## Decision

1. **One handler shows the 401 and 403 notices.** `httpGlobalHandlers.js` wraps `fetch` and listens for jQuery's `ajaxError`. Screens that receive either status stop without showing a second notice.
2. **DataTables has its own hook.** DataTables 3 uses native `XMLHttpRequest`, so `ajaxError` does not see its responses. The handler listens for `xhr.dt` instead.
3. **An unconfirmed result is not treated as a failure.** In in-person verification, the server may have processed the capture even if the response never arrived. The screen queries the remaining attempts and does not send another capture without the operator's confirmation.
4. **The photo prevalidation token is never resent.** The server may already have consumed it. If saving fails or cannot be confirmed, the screen returns to the capture step.
5. **A late login response does not clear new input.** The rejection is ignored if the email or password has changed since the request was sent.
6. **The login form sets `noValidate` from JavaScript.** The submit handler can then set the Spanish messages before reporting validity. Without JavaScript, the browser's own validation still applies.
7. **The staff list sends column positions relative to the actions column.** The browser subtracts the expand control, so 0 is the actions column. It is not sortable; if it arrives anyway, the server sorts by ID, which is why `user_id` appears twice in the server's column list.

## Consequences

- A screen that handles 401 or 403 itself must not show its own notice for them.
- A different table library or request mechanism needs its own connection to the global handler.
- New operations that consume attempts or single-use tokens must query the state before offering a retry.
- `noValidate` must not be moved to the HTML, because that would remove validation when JavaScript is unavailable.
