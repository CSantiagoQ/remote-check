<?php

namespace App\Libraries;

class RutasArchivos
{
    private static function raiz(): string
    {
        return WRITEPATH . 'uploads/';
    }

    public static function directorioPendientes(int $tokenId): string
    {
        return self::raiz() . 'fotos/pendientesAprobacion/' . $tokenId . '/';
    }

    public static function rutaFotoPendiente(int $tokenId, ?string $fotoNombre): ?string
    {
        return $tokenId > 0 && preg_match('/\A[a-zA-Z0-9_-]+\.(?:png|jpe?g)\z/', $fotoNombre ?? '')
            ? self::directorioPendientes($tokenId) . $fotoNombre
            : null;
    }

    public static function rutaFotoPerfil(int $userId): string
    {
        return self::raiz() . 'fotos/' . $userId . '.png';
    }

    public static function directorioFotosNoCargadas(): string
    {
        return self::raiz() . 'fotos/noCargadas/';
    }

    /** @return array{string, string}|null */
    public static function partesPeriodo(?string $periodo): ?array
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})\z/', $periodo ?? '', $partes)) {
            return null;
        }

        return [$partes[1], $partes[2]];
    }

    public static function rutaAntecedente(?string $periodo, ?string $fotoNombre): ?string
    {
        return self::rutaPorPeriodo($periodo, $fotoNombre, 'fotos/antecedentes/', 'png');
    }

    public static function rutaComprobante(?string $periodo, ?string $archivo): ?string
    {
        return self::rutaPorPeriodo($periodo, $archivo, 'comprobantesVerificaciones/', 'pdf');
    }

    private static function rutaPorPeriodo(?string $periodo, ?string $archivo, string $carpeta, string $extension): ?string
    {
        $partes = self::partesPeriodo($periodo);
        if ($partes === null || !preg_match('/\A[a-zA-Z0-9_-]+\.' . $extension . '\z/', $archivo ?? '')) {
            return null;
        }

        return self::raiz() . $carpeta . $partes[0] . '/' . $partes[1] . '/' . $archivo;
    }

    private static function prepararDirectorio(string $directorio): bool
    {
        return is_dir($directorio) || @mkdir($directorio, 0700, true) || is_dir($directorio);
    }

    public static function reemplazar(string $ruta, string $contenido): bool
    {
        $temporal = $ruta . '.' . bin2hex(random_bytes(8)) . '.tmp';
        if (!self::guardarNuevo($temporal, $contenido)) {
            return false;
        }
        if (@rename($temporal, $ruta)) {
            return true;
        }

        @unlink($temporal);
        return false;
    }

    public static function guardarNuevo(string $ruta, string $contenido): bool
    {
        if (!self::prepararDirectorio(dirname($ruta))) {
            return false;
        }

        $archivo = @fopen($ruta, 'xb');
        if ($archivo === false) {
            return false;
        }
        $escrito = @fwrite($archivo, $contenido) === strlen($contenido);
        fclose($archivo);

        if (!$escrito) {
            @unlink($ruta);
        }
        return $escrito;
    }

    public static function archivoLegible(?string $ruta): ?string
    {
        $raiz = realpath(self::raiz());
        $archivo = $ruta !== null ? realpath($ruta) : false;
        if ($raiz === false || $archivo === false
            || !str_starts_with($archivo, rtrim($raiz, '/\\') . DIRECTORY_SEPARATOR)
            || !is_file($archivo) || !is_readable($archivo)) {
            return null;
        }

        return $archivo;
    }
}
