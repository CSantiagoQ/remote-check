# 0009. End-to-end test environment

- **Date recorded:** 2026-12-28
- **Status:** in effect in the code
- **Code:** `playwright.config.js`, `tests/e2e/`, `tests/e2e/support/`

## Context

The Playwright tests exercise login, facial flows, periods and the CSP through real HTTP requests and MariaDB. They must not touch the application database, the project's `.env` or AWS, and they must not need a camera or real faces. How to run them is documented in section 9 of `docs/System.MD`.

## Decision

### Isolation

1. **The database must not exist beforehand.** `run-login.php` creates it without `IF NOT EXISTS`. A name collision fails, so an existing database is never loaded with test data or deleted.
2. **Test processes receive an explicit environment.** Only a short list of platform variables is inherited, so credentials and settings from the developer's terminal do not reach the servers or the browser. `login-router.php` points the application to the disposable directory instead of the project's `.env`.
3. **The server runs with `CI_ENVIRONMENT=production`.** The `testing` environment would select PHPUnit's SQLite group instead of MariaDB.
4. **Scenarios that change global state run separately.** Periods and attempt limits affect every account.
5. **Error pages come from real exceptions.** The routes that throw them exist only in `login-router.php`, not in the application.
6. **The browser only reaches the test server.** Other origins are aborted at the network layer. `csp-enforcement.spec.js` does not rewrite any response from the server, so it checks the real headers.
7. **`baseURL` always ends in `/`.** Together with relative paths such as `./login`, this keeps the subdirectory when the application is served from XAMPP.

### Simulation

8. **Only the capture is replaced.** Tests submit synthetic images or replace the embedded detector or the camera module. The page's message handler, the submission, the comparison and the storage are the real ones. The dialog test also simulates the verification response, because it only checks the dialogs.
9. **Rekognition and STS are simulated over HTTP.** The simulator does not identify faces or store images; it only keeps the IDs of the indexed faces. The side of a square image, in pixels, selects the result:

   | Side | Result |
   |---|---|
   | 82 | `DetectFaces` returns HTTP 500 |
   | 83 | `CompareFaces` returns HTTP 500 |
   | 84 | `IndexFaces` returns HTTP 500 |
   | 85 | Two faces; only the small one in the background matches |
   | 86 | Two faces; only the large one matches |
   | 91 | `CompareFaces` finds no match |

   The size is used because it survives the conversion to PNG. The 500 error is repeatable, so a retry by the SDK would be visible in the traffic log.
10. **The liveness mode applies to one session.** `PUT /fixture/liveness/{mode}` configures the next session created, without intercepting any application route.
11. **The simulator rejects PNG files that still contain the test EXIF block.** This proves that images are cleaned before detection, comparison and indexing.
12. **The damaged JPEG has an orientation directory that points outside its EXIF segment.** Its pixels are valid, so it exercises the fallback to the original.
13. **The CSP review fixture is an already approved request.** Its photo can be opened without a pending review blocking the period dialog and without calling AWS.

### Checks

14. **Limits are also checked against the server.** After the screen blocks, the test submits a capture that would match, so a pass does not depend only on the interface.
15. **CSP violations are recorded without details.** Only the directive, the mode and whether the resource was the known probe are kept, never URLs, tokens or code.
16. **CSP checks wait two animation frames.** Violation events from the last render arrive asynchronously.
17. **In report-only mode, the external probe is stopped by the network isolation, not by the CSP.** The number of probes that reach the network distinguishes the two modes.
18. **A single CSP is checked in two ways.** The test counts header lines and also rejects commas, because two policies can be joined in one line.
19. **Photo registration waits for `DOMContentLoaded`.** The page's module attaches the button handlers after the document is parsed.

20. **The collection is compared with `users` at the end.** In the photo and link registration scenarios, `run-login.php` fails if a face is missing or left over. IDs that start with `77777777-` simulate a face that AWS refuses to delete and are the only leftovers allowed.

## Consequences

- A new platform variable needed by PHP, Node or the browser must be added to the list in `run-login.php`.
- New synthetic images must avoid sides 82 to 86 and 91 unless they need those results.
- A new Rekognition operation must be added to the simulator, which answers 501 to unknown ones.
- These tests do not validate the physical camera, the framing, the real detector or AWS.
