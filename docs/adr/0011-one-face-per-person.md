# 0011. One face per person in Rekognition

- **Date recorded:** 2026-12-28
- **Status:** in effect in the code
- **Code:** `app/Libraries/ReferenciaFacial.php`, `app/Libraries/ValidacionRostro.php`, `app/Commands/IndexarFotos.php`, `app/Commands/LimpiarRostros.php`; used by `FotoUsuarioController`, `Admin/AprobacionesController` and `RekognitionController`

## Context

The Rekognition collection stores biometric data. A face that no `users.face_id` records is data the application no longer controls. AWS, the file system and MariaDB cannot share a transaction, so any step can fail after the previous ones have taken effect.

An administrative route used to index a folder of photos, but it did not store the resulting `face_id`, so every face it created was a leftover.

## Decision

### Saving a reference

1. **`users.face_id` decides which faces belong in the collection.** The copies in `asistencias_history` and in the PDFs are historical.
2. **Registration, photo change, link approval and bulk indexing share `ReferenciaFacial::guardar()`.** The order is: index, archive the photo, generate the PDF, write the database and replace the profile photo inside one transaction, commit, and only then delete the previous face.
3. **A failure before the commit removes the new face and files.** The previous photo, face and status remain, so the operation can be retried.
4. **`users` is updated only if `face_id` has not changed since it was read and the person is still unverified in the period.** Of two overlapping requests, the second one fails and removes its own face.
5. **A face is not deleted while any `users.face_id` uses it.** AWS may not create a new face when the same image is indexed again with the same external ID.
6. **A face that cannot be deleted is logged, not queued.** The cleanup command finds it by comparing the collection with `users`, so no table of pending deletions is needed. `UnsuccessfulFaceDeletions` counts as a failure, except for `FACE_NOT_FOUND`.

### Photos with several faces

7. **A reference photo must contain exactly one face.** `ValidacionRostro` rejects the others by default, and `IndexFaces` uses `MaxFaces: 1` as a safeguard.
8. **A 1:1 verification uses only the closest face, taken as the one with the largest bounding box.** `CompareFaces` has no parameter for this: it compares up to 100 faces. It is called with a threshold of 0 and the application requires 90% similarity from the largest face. A match with someone in the background does not count.

### Maintenance commands

Both commands only report unless `--ejecutar` is added.

9. **`php spark rekognition:indexar-fotos` replaces the `rekognition/indexar` route.** It reads `writable/uploads/fotos/noCargadas/{user_id}.png`, `.jpg` or `.jpeg` and performs a bulk in-person registration: it stores the reference, records `R` (or `C` if the person already had a face) and marks the person as verified in the active period. The original is deleted only after everything is saved.
10. **`php spark rekognition:limpiar-rostros` deletes the faces that no `users.face_id` records.** After confirmation it waits 120 seconds and reads `users` again, so that a registration in progress is not treated as a leftover. It stops if none of the registered faces is in the collection, because the database and the collection probably belong to different environments.

## Consequences

- Any new flow that stores a reference must use `ReferenciaFacial::guardar()`.
- A poster or a bystander in the background also causes a registration photo to be rejected. In link registration, that uses up an attempt.
- Nobody compares the photos in `noCargadas/` with the person. Whoever fills the folder vouches for each identity, and the person cannot verify themselves again in that period.
- Bulk indexing does not record an operator, so only the person can open the receipt. Photos it rejects do not record failed attempts.
- The profile photo is always named `{user_id}.png`, even if its content is JPEG.
- The collection must not be shared between environments: the cleanup would delete the other environment's faces if at least one face matched.
- If the process stops between indexing and the end of the save, the new face remains until the cleanup command is run.
