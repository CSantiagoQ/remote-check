<?php

use App\Controllers\VerificacionLivenessController;
use App\Libraries\RekognitionFactory;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Rekognition\RekognitionClient;
use Aws\Result;
use Aws\Sts\StsClient;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;

#[BackupGlobals(true)]
final class VerificacionLivenessTest extends CIUnitTestCase
{
    private const CLAVE_SESION = 'vivacidad_verificacion_remota';
    private const ID_CAPTURA = '22222222-2222-4222-8222-222222222222';
    private const ROL = 'arn:aws:iam::000000000000:role/fixture-liveness';
    private const REGION = 'us-east-1';

    private MockHandler $sts;
    private MockHandler $rekognition;
    private VerificacionLivenessController $controlador;

    protected function setUp(): void
    {
        parent::setUp();
        $_ENV['AWS_LIVENESS_STREAM_ROLE_ARN'] = self::ROL;
        $_ENV['AWS_REGION'] = self::REGION;
        $_SESSION = ['id_usuario' => 24, 'rol' => 'USER'];

        $this->sts = new MockHandler();
        $this->rekognition = new MockHandler();
        $config = [
            'version' => 'latest',
            'region' => self::REGION,
            'credentials' => ['key' => 'fixture-key', 'secret' => 'fixture-secret'],
        ];
        $this->controlador = new VerificacionLivenessController(
            new RekognitionClient($config + ['handler' => $this->rekognition]),
            new StsClient($config + ['handler' => $this->sts]),
        );
        $this->controlador->initController(service('request'), single_service('response'), service('logger'));
    }

    public function testCreacionUsaRolRestringidoYVinculaLaCapturaConSuTitular(): void
    {
        $this->sts->append(new Result(['Credentials' => [
            'AccessKeyId' => 'fixture-temporary-key',
            'SecretAccessKey' => 'fixture-temporary-secret',
            'SessionToken' => 'fixture-temporary-token',
        ]]));
        $this->rekognition->append(new Result(['SessionId' => self::ID_CAPTURA]));
        $inicio = time();

        $respuesta = $this->controlador->crearSesion();
        $json = json_decode($respuesta->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertSame('no-store, private', $respuesta->getHeaderLine('Cache-Control'));
        $this->assertSame([
            'success' => true,
            'sessionId' => self::ID_CAPTURA,
            'accessKeyId' => 'fixture-temporary-key',
            'secretAccessKey' => 'fixture-temporary-secret',
            'sessionToken' => 'fixture-temporary-token',
            'csrf_token' => csrf_hash(),
        ], $json);

        $sts = $this->sts->getLastCommand();
        $this->assertSame('AssumeRole', $sts->getName());
        $this->assertSame(self::ROL, $sts['RoleArn']);
        $this->assertSame(900, $sts['DurationSeconds']);
        $this->assertSame([
            'Version' => '2012-10-17',
            'Statement' => [[
                'Effect' => 'Allow',
                'Action' => 'rekognition:StartFaceLivenessSession',
                'Resource' => '*',
                'Condition' => ['StringEquals' => ['aws:RequestedRegion' => self::REGION]],
            ]],
        ], json_decode($sts['Policy'], true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('CreateFaceLivenessSession', $this->rekognition->getLastCommand()->getName());
        $this->assertSame(['AuditImagesLimit' => 0], $this->rekognition->getLastCommand()['Settings']);

        $captura = session()->get(self::CLAVE_SESION);
        $vence = $captura['vence'];
        $this->assertGreaterThanOrEqual($inicio + 180, $vence);
        $this->assertLessThanOrEqual(time() + 180, $vence);
        unset($captura['vence']);
        $this->assertSame(['id' => self::ID_CAPTURA, 'usuario' => 24, 'operacion' => 'verification.remote'], $captura);

        $this->rekognition->append(new Result([
            'Status' => 'SUCCEEDED', 'Confidence' => 99.0, 'ReferenceImage' => ['Bytes' => 'imagen-sintetica'],
        ]));
        $resultado = $this->controlador->obtenerResultados(self::ID_CAPTURA);
        $this->assertSame('no-store, private', $resultado->getHeaderLine('Cache-Control'));
        $this->assertSame([
            'success' => true, 'confidence' => 99, 'status' => 'SUCCEEDED',
            'imagenReferencia' => base64_encode('imagen-sintetica'),
        ], json_decode($resultado->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('GetFaceLivenessSessionResults', $this->rekognition->getLastCommand()->getName());
        $this->assertSame(self::ID_CAPTURA, $this->rekognition->getLastCommand()['SessionId']);
    }

    public function testSinRolNoRealizaLlamadasAws(): void
    {
        $_ENV['AWS_LIVENESS_STREAM_ROLE_ARN'] = ' ';
        $respuesta = $this->controlador->crearSesion();
        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertSame([
            'success' => false, 'error' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
        ], json_decode($respuesta->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertNull($this->sts->getLastCommand());
        $this->assertNull($this->rekognition->getLastCommand());
    }

    public function testFalloDeStsNoCreaCapturaNiExponeDetalle(): void
    {
        $denegacion = new AwsException('detalle interno simulado', new Aws\Command('AssumeRole'), ['code' => 'AccessDenied']);
        $this->sts->append($denegacion);

        $respuesta = $this->controlador->crearSesion();
        $this->assertSame([
            'success' => false, 'error' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
        ], json_decode($respuesta->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('AssumeRole', $this->sts->getLastCommand()->getName());
        $this->assertNull($this->rekognition->getLastCommand());
        $this->assertNull(session()->get(self::CLAVE_SESION));
    }

    public static function capturasNoAutorizadas(): array
    {
        return [
            'sin vínculo en esta sesión' => [null],
            'identificador distinto' => [['id' => '33333333-3333-4333-8333-333333333333']],
            'otra cuenta' => [['usuario' => 25]],
            'otra operación' => [['operacion' => 'verification.local']],
            'vencida' => [['vence' => 1]],
        ];
    }

    #[DataProvider('capturasNoAutorizadas')]
    public function testRechazaCapturaNoAutorizadaAntesDeConsultarAws(?array $cambios): void
    {
        if ($cambios !== null) {
            session()->set(self::CLAVE_SESION, $cambios + [
                'id' => self::ID_CAPTURA, 'usuario' => 24, 'operacion' => 'verification.remote', 'vence' => time() + 180,
            ]);
        }

        $respuesta = $this->controlador->obtenerResultados(self::ID_CAPTURA);
        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertSame([
            'success' => false, 'error' => 'La sesión de vivacidad no está disponible. Inicie una nueva captura.',
        ], json_decode($respuesta->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertNull($this->rekognition->getLastCommand());
    }
}
