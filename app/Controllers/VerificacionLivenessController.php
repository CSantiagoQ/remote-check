<?php

namespace App\Controllers;

use Aws\Exception\AwsException;
use Aws\Sts\StsClient;
use App\Libraries\RekognitionFactory;

class VerificacionLivenessController extends BaseController
{
    public function index()
    {
        return view('user/VW_verificacionLiveness');
    }

    private $rekognition;
    private $collectionId;

    public function __construct()
    {
        $this->rekognition = RekognitionFactory::crearCliente();
        $this->collectionId = RekognitionFactory::obtenerCollectionId();
    }

    // POST: /verificacion-liveness/crear-sesion
    public function crearSesion()
    {
        try {
            // 1. Obtener credenciales temporales (válidas 15 minutos)
            $sts = new StsClient([
                'region'      => 'us-east-1',
                'version'     => 'latest',
                'credentials' => [
                    'key'    => env('AWS_ACCESS_KEY_ID'),
                    'secret' => env('AWS_SECRET_ACCESS_KEY'),
                ],
            ]);

            $tokenResult = $sts->getSessionToken([
                'DurationSeconds' => 900, // 15 minutos
            ]);

            $tempCredentials = $tokenResult['Credentials'];

            // 2. Crear sesión Liveness
            $result = $this->rekognition->createFaceLivenessSession([
                'Settings' => [
                    'AuditImagesLimit' => 0,
                ]
            ]);

            return $this->response->setJSON([
                'success'        => true,
                'sessionId'      => $result['SessionId'],
                'accessKeyId'    => $tempCredentials['AccessKeyId'],
                'secretAccessKey' => $tempCredentials['SecretAccessKey'],
                'sessionToken'   => $tempCredentials['SessionToken'],
                'csrf_token' => csrf_hash(),
            ]);
        } catch (AwsException $e) {
            log_message('error', 'Error AWS al crear sesión de vivacidad: ' . $e->getAwsErrorMessage());
            return $this->response->setJSON([
                'success' => false,
                'error'   => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
            ]);
        }
    }

    // GET: /verificacion-liveness/resultados/{sessionId}
    public function obtenerResultados($sessionId)
    {
        try {
            $result = $this->rekognition->getFaceLivenessSessionResults([
                'SessionId' => $sessionId
            ]);

            $respuesta = [
                'success'    => true,
                'confidence' => $result['Confidence'],
                'status'     => $result['Status'],
            ];

            // La imagen de referencia solo está disponible si la sesión fue exitosa
            if (isset($result['ReferenceImage']['Bytes'])) {
                $imagenBytes = $result['ReferenceImage']['Bytes'];
                $respuesta['imagenReferencia'] = base64_encode($imagenBytes);
            }

            return $this->response->setJSON($respuesta);
        } catch (AwsException $e) {
            log_message('error', 'Error AWS al obtener resultados de vivacidad: ' . $e->getAwsErrorMessage());
            return $this->response->setJSON([
                'success' => false,
                'error'   => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
            ]);
        }
    }
}
