<?php

namespace App\Controllers;

use App\Libraries\RekognitionFactory;
use App\Libraries\ValidacionEntrada;
use Aws\Exception\AwsException;
use Aws\Exception\CredentialsException;
use Aws\Rekognition\RekognitionClient;
use Aws\Sts\StsClient;

class VerificacionLivenessController extends BaseController
{
    private const CLAVE_SESION = 'vivacidad_verificacion_remota';
    private const OPERACION = 'verification.remote';
    private const VIGENCIA_SESION_SEGUNDOS = 180;

    public function __construct(
        private ?RekognitionClient $rekognition = null,
        private ?StsClient $sts = null,
    ) {
    }

    public function index()
    {
        return view('user/VW_verificacionLiveness');
    }

    // POST: /verificacion-liveness/crear-sesion
    public function crearSesion()
    {
        $this->response->removeHeader('Cache-Control')->setHeader('Cache-Control', 'no-store, private');
        $sesion = session();
        $usuario = (int) $sesion->get('id_usuario');
        $rolArn = trim((string) env('AWS_LIVENESS_STREAM_ROLE_ARN', ''));
        $region = trim((string) env('AWS_REGION', ''));

        if ($usuario <= 0 || $rolArn === '' || $region === '') {
            return $this->servicioNoDisponible();
        }

        try {
            $sts = $this->sts ??= new StsClient(['region' => $region, 'version' => 'latest']);
            $tokenResult = $sts->assumeRole([
                'RoleArn' => $rolArn,
                'RoleSessionName' => 'checador-liveness',
                'DurationSeconds' => 900,
                'Policy' => json_encode([
                    'Version' => '2012-10-17',
                    'Statement' => [[
                        'Effect' => 'Allow',
                        'Action' => 'rekognition:StartFaceLivenessSession',
                        'Resource' => '*',
                        'Condition' => ['StringEquals' => ['aws:RequestedRegion' => $region]],
                    ]],
                ], JSON_THROW_ON_ERROR),
            ]);

            $tempCredentials = $tokenResult['Credentials'];
            $vence = time() + self::VIGENCIA_SESION_SEGUNDOS;
            $rekognition = $this->rekognition ??= RekognitionFactory::crearCliente();
            $result = $rekognition->createFaceLivenessSession([
                'Settings' => ['AuditImagesLimit' => 0],
            ]);

            // Una nueva captura reemplaza la anterior en esta sesión autenticada.
            $sesion->set(self::CLAVE_SESION, [
                'id' => $result['SessionId'],
                'usuario' => $usuario,
                'operacion' => self::OPERACION,
                'vence' => $vence,
            ]);

            return $this->response->setJSON([
                'success' => true,
                'sessionId' => $result['SessionId'],
                'accessKeyId' => $tempCredentials['AccessKeyId'],
                'secretAccessKey' => $tempCredentials['SecretAccessKey'],
                'sessionToken' => $tempCredentials['SessionToken'],
                'csrf_token' => csrf_hash(),
            ]);
        } catch (AwsException | CredentialsException $e) {
            log_message('error', 'Error AWS al crear sesión de vivacidad: ' . $this->codigoErrorAws($e));
            return $this->servicioNoDisponible();
        }
    }

    // GET: /verificacion-liveness/resultados/{sessionId}
    public function obtenerResultados($sessionId)
    {
        $this->response->removeHeader('Cache-Control')->setHeader('Cache-Control', 'no-store, private');
        $sesion = session();
        $usuario = (int) $sesion->get('id_usuario');
        $captura = $sesion->get(self::CLAVE_SESION);

        if (!ValidacionEntrada::idVivacidad($sessionId)
            || $usuario <= 0
            || ($captura['id'] ?? null) !== $sessionId
            || ($captura['usuario'] ?? null) !== $usuario
            || ($captura['operacion'] ?? null) !== self::OPERACION
            || ($captura['vence'] ?? 0) <= time()) {
            return $this->response->setJSON([
                'success' => false,
                'error' => 'La sesión de vivacidad no está disponible. Inicie una nueva captura.',
            ]);
        }

        try {
            $rekognition = $this->rekognition ??= RekognitionFactory::crearCliente();
            $result = $rekognition->getFaceLivenessSessionResults(['SessionId' => $sessionId]);

            $respuesta = [
                'success' => true,
                'confidence' => $result['Confidence'] ?? null,
                'status' => $result['Status'],
            ];

            if ($result['Status'] === 'SUCCEEDED' && isset($result['ReferenceImage']['Bytes'])) {
                $respuesta['imagenReferencia'] = base64_encode($result['ReferenceImage']['Bytes']);
            }

            return $this->response->setJSON($respuesta);
        } catch (AwsException | CredentialsException $e) {
            log_message('error', 'Error AWS al obtener resultados de vivacidad: ' . $this->codigoErrorAws($e));
            return $this->servicioNoDisponible();
        }
    }

    private function servicioNoDisponible()
    {
        return $this->response->setJSON([
            'success' => false,
            'error' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
        ]);
    }

    private function codigoErrorAws(AwsException | CredentialsException $e): string
    {
        return $e instanceof AwsException ? ($e->getAwsErrorCode() ?? 'AWS_ERROR') : 'AWS_CREDENTIALS_UNAVAILABLE';
    }
}
