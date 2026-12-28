# 0004. La base de datos como autoridad

- **Fecha de registro:** 2026-12-27
- **Estado:** vigente en el código
- **Código:** `app/Models/TokenRegistroModel.php`, `app/Models/ConfAcreditacionesModel.php`, `app/Models/AuthSessionModel.php`, `app/Libraries/ValidacionEntrada.php`

## Contexto

El periodo activo, la vigencia de los enlaces y las sesiones deben resolverse igual en todas las peticiones, aunque haya operaciones simultáneas o difieran los relojes de PHP y MariaDB.

## Decisión

1. **Una sola fuente para el periodo activo:** `cfg_asistencias.periodo_activo`. La columna `activo` de `asistencias_periodos_history` es auxiliar.
2. **Los enlaces vencen según el reloj de la base.** `TokenRegistroModel` asigna la expiración con `DATE_ADD(NOW(), INTERVAL 24 HOUR)` y la compara con `NOW()`.
3. **MariaDB gestiona `created_at` y `updated_at` en `tokens_registro`.** El modelo mantiene `$useTimestamps = false`.
4. **Renovar una sesión no la recrea.** `AuthSessionModel::validar()` sólo extiende un registro aún vigente con un `UPDATE`. Si otra petición lo revocó, no lo vuelve a crear.
5. **Las fechas respetan el intervalo de `DATETIME`.** MariaDB admite años del 1000 al 9999, por lo que `ValidacionEntrada::fecha()` rechaza los anteriores a 1000.

## Consecuencias

- El periodo activo se obtiene con `ConfAcreditacionesModel::obtenerPeriodoActivo()`, no desde el historial de periodos.
- No se debe calcular ni comparar la expiración de los enlaces con la hora de PHP.
- El esquema de cada entorno debe definir los valores automáticos de las columnas de auditoría.
- La vigencia de las sesiones es una excepción al reloj de la base: usa el reloj que recibe `AuthenticatedSession`.
