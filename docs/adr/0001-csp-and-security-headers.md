# 0001. CSP and security headers

- **Date recorded:** 2026-12-27
- **Status:** in effect in the code
- **Code:** `app/Filters/CspEnforcementFilter.php`, `app/Filters/PermissionsPolicyFilter.php`, `app/Libraries/SecurityHeadersExceptionHandler.php`, `app/Config/ContentSecurityPolicy.php`, `app/Config/Filters.php`, `public/.htaccess`

## Context

The CSP is sent in report-only mode and can be enforced on a closed set of validated pages. Camera and microphone access is allowed only where there is capture. Framework errors do not always go through `Response::send()`, which is where CodeIgniter builds and sends the CSP. Files served directly by Apache do not go through CodeIgniter at all.

## Decision

1. **Validated pages are matched by resolved route.** `CspEnforcementFilter` compares the route returned by `getMatchedRoute()`, not URL prefixes or the controller name.
2. **The filter only changes the mode.** It calls `reportOnly(false)`; `Response::send()` builds and sends the policy with its existing directives.
3. **Only the liveness host page gets the microphone.** That page needs camera and microphone because it delegates both to the detector, which runs in a same-origin iframe.
4. **Link-based capture is decided by content.** `RegistroRemotoController::captura` returns HTTP 200 for the capture page as well as for link states and errors. The camera is allowed only if the body contains `<video`.
5. **HTML errors get an explicit CSP.** CodeIgniter's handler prints the HTML view without calling `Response::send()`, so `SecurityHeadersExceptionHandler` finalizes the CSP and sends the headers before delegating. It does not do this for other formats, because `send()` already handles them.
6. **Violations are not sent to a collector.** Some URLs contain tokens, such as registration links, and a report would include them. In report-only mode, violations are reviewed locally in the browser.
7. **`autoNonce` stays off.** With it on, CodeIgniter searches every response body for nonce placeholders and replaces them, including JSON, images and receipts. Those bodies must not be searched or altered.
8. **Security headers are required filters.** `secureheaders`, `permissionspolicy` and `cspenforcement` are in `Filters::$required['after']`, so they also run on redirects and on requests rejected before reaching the controller.
9. **Apache sets the headers of static files.** Physical files do not go through CodeIgniter's filters, so `public/.htaccess` adds their headers.
10. **The liveness detector has its own CSP.** The compiled detector uses `us-east-1`, and its policy allows the Rekognition origins it needs. Those origins are not added to the policy of the rest of the application.

## Consequences

- A new page is not enforced until its exact route is added to `PANTALLAS_VALIDADAS`.
- If the capture view stops using `<video>`, the camera will be denied on that page.
- The `{csp-script-nonce}` and `{csp-style-nonce}` placeholders are not replaced. An inline script or style that needs a nonce must use `csp_script_nonce()` or `csp_style_nonce()`.
- Static files only get these headers if Apache applies `public/.htaccess` with `mod_headers`; another web server needs equivalent rules.
- Changing the detector's region requires recompiling it and updating its CSP in `public/.htaccess`.
- When upgrading CodeIgniter, check that `ExceptionHandler` still separates HTML responses from the others in this way.
