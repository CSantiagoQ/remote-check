<?php

namespace App\Libraries;

use CodeIgniter\HTTP\ResponseInterface;

final class RespuestaArchivoPrivado
{
    public static function imagen(ResponseInterface $response, ?string $ruta): ResponseInterface
    {
        $contenido = self::leer($ruta);
        $imagen = $contenido !== null ? @getimagesizefromstring($contenido) : false;

        return match ($imagen[2] ?? null) {
            IMAGETYPE_PNG  => self::servir($response, $contenido, 'image/png', 'foto.png'),
            IMAGETYPE_JPEG => self::servir($response, $contenido, 'image/jpeg', 'foto.jpg'),
            default        => self::noEncontrado($response),
        };
    }

    public static function pdf(ResponseInterface $response, ?string $ruta): ResponseInterface
    {
        $contenido = self::leer($ruta);
        if ($contenido === null || !str_starts_with($contenido, '%PDF-')) {
            return self::noEncontrado($response);
        }

        return self::servir($response, $contenido, 'application/pdf', 'comprobante.pdf');
    }

    public static function noEncontrado(ResponseInterface $response): ResponseInterface
    {
        return self::proteger($response)
            ->setStatusCode(404)
            ->setContentType('text/plain')
            ->setBody('Archivo no encontrado.');
    }

    private static function leer(?string $ruta): ?string
    {
        $archivo = RutasArchivos::archivoLegible($ruta);
        $contenido = $archivo !== null ? @file_get_contents($archivo) : false;

        return $contenido !== false && $contenido !== '' ? $contenido : null;
    }

    private static function servir(ResponseInterface $response, string $contenido, string $mime, string $nombre): ResponseInterface
    {
        return self::proteger($response)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'inline; filename="' . $nombre . '"')
            ->setBody($contenido);
    }

    private static function proteger(ResponseInterface $response): ResponseInterface
    {
        $response->removeHeader('Cache-Control');
        return $response->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
