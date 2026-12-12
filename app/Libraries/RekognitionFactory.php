<?php

namespace App\Libraries;

use Aws\Rekognition\RekognitionClient;

class RekognitionFactory
{
    public const MENSAJE_SERVICIO_NO_DISPONIBLE = 'No se pudo validar la fotografía porque el servicio de verificación facial no está disponible. Intente nuevamente o contacte al administrador.';

    public static function crearCliente(bool $sinReintentos = false): RekognitionClient
    {
        $opciones = [
            'region'      => env('AWS_REGION'),
            'version'     => 'latest',
            'credentials' => [
                'key'    => env('AWS_ACCESS_KEY_ID'),
                'secret' => env('AWS_SECRET_ACCESS_KEY'),
            ],
        ];
        if ($sinReintentos) {
            $opciones['retries'] = 0;
        }

        return new RekognitionClient($opciones);
    }

    public static function obtenerCollectionId(): ?string
    {
        return env('AWS_REKOGNITION_COLLECTION');
    }
}
