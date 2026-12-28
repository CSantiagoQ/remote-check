# 0001. CSP and security headers

- **Date recorded:** 2026-12-27
- **Status:** in effect in the code
- **Code:** `app/Filters/CspEnforcementFilter.php`, `app/Filters/PermissionsPolicyFilter.php`, `app/Libraries/SecurityHeadersExceptionHandler.php`

## Context

The CSP is sent in report-only mode and can be enforced on a closed set of validated pages. Camera and microphone access is allowed only where there is capture. Framework errors do not always go through `Response::send()`, which is where CodeIgniter builds and sends the CSP.

## Decision

1. **Validated pages are matched by resolved route.** `CspEnforcementFilter` compares the route returned by `getMatchedRoute()`, not URL prefixes or the controller name.
2. **The filter only changes the mode.** It calls `reportOnly(false)`; `Response::send()` builds and sends the policy with its existing directives.
3. **Only the liveness host page gets the microphone.** That page needs camera and microphone because it delegates both to the detector, which runs in a same-origin iframe.
4. **Link-based capture is decided by content.** `RegistroRemotoController::captura` returns HTTP 200 for the capture page as well as for link states and errors. The camera is allowed only if the body contains `<video`.
5. **HTML errors get an explicit CSP.** CodeIgniter's handler prints the HTML view without calling `Response::send()`, so `SecurityHeadersExceptionHandler` finalizes the CSP and sends the headers before delegating. It does not do this for other formats, because `send()` already handles them.

## Consequences

- A new page is not enforced until its exact route is added to `PANTALLAS_VALIDADAS`.
- If the capture view stops using `<video>`, the camera will be denied on that page.
- When upgrading CodeIgniter, check that `ExceptionHandler` still separates HTML responses from the others in this way.
