# 0002. Validación de cargas de imagen

- **Fecha de registro:** 2026-12-27
- **Estado:** vigente en el código
- **Código:** `app/Libraries/CargaImagen.php`

## Contexto

Las fotos llegan como archivo o como Base64 y se validan antes de enviarlas a Rekognition o guardarlas. También se intenta eliminar su EXIF, que puede incluir la ubicación.

## Decisión

1. **`multipart/form-data` exige una longitud declarada.** PHP ya procesó el cuerpo y CodeIgniter no dispone de él para medirlo. Sin `Content-Length` se rechaza la solicitud. En los demás formatos se mide el cuerpo real.
2. **Base64 canónico.** Se vuelve a codificar el resultado y se compara con la entrada, para no admitir espacios, caracteres descartados ni relleno ambiguo.
3. **Decodificación completa y sin advertencias.** Una cabecera válida no garantiza que la imagen entera se pueda decodificar. Se rechazan también los archivos que GD decodifica con advertencias, por ejemplo un JPEG truncado.
4. **La limpieza es de mejor esfuerzo.** Si la recodificación falla, se usa el original: ya pasó todas las validaciones de entrada.
5. **Del EXIF sólo se lee la orientación.** Se busca `Orientation` en el IFD0 para aplicarla a los píxeles antes de recodificar. No se leen otros metadatos ni miniaturas.

## Consecuencias

- Una carga multipart sin `Content-Length` se rechaza aunque la imagen sea válida.
- Se pueden rechazar imágenes que un visor tolerante sí muestra.
- Si falla la limpieza, el EXIF original puede llegar a Rekognition y quedar guardado. El fallo no se registra en el log.
- Si el EXIF no se puede interpretar, la imagen no se recodifica y se conserva el original.
