# 0010. PHPUnit test isolation

- **Date recorded:** 2026-12-28
- **Status:** in effect in the code
- **Code:** `tests/feature/SecurityHeadersTest.php`, `tests/feature/CsrfProtectionTest.php`, `tests/feature/ValidacionEntradasTest.php`, `tests/unit/CargaImagenTest.php`

## Context

Feature tests run the application in the same process with `FeatureTestTrait`. Shared services survive between requests, and the response is never sent. Some controllers need a database or AWS as soon as they are created or used.

## Decision

1. **Header tests reset the shared services.** Otherwise, a request could inherit the MIME type or the finalized CSP of an earlier one.
2. **Header tests finalize the CSP themselves.** In real HTTP, `Response::send()` does it, but `FeatureTestTrait` does not send the response.
3. **The default CSP is checked with an AJAX request.** In the test environment, the debug toolbar adds nonces to normal responses.
4. **CSRF tests use a fixture route.** They exercise the global filter without creating a controller that needs a database or AWS.
5. **Rejection tests do not create tables.** If invalid input reaches a query, the test fails.
6. **AWS uses fictitious credentials and an unreachable local endpoint.** Rejected input must not reach the SDK; if it does, no request leaves the machine.
7. **JPEG colors are compared by their highest bit.** The `0x808080` mask ignores the small variations introduced by compression when checking the orientation.

## Consequences

- A new rejection test must not create tables to make an error disappear: the error means that validation happens too late.
- The headers sent over real HTTP are covered by the tests described in ADR 0009.
