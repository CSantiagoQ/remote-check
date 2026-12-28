# Production security — Checador remoto

## Purpose and scope

Checador remoto verifies identity and manages reference photos of active staff; it does not record attendance. The functional scope is described in [System.MD](System.MD).

The baseline static assessment takes `1dc0552` as its reference, and the earlier cross-check of the controls takes `f0e2dbc` as its reference. The status of login, session regeneration, liveness controls and security headers incorporates later changes verified locally. A checked box proves only the stated scope, not that it works in staging or production.

The baseline assessment did not review `.env` or the effective server configuration, the deployed database, AWS/IAM, certificates or the organization's processes. Nor did it include tests against a deployed environment or a scan of the Git history. The infrastructure checks are still pending.

## Executive summary

The evidence **does not prove that the system is ready for production**.

- **Implemented and verified locally:** CSRF is applied, and photos and receipts are stored outside `public/` and delivered through authorized routes. The two specific suites passed at `f0e2dbc` with PHP 8.5.13 and PHPUnit 10.5.63: **35 tests and 210 assertions**. In XAMPP no legacy files need to be moved, and the blocking of direct access was checked. Validating CSRF in staging and completing the private file release verification in finding 3 are still pending.
- **Login fixed in code and verified locally:** it requires Argon2id and destroys the previous session ID on authentication. The 48 local test accounts were migrated. Secure creation and reset for real accounts, abuse control and validation in the deployment environment are still pending.
- **Session controls implemented and verified locally:** inactivity expiration, logout on all devices and a notice of the user's own other sessions for `ADMIN`. Before deploying, `auth_sessions` must be provisioned and the three controls validated in staging.
- **Liveness fixed in code and verified with synthetic data:** the STS session policy is restricted to starting the capture, the server validates ownership of the result and the credentials do not travel in the URL. The effective IAM permissions and the flow with a real camera must still be checked in staging before enabling it.
- **Security headers and CSP verified locally:** the application and the liveness detector emit CSP in report-only mode by default. The application can enforce the same policy on nine screens without capture; the setting is disabled by default and was not left enabled on local Apache. No deployment environment was verified.
- **Pending evidence:** PHPUnit, Playwright and the dependency audit passed on GitHub Actions in PR #1, but CI does not include SAST or secret scanning. The main database group ships without a username or password, and there are no versioned SQL dumps with data in the current revision. The SQL files in `tests/e2e/support/` contain only test schemas; this does not prove that the history is clean or that credentials have been rotated.

## Controls already present and verifiable

### Identity, authorization and sessions

- [x] The authenticated sensitive routes declare `auth` or `permission` filters in `app/Config/Routes.php`; permissions are centralized by role (`USER`, `OPERADOR`, `ADMIN`) in `app/Config/Permissions.php`. Public remote registration does not require a session: it is enabled through a token and its validity and status rules.
- [x] For AJAX/JSON requests, `AuthFilter` and `PermissionFilter` return 401 if there is no session; `PermissionFilter` returns 403 if the permission is missing. For HTML they redirect to the login or to the corresponding panel.
- [x] There are ownership validations at relevant points: a `USER` can only view their own history, receipt, name, profile photo and attempt photos.
- [x] The approvals panel limits the list, photo viewing and decisions to the administrator who generated the request.
- [x] On authentication, `AuthController` delegates to `AuthenticatedSession` the session registration and the regeneration with `regenerate(true)` to destroy the previous ID. The CodeIgniter configuration declares a two-hour expiration and a five-minute regeneration interval, separate from the inactivity policy. `Cookie.php` declares `HttpOnly` and `SameSite=Lax`; the effective attributes must be checked in the deployment.
- [x] **Inactivity expiration.** The server verifies validity in `auth_sessions`. The period is renewed with authorized activity: 15 minutes for `ADMIN` and 30 for `OPERADOR` and `USER` by default. Queries marked as passive do not renew the period. The per-environment configuration is detailed in [System.MD](System.MD), section 7.
- [x] **Global logout.** All three roles can use **Mi cuenta → Sesión** to revoke all sessions of their own account, including the current one. Both logouts require `POST` and CSRF. **Cerrar sesión** in the header only revokes the current session. The other devices with a revoked session lose access on their next protected request.
- [x] **Notice to administrators.** On `/Panel`, `ADMIN` sees the number of other valid sessions of their own account and a link to **Mi cuenta**. IPs, identifiers and data from other accounts are not shown.
- [x] The local PHPUnit check passed **43 tests and 248 assertions** in the session, CSRF and private file suites. The Playwright session suite passed **8 tests** in Chromium with a temporary MariaDB; it verified navigation by role, both logouts, the notice to `ADMIN` and that revoking one account does not affect another. Migration `000008` was verified and applied to `remote-check-web`; the user confirmed that they could log in again in Brave. This does not verify the three controls on Apache or in staging.

### Process and data integrity

- [x] Opening periods uses a transaction and `FOR UPDATE` locks on the configuration and the previous period.
- [x] Remote registration tokens are generated with `random_bytes(32)` and the model makes them valid for 24 hours. Processing checks the active period, the token state and the flow's attempt limit; this limit does not replace HTTP request limiting.
- [x] In-person photo registration/change requires a prevalidation token (`token_validacion`). `FotoUsuarioController` stores it in the session, binds it to the person, the active period and the SHA-256 of the original capture bytes, and consumes it when checking it. It expires after five minutes; it does not replace CSRF or file validation.
- [x] Database operations use the CodeIgniter Query Builder/Model in the reviewed flows, reducing the usual risk of SQL injection.
- [x] `.gitignore` excludes `.env`, `vendor/` and the data in `writable/uploads/` and `public/uploads/`. This exclusion does not control HTTP access on the server.

### Transport and server

- [x] `App.php` declares `forceGlobalSecureRequests = true` and `Filters.php` includes `forcehttps`; this does not prove effective TLS or cover files served directly by the web server.
- [x] `public/.htaccess` disables directory listing and the server signature if Apache applies that file. Disabling the listing does not prevent requesting a known file.

### Output handling

- [x] Several views and fields built for HTML apply `esc()`.
- [x] DataTables queries limit the page size and restrict the sort direction to `asc|desc`.

## Critical findings and remediation status

### 1. Passwords: Argon2id applied, account controls pending

- [x] `UsuarioModel::validarCredenciales()` authenticates a single active account by email and verifies its Argon2id hash with `password_verify()`. It does not accept plain text or other algorithms. The hash is not returned to the controller.
- [x] In the local database `remote-check-web`, 48 test accounts were migrated to distinct Argon2id hashes, keeping each account's access password, with no plain text in `users.password` after the migration and without changing the schema. The local command is not a provisioning or recovery flow for real accounts.
- [x] The earlier local validation recorded **15 PHPUnit tests and 58 assertions** for credentials, migration and CSRF, and **6 Playwright tests** for login and logout with synthetic accounts in an isolated database. The PHPUnit total corresponds to that run: the current checkout includes the credential and CSRF tests, but does not include a specific migration suite that would allow that total to be reproduced. Playwright uses a temporary database and does not verify login against local Apache, the migrated database or a deployed environment.
- [ ] Define account creation and the cutover for real accounts: generate Argon2id hashes for new credentials, require the reset of weak legacy credentials and exclude shared test passwords from the deployment.
- [ ] Apply a password policy, secure reset with a single-use token, expiration, invalidation after use and user notification.
- [ ] Add progressive attempt limiting by account and IP, credential stuffing detection and, for `ADMIN`, phishing-resistant MFA (preferably WebAuthn/passkeys).

### 2. CSRF applied in code, staging validation pending

- [x] `app/Config/Filters.php` applies the global before filter `App\Filters\CsrfFilter`, which validates `POST`, `PUT`, `PATCH` and `DELETE` through CodeIgniter. Login and the public photo submission are also covered. An AJAX rejection returns HTTP `403` with `code: "csrf_invalid"` before the operation runs.
- [x] The token is stored in the session, is not rotated per request, is renewed on successful login and is invalidated when the session is destroyed. Local and global logout and Rekognition maintenance only accept POST. The remote registration GET views do not change the token state.
- [x] `tests/feature/CsrfProtectionTest.php` passed locally. It checks the rejection of missing, invalid or other-session tokens, the acceptance of a valid token by form or header on a test route, the CSRF requirement on the public submission and the global logout, and that both logouts and Rekognition maintenance are registered only for POST. It does not verify complete browser flows.
- [ ] Verify in staging the sending of the token and the handling of rejection or renewal in forms, `fetch` and jQuery. Test the complete flows for login/logout, liveness session creation, photo registration/change, verifications, link generation, approval/rejection, period opening and Rekognition maintenance.

### 3. Photos and receipts: private storage, deployment to be verified

- [x] The code stores profile photos, archived photos, pending photos and receipts in `writable/uploads/`, outside `public/`, with no fallback read from the legacy location. `public/.htaccess` includes a rule to deny `/uploads/` if Apache applies it with `mod_rewrite`.
- [x] Files are served by controllers with per-route permissions and resource checks. The owner can view their active profile photo, their archived photos from successful accreditations and their receipts. Authorized staff can view active profiles and archived photos; for a receipt to be served to `OPERADOR` or `ADMIN`, it must correspond to an in-person operation performed by that account. The photo of a pending or approved request is only served to the person who generated it, with administration permission.
- [x] New archived photos, pending photos and receipts use random names. The internal name of the profile photo keeps the ID; responses do not reveal physical paths or internal names. Binary delivery uses `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff` and `Content-Disposition: inline` with a generic name.
- [x] `tests/feature/ArchivosPrivadosTest.php` passed locally: **28 tests and 182 assertions**. It used synthetic files and simulated data to check permissions and ownership, rejection of missing files or unsupported types, delivery headers, path validation and PDF generation. It does not verify the deployed web server, the real database or AWS.
- [x] In local XAMPP, `public/uploads/` is empty. The cross-check with `remote-check-web` confirmed that the registered face references of active staff have their photo in `writable/uploads/` and that there are no pending requests. No local move is required.
- [x] With the XAMPP configuration before the `localhost` alias was removed, Apache returned `403` for direct access through `/uploads/` and `404` through `/writable/uploads/` on both HTTPS entry points at the time (`https://remote-check/` and `https://localhost/remote-check/`), without serving the synthetic markers. The check did not include the deployment artifact or the authorized routes in staging.
- [x] With the alias removed, the check of the running Apache confirmed that `https://remote-check/login` delivers the form (`200`) and `https://localhost/remote-check/login` returns `403` without a form or redirect. This check verified the entry points to the project; it did not repeat the marker test.
- [ ] **Deployment blocker.** Inspect the actual artifact and confirm that it contains no sensitive files. In staging, verify that `public/` is the only web root, that legacy URLs and `writable/` do not allow direct access, and that the delivery routes serve or deny photos and receipts according to the permission on each resource.
- [ ] Define and automate retention, secure deletion, backup and recovery of pending photos, profiles, archived photos, receipts and logs.

### 4. AWS credentials and authorization of liveness results

- [x] `VerificacionLivenessController::crearSesion()` uses `AssumeRole` for 900 seconds and requests a session policy that only allows `rekognition:StartFaceLivenessSession` in the configured region. Without the configured role, no liveness session is created. The policy limits the action and the region; it does not bind the credential to a specific `SessionId`.
- [x] The server binds the `SessionId` to the user, the authenticated session and the `verification.remote` operation for 180 seconds. It rejects bindings that belong to someone else, do not exist, have expired or are for another operation before querying AWS. The creation and query responses use `Cache-Control: no-store, private`.
- [x] The browser opens the detector without parameters and hands it the temporary credentials only once through `postMessage`. Both sides check the origin and the sending window and use an exact origin as the target. The detector keeps the credentials in memory during the capture.
- [x] `tests/feature/VerificacionLivenessTest.php` passed with simulated AWS: **8 tests and 41 assertions**. The checks in Chromium with synthetic credentials verified the URL without parameters, the rejection of invalid messages and the recovery if the detector does not respond. They do not validate the AWS service or the real camera.
- [x] When creating and querying liveness results, on an exception the controller logs an error code and responds with a generic message.
- [ ] **Deployment blocker.** Configure the role and check in IAM that the browser credentials only allow starting captures in the expected region. Publish the compatible host page and detector and validate in staging the full flow with a real camera, the denials and that the credentials do not appear in the URL.
- [ ] Apply generic responses to the Rekognition maintenance routes, which still return AWS details to `ADMIN`, and add correlation identifiers.

## High-priority pending controls

### Authentication and access control

- [ ] Harden automatic session renewal: `Session::$regenerateDestroy` is still `false`. Define and verify the invalidation of other sessions when the password, role or account status changes. Destruction of the previous ID on authentication is already applied.
- [ ] Set `Cookie::$secure = true` for production and check the effective attributes of the session cookie. HSTS must be enabled only once valid TLS is available on the real domain.
- [ ] Use a non-generic cookie name and define the minimum necessary domain/path.
- [ ] Review all endpoints for object-level authorization (IDOR/BOLA), not only those already reviewed. For each person, accreditation, token, file or session ID, check ownership or explicit permission.
- [ ] Separate the accounts of `USER` (staff), `OPERADOR` and `ADMIN`; prohibit shared accounts and log account creation, removal, role changes and privileged actions.
- [ ] Require reauthentication/MFA for critical actions: opening a period, approving/rejecting, generating a remote link, Rekognition maintenance and exporting data.
- [ ] Provision `auth_sessions` before publishing the authentication code and check in staging the configured periods, revocation from two browsers and the notice for `ADMIN`. The local migration `000008` is excluded by Git and does not come with a clean clone.

### Input, file and XSS validation

- [x] For the reviewed flows, the server applies explicit rules for type, format, length, range and allowlists: login, administrative forms for periods, rejection and attempt limits, route IDs, remote registration and in-person prevalidation tokens, facial verification parameters and DataTables queries for staff, history and approvals. `ValidacionEntrada` and `EntradaDataTables` do not replace CSRF, permissions or ownership. The automated acceptance, rejection and regression cases are described in [System.MD](System.MD), section 9; they were run locally with synthetic data, not in staging.
- [ ] Review the inputs and routes not covered before considering server validation complete. Browser validation is only a UX aid.
- [x] The five upload routes apply `CargaImagen`: strict Base64 where applicable, 7 MiB per request at the application level and 5 MiB per image; 80 to 4096 px per side, up to 8 million pixels and a maximum aspect ratio of 4:1. The size is limited before decoding Base64 or reading the temporary file. A local rejection does not call AWS or consume a biometric attempt.
- [x] The format is checked by content and by decoding with GD: only JPEG or PNG, and only PNG for the two in-person photo POSTs. SVG and executable documents are not accepted as upload formats. Separately, `RespuestaArchivoPrivado` checks the type by content when serving stored images.
- [x] Rekognition failures reported by the SDK are recorded for the photographed person and the active period; in-person photo registration or change failures do not consume the existing quotas. The client used to analyze uploads does not retry automatically. The flows were verified with simulated AWS and a temporary database, not in staging.
- [ ] Add a request quota by user/token frequency and define the processing limits in the infrastructure. No custom timeout was added; if PHP cuts off the request before the SDK responds, recording the failure is not guaranteed.
- [x] `CargaImagen` tries to re-encode new JPEG and PNG uploads to remove the EXIF data before sending them to Rekognition or storing them. This is a best-effort cleaning: if it fails, the already validated original is used, so the EXIF data (including the GPS location, if it was in the file) can reach AWS and be stored. No specific log is added for that failure, and photos already stored are not processed.
- [x] `RutasArchivos` requests mode `0700` when creating private directories.
- [ ] Verify the effective storage permissions and confirm that the server does not allow direct HTTP access or script execution from that directory.
- [ ] Always escape data when rendering HTML, attributes, JavaScript, URLs and PDFs according to their context. Review in particular HTML built with strings for DataTables/SweetAlert and values from the database.
- [ ] Apply a consistent UTF-8 encoding policy and stored/reflected/DOM XSS tests.

### Headers, browser and web exposure

- [x] Enable CSP in the application (`CSPEnabled = true`), report-only by default and without a collector. Styles were moved to external files on the reviewed screens and error pages; SweetAlert2 loads separate local JS and CSS. `unsafe-inline` and `unsafe-eval` were not added.
- [x] Enable `SecureHeaders` as a required CodeIgniter after filter. It emits `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin` and same-origin framing protection, among other headers. `Permissions-Policy` reserves the camera and microphone for the screens that need them. The 400, 404 and 500 errors generated by the framework are also covered. Static resources that match the rules in `public/.htaccess` receive their headers from Apache; the liveness detector has its own report-only CSP.
- [x] Implement and verify locally the selective, reversible enforcement of CSP for nine screens without capture. Chromium checked all nine with the flag on and off, using the real headers of the test server. On local Apache, enforcement and rollback were checked on `/login` with the same directives, and that the `/mi-cuenta` redirect without a session and the detector stayed report-only. The local setting was restored. See [System.MD](System.MD), sections 7 and 9.
- [ ] Verify the headers and the rollback in the target environment before leaving selective enforcement enabled. No staging is configured; the local tests do not prove a deployment.
- [ ] Before considering blocking on the capture screens and in the detector, determine the effect of blocking WebAssembly compilation (`wasm-eval`), which the compiled detector reported, and validate the flow and the retry with real AWS and a physical camera on desktop and mobile. Both are outside selective enforcement.
- [ ] Configure `allowedHostnames` with the real domain(s) and protect against Host-header injection. Configure `proxyIPs` only with real, trusted proxies.
- [ ] Ensure that only `public/` is the actual document root. Check that the server does not expose `.env`, `writable/`, `app/`, `system/`, `tests/`, `vendor/`, backups, logs or SQL dumps, even if they are generated or copied during deployment.
- [ ] Exclude SQL dumps, upload results, development files and test material from the production artifact. The versioned E2E SQL files are test material, not dumps of a real database. The contents of the deployment artifact remain to be verified.
- [x] `app/Config/Boot/production.php` disables `display_errors` and `CI_DEBUG` by default when booting in production. `DebugToolbarFilter` also skips the toolbar and its collection on facial processing and private file delivery routes; on the others it keeps CodeIgniter's behavior.
- [ ] Confirm the effective environment and configuration: no debugging, no toolbar data and generic errors in production.

### Database and secrets

- [x] The main group (`default`) in `app/Config/Database.php` ships without a username or password. `RekognitionFactory` reads the AWS keys from environment variables. The liveness STS client uses the SDK's default credential chain; which identity it actually uses in the deployment environment and how it is safeguarded must still be checked.
- [x] Confirm whether secrets were exposed in previous revisions, remotes, copies or backups; rotate and revoke any that were exposed without waiting for the history to be cleaned. The absence of those values in the current revision does not prove rotation.
- [ ] Load credentials per environment or from a secrets manager, limit the permissions of the application accounts and maintain a configuration example without real values. Add secret scanning in pre-commit and CI to prevent credentials, private keys or dumps with real data from being versioned.
- [ ] Disable `DBDebug` in production and avoid sending SQL exception messages to the client; the value of the `default` group in the repository is `true`.
- [x] The `default` group declares `utf8mb4` with `utf8mb4_general_ci`; this does not verify the deployed schema or the consistency of its tables and columns.
- [ ] Verify the charset and collation in the deployed database, evaluate a modern collation and enable strict SQL mode after reviewing compatibility (`strictOn` is `false` in the repository).
- [ ] Restrict the MariaDB network: do not expose it to the Internet, use TLS between the application and the database if traffic leaves the same machine/trusted network, separate accounts per environment and least privilege per table/operation.
- [ ] Encrypt backups and test restores. Control access to dumps, logs, binlogs and snapshots.
- [ ] Keep AWS keys in a secrets manager/IAM role, rotate them and audit their use; do not depend on long-lived keys on servers.

### API, abuse and availability

- [ ] Implement rate limiting and quotas for login, liveness, verifications, token generation/use, image uploads, exports and public endpoints. Include limits by IP, user and token.
- [ ] Add request size limits in Apache/PHP/reverse proxy, timeouts, concurrency limits and WAF/CDN protection where applicable.
- [ ] Prevent error messages from revealing the existence of accounts, IDs, tokens, configuration, paths, SQL or AWS details.
- [ ] Log security events with a request identifier: successful/failed login, permission denial, role changes, tokens, approvals, period openings, document downloads and AWS errors. Do not log passwords, full tokens, full CURP/RFC, images or credentials.
- [ ] Centralize an immutable audit of administrative actions, including who, when, IP/origin, affected object and result. Protect it against alteration by ordinary administrators.
- [ ] Define alerts for brute force, anomalous administrative access, authorization failures, download spikes, configuration changes and unexpected AWS calls.

### Dependencies and development cycle

- [ ] Keep PHP, CodeIgniter, AWS SDK, Dompdf, third-party JavaScript and Apache/MariaDB on supported, patched versions.
- [x] `.github/workflows/ci.yml` runs PHPUnit, including the CSRF and private file tests, and the Playwright scenarios with simulated AWS on every `pull_request` and on `push` to `main`. Both passed on GitHub in PR #1. The details are in [System.MD](System.MD).
- [x] CI fails on any `composer audit` or `npm audit` advisory and repeats the audit every week. GitHub actions are pinned to a SHA; the audit does not cover them and they are updated by hand.
- [ ] Require the CI jobs for merging into `main`: the branch is not protected and a failure does not block changes.
- [ ] Add SAST and secret scanning to CI. Expand coverage of critical routes and review the warnings before deploying.
- [ ] Generate an SBOM and keep an inventory of versions, licenses and owners.
- [ ] Separate dev/test/staging/production environments with independent accounts, DB, AWS buckets/collections and secrets. Prohibit real biometric data in development.
- [ ] Mandatory code review, automated authentication/authorization/CSRF/IDOR tests, and regression tests for the accreditation flows.
- [ ] Define a patching process, vulnerability management, an update window and a rollback plan.

### Privacy and biometrics

- [ ] Before operating, carry out a privacy impact assessment and a legal review of the processing of active staff's biometric data to verify their identity in the workplace context. The area responsible for legal and privacy matters must determine the legal basis, whether consent is required, whether the current privacy notice covers this processing and how the rights of data subjects will be handled. The code does not determine these obligations.
- [ ] Apply minimization: keep only strictly necessary photos, embeddings/`face_id`, PDFs and metadata; document the purpose and retention periods by data type.
- [ ] Encrypt sensitive data in transit and at rest, including volumes, backups and object storage. Manage keys with rotation, least access and auditing.
- [ ] Create verifiable mechanisms for access, correction, deletion/blocking, export and incident handling, in accordance with applicable regulations.
- [ ] Separate personal identifiers from biometric records where possible; restrict human access to photos and log every view/download.
- [ ] Formalize contracts/DPAs with AWS and other processors, authorized regions, transfers, subprocessors and deletion at the end of the service.

### Operations and incident response

- [ ] Define 24/7 owners, runbooks, contacts, incident classification, evidence preservation, communication and notification criteria.
- [ ] Monitor availability, errors, AWS usage, latency, job integrity and disk capacity; filesystem/AWS failures are not transactional with the DB.
- [ ] Automate encrypted backups and periodic restore/disaster recovery tests.
- [ ] Run an independent pentest before launch and after major changes; fix findings by severity and retest.
- [ ] Maintain an asset inventory, a data flow diagram, the owners of each system and evidence of approval for deployments.

## Mandatory infrastructure checks before release

- [ ] Real domain with a valid TLS certificate, automatic renewal and an external test of the HTTP→HTTPS redirect/HSTS.
- [ ] Apache/PHP running as an unprivileged user; operating system hardened and up to date, minimal firewall, administrative access with MFA and SSH keys.
- [ ] Document root pointing exclusively to `public/`; do not use XAMPP/localhost as a production platform.
- [ ] `production` environment, debugging and toolbar disabled; generic error pages; logs sent to a restricted platform.
- [ ] Manual and automated testing of the role matrix, CSRF, sessions, image uploads, direct file access, IDOR, brute force and header exposure.
- [ ] IAM reviewed by security: separate roles, least privilege, CloudTrail/auditing, anomalous use alerts and spending limits.
- [ ] Backup restore, credential revocation and incident procedure rehearsed.

## Recommended execution order

1. Complete the private file release verification in finding 3: inspect the artifact and validate direct blocking and authorized delivery in staging. In parallel, check for historical exposure of secrets and immediately revoke and rotate any that were exposed.
2. Prepare the creation and reset of real accounts compatible with the Argon2id login, limit authentication attempts, complete session and cookie hardening, and check in staging the login and the CSRF protection already applied.
3. Verify the liveness controls in staging: effective role permissions, result queries bound to the authenticated session and real capture with the integrated detector without credentials in the URL.
4. Verify the headers, CSP and its rollback in the target environment; complete robust file validation, safe errors and auditing.
5. Complete biometric privacy, security CI, infrastructure hardening, monitoring, backups and security testing.

## Exit criteria

The product can be considered a production candidate only when the critical findings are closed with verifiable evidence, the infrastructure items have been checked in staging, the authorization/CSRF/file tests have passed, and security, operations and privacy have formally approved the deployment.
