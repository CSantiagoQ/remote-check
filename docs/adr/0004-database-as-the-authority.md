# 0004. The database as the authority

- **Date recorded:** 2026-12-27
- **Status:** in effect in the code
- **Code:** `app/Models/TokenRegistroModel.php`, `app/Models/ConfAcreditacionesModel.php`, `app/Models/AuthSessionModel.php`, `app/Models/UsuarioModel.php`, `app/Libraries/ValidacionEntrada.php`, `app/Controllers/RekognitionController.php`

## Context

The active period, a person's verification status, link validity and sessions must resolve the same way in every request, even with concurrent operations or when the PHP and MariaDB clocks differ.

## Decision

1. **A single source for the active period:** `cfg_asistencias.periodo_activo`. The `activo` column in `asistencias_periodos_history` is auxiliary.
2. **Links expire by the database clock.** `TokenRegistroModel` sets the expiration with `DATE_ADD(NOW(), INTERVAL 24 HOUR)` and compares it with `NOW()`.
3. **MariaDB manages `created_at` and `updated_at` in `tokens_registro`.** The model keeps `$useTimestamps = false`.
4. **Renewing a session does not recreate it.** `AuthSessionModel::validar()` only extends a record that is still valid, using an `UPDATE`. If another request revoked it, it is not created again.
5. **Dates stay within the `DATETIME` range.** MariaDB supports years 1000 to 9999, so `ValidacionEntrada::fecha()` rejects earlier years.
6. **`users` determines whether a person is verified in the period.** `UsuarioModel::estaVerificadoEnPeriodo()` checks `verified` and `verified_period`. `asistencias_history` keeps the attempts and is not used for that decision.

## Consequences

- The active period is obtained with `ConfAcreditacionesModel::obtenerPeriodoActivo()`, not from the period history.
- Link expiration must not be calculated or compared using PHP time.
- The schema in each environment must define the automatic values of the audit columns.
- Session validity is an exception to the database clock: it uses the clock passed to `AuthenticatedSession`.
- Recording a successful verification in `asistencias_history` is not enough: `users` must be updated as well.
