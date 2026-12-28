# 0005. Brillo mínimo por tipo de captura

- **Fecha de registro:** 2026-12-27
- **Estado:** vigente en el código
- **Código:** `app/Libraries/ValidacionRostro.php`; lo usan `FotoUsuarioController`, `RegistroRemotoController` y `RekognitionController`

## Contexto

La foto de registro queda como referencia para las verificaciones posteriores. La captura de una verificación no se usa como referencia: sólo se compara con la foto registrada.

## Decisión

- **Registro, cambio de foto y registro por enlace: 80 % de brillo mínimo.** Se exige más para asegurar la mejor calidad en las fotos de referencia.
- **Verificación presencial y remota: 60 % de brillo mínimo.** Basta con que la captura se pueda comparar con la referencia.

El brillo es el valor `Quality.Brightness` que devuelve AWS Rekognition.

## Consecuencias

- `ValidacionRostro` usa 80 por defecto; una verificación debe pasar 60 de forma explícita.
- Todo flujo nuevo que genere una foto de referencia debe exigir 80.
- Una captura aceptada en una verificación puede no servir como foto de referencia.
