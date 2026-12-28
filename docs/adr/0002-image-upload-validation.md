# 0002. Image upload validation

- **Date recorded:** 2026-12-27
- **Status:** in effect in the code
- **Code:** `app/Libraries/CargaImagen.php`, `app/Controllers/RegistroRemotoController.php`

## Context

Photos arrive as a file or as Base64 and are validated before being sent to Rekognition or stored. The application also tries to remove their EXIF data, which can include the location.

## Decision

1. **`multipart/form-data` requires a declared length.** PHP has already processed the body, so CodeIgniter cannot measure it. Requests without `Content-Length` are rejected. For other formats, the actual body is measured.
2. **Canonical Base64.** The decoded result is encoded again and compared with the input, so that whitespace, discarded characters and ambiguous padding are not accepted.
3. **Full decoding without warnings.** A valid header does not guarantee that the whole image can be decoded. Files that GD decodes with warnings, such as a truncated JPEG, are also rejected.
4. **Cleaning is best effort.** If re-encoding fails, the original is used: it has already passed every input validation.
5. **Only the orientation is read from EXIF.** `Orientation` is looked up in IFD0 so it can be applied to the pixels before re-encoding. No other metadata or thumbnails are read. The search stops at the start of the compressed data (`0xDA`) or the end of the image (`0xD9`); if there was no EXIF before that point, normal orientation is assumed.
6. **Link-based registration accepts `imagen` (Base64) or `foto` (file).** If `imagen` is present and not empty, it takes precedence. If it is invalid, the request is rejected without trying `foto`.
7. **The 5 MiB limit is checked before and after decoding.** The first check avoids decoding oversized input. Because Base64 rounds up to groups of three bytes, a string of the maximum length can hold one byte more than the limit, so the decoded bytes are checked as well.

## Consequences

- A multipart upload without `Content-Length` is rejected even if the image is valid.
- Some images that a tolerant viewer can display may be rejected.
- If cleaning fails, the original EXIF data can reach Rekognition and be stored. The failure is not logged.
- If the EXIF data cannot be interpreted, the image is not re-encoded and the original is kept.
- A link-based registration client that sends both fields gets an error if `imagen` is invalid, even if `foto` is valid.
