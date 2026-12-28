# 0005. Minimum brightness by capture type

- **Date recorded:** 2026-12-27
- **Status:** in effect in the code
- **Code:** `app/Libraries/ValidacionRostro.php`; used by `FotoUsuarioController`, `RegistroRemotoController` and `RekognitionController`

## Context

The registration photo becomes the reference for later verifications. A verification capture is not used as a reference: it is only compared with the registered photo.

## Decision

- **Registration, photo change and link-based registration: 80% minimum brightness.** The requirement is higher to ensure the best quality in reference photos.
- **In-person and remote verification: 60% minimum brightness.** The capture only needs to be good enough to compare with the reference.

Brightness is the `Quality.Brightness` value returned by AWS Rekognition.

## Consequences

- `ValidacionRostro` defaults to 80; a verification must pass 60 explicitly.
- Any new flow that produces a reference photo must require 80.
- A capture accepted for a verification may not be suitable as a reference photo.
