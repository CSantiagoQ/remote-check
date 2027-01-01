# Compact Project Context — Checador remoto

## 1. Project Overview

**Checador remoto** is a web system for facial verification of active staff. It verifies identity in person and remotely with AWS Rekognition, manages reference photos, and keeps history and PDF receipts per accreditation period. **It does not record clock-ins, clock-outs or attendance.**

### Main users

- **USER**: worker. Accesses the views in `app/Views/user/` and `VW_welcome_user`; performs remote verification and can only view their own photos, history and receipts.
- **OPERADOR**: accesses the views in `app/Views/operador/` and `VW_welcome_operador`; views the staff list, registers or changes photos and performs in-person verification. Cannot generate remote links or manage periods.
- **ADMIN**: accesses the operator panel and the administration functions; manages remote approvals, generates registration links, manages periods and configures the attempt limits.

### Main features

- Role-based login, inactivity expiration and management of the user's own session in **Mi cuenta**.
- Registration and change of reference photos.
- 1:1 facial verification, local/in-person and remote.
- Facial quality validation: brightness, glasses, open eyes, occlusion, confidence and pose.
- Special remote flow with token, pending photo and approval/rejection by an admin.
- Verification attempt history.
- PDF receipt generation.
- Accreditation period management.
- Private storage of profile photos, archived photos, pending photos and PDF receipts.

---

## 2. Technology Stack

### Backend

- **PHP**: `^8.2`
- **Framework**: CodeIgniter 4 `^4.7`
- **Pattern**: CodeIgniter MVC.

### Database

- **MariaDB/MySQL** via XAMPP.
- Local database: `remote-check-web`, configured in `.env` through `database.default.database`.
- The repository does not include a dump or a base migration for a new installation. The compatible schema is provisioned outside the repository. The files [`schema-login.sql`](../tests/e2e/support/schema-login.sql) and [`schema-registro-remoto.sql`](../tests/e2e/support/schema-registro-remoto.sql) define minimal, data-free schemas for the E2E tests; they are not an installation schema.
- Git excludes `app/Database/Migrations/`. This copy has local migrations `2026-12-01-000001` to `2026-12-01-000007`, which adapt `users`, the audit columns, the configuration and the history tables, and `2026-12-01-000008_CreateAuthSessions.php`, which creates `auth_sessions`. They are not available in a clean clone, and their presence does not prove that they have been applied to a given database. The local migration `000001` from the catalog to `users` is restricted to `remote-check-web` and requires MariaDB 12.3.4 or later. The target schema must include `auth_sessions` before the updated login is enabled.

### PHP libraries

- `aws/aws-sdk-php ^3.378`
  - AWS Rekognition for face detection, comparison, indexing and deletion.
- `dompdf/dompdf ^3.1`
  - PDF receipt generation.

### Frontend

- PHP/CodeIgniter views.
- Local jQuery.
- Local DataTables.
- Local SweetAlert2.
- W3.CSS.
- Font Awesome CDN.
- `public/css/button-press.css` is loaded from `checador-ui.css` and from the document of the embedded liveness detector. It gives visual feedback when enabled controls are pressed, only if the user has not asked for reduced motion.

### External services

- **AWS Rekognition**.
- Expected `.env` variables:
  - `AWS_REGION`
  - `AWS_ACCESS_KEY_ID`
  - `AWS_SECRET_ACCESS_KEY`
  - `AWS_REKOGNITION_COLLECTION`
  - `AWS_LIVENESS_STREAM_ROLE_ARN`: role assumed through STS to issue the temporary capture credentials. If the role or `AWS_REGION` is missing, the liveness session is not created. The region must match that of the React detector (`us-east-1`).

### Local infrastructure

- Project in XAMPP: `C:/xampp/htdocs/remote-check`.
- Default local base URL: `https://remote-check/` (`app/Config/App.php`); it can be configured per environment. The login is at `https://remote-check/login`.
- Apache serves the project only from the `remote-check` host, with `public/` as the web root. `https://localhost/remote-check/login` no longer publishes the project: it returns `403` without redirecting.

---

## 3. Architecture

### General pattern

Typical CodeIgniter 4 MVC architecture:

- **Controllers**: HTTP flow, session/role validation, orchestration of models/libraries.
- **Models**: access to the main tables.
- **Libraries**: reusable logic: file paths, PDF, facial validation, AWS factory.
- **Views**: HTML/PHP pages with embedded JS for DataTables/SweetAlert.

### Current separation of responsibilities

- `RekognitionController`: remote/local verification, facial comparison, history, PDF.
- `FotoUsuarioController`: quality prevalidation, registration and change of the reference photo.
- `ListadoPersonalController`: staff list view and data.
- `NombreUsuarioController`: minimal name lookup for protected flows.
- `RegistroRemotoController`: public token flow for uploading a pending photo.
- `Admin/AprobacionesController`: review, approval and rejection of remote photos.
- `Admin/GenerarLinkController`: generation of remote registration links for staff.
- `Admin/PeriodosController`: management/opening of periods.
- `HistoricoIntentosVerificacionController`: history and authorized delivery of photos from successful accreditations.
- `FotoPerfilController`: authorized delivery of the reference photo of active staff.
- `ComprobanteController`: authorized delivery of the PDF receipt.

### Views that read `users` records

- `VW_actualizarDatos`: uses `user_id` and `user_names` for the staff selector.
- `VW_fotoUsuario` and `VW_verificacionLocal`: show `full_name`, `rfc` and `curp`.
- `VW_bienvenida` and `VW_estado` in remote registration: show `user_names` and `first_last_name`.

### General data flow

1. User/operator/admin logs in.
2. The active period is obtained from `cfg_asistencias.periodo_activo` through `ConfAcreditacionesModel::obtenerPeriodoActivo()`. If `periodo_activo` is `NULL`/empty, the app must treat it as no active period.
3. Successful verifications insert into `asistencias_history`, update `users` and generate a PDF.
4. Photos and receipts are stored outside the web root. Accreditation records and approval requests keep their corresponding file names, not public paths.
5. The account keeps the AWS Rekognition reference face identifier (`face_id`).
6. Period management changes the active period, resets the verification status and expires the corresponding tokens.

---

## 4. Project Structure

### Critical folders/files

- `app/Config/Routes.php`: manual route definitions.
- `app/Config/*`: CI4, DB, session and security configuration.
- `app/Controllers/`: public, user and verification controllers.
- `app/Controllers/Admin/`: modules for approvals, link generation, periods and attempt limit configuration.
- `app/Models/`: DB models.
- `app/Libraries/`: shared utilities.
- `app/Commands/`: `php spark` maintenance commands for Rekognition (section 6).
- `app/Views/`: PHP views.
- `app/Views/plantilla/VW_menu.php`: base layout with role-based menu. On narrow screens the menu moves to a second row that scrolls sideways; `public/js/menuPrincipal.js` brings the current page's link into view.
- `app/Views/operador/VW_listadoPersonal.php` and `public/js/listadoPersonal.js`: list screen and data loading.
- `app/Views/operador/VW_fotoUsuario.php`, `public/js/fotoUsuario.js`, `public/js/condicionesCaptura.js` and `public/css/registro-facial.css`: view, logic, capture condition indicator and styles for photo registration or change.
- `app/Views/operador/VW_verificacionLocal.php`, `public/js/verificacionLocal.js` and `public/css/verificacion-presencial.css`: view, logic and styles for in-person verification. It shares the capture condition indicator with photo registration.
- `app/Views/VW_welcome_user.php` and `app/Views/VW_welcome_operador.php`: role home screens and pre-capture guide. They share `app/Views/plantilla/VW_framing_demo.php` and `public/js/workerWelcome.js`. Only the `USER` home uses `public/js/employeeVerificationStatus.js` to query the verification status.
- `app/Views/plantilla/VW_brand_mark.php`: icon shared by the header, the login and the remote registration screens.
- `writable/uploads/`: private storage for photos, archived photos, pending photos and receipts. `public/uploads/` is a legacy location that the application no longer uses.
- `docs/adr/`: technical decisions in effect, with their context and consequences.

### Observed naming conventions

- Controllers: `*Controller.php`.
- Views: `VW_` prefix, e.g. `VW_aprobaciones.php`.
- Models: `*Model.php`.
- Tables (section 5):
  - `asistencias_*_history` and `asistencias_history`: accreditation attempts, failure reasons and periods.
  - `cfg_*`: configuration.
  - The other tables have no shared prefix: `users`, `auth_sessions`, `tokens_registro` and `aprobaciones_fotos`.

### Important libraries

- `App\Libraries\RutasArchivos`
  - builds paths under `WRITEPATH . 'uploads/'`, validates their components and checks that reads stay within that storage.
- `App\Libraries\GeneradorPDF`
  - generates random names for archived photos and PDFs, and creates the receipt from the private image.
- `App\Libraries\RespuestaArchivoPrivado`
  - delivers PNG/JPEG images and PDF receipts with headers that prevent caching.
- `App\Libraries\CargaImagen`
  - validates HTTP photo uploads before sending them to Rekognition; the limits are defined in `app/Config/CargasImagen.php` (section 6).
- `App\Libraries\ValidacionRostro`
  - reusable face detection+validation. It requires a single face by default; 1:1 verifications use the largest one.
- `App\Libraries\ReferenciaFacial`
  - indexes and saves a reference photo with its history, PDF and `users` status, and deletes the face that is no longer used ([ADR 0011](adr/0011-one-face-per-person.md)).
- `App\Libraries\RekognitionFactory`
  - centralized creation of the AWS client and resolution of the collection ID; defines `MENSAJE_SERVICIO_NO_DISPONIBLE` for the identity flows.

---

## 5. Database

### Main tables

#### `users`

Catalog of staff accounts and operational accounts, managed by `UsuarioModel`.

- `user_id`: auto-increment primary key.
- `rfc`, `curp`, `user_names`, `first_last_name` and `second_last_name`: identification data.
- `full_name` and `full_name_by_lastnames`: indexed virtual columns derived from the first and last names. The second puts the last names first.
- `email`, `phone_number`, `zip_code` and `photo_name`.
- `password`: `VARCHAR(255)` in the reviewed schema. Login only accepts Argon2id hashes (section 7).
- `role`: `USER|OPERADOR|ADMIN`; `user_state`: `A` indicates an active account.
- `verified_period`: period in which the account was verified; it is not the active period setting. `verified`: `S` verified, `NULL` pending.
- `face_id`: AWS Rekognition ID kept across periods.
- `last_attendance_id`: ID of the last successful verification in `asistencias_history`, not of an attendance record.
- `created_at` and `updated_at`; `updated_at` is updated automatically.

#### `auth_sessions`

Records used by `AuthSessionModel` to validate and revoke sessions. There is one record per login:

- `token_hash`: primary key; SHA-256 hash of the internal random key, not of the PHP session ID.
- `user_id`: owning account, with a foreign key to `users.user_id` and cascading deletion when the account is deleted.
- `expires_at`: inactivity expiration in Unix seconds. Login cleans up that account's expired records; logouts delete the records they revoke.

#### `cfg_asistencias`

Global configuration (`ConfAcreditacionesModel`).
Critical fields:

- `max_intentos_remotos`: limit for self-service remote verification and special link-based registration. Each flow counts its own failures (`F` and `X` without an operator, respectively).
- `max_intentos_locales`: limit for in-person verification.
- `periodo_meses`
- `periodo_activo` (`YYYY-NN`)
- `created_at` and `updated_at`: audit.

#### `asistencias_history`

History of attempts/accreditations.
Critical fields:

- `usuario_id`
- `operario_id`
- `periodo_numero`
- `exito`
- `contador_fallos`: number of the failure within its own type. `F` and `I` are counted separately since the last successful record in the period; a failure of another type (`F`, `I` or `X`) does not reset them. `X` failures are counted over the whole period, separately with and without an operator.
- `foto_nombre`
- `face_id`
- `pdf_nombre`
- `created_at`: date used by the history and the consecutive failure count; the database must assign it on insert.
- `updated_at`: update audit.

Important `exito` codes:

- `F`: normal self-service/remote failure.
- `I`: in-person/local failure.
- `X`: special registration failure. A null `operario_id` identifies remote link-based registration; with an operator it identifies in-person photo registration or change. `X` records with an operator neither consume nor reset the quotas of the other flows and have no quota of their own.
- `E`: successful verification after administration approves a remote registration.

#### `asistencias_motivos_history`

Accreditation failure reasons: `acreditacion_id` links to the attempt in `asistencias_history`; it also contains `motivo`, `operario_id` and `created_at`. It has no `updated_at` in the test schema or in the local audit migration.

#### `tokens_registro`

Remote tokens generated by an admin.
Fields:

- `token`
- `id_usuario`
- `id_admin`
- `periodo_numero`
- `fecha_expiracion`
- `estado`: `activo|intentando|esperando|aprobado|fallo|expirado`
- `created_at` and `updated_at`: audit managed by the database.

#### `aprobaciones_fotos`

Remote photo approval requests.
Fields:

- `id_token`
- `id_usuario`
- `id_admin_generador`
- `foto_nombre`
- `estado`: `pendiente|aprobada|rechazada`
- `motivo_rechazo`
- `created_at` and `updated_at`: audit. The approvals list shows and sorts the request date by `created_at`.

#### `asistencias_periodos_history`

Accreditation periods.
Base fields:

- `numero_periodo` (`YYYY-NN`, unique)
- `fecha_inicio`
- `fecha_fin`
- `activo` (`1` active)

Audit columns:

- `periodo_anterior`
- `id_usuario_apertura`
- `rol_usuario_apertura`
- `usuarios_reseteados`
- `tokens_expirados`
- `created_at` and `updated_at`

### Relationships in the expected schema

The application's references and the test schema's constraints are described below. The effective constraints must be checked in each target database.

- Foreign keys to `users.user_id`: `asistencias_history.usuario_id`, `asistencias_history.operario_id` and `asistencias_motivos_history.operario_id`. All three keep `RESTRICT` on update and delete.
- `asistencias_motivos_history.acreditacion_id` has a foreign key to `asistencias_history.id`.
- `tokens_registro.id_usuario` and `aprobaciones_fotos.id_usuario` keep their names and refer to `users.user_id` through application-managed relationships.
- `tokens_registro.id` -> `aprobaciones_fotos.id_token`.
- `users.last_attendance_id` refers to `asistencias_history.id` without a foreign key.
- The source of truth for the active period is `cfg_asistencias.periodo_activo`.
- If `cfg_asistencias.periodo_activo` is `NULL`/empty, it is interpreted as no active period, although operationally one should always exist.
- `asistencias_periodos_history` keeps the history/range/audit of periods; its `activo` column is auxiliary state for the period record, not the primary source for resolving the app's active period.

---

## 6. Business Logic

### Active period

- Official format: `YYYY-NN`.
- `NN` is sequential, `01..12`, and restarts each year.
- Only one active period at a time.
- An active period must always exist in normal operation; if `cfg_asistencias.periodo_activo` is `NULL`/empty, the system must behave as "no active period" and block the flows that require one.
- The new period is calculated automatically from the current active one.
- The date range is entered manually.

### Opening a new period

Module: `Admin/PeriodosController`.
Rules:

- `ADMIN` only.
- Blocked if any `aprobaciones_fotos.estado = 'pendiente'` exists globally.
- The user only selects `fecha_inicio` and `fecha_fin`; they do not type the period.
- Required confirmation: `ABRIR YYYY-NN`.
- `fecha_fin` is normalized to `23:59:59`.
- `fecha_inicio` cannot be in the future.
- `fecha_fin > fecha_inicio`.
- The new range cannot overlap the previous active period.
- Gaps between periods are allowed.
- Transactional operation.
- Reads and locks `cfg_asistencias`; uses `cfg_asistencias.periodo_activo` as the previous period/source of truth.
- Looks up the corresponding record in `asistencias_periodos_history` for dates/audit.
- Deactivates the previous period's record, inserts a new active record in `asistencias_periodos_history` and updates `cfg_asistencias.periodo_activo` to the new period.
- Resets the verification status of all `users` records:
  - `verified_period = NULL`
  - `verified = NULL`
  - `last_attendance_id = NULL`
  - keeps `face_id`.
- Expires unapproved tokens from the previous period in the states `activo`, `intentando`, `esperando`, `fallo`; does not modify `aprobado`.

### Attempt limit configuration

- **Límites de intentos**, available in the `ADMIN` menu, shows the current values. Each field accepts an integer from `1` to `255`. After confirmation, `Admin/LimitesIntentosController` saves both limits in the global row of `cfg_asistencias`; it does not change the active period.
- The in-person limit applies to local verification. The remote limit applies to self-service and link-based registration, with separate counts (section 5). Changes are used in the following checks of the active period without resetting accumulated failures or reactivating links in the `fallo` state.
- **Guardar cambios** opens a dialog that asks for the current password. **Cancelar**, before submitting, closes the dialog and keeps the entered values. During submission, repeated confirmation and cancellation are blocked. The dialog stays open on a rejection; the notice appears below the password, above the buttons. If the password is incorrect, the field is cleared, regains focus and uses the login error animation unless the person prefers reduced motion. Only a confirmed save reloads the screen and shows the persisted values.

### Preparation and framing

- The `USER` home (`/`) keeps the Sinaloa privacy notice and the help in a collapsible block. On load, or when the browser restores the page from the history cache, it queries `GET /rekognition/estado-verificacion/{id}` to find out whether the logged-in account can start remote verification:
  - If available, it shows the `intentosRestantes` returned by the server and **Iniciar verificación facial**, which leads to `/verificacion-liveness`. It does not announce a fixed limit; the server applies `cfg_asistencias.max_intentos_remotos`.
  - If the account has already verified its identity in the active period, it offers **Ver mi historial**, which leads to `/mis-verificaciones`.
  - If the reference photo is missing, there is no active period or the attempts are exhausted, it explains the reason and does not offer to start verification. If the query fails, it offers **Volver a consultar**; if the session has ended, it offers **Iniciar sesión**. Without JavaScript the start link remains and availability is checked in the verification flow.
- The `OPERADOR|ADMIN` home (`/Panel`) links to `/listado-personal` and offers instructions for registration and in-person verification. The summary and the help section show the per-person limit configured in `cfg_asistencias.max_intentos_locales`, the same one that in-person verification applies. If the value is missing, is not a non-negative integer or the query fails, both messages are omitted without using a fixed value and the section is titled just **Ayuda**.
- Both home screens let the user switch between a centered face and an off-center one in an illustration. The practice does not turn on the camera, capture images or verify identity.
- In-person verification shows the worker's name, photo status, RFC, CURP and a thumbnail next to the camera, along with the current instruction and the five capture conditions. Before starting, the portrait combines half of the reference photo with the camera off; during capture the camera fills it. To compare, the camera stops and the portrait joins half of the reference photo with half of the capture: they stay together if the identity is confirmed and separate if the faces do not match. The result, errors and remaining attempts appear on the same screen; The capture stays on screen whatever the outcome until **Reintentar**, which clears it, checks availability again and restarts the camera. If the attempts cannot be checked, the screen offers **Consultar intentos de nuevo** without sending another capture. Only the global session, permission and CSRF notices use dialogs. The preparation includes a short list and the **Ver instrucciones** collapsible.
- On the capture screens that share the oval, the preview adapts to the available height. In remote verification without liveness and token-based remote registration, the dashed outline and the outer shading reflect the framing state. In photo registration/change, the oval has five segments that match the on-screen list of conditions: distance, centering, gaze, head tilt and open eyes. In-person verification uses the same list, with guide marks instead of the oval that turn green once the distance and centering are met. The conditions are checked in that order; a condition that stops being met loses its mark, along with the ones after it. The display changes after five consecutive frames with the same result. None of these indicators change the capture or facial validation rules.
- Photo registration/change, in-person verification, remote verification without liveness and token-based remote registration use `face-api.js` in the browser to detect the face and its landmarks with the Tiny Face Detector and Face Landmark 68 models. They do not load a face recognition model or compute descriptors in the browser; when identity must be compared, the server uses AWS Rekognition.
- Those four screens share the open-eyes check in `public/js/aperturaOjos.js`. Each detected frame that passes the framing checks adds one sample, and the eyes count as open when at least 12 of the last 15 samples have an eye aspect ratio (EAR) above 0.25. The check continues until the capture, which also requires open eyes in the current frame, and starts over on every attempt. The threshold has not been validated with real faces or phones. The server also rejects photos in which Rekognition reports closed eyes.

### Photo upload validation

- `CargaImagen` is applied to the five POST upload routes: link-based remote registration, in-person photo prevalidation and saving, and remote and in-person 1:1 verification (section 8).
- The application limit is 7 MiB for the request and 5 MiB for the image. For `multipart/form-data`, a request length verifiable through `Content-Length` is required and the file size is checked before reading it. For Base64, the input is limited before decoding and canonical encoding is required.
- The format is verified by content, along with whether GD can decode the image without warnings. JPEG or PNG is accepted, except in the two in-person photo POSTs, which require PNG in `data:image/png;base64,`. Each side must measure 80 to 4096 px, with up to 8 million pixels and a maximum aspect ratio of 4:1 in either orientation.
- After validating the upload, `CargaImagen` tries to re-encode it in memory with GD to remove the EXIF data before sending it to Rekognition or storing it. It keeps the format, preserves transparency in PNG and applies the JPEG EXIF orientation to the pixels before re-encoding. The output cannot exceed 5 MiB.
- If the cleaning fails, the already validated original is used, which may retain EXIF data. That failure adds no log warning and consumes no attempt; the biometric flow follows its usual rules. This only applies to new uploads through these routes, including the capture that reaches the 1:1 comparison after the liveness check. It does not modify the liveness service or photos already stored.
- A local upload rejection does not query AWS or record an attempt. The facial analysis of these uploads and the indexing when saving the in-person photo run without automatic SDK retries. No additional timeout is set: if PHP terminates the request before the SDK returns the error, neither the failure record nor the JSON response is guaranteed.

### Facial verification

- The remote screens with and without the liveness check show **Antes de activar la cámara**. When **Activar cámara** is chosen, they query availability again and show the messages on the page if capture cannot start.
- In the flow with the liveness check, if the embedded detector does not confirm the start within 30 seconds, it closes and a retry is offered. When the analysis ends, the detector closes and the result is queried. If the confidence is at least 80 and there is a reference image, the 1:1 comparison starts without asking for another confirmation. The screen only confirms the identity if the comparison succeeds; if the liveness check or the comparison fails, it returns to the preparation with a message.
- Uses AWS Rekognition.
- Quality validation in `ValidacionRostro`:
  - variable minimum brightness
  - no glasses/sunglasses
  - open eyes
  - eye/nose/mouth landmarks present
  - confidence >= 80
  - pose within ±15 degrees
- Number of faces:
  - registration/change/special remote: a photo with more than one face is rejected
  - normal/local verification: only the largest face is validated and compared, and it must reach 90% similarity; other people in the photo are ignored
- Minimum brightness:
  - registration/change/special remote: `80`
  - normal/local verification: `60`

New face mismatches are stored and returned as «El rostro no coincide con la foto de referencia.». The history shows the failure reason as it was stored, even if it contains earlier terminology. For in-person failures with a recorded reason, it prepends `Presencial:`.

If Rekognition fails during detection or the 1:1 comparison, including because of a timeout reported by the SDK, the server returns the common service-unavailable message and records a single failure for the person being verified in the active period (`F` in self-service, `I` in person). The failure consumes one attempt from the corresponding quota, just like a rejection for facial quality or a mismatch.

### Photo registration/change flow

1. **Confirmar trabajador**: review the name, ID, RFC, CURP and the reference photo status before continuing.
2. **Capturar foto**: turn on the camera. The screen shows the current instruction and the five capture conditions. Capture is automatic when all of them are met. If the photo passes prevalidation, the screen stops the camera and the detector before showing it.
3. **Revisar y guardar**: review the validated photo and choose **Volver a tomar** or **Guardar foto**. If saving fails or cannot be confirmed, the screen returns to the capture step without resending the prevalidation token, which the server may already have consumed. If the save is confirmed, it shows **Fotografía guardada**, the saved photo and a link to the list.

- `FotoUsuarioController` receives a Base64 PNG capture and the `user_id` identifier.
- Prevalidation checks the face quality and returns `token_validacion` if accepted. It is single-use, lasts five minutes and is bound to the session, the person, the active period and the SHA-256 of the original capture bytes, not of the re-encoded image.
- For an eligible request, processing validates the upload with `CargaImagen` before checking `token_validacion`: an invalid upload keeps its own error even if the prevalidation token is missing. A valid upload requires the prevalidation token for that same capture before indexing in Rekognition. Rejections due to the upload or the prevalidation token do not call AWS or record attempts. The previous face is deleted from Rekognition only after the change is saved.
- Each request that fails facial validation or indexing records a single `X` for the photographed person and the active period, with the operator in `operario_id`. No quota of its own is applied, and the verification and link-based registration quotas are not affected.
- Stores the profile in `writable/uploads/fotos/{id}.png` and the archived photo, with a random name, in `writable/uploads/fotos/antecedentes/{anio}/{periodo}/`. The 1:1 verification uses that profile as the reference and archives its capture in the same archive directory for the period.
- If archiving, the database or the profile photo fails, the new face is removed and the previous photo, `face_id` and status are kept. These failures do not record an attempt.
- Tries to generate the PDF in `writable/uploads/comprobantesVerificaciones/{anio}/{periodo}/`. If it is not generated, the accreditation is saved without an associated receipt. Photo registration or change updates the account's verification status.

### Special token-based remote flow

- Administration generates an `activo` token for the selected person and the active period. It is valid for 24 hours.
- The worker opens `registro-remoto/{token}` without logging in.
- `RegistroRemotoController::index()` is tolerant and shows the status according to the token/request using 4 views: `VW_error`, `VW_estado`, `VW_bienvenida`, `VW_registroRemoto`.
- `captura()` and `procesarFoto()` only allow processable tokens: `activo` or `intentando`.
- The token must not be expired and must belong to the active period.
- The link-based registration limit is taken from `cfg_asistencias.max_intentos_remotos`; if that value is not available, this flow uses 5. It counts only the person's `X` failures without an operator in the active period.
- `tokens_registro.estado` states:
  - `activo`: valid, no attempts.
  - `intentando`: at least one failed attempt, attempts still remain.
  - `esperando`: valid photo submitted, pending admin approval.
  - `aprobado`: remote flow successfully approved.
  - `fallo`: attempts exhausted or photo rejected; the person must go in person.
  - `expirado`: expired by date or closed period; blocks processing.
- A failure returned by facial validation records `asistencias_history.exito = X` in the active period and its reason in `asistencias_motivos_history`. This includes an AWS/Rekognition error while analyzing the image: the interface shows the service-unavailable message, but the failure consumes an attempt. The token changes to `intentando` if attempts remain or to `fallo` if they are exhausted. If the image is missing or the upload is rejected locally, no attempt is recorded and the token state does not change.
- The valid photo is stored with a random name in `writable/uploads/fotos/pendientesAprobacion/{tokenId}/`. Once stored, `aprobaciones_fotos.estado = pendiente` is created and the token changes to `esperando`.
- Admin approves or rejects.

### Remote approval

- `Admin/AprobacionesController`.
- Pending requests show the pending photo.
- Approved requests show the current profile photo for auditing.
- Rejected requests hide the `.btn-visualizar` button.
- Approve:
  - indexes the face
  - copies the archived photo
  - generates the PDF
  - in one transaction: inserts `asistencias_history` with `exito = E`; updates `verified = 'S'`, `verified_period`, `face_id` and `last_attendance_id` in `users`; marks the request as approved and the token as `aprobado`; and copies the photo to the profile
  - deletes the previous face, if it exists, and the pending photo
  - if a step fails before the commit, the new face is removed and the request stays `pendiente` with its photo, so approval can be retried
- Reject:
  - deletes the pending photo
  - marks the request `rechazada` with `aprobaciones_fotos.motivo_rechazo`, without recording a reason in `asistencias_motivos_history`
  - marks the token as `fallo`.

### Rekognition maintenance commands

Both commands only report what they would do unless `--ejecutar` is added. The reasons for their design are in [ADR 0011](adr/0011-one-face-per-person.md).

- `php spark rekognition:indexar-fotos` registers in bulk the photos in `writable/uploads/fotos/noCargadas/`, named `{user_id}.png`, `.jpg` or `.jpeg`.
  - Applies the upload and face checks of registration. Saves the photo as the reference `{user_id}.png`, records `R` or `C` without an operator, and marks the person as verified in the active period.
  - Deletes the original once everything is saved. A photo that fails or is skipped stays in the folder and does not record an attempt.
  - Skips people who are inactive, already verified in the period or waiting for an approval, and those with more than one photo. It stops if there is no active period.
- `php spark rekognition:limpiar-rostros` lists the faces in the collection that no `users.face_id` records.
  - With `--ejecutar`, it asks for confirmation, waits 120 seconds, checks `users` again and deletes those that are still left over.
  - The collection must belong only to the configured database's environment.

---

## 7. Authentication and Security System

### Authentication

- Based on CodeIgniter sessions. `UsuarioModel::validarCredenciales()` requires a single active account with the given email and checks an Argon2id hash with `password_verify()`. It rejects passwords stored in plain text, other algorithms and ambiguous active emails. It does not return the hash to the controller.
- On authentication, `AuthController` registers the session through `AuthenticatedSession`, which regenerates the ID with `regenerate(true)` to destroy the previous one. The controller renews the CSRF token.
- Relevant session variables:
  - `logged_in`
  - `id_usuario`
  - `correo`
  - `nombre`
  - `rol`
  - `auth_session_key`: internal key that links the CodeIgniter session to its record in `auth_sessions`.
- The session keys do not necessarily match the columns: login assigns `users.user_id`, `email`, `user_names` and `role` to `id_usuario`, `correo`, `nombre` and `rol`, respectively.
- Saving the limits requires checking the password again with `UsuarioModel::validarCredenciales()`. The account must be active, match the session ID and still have the `ADMIN` role. `Throttler` gives each administrator a quota of five confirmations, gradually replenished over 300 seconds; a valid credential resets the quota. The password is not kept in messages or in temporary session data.

### Session management

- The `auth` and `permission` filters require a valid record in `auth_sessions`. A session that is expired, revoked or older than the introduction of this record requires logging in again. If session validation fails, the filters respond with `401` for AJAX/JSON or redirect to `/login` for HTML. On a write request, the global CSRF filter may reject it first.
- The inactivity period is renewed by protected, authorized requests that count as activity. The automatic verification status query on the `USER` home is marked as passive and does not renew the period. Leaving a tab open without server activity does not renew it either.
- The default values are in `app/Config/SessionPolicy.php`. In the root `.env` they can be adjusted, in seconds, with `sessionpolicy.adminIdleSeconds` (default: `900` for `ADMIN`) and `sessionpolicy.idleSeconds` (default: `1800` for `OPERADOR` and `USER`). A reduction does not shorten expirations already recorded; to check the new period from the start, log out and log in again. This control is independent of the expiration and regeneration in `app/Config/Session.php`.
- **Cerrar sesión**, in the header, revokes only the current session. **Mi cuenta → Sesión → Cerrar sesión en todos los dispositivos** revokes all sessions of the user's own account, including the current one. The other devices lose access on their next protected request; sessions of other accounts are not closed.
- On `/Panel`, only `ADMIN` sees a notice if their account has other valid sessions. The notice shows the number of additional sessions and links to **Mi cuenta**. It does not show IPs or session identifiers.

### Roles

- `USER`
- `OPERADOR`
- `ADMIN`

### Centralized permission map

File: `app/Config/Permissions.php`.

Relevant permissions:

- `USER`:
  - `dashboard.user`
  - `verification.remote`
  - `user.name.view`
  - `history.own.view`
  - `profile.photo.own.view`
  - `receipt.own.view`
- `OPERADOR`:
  - `dashboard.operator`
  - `staff.list`
  - `staff.photo.manage`
  - `user.name.view`
  - `verification.local`
  - `verification.status`
  - `history.staff.view`
  - `profile.photo.staff.view`
  - `receipt.staff.view`
- `ADMIN`:
  - operational permissions of `OPERADOR`
  - `history.staff.view`
  - `admin.approvals.manage`
  - `admin.periods.manage`
  - `admin.attendance_limits.manage`
  - `admin.remote_links.create`
  - `rekognition.maintenance`

### Current access control

- Centralized in the permission map `app/Config/Permissions.php`.
- CI4 filters:
  - `App\Filters\AuthFilter` (`auth`) validates the session.
  - `App\Filters\PermissionFilter` (`permission`) validates the permissions declared per route.
- `Routes.php` declares permissions per endpoint with `filter => permission:permiso`.
- Redirect without permission in views:
  - `USER` -> `/` (`VW_welcome_user`).
  - `OPERADOR|ADMIN` -> `/Panel` (`VW_welcome_operador`).
- For AJAX/API without permission, it responds with JSON and HTTP `401/403`.
- Some manual validations remain only as business/ownership rules, for example that USER views only their own history/receipt.

### CSRF

- `app/Config/Filters.php` applies `App\Filters\CsrfFilter` as a global before filter. CodeIgniter validates `POST`, `PUT`, `PATCH` and `DELETE`, including login and the public token-based photo submission.
- The token is stored in the session. It can be sent in the `csrf_test_name` field or in the `X-CSRF-TOKEN` header with the default configured names. It is not rotated on each request: `AuthController` renews it on successful login, and logout invalidates it by destroying the session.
- An AJAX request without a valid token receives HTTP `403` with `success: false`, `code: "csrf_invalid"` and `message`. The frontend asks the user to reload before trying again and does not resend the operation automatically. In production, the CodeIgniter filter redirects back with an error when the request is not AJAX.

### Security headers and CSP

- `app/Config/Filters.php` applies `SecureHeaders` as a required after filter: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, `X-Download-Options: noopen` and `X-Permitted-Cross-Domain-Policies: none`. `SecurityHeadersExceptionHandler` keeps the headers for CodeIgniter 400, 404 and 500 errors without changing the status or the HTML/JSON format.
- `PermissionsPolicyFilter` denies camera and microphone by default. It allows the same-origin camera for verification without the liveness check, in-person verification, photo registration/change and link-based capture when the view contains video. Only the liveness host page also allows the microphone and delegates both to the same-origin iframe. Geolocation, payments, USB and screen capture are denied.
- `app/Config/App.php` enables CSP. `app/Config/ContentSecurityPolicy.php` configures `Content-Security-Policy-Report-Only` by default, without a report collector. The styles of the reviewed screens and errors are served from CSS files; SweetAlert2 uses the local files `public/js/sweetalert2.min.js` and `public/css/sweetalert2.min.css`.
- `CspEnforcementFilter` switches to blocking mode (`Content-Security-Policy`) without altering the directives. The switch only applies in the `production` environment with `CI_DEBUG` disabled, and only to HTML HTTP 200 responses to GET on these exact routes: `/login`, `/`, `/Panel`, `/mi-cuenta`, `/mis-verificaciones`, `/listado-personal`, `/admin/aprobaciones`, `/admin/periodos` and `/admin/limites-intentos`. It is enabled with `contentsecuritypolicy.enforceValidatedPages = true`; setting it to `false` or removing it restores report-only mode. The flag is disabled by default. The other routes (including facial capture and remote registration), redirects, errors, JSON and files do not switch to blocking mode.
- `public/.htaccess` uses `mod_headers` to add `nosniff`, `Referrer-Policy: same-origin` and `X-Frame-Options: SAMEORIGIN` to the static resources that match its rules. For `public/liveness-app/index.html` it separately defines a report-only CSP and allows the same-origin camera and microphone; the CodeIgniter flag does not affect the detector.

### Debug Toolbar

- The `toolbar` alias is still configured as a required after filter, through `App\Filters\DebugToolbarFilter`. The filter skips the toolbar and its data collection for requests that prevalidate and process photos, perform in-person and remote 1:1 verification, create liveness sessions and query their results, process token-based photos and approve remote photos, and for the GET routes that deliver private files described in section 8. For all other requests it keeps CodeIgniter's behavior.

- `POST /admin/limites-intentos` is also excluded from the toolbar's data collection. The HTML exception view hides the POST field `confirmacion_password`.

### Private file delivery

- The controllers verify permissions and, depending on the resource, ownership, who performed the operation, the requesting administrator or the record status. They do not read from `public/uploads/` or return physical paths or internal names.
- Binary responses use `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff` and `Content-Disposition: inline` with a generic name. The controller returns HTTP `404` if the file does not exist, cannot be served or does not pass the access check for that resource. The session and permission filters still apply before the controller.
- `public/.htaccess` denies direct access to `/uploads/` if Apache applies the file with `mod_rewrite`. The rule does not replace verifying the web root and the contents of the deployment artifact.

### Relevant validations

- `ValidacionEntrada` applies server rules to login data, the administrative forms for opening periods, rejecting photos and setting attempt limits, person and record identifiers, and facial verification parameters. It distinguishes ID limits by record type and validates calendar dates and UTF-8 text where applicable. Remote registration tokens and in-person prevalidation tokens require 64 lowercase hexadecimal digits; the liveness identifier requires the lowercase UUID format. The format check does not replace permissions, ownership or the validity and status rules.
- In remote registration, the GET routes show the link status without changing the token state. The processing POST, besides validating CSRF, expires the token when appropriate, for example if `tokens_registro.periodo_numero !== periodoActivo`.
- Opening a period uses a transaction and `FOR UPDATE` on `cfg_asistencias` and the previous period's record in `asistencias_periodos_history`.
- Approvals require the generating admin to match.
- `USER` operates on their own account in the protected routes for history, profile photo, receipt, minimal name lookup and remote verification.
- `OPERADOR` and `ADMIN` can view staff history through `history.staff.view`.
- `OPERADOR` does not have the `admin.remote_links.create` permission; generating remote links is exclusive to `ADMIN`.
- The screens `/registro/{id}`, `/verificacion-local/{id}`, `/actualizarDatos/{id}` and `/mis-verificaciones/{id}` receive the ID as a route parameter, not as a query string.

### Security debt

- A password policy, secure account creation and reset, attempt limiting and MFA for `ADMIN` are still pending. Shared test passwords must not be used for real accounts.
- Destruction of the previous ID applies on authentication, not on periodic session renewal. Invalidation of other sessions when the password, role or account status changes remains to be defined.
- The sensitive route `rekognition/setup` is under the `rekognition.maintenance` permission for `ADMIN` only; it is advisable to keep it disabled or further protected in production if it is no longer used.

---

## 8. Endpoints and API Flow

Request fields and JSON keys are documented next to each endpoint. The previous names of renamed fields are not kept as aliases; consumers must use the current names. The routes, methods, permissions and session keys in section 7 do not change with these renames.

### Home/login

- `GET /login` -> login view.
- `POST /login` -> authenticates with the form fields `email`, `password` and the CSRF token. Before querying the credentials, it validates an email of up to 254 bytes and a non-empty password of up to 1024 bytes, without trimming it. The session key for the email is still `correo`.
  - With a valid CSRF token and `X-Requested-With: XMLHttpRequest`, it responds with JSON and HTTP `200`: `success: true` and `redirect` (URL of `/` for `USER` or of `/Panel` for the other roles) on login; `success: false`, `code` (`incomplete_data` or `invalid_credentials`) and `message` when rejecting the request.
  - On `invalid_credentials` for the current attempt, the form keeps the email, clears and focuses the password and announces the error without reloading or shifting the form. The alert has reserved space; only the password field is animated if the browser does not request reduced motion.
  - With a valid CSRF token and without that header, the normal form submission keeps the redirects: to the role's destination if login succeeds, or back to the form if authentication fails.
- `GET /mi-cuenta` -> **Mi cuenta → Sesión** view for authenticated `USER`, `OPERADOR` and `ADMIN`. The section contains the global logout form; opening the view does not revoke sessions.
- `POST /logout` -> requires a session and a CSRF token. Revokes and destroys only the current session and redirects to `/login`. GET is not accepted.
- `POST /logout-all` -> requires a session and a CSRF token. Revokes all sessions of the authenticated account, destroys the local session and redirects to `/login`. It does not accept an account ID or GET.
- `GET /` -> `USER` home with the remote verification status query (see "Preparation and framing" in section 6).
- `GET /Panel` -> `OPERADOR|ADMIN` home.

### Local verification/liveness

- `GET /verificacion-local` -> redirects to `/listado-personal` if no person is selected.
- `GET /verificacion-local/{id}`
- `GET /verificacion-local/usuario`
- `GET /verificacion-liveness` -> verification view with the liveness check.
- `POST /verificacion-liveness/crear-sesion` -> requires CSRF. Returns `success`, `sessionId`, `accessKeyId`, `secretAccessKey`, `sessionToken` and `csrf_token` on success. The server requests STS credentials through `AssumeRole` for 900 seconds with a session policy that only allows `rekognition:StartFaceLivenessSession` in `AWS_REGION`.
- `GET /verificacion-liveness/resultados/{id}` -> before querying AWS, checks that the ID corresponds to the current capture in the authenticated session, to the user and to the `verification.remote` operation. The binding expires after 180 seconds; creating a new capture replaces the previous one in that session. If the query succeeds, it returns `success`, `confidence`, `status` and, only if the status is `SUCCEEDED` and AWS includes it, `imagenReferencia` in Base64.
- `GET /verificacion-SinLiveness`

The liveness routes require `verification.remote`. The creation and query endpoints use `Cache-Control: no-store, private`. A binding that does not exist, belongs to someone else, is for another operation or has expired returns `success: false` and a message in `error`, without querying AWS. On AWS failures, the response uses the common service-unavailable message and the server logs an error code, not the exception detail.

`public/js/verificacionLiveness.js` opens `public/liveness-app/index.html` in a same-origin iframe, without parameters. It responds only once to `LIVENESS_INIT_REQUEST` with `LIVENESS_INIT` after verifying the origin and the iframe window. The React detector verifies that the message comes from its same-origin parent window, keeps the credentials in memory and sends `LIVENESS_READY`. On a capture failure it sends `LIVENESS_ERROR` with the SDK error state in `code` and no text. The host page maps that code to a Spanish message: `SERVER_ERROR` shows the common service-unavailable message, and an unknown or missing code shows a general one. The host page and the compiled detector must be published together to keep this exchange compatible.

### Photo registration/change

These routes require `staff.photo.manage`.

- `GET /registro` -> redirects to `/listado-personal` if no person is selected.
- `GET /registro/{id}` -> shows the photo registration or change screen.
- `POST /foto-usuario/validar-calidad` -> receives JSON with `imagen` (Base64 PNG) and `user_id` (positive integer or its string representation); returns `token_validacion` on success.
- `POST /foto-usuario/procesar-imagen` -> receives the same data and `token_validacion` to process the photo. On success, `ruta_foto` contains the authorized profile URL and `pdf_url` points to the receipt controller or is `null` if the receipt was not generated.
- `GET /puede-cambiar-foto/{id}` -> queries whether the photo can be registered or changed.

Both POSTs expect AJAX requests (`X-Requested-With: XMLHttpRequest`). If the given account does not exist or is inactive, they return `usuario_invalido` in the JSON key `razon`. If AWS fails to detect or index the face, they return `success: false`, `razon: "aws"` and the common message in `message`; processing again after an indexing failure requires another `token_validacion`, because the previous one has already been consumed. The registration screen shows access messages for HTTP `401/403` or an alternative message when it cannot use the validation or save response.

### Rekognition/verification

- `POST /rekognition/setup` -> requires `rekognition.maintenance` (`ADMIN`) and a CSRF token; it is not accepted via GET.
- `POST /rekognition/verificar-1a1`
- `POST /rekognition/verificar-1a1-presencial`
- `GET /rekognition/estado-verificacion/{id}`

Both 1:1 verification POSTs receive `foto_test` (file) and `user_id` in a `multipart/form-data` form. If the comparison succeeds, the JSON response includes `user_id`, the authorized URL of the archived photo in `ruta_foto` and the authorized URL of the receipt in `pdf_url` (or `null` if it was not generated). On AWS errors during detection or comparison, they return `success: false`, `razon: "aws"` and the common message in `message`. If the faces do not match, `razon` is `"no_coincide"`.

### List/history/receipt

- `GET /usuario/nombre/{id}` -> returns `success: true` and `user_names` on success. Requires `user.name.view`; `USER` can only look up their own name.
- `GET /usuario/foto/{id}` -> reference photo of an active `USER` account. `USER` can view only their own (`profile.photo.own.view`); `OPERADOR|ADMIN` can view those of active staff (`profile.photo.staff.view`).
- `GET /listado-personal` -> shows the list; `GET /listado-personal/obtener-datos` returns its data for DataTables. Both require `staff.list`. The optional per-column filters are sent as query parameters: `search_user_id`, `search_user_names`, `search_first_last_name`, `search_second_last_name`, `search_rfc`, `search_curp` and `search_email`.
- `GET /actualizarDatos` and `GET /actualizarDatos/{id}` -> show the data update screen.
- `GET /actualizarDatos/getPersonaData/{id}` -> returns `success: true`, `user_names`, `phone_number`, `email` and `rfc` when it finds the person. Null values in those four fields are returned as empty strings.
- `GET /mis-verificaciones` and `GET /mis-verificaciones/obtener-datos` -> own history and data for `USER`.
- `GET /mis-verificaciones/{id}` and `GET /mis-verificaciones/{id}/obtener-datos` -> history of the selected person and data for `OPERADOR|ADMIN`.
- The general search of both histories covers the period, the displayed status (`significado_exito`), the date as `dd/mm/yyyy hh:mm:ss`, the failure number and the stored reason. It does not cover the internal `exito` codes or the text the screen adds to the reason, such as `Presencial:`.
- `GET /mis-verificaciones/verificacion/foto/{id}` -> archived photo of a successful accreditation; `{id}` identifies the accreditation. Requires `history.own.view` for the owner or `history.staff.view` for `OPERADOR|ADMIN`.
- `GET /verificacion/comprobante/{id}` -> PDF of a successful accreditation. The owner requires `receipt.own.view`. `OPERADOR|ADMIN` require `receipt.staff.view` and must match the `operario_id` of an in-person verification (`P`), registration (`R`) or photo change (`C`).

The JSON configuration of the history view uses the key `historicoIntentosConfig.usuarioId`.

### Remote registration

- `POST /admin/generar-enlace/{id}` -> `ADMIN` only
- `GET /registro-remoto/{token}`
- `GET /registro-remoto/captura/{token}`
- `POST /registro-remoto/procesar-foto` -> the client sends `token` and the image as a file in `foto` or as Base64 in `imagen`. The CSRF token is sent separately in `X-CSRF-TOKEN`. A local rejection returns `success: false` and `message` without consuming attempts. If facial validation fails, it also returns `razon` and `intentosRestantes`; `razon: "aws"` identifies a service failure without exempting it from the attempt limit.

### Admin approvals

- `GET /admin/aprobaciones`
- `GET /admin/aprobaciones/obtener-datos`
- `GET /admin/aprobaciones/ver-foto/{id}` -> only the administrator who generated the request can view its photo: the pending one if it is under review or the current profile photo if it was approved. It does not serve photos of rejected requests.
- `POST /admin/aprobaciones/aprobar/{id}` -> on an AWS exception caught during approval, returns `success: false` and the common message in `message`.
- `POST /admin/aprobaciones/rechazar/{id}`

### Periods

- `GET /admin/periodos` -> `ADMIN` only
- `POST /admin/periodos/abrir` -> `ADMIN` only

### Attempt limits

Both routes require a valid session and the `admin.attendance_limits.manage` permission, exclusive to `ADMIN`.

- `GET /admin/limites-intentos` shows the current global configuration.
- `POST /admin/limites-intentos` receives the form fields `max_intentos_remotos`, `max_intentos_locales`, `confirmacion_password` and the CSRF token. Over AJAX (`X-Requested-With: XMLHttpRequest`), it returns HTTP `200` with `success: true` if it saved, or `success: false`, `code` and `message` if the controller rejects the operation. The business codes are `invalid_limits`, `password_required`, `invalid_credentials`, `confirmation_throttled` and `save_failed`. The filters keep HTTP `401/403` as described in section 7. An HTML request that reaches the controller returns HTTP `303` to the same screen with the result in the session.

### Typical API responses

Operations with business JSON usually return `success` and `message`; additional fields depend on the endpoint. For example, the photo registration/change POSTs also return `csrf_token`. A CSRF filter rejection is different: it occurs before the controller and, for AJAX, returns HTTP `403` with `code: "csrf_invalid"` (section 7).

Business error example:

```json
{
  "success": false,
  "message": "Faltan datos: imagen o user_id.",
  "csrf_token": "..."
}
```

DataTables: `EntradaDataTables` validates the parameters consumed by the staff list, the history and the approvals. It accepts pages of 1 to 100 rows, offsets from 0 to 100,000, the sort columns allowed by each table and the direction `asc` or `desc`. The general search accepts up to 254 UTF-8 characters; each endpoint validates its specific filters. Invalid input keeps HTTP `200` and the DataTables structure, with a valid `draw` (or `0` if it is invalid), zero counts, empty `data` and an `error` key.

```json
{ "draw": 1, "recordsTotal": 0, "recordsFiltered": 0, "data": [] }
```

---

## 9. Current Development Status

### Functional coverage

- Functional scope: the identity flows in sections 1 and 6, staff list, period management and attempt limit configuration. There is no attendance module.
- The list, name lookup and photo management use the routes in section 8, without legacy aliases.
- The names of new archived photos, pending photos and PDFs are random. The internal profile name keeps the person's ID, and the pending directory is identified by the token ID.

### Validation and pending work

- The PHP and JavaScript files in the field change described in section 8 passed the syntax checks (`php -l` and `node --check`). The E2E tests described below cover the staff search and the submission of photo and verification fields with synthetic data; they do not prove the specific data and name lookups.
- The check of the migration to `users` in `remote-check-web` confirmed the column names, the same row count before and after, the two virtual expressions with their indexes and the three incoming foreign keys. `php -l` passed on the modified files. That check predates the table and column renames in sections 2 and 5. The E2E suite described below creates a database with the current names, but does not verify their application in `remote-check-web`: still pending there is the browser check of login for the three roles, list and search, data lookup, history, approvals and the affected photo and remote registration views. The rollback was not run.
- The CodeIgniter route table confirms that the list, name and photo routes are registered with their permissions. The user reported having verified the new routes. These checks do not prove an end-to-end validation of the biometric flow or a deployment.
- The startup smoke tests in Edge, with a synthetic camera and local test responses, confirmed that the four screens that use `face-api.js` reach the face search, load the detection and landmark models and do not request the recognition model. Facial comparison, photo submission, database writes and AWS calls were not checked.
- In-person verification and the shared header were checked in Chromium with a simulated camera and synthetic images, in portrait and landscape mobile, tablet and desktop windows. They were not tested on a physical phone or with real faces, so the alignment of the two halves of the portrait remains unvalidated.
- `tests/feature/CsrfProtectionTest.php` checks that missing, invalid or other-session tokens are rejected, that the valid token is accepted by form or header, that the public submission and the global logout also require validation, and that both logouts and Rekognition maintenance are POST-only. The acceptance tests use a test route; they do not validate end-to-end browser flows.
- `tests/feature/AuthenticatedSessionTest.php` uses a test clock and SQLite to check the per-role limits, renewal, passive queries, the rejection of sessions without a record and the scope of revocation.
- Applying and rolling back migration `000008` was verified in a temporary MariaDB. In XAMPP, only `000008` was applied to `remote-check-web`, and the table, its foreign key and its entry in the migration history were checked. The user confirmed a successful login in Brave after it was applied; the role matrix was not verified there and no staging tests were run.
- The 48 test accounts in the local database `remote-check-web` were migrated without changing the schema. The subsequent check confirmed 48 distinct Argon2id hashes, compatible with the existing test passwords, and no pending accounts.
- `tests/database/UsuarioCredencialesTest.php` passed with in-memory SQLite. It checks the acceptance of Argon2id and the rejection of incorrect credentials, plain text, other algorithms, inactive accounts and ambiguous active emails. It does not query the migrated local database.
- `tests/feature/LimitesIntentosTest.php` passed on in-memory SQLite: it checks saving with the active account's credential, rejection without persisted changes, attempt control, the filters and the dialog's JSON contract. In Chromium, with simulated responses, waiting with the dialog open, the error below the password, the retry and reduced motion were verified on desktop and mobile.
- `tests/unit/ValidacionEntradaTest.php`, `tests/unit/EntradaDataTablesTest.php` and `tests/feature/ValidacionEntradasTest.php` cover field formats, types and limits, valid cases, the rejection contracts and the precedence of the photo upload error. The integration checks use in-memory SQLite; they do not replace the MariaDB check of the E2E flows.
- `tests/feature/ReferenciaFacialTest.php`, `tests/feature/RekognitionComandosTest.php` and `tests/unit/ValidacionRostroTest.php` passed with in-memory SQLite and simulated AWS. They cover delete, archive, profile photo and database failures while saving a reference, overlapping requests, both maintenance commands and the choice of the largest face. The commands have not been run with `--ejecutar` against MariaDB or real AWS.
- The 28 Playwright tests in `tests/e2e/` passed with Chromium, the dedicated E2E account in local MariaDB, disposable databases, synthetic accounts with Argon2id, and real storage and PDFs. In the facial scenarios AWS is simulated and the capture or the detector is replaced; the physical camera, framing, real AWS, Apache and staging were not validated:
  - **Session:** form, login, destination, access to **Mi cuenta** by role and local logout for `USER`, `OPERADOR` and `ADMIN`. A credential rejection does not navigate or move the card or the button, with or without reduced motion. With two `ADMIN` sessions, the notice and the global logout are checked; the logout denies subsequent access without affecting another account.
  - **Link-based registration:** submission, approval and rejection, the owner's receipt, control of which administrator can approve, and blocking of resubmission during the review without duplicating the request or replacing the pending photo. With a simulated camera, a failed model load does not request the camera, a denied permission shows its message, and both can be retried without reloading the page.
  - **Verification:** in-person flow, flows with and without the liveness check, and viewing receipts. With a simulated camera, detector and server responses, the in-person screen is checked from a missing reference photo and a denied camera permission to the five conditions, a mismatch, a failed attempt query, a match and the exhausted limit, without dialogs. In self-service with the liveness check, insufficient confidence and mismatches are checked, as well as the blocking of the sixth attempt both on screen and on the server after five failed comparisons.
  - **Reference photo:** registration, change and history; if the person completes verification after a new photo is validated, saving it is rejected and the original photo is kept without recording a change. With a simulated camera, detector and server responses, the capture screen is checked from the five conditions, including one that stops being met, to the saved photo.
  - **Upload validation and AWS failures:** invalid Base64 in in-person registration is rejected even if `token_validacion` is missing. The local test rejections do not consume attempts; simulated detection, comparison and indexing errors are counted according to the flow. In-person registration failures remain in the history without affecting the 1:1 quotas; the indexing error generates a single call to the simulator. `tests/unit/CargaImagenTest.php` and `tests/database/FallosEspecialesTest.php` cover upload limits and quota separation, including the link-based registration quota.
  - **EXIF removal:** PHPUnit uses synthetic images to check JPEG cleaning and orientation, PNG cleaning and transparency, and the fallback to the original with damaged EXIF. Playwright verifies with simulated Rekognition that the PNG reaches the service without EXIF and is stored clean, that a file with the same pixels and different EXIF does not reuse the prevalidation token, and that link-based registration keeps the original JPEG when cleaning fails.
  - **Periods:** opening and expiration of the previous link, blocking of opening while a review is pending, and return to pending status of a person already verified, who can verify again and view both receipts.
  - **Attempt limits:** only `ADMIN` can save the global limits, and the server requires both values to be valid.
- To repeat the suite, use local MariaDB on `127.0.0.1` with an account dedicated to E2E, not `root`. The runner `tests/e2e/support/run-login.php` does not use `.env` or the application database: it creates and deletes a disposable `remote_check_e2e_*` database per run and generates synthetic accounts and files on the minimal schemas in `tests/e2e/support/`. The connection account remains available for future runs.
  - In this local installation, `remote_check_e2e_runner`@`127.0.0.1` was provisioned for port `3308`. Its direct permissions (`CREATE`, `DROP`, `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `REFERENCES`) are limited to the pattern `remote\_check\_e2e\_%`. The instance also grants access to `test.*` through the `PUBLIC` role; the runner does not use that database. The connection from PHP and the effective permissions were verified. The E2E tests described above were run with this account.
  - In Git Bash, set the variables in the terminal from which the tests will be run. If they are run from another process, start it after exporting them from that same terminal. When running `read`, wait for the prompt and enter the password before continuing with the next command. Do not store it in `.env`, in scripts or in the command history. For another installation, use its local account and port (the runner's default port is `3306`).

  ```bash
  export E2E_DB_USER=remote_check_e2e_runner E2E_DB_PORT=3308
  IFS= read -r -s -p 'MariaDB password for E2E: ' E2E_DB_PASSWORD
  echo
  export E2E_DB_PASSWORD
  ```

  Run each period scenario, the attempt limits scenario and the history scenario separately:

  ```sh
  php tests/e2e/support/run-login.php --registro-remoto --presencial --liveness --sin-liveness --foto-usuario
  php tests/e2e/support/run-login.php --periodos
  php tests/e2e/support/run-login.php --periodo-bloqueado
  php tests/e2e/support/run-login.php --periodo-reinicio
  php tests/e2e/support/run-login.php --limites-intentos
  php tests/e2e/support/run-login.php --historial
  ```

  Without options, `php tests/e2e/support/run-login.php` runs only the session suite.

- **Headers and CSP:** `tests/feature/SecurityHeadersTest.php` covers the default mode, error headers and capture permissions. The suite `tests/e2e/csp-enforcement.spec.js` checks the nine routes, their flows and the exclusions with responses from the test server without rewriting headers. Chromium checks that unauthorized scripts and styles are blocked with the flag on and only reported when it is off, with the same directives. Run each mode separately:

  ```sh
  php tests/e2e/support/run-login.php --csp-enforcement
  php tests/e2e/support/run-login.php --csp-report-only
  ```

  On local Apache (`https://remote-check`), it was checked that `/login` sent a single CSP header, that turning the flag off returned it to report-only with the same directives, and that the `/mi-cuenta` redirect without a session and `/liveness-app/index.html` stayed report-only. The local configuration was restored. There is no deployment validation.

- **Liveness detector CSP:** the smoke test of the compiled detector served by Apache reached `LIVENESS_READY` with synthetic inputs, without traffic to AWS. Chromium reported `wasm-eval` in `script-src` when trying to compile WebAssembly. The effect of blocking it was not checked, nor were the full flow and the retry with a physical camera and real AWS on desktop and mobile; the detector remains report-only.
- `.github/workflows/ci.yml` runs GitHub Actions on every `pull_request`, on `push` to `main` and manually, with PHP 8.5 on Ubuntu. A weekly run repeats only the dependency audit. There are two jobs:
  - **`Checks`:** groups three short checks, because GitHub bills each job by the full minute. The failure of one does not prevent the others from running.
    - **Dependency audit:** `composer audit` and `npm audit` fail on any advisory, regardless of severity.
    - **Comment control:** prevents new comments relative to `.comment-baseline.json`, also in YAML files.
    - **PHPUnit:** `composer test -- --no-coverage`.
  - **`Playwright E2E`:** the seven scenarios described above, one after another, against a disposable MariaDB 12.3.4 container and with simulated AWS. Unlike the local environment, it uses that container's `root` account. If a test fails, it keeps the traces, which contain only synthetic data, for seven days.

  Both jobs passed on GitHub in PR #7. An earlier run of that PR showed that when the Composer audit fails, `Checks` fails but its other checks still run. The weekly run has not been checked. This does not prove Apache, real AWS, the physical camera or staging. Dependencies and GitHub actions, pinned to a SHA, are updated by hand.

- `tests/feature/ArchivosPrivadosTest.php` passed locally with synthetic files and simulated data. It covers access by role and ownership, inactive profiles, missing files and rejected types, path validation, headers and PDF generation from a private archived photo. It does not exercise the end-to-end biometric flows, AWS, the deployed database or the Apache rules.
- In local XAMPP there are no legacy files to move: `public/uploads/` is empty, active people with a registered face reference have their photo in `writable/uploads/` and there are no pending requests in `remote-check-web`. The test with synthetic markers, run before the `localhost` alias was removed, verified that Apache did not serve them directly. Its scope and the release requirements are detailed in finding 3 of [Security.MD](Security.MD).
- There is no fallback read, and historical photos or issued PDFs do not need to be moved. Historical records can be kept, but their files can only be viewed if they are in private storage.
- Liveness session control was verified with `tests/feature/VerificacionLivenessTest.php` and simulated AWS. The detector build passed with Node.js 26; the local checks in Chromium used synthetic credentials to verify the exchange without URL parameters, the rejection of invalid messages and the retry when the detector does not respond. The build with Node.js 22 and the staging test with a real camera and effective IAM permissions are still pending.
- In the target environment, the validation of period opening and the review of the size of `asistencias_history.foto_nombre` are still pending.

---

## 10. Conventions and Restrictions

### Code conventions

- **Responses:** use `$this->response->setJSON()` without a `setStatusCode()` other than 200 for business errors. The file delivery routes keep the binary response and can return `404` when the resource is not available to the requester.
- Keep changes minimal and localized.
- In Spanish UI text, use «Personal» for the group and «trabajador» or direct wording when addressing someone. For the existing behavior, use «verificación facial», not «registro de asistencia».
- Use existing models/libraries before duplicating logic.
- Validate syntax with `php -l` after PHP changes.
- Prefer `RutasArchivos` for filesystem paths.
- Prefer `GeneradorPDF` for the names of PDFs/associated photos.
- Prefer `RekognitionFactory` for AWS.
- Prefer `ValidacionRostro::detectarYValidar()` for face detection.
- Use `ReferenciaFacial::guardar()` to save a reference photo.
- Use `ConfAcreditacionesModel::obtenerPeriodoActivo()` for the active period.
- Use `UsuarioModel::estaVerificadoEnPeriodo()` for the verified condition.

### Architectural decisions

- Do not use multiple active periods.
- `face_id` is kept when a new period is opened.
- Opening a period resets the verification status without deleting the reference photos.
- Pending approvals block period opening.
- Old unapproved tokens must expire when a period is opened.
- The user does not type the new period; the system calculates it.

### Restrictions

- Do not introduce new dependencies unnecessarily.
- Preserve current routes, permissions and integration keys unless there is an explicit contract change.
- Do not change the DB structure without explicit/manual SQL or confirmation.
- Do not assume nonexistent FKs.

---

## 11. Technical Risks

### Security

- Login requires Argon2id. Before release, the creation and reset of real accounts must be defined, shared test credentials excluded and authentication attempts limited.
- Keep the centralized permission map up to date to avoid new unprotected routes.
- Do not version AWS secrets. For liveness, verify in staging the effective identity the SDK uses for STS and the permissions of the configured role (see [Security.MD](Security.MD)).

### Data integrity

- Relationships controlled only by the application, such as user references in tokens and approvals, can allow orphan records.
- Verify the width of `asistencias_history.foto_nombre` in the target database to avoid truncating names or paths.

### Concurrency

- Opening a period uses a transaction and locks, but it should be tested on real MySQL/MariaDB.
- Concurrent approval vs. period opening: opening blocks if there are pending requests; the approval backend also validates the status.

### Scalability

- The mass reset of the verification status in `users` can be costly if there are many records.
- Filesystem operations are not transactional with the DB.
- A face that AWS does not delete stays in the collection until `rekognition:limpiar-rostros --ejecutar` is run. Nothing schedules that command.
- Synchronous AWS calls can slow down requests.

### Code smells/debt

- Many controllers still have heavy business logic.
- Some manual validations remain in controllers only for business/ownership rules; avoid reintroducing duplicate auth/role validations.
- A service layer is missing for complex processes (approval, successful accreditation, period opening).
- The protected views that load `public/js/httpGlobalHandlers.js` handle HTTP `401/403` responses from `fetch`, jQuery and DataTables. On `401` they show “Sesión expirada” and redirect to `/login`. The `fetch` wrapper and the jQuery handler distinguish the `403` caused by `csrf_invalid` and ask the user to reload instead of showing “No tiene permiso”. Login and public remote registration handle that rejection separately. **Límites de intentos** shows the filter's message inside the dialog, without a redirect or automatic retry.

---

## 12. Final Compact Context

**Checador remoto** verifies identity and manages reference photos for active staff; it does not record attendance. It runs on CodeIgniter, AWS Rekognition, MySQL/MariaDB and Dompdf. The roles `USER`, `OPERADOR` and `ADMIN` operate with sessions and per-route permissions (section 7).

To locate an operation, see the routes in section 8 and the controllers in section 3. Sections 5 and 8 document the current keys of the schema and the JSON contracts.

Verification is organized around the active period in `cfg_asistencias.periodo_activo`. Section 6 describes the photo and remote registration flows, the approval decisions, the period opening rules and the attempt limit configuration. Sections 9 and 11 gather the pending validations and the active risks.
