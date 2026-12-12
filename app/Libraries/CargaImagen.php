<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use Config\CargasImagen;

final class CargaImagen
{
    public const MENSAJE_TAMANO_SOLICITUD = 'La solicitud excede 7 MiB o no se pudo comprobar su tamaño.';

    private const PREFIJO_PNG = 'data:image/png;base64,';

    public static function solicitudTieneTamanoAdmitido(IncomingRequest $request): bool
    {
        $longitud = $request->getHeaderLine('Content-Length');
        if ($longitud === '') {
            $longitud = (string) $request->getServer('CONTENT_LENGTH');
        }
        if ($longitud !== '' && (!ctype_digit($longitud) || (int) $longitud > CargasImagen::MAX_BYTES_SOLICITUD)) {
            return false;
        }

        // PHP ya procesó el multipart: CI no dispone del cuerpo para medirlo.
        $tipo = strtolower($request->getHeaderLine('Content-Type'));
        if (str_starts_with($tipo, 'multipart/form-data')) {
            return $longitud !== '';
        }

        return strlen((string) $request->getBody()) <= CargasImagen::MAX_BYTES_SOLICITUD;
    }

    /** @return array{success: bool, imagen_bytes?: string, message?: string} */
    public static function desdeBase64(#[\SensitiveParameter] mixed $entrada, bool $requiereDataUrlPng = false): array
    {
        if (!is_string($entrada) || ($requiereDataUrlPng && !str_starts_with($entrada, self::PREFIJO_PNG))) {
            return self::error('Formato de imagen no válido.');
        }

        $inicio = $requiereDataUrlPng ? strlen(self::PREFIJO_PNG) : 0;
        $longitud = strlen($entrada) - $inicio;
        $maxBase64 = 4 * intdiv(CargasImagen::MAX_BYTES_IMAGEN + 2, 3);
        if ($longitud > $maxBase64) {
            return self::error('La imagen excede 5 MiB.');
        }
        if ($longitud === 0 || $longitud % 4 !== 0) {
            return self::error('La imagen no contiene Base64 válido.');
        }

        $base64 = $inicio === 0 ? $entrada : substr($entrada, $inicio);
        $bytes = base64_decode($base64, true);
        // Exigir Base64 canónico: sin espacios, caracteres descartados ni relleno ambiguo.
        if ($bytes === false || base64_encode($bytes) !== $base64) {
            return self::error('La imagen no contiene Base64 válido.');
        }

        return self::validarContenido($bytes, $requiereDataUrlPng);
    }

    /** @return array{success: bool, imagen_bytes?: string, message?: string} */
    public static function desdeArchivo(?UploadedFile $archivo): array
    {
        if (!$archivo || !$archivo->isValid()) {
            return self::error('Archivo de imagen no válido o no recibido.');
        }

        $tamano = $archivo->getSize();
        if ($tamano > CargasImagen::MAX_BYTES_IMAGEN) {
            return self::error('La imagen excede 5 MiB.');
        }
        if ($tamano < 1) {
            return self::error('El archivo de imagen está vacío.');
        }

        $bytes = @file_get_contents($archivo->getTempName(), false, null, 0, CargasImagen::MAX_BYTES_IMAGEN + 1);
        if ($bytes === false) {
            return self::error('No se pudo leer el archivo de imagen.');
        }

        return self::validarContenido($bytes, false);
    }

    private static function validarContenido(#[\SensitiveParameter] string $bytes, bool $soloPng): array
    {
        if (strlen($bytes) > CargasImagen::MAX_BYTES_IMAGEN) {
            return self::error('La imagen excede 5 MiB.');
        }

        $info = @getimagesizefromstring($bytes);
        $formatos = $soloPng ? [IMAGETYPE_PNG] : [IMAGETYPE_PNG, IMAGETYPE_JPEG];
        if ($info === false || !in_array($info[2], $formatos, true)) {
            return self::error($soloPng ? 'Formato de imagen no permitido. Use PNG.' : 'Formato de imagen no permitido. Use JPEG o PNG.');
        }

        [$ancho, $alto] = $info;
        if ($ancho < CargasImagen::MIN_DIMENSION || $alto < CargasImagen::MIN_DIMENSION
            || $ancho > CargasImagen::MAX_DIMENSION || $alto > CargasImagen::MAX_DIMENSION
            || $ancho * $alto > CargasImagen::MAX_PIXELES
            || max($ancho, $alto) > CargasImagen::MAX_PROPORCION * min($ancho, $alto)
        ) {
            return self::error('La imagen no cumple los límites de dimensiones, píxeles o proporción.');
        }

        // Una cabecera válida no garantiza que la imagen completa se pueda decodificar.
        // Rechazar también los archivos que GD decodifique con advertencias (p. ej., JPEG truncado).
        $advertencia = false;
        set_error_handler(static function () use (&$advertencia): bool {
            $advertencia = true;
            return true;
        }, E_WARNING | E_NOTICE);
        try {
            $imagen = imagecreatefromstring($bytes);
        } finally {
            restore_error_handler();
        }
        if ($imagen === false || $advertencia) {
            return self::error('La imagen no se pudo decodificar correctamente.');
        }

        return ['success' => true, 'imagen_bytes' => $bytes];
    }

    private static function error(string $mensaje): array
    {
        return ['success' => false, 'message' => $mensaje];
    }
}
