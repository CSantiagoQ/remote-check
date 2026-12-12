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

    /** @return array{success: bool, imagen_bytes?: string, imagen_hash_original?: string, message?: string} */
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

    /** @return array{success: bool, imagen_bytes?: string, imagen_hash_original?: string, message?: string} */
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

        return [
            'success' => true,
            // La limpieza es de mejor esfuerzo: el respaldo ya pasó todas las validaciones de entrada.
            'imagen_bytes' => self::recodificar($imagen, $bytes, $info[2]) ?? $bytes,
            'imagen_hash_original' => hash('sha256', $bytes),
        ];
    }

    private static function recodificar(#[\SensitiveParameter] \GdImage $imagen, #[\SensitiveParameter] string $bytes, int $formato): ?string
    {
        $salida = null;
        $advertencia = false;
        set_error_handler(static function () use (&$advertencia): bool {
            $advertencia = true;
            return true;
        }, E_WARNING | E_NOTICE);
        try {
            if ($formato === IMAGETYPE_JPEG) {
                $orientacion = self::orientacionJpeg($bytes);
                if ($orientacion === null) {
                    return null;
                }
                $volteo = match ($orientacion) {
                    2, 5, 7 => IMG_FLIP_HORIZONTAL,
                    3 => IMG_FLIP_BOTH,
                    4 => IMG_FLIP_VERTICAL,
                    default => null,
                };
                if ($volteo !== null && !imageflip($imagen, $volteo)) {
                    return null;
                }
                if ($orientacion >= 5) {
                    $imagen = imagerotate($imagen, in_array($orientacion, [5, 8], true) ? 90 : -90, 0);
                    if ($imagen === false) {
                        return null;
                    }
                }
            } elseif (!imagesavealpha($imagen, true)) {
                return null;
            }

            $salida = fopen('php://memory', 'w+b');
            if ($salida === false) {
                return null;
            }
            $jpeg = $formato === IMAGETYPE_JPEG;
            $generada = $jpeg ? imagejpeg($imagen, $salida, 90) : imagepng($imagen, $salida);
            $tamano = ftell($salida);
            if (!$generada || $advertencia || $tamano === false || $tamano < 1
                || $tamano > CargasImagen::MAX_BYTES_IMAGEN || !rewind($salida)
            ) {
                return null;
            }
            $recodificada = stream_get_contents($salida, $tamano);
            if ($advertencia || $recodificada === false || strlen($recodificada) !== $tamano
                || !str_ends_with($recodificada, $jpeg ? "\xFF\xD9" : "\x00\x00\x00\x00IEND\xAE\x42\x60\x82")
            ) {
                return null;
            }

            return $recodificada;
        } catch (\Throwable) {
            return null;
        } finally {
            if (is_resource($salida)) {
                fclose($salida);
            }
            restore_error_handler();
        }
    }

    // Solo interesa Orientation en el IFD0 de EXIF. No se leen otros metadatos ni miniaturas.
    private static function orientacionJpeg(#[\SensitiveParameter] string $bytes): ?int
    {
        $fin = strlen($bytes);
        for ($inicio = 2; $inicio < $fin;) {
            $marcador = $inicio + strspn($bytes, "\xFF", $inicio);
            if ($marcador === $inicio || $marcador >= $fin) {
                return null;
            }
            $tipo = ord($bytes[$marcador]);
            if ($tipo === 0xDA || $tipo === 0xD9) { // Inicio de datos comprimidos o fin de imagen.
                return 1;
            }
            if ($marcador + 2 >= $fin) {
                return null;
            }
            $longitud = unpack('n', $bytes, $marcador + 1)[1];
            $inicio = $marcador + 1 + $longitud;
            if ($longitud < 2 || $inicio > $fin) {
                return null;
            }
            if ($tipo === 0xE1 && $longitud >= 8 && substr($bytes, $marcador + 3, 6) === "Exif\0\0") {
                return self::orientacionTiff(substr($bytes, $marcador + 9, $longitud - 8));
            }
        }

        return null;
    }

    private static function orientacionTiff(#[\SensitiveParameter] string $tiff): ?int
    {
        $fin = strlen($tiff);
        $orden = match (substr($tiff, 0, 4)) {
            "II\x2A\x00" => ['v', 'V'],
            "MM\x00\x2A" => ['n', 'N'],
            default => null,
        };
        if ($orden === null || $fin < 8) {
            return null;
        }
        [$u16, $u32] = $orden;
        $ifd = unpack($u32, $tiff, 4)[1];
        if ($ifd < 8 || $ifd > $fin - 2) {
            return null;
        }
        $entradas = unpack($u16, $tiff, $ifd)[1];
        if ($entradas > intdiv($fin - $ifd - 2, 12)) {
            return null;
        }
        for ($i = 0, $pos = $ifd + 2; $i < $entradas; $i++, $pos += 12) {
            $entrada = unpack("{$u16}etiqueta/{$u16}tipo/{$u32}cantidad/{$u16}valor", $tiff, $pos);
            if ($entrada['etiqueta'] === 0x0112) {
                return $entrada['tipo'] === 3 && $entrada['cantidad'] === 1
                    && $entrada['valor'] >= 1 && $entrada['valor'] <= 8 ? $entrada['valor'] : null;
            }
        }

        return 1;
    }

    private static function error(string $mensaje): array
    {
        return ['success' => false, 'message' => $mensaje];
    }
}
