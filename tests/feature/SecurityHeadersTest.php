<?php

use App\Libraries\AuthenticatedSession;
use App\Libraries\SecurityHeadersExceptionHandler;
use CodeIgniter\Debug\ExceptionHandler;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Exceptions\BadRequestException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\ContentSecurityPolicy;
use Config\Database;
use Config\Exceptions;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;

final class SecurityHeadersTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private array $entorno;

    protected function setUp(): void
    {
        parent::setUp();
        // No heredar el tipo MIME ni la CSP finalizada de otra petición de prueba.
        Services::resetSingle('csp');
        Services::resetSingle('response');
        Services::resetSingle('redirectresponse');
        Services::resetSingle('security');

        $this->entorno = $_ENV;
        $_ENV['AWS_REGION'] = 'us-east-1';
        $_ENV['AWS_ACCESS_KEY_ID'] = 'fixture';
        $_ENV['AWS_SECRET_ACCESS_KEY'] = 'fixture';
        $_ENV['AWS_ENDPOINT_URL_REKOGNITION'] = 'http://127.0.0.1:1';
    }

    protected function tearDown(): void
    {
        $_ENV = $this->entorno;
        Services::resetSingle('authenticatedSession');
        parent::tearDown();
    }

    private function comprobarCabeceras(TestResponse $resultado, bool $camara = false, bool $microfono = false): void
    {
        // FeatureTestTrait no envía la respuesta; send() finaliza la CSP en HTTP real.
        $respuesta = $resultado->response();
        $respuesta->getCSP()->finalize($respuesta);

        $resultado->assertHeaderMissing('Content-Security-Policy');
        $resultado->assertHeader('Content-Security-Policy-Report-Only');
        $resultado->assertHeader('X-Content-Type-Options', 'nosniff');
        $resultado->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $resultado->assertHeader('Referrer-Policy', 'same-origin');
        $resultado->assertHeader('X-Download-Options', 'noopen');
        $resultado->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
        $resultado->assertHeader('Permissions-Policy', sprintf(
            'camera=(%s), microphone=(%s), geolocation=(), payment=(), usb=(), display-capture=()',
            $camara ? 'self' : '',
            $microfono ? 'self' : ''
        ));
    }

    public function testLoginSoloReportaYNoEnviaDatosAUnRecolector(): void
    {
        self::assertFalse(config(ContentSecurityPolicy::class)->enforceValidatedPages);
        // Evitar los nonces que añade la barra de depuración de PHPUnit.
        $resultado = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('login');
        $resultado->assertStatus(200);
        $this->comprobarCabeceras($resultado);
        $resultado->assertHeaderMissing('Reporting-Endpoints');
        $csp = $resultado->response()->getHeaderLine('Content-Security-Policy-Report-Only');
        self::assertEqualsCanonicalizing([
            "default-src 'self'", "base-uri 'self'", "child-src 'self'", "connect-src 'self'",
            "form-action 'self'", "frame-src 'self'", "frame-ancestors 'self'", "media-src 'self'",
            "object-src 'none'", "worker-src 'self'", "img-src 'self' data:",
            "script-src 'self'", "script-src-elem 'self'", "script-src-attr 'none'",
            "style-src 'self' https://cdnjs.cloudflare.com", "style-src-elem 'self' https://cdnjs.cloudflare.com",
            "style-src-attr 'none'", "font-src 'self' https://cdnjs.cloudflare.com",
        ], explode('; ', $csp));
    }

    public function testFueraDeProduccionLoginSigueEnSoloReporteConBanderaActiva(): void
    {
        $config = config(ContentSecurityPolicy::class);
        $anterior = $config->enforceValidatedPages;
        $config->enforceValidatedPages = true;
        try {
            $resultado = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('login');
            $resultado->assertStatus(200);
            $this->comprobarCabeceras($resultado);
        } finally {
            $config->enforceValidatedPages = $anterior;
        }
    }

    public function testPartialDeSweetAlertCargaRecursosLocalesSinAgregarExcepcionesCsp(): void
    {
        $resultado = $this->withRoutes([
            ['GET', 'sweetalert-prueba', static fn () => view('plantilla/VW_sweetalert')],
        ])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('sweetalert-prueba');
        $resultado->assertStatus(200);
        $resultado->assertSee(base_url('css/sweetalert2.min.css'));
        $resultado->assertSee(base_url('js/sweetalert2.min.js'));
        self::assertStringNotContainsString('sweetalert2.all.min.js', $resultado->getBody());
        $this->comprobarCabeceras($resultado);

        $csp = $resultado->response()->getHeaderLine('Content-Security-Policy-Report-Only');
        $directivasDeEstilo = array_filter(explode('; ', $csp), static fn (string $valor): bool => str_starts_with($valor, 'style-src'));
        self::assertEqualsCanonicalizing([
            "style-src 'self' https://cdnjs.cloudflare.com",
            "style-src-elem 'self' https://cdnjs.cloudflare.com",
            "style-src-attr 'none'",
        ], $directivasDeEstilo);
    }

    public function testSoloRegistraElManejadorDeCabecerasPara400404Y500(): void
    {
        $config = config(Exceptions::class);
        foreach (self::excepcionesHttp() as $estado => $excepcion) {
            self::assertInstanceOf(SecurityHeadersExceptionHandler::class, $config->handler($estado, $excepcion));
        }
        self::assertInstanceOf(ExceptionHandler::class, $config->handler(403, new RuntimeException()));
    }

    private static function excepcionesHttp(): array
    {
        return [
            400 => new BadRequestException(),
            404 => PageNotFoundException::forPageNotFound(),
            500 => new RuntimeException(),
        ];
    }

    public static function formatosError(): iterable
    {
        foreach (self::excepcionesHttp() as $estado => $excepcion) {
            yield "$estado HTML" => [$estado, $excepcion, 'text/html', true];
            yield "$estado JSON" => [$estado, $excepcion, 'application/json', false];
        }
    }

    #[DataProvider('formatosError')]
    public function testAplicaCabecerasDeErrorAntesDeDelegar(
        int $estado,
        Throwable $excepcion,
        string $formato,
        bool $cspFinalizada,
    ): void {
        $peticion = single_service('incomingrequest')->setHeader('Accept', $formato);
        $respuesta = single_service('response')->pretend();
        $delegado = $this->createMock(ExceptionHandlerInterface::class);
        $delegado->expects(self::once())->method('handle')
            ->with($excepcion, $peticion, $respuesta, $estado, 1)
            ->willReturnCallback(static function ($excepcion, $peticion, ResponseInterface $respuesta) use ($estado, $cspFinalizada): void {
                self::assertSame($estado, $respuesta->getStatusCode());
                self::assertSame('nosniff', $respuesta->getHeaderLine('X-Content-Type-Options'));
                self::assertStringStartsWith('camera=(), microphone=()', $respuesta->getHeaderLine('Permissions-Policy'));
                self::assertSame($cspFinalizada, $respuesta->hasHeader('Content-Security-Policy-Report-Only'));
                self::assertFalse($respuesta->hasHeader('Content-Security-Policy'));
            });

        (new SecurityHeadersExceptionHandler($delegado))->handle($excepcion, $peticion, $respuesta, $estado, 1);
    }

    public function testNoModificaLaRespuestaCli(): void
    {
        $peticion = single_service('clirequest');
        $respuesta = single_service('response')->pretend();
        $excepcion = PageNotFoundException::forPageNotFound();
        $delegado = $this->createMock(ExceptionHandlerInterface::class);
        $delegado->expects(self::once())->method('handle')->with($excepcion, $peticion, $respuesta, 404, 4);

        (new SecurityHeadersExceptionHandler($delegado))->handle($excepcion, $peticion, $respuesta, 404, 4);

        self::assertFalse($respuesta->hasHeader('Permissions-Policy'));
        self::assertFalse($respuesta->hasHeader('Content-Security-Policy-Report-Only'));
    }

    public function testRedireccionSinSesionNoPermiteCamara(): void
    {
        $resultado = $this->get('verificacion-liveness');
        $resultado->assertRedirect();
        $this->comprobarCabeceras($resultado);
    }

    public function testRechazoDeSesionEnJson(): void
    {
        $resultado = $this->withHeaders(['Accept' => 'application/json'])->get('verificacion-liveness');
        $resultado->assertStatus(401);
        $this->comprobarCabeceras($resultado);
        $resultado->assertJSONFragment(['success' => false]);
    }

    public function testRechazoCsrfAntesDelControlador(): void
    {
        $resultado = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('registro-remoto/procesar-foto');
        $resultado->assertStatus(403);
        $this->comprobarCabeceras($resultado);
        $resultado->assertJSONFragment(['code' => 'csrf_invalid']);
    }

    public static function pantallas(): array
    {
        return [
            ['USER', 'verificacion-liveness', 200, true, true],
            ['USER', 'verificacion-SinLiveness', 200, true, false],
            ['OPERADOR', 'verificacion-liveness', 403, false, false],
            ['USER', 'registro/1', 403, false, false],
            ['OPERADOR', 'verificacion-local', 302, false, false],
            ['ADMIN', 'registro', 302, false, false],
            ['USER', 'verificacion/comprobante/0', 404, false, false],
        ];
    }

    #[DataProvider('pantallas')]
    public function testPermisosPorPantalla(string $rol, string $ruta, int $estado, bool $camara, bool $microfono): void
    {
        $sesion = $this->createStub(AuthenticatedSession::class);
        $sesion->method('validar')->willReturn(true);
        Services::injectMock('authenticatedSession', $sesion);
        $resultado = $this->withSession(['logged_in' => true, 'rol' => $rol, 'id_usuario' => 1])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($ruta);
        $resultado->assertStatus($estado);
        $this->comprobarCabeceras($resultado, $camara, $microfono);
    }

    public function testCapturaPublicaInvalidaNoHabilitaCamara(): void
    {
        $resultado = $this->get('registro-remoto/captura/invalido');
        $resultado->assertStatus(200);
        $resultado->assertSee('Enlace inválido');
        $this->comprobarCabeceras($resultado);
    }

    public static function capturas(): array
    {
        return [
            ['OPERADOR', 'verificacion-local/1000000001'],
            ['ADMIN', 'registro/1000000001'],
            [null, 'registro-remoto/captura/' . str_repeat('a', 64)],
        ];
    }

    #[DataProvider('capturas')]
    public function testCapturaDisponibleSinMicrofono(?string $rol, string $ruta): void
    {
        $config = config(Database::class);
        if ($config->defaultGroup !== 'tests' || $config->tests['DBDriver'] !== 'SQLite3' || $config->tests['database'] !== ':memory:') {
            self::markTestSkipped('Se requiere la base de pruebas en memoria.');
        }

        $db = Database::connect('tests');
        try {
            $db->query("CREATE TABLE {$db->prefixTable('users')} (user_id INTEGER PRIMARY KEY, user_names TEXT,
                first_last_name TEXT, second_last_name TEXT, verified TEXT, verified_period TEXT)");
            $db->table('users')->insert(['user_id' => 1000000001, 'user_names' => 'Prueba']);
            if ($rol !== null) {
                $sesion = $this->createStub(AuthenticatedSession::class);
                $sesion->method('validar')->willReturn(true);
                Services::injectMock('authenticatedSession', $sesion);
                $this->withSession(['logged_in' => true, 'rol' => $rol, 'id_usuario' => 2]);
            } else {
                $db->connID->createFunction('NOW', static fn () => '2040-01-01 00:00:00');
                $db->query("CREATE TABLE {$db->prefixTable('cfg_asistencias')} (id INTEGER PRIMARY KEY, periodo_activo TEXT)");
                $db->table('cfg_asistencias')->insert(['periodo_activo' => '2040-01']);
                $db->query("CREATE TABLE {$db->prefixTable('asistencias_history')}
                    (usuario_id INTEGER, periodo_numero TEXT, exito TEXT, operario_id INTEGER)");
                $db->query("CREATE TABLE {$db->prefixTable('tokens_registro')} (id INTEGER PRIMARY KEY, token TEXT,
                    id_usuario INTEGER, estado TEXT, periodo_numero TEXT, fecha_expiracion TEXT)");
                $db->table('tokens_registro')->insert([
                    'token' => str_repeat('a', 64), 'id_usuario' => 1000000001, 'estado' => 'activo',
                    'periodo_numero' => '2040-01', 'fecha_expiracion' => '2040-01-02 00:00:00',
                ]);
            }

            $resultado = $this->get($ruta);
            $resultado->assertStatus(200);
            $resultado->assertSeeElement('video');
            $this->comprobarCabeceras($resultado, true);
        } finally {
            $db->close();
        }
    }

    public static function contenidos(): array
    {
        return [
            ['application/json', '{"valor":"{csp-script-nonce}"}'],
            ['image/png', "\x89PNG\r\n\x1a\n\0{csp-style-nonce}"],
            ['application/pdf', "%PDF-1.4\n% {csp-script-nonce}\n%%EOF\n"],
        ];
    }

    #[DataProvider('contenidos')]
    public function testConservaBytesYCabecerasPrivadas(string $mime, string $contenido): void
    {
        $resultado = $this->withRoutes([
            ['GET', 'archivo-prueba', static fn () => service('response')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Content-Type', $mime)
                ->removeHeader('Cache-Control')
                ->setHeader('Cache-Control', 'no-store, private')
                ->setBody($contenido)],
        ])->get('archivo-prueba');
        $resultado->assertStatus(200);
        $this->comprobarCabeceras($resultado);
        $resultado->assertHeader('Content-Type', $mime);
        $resultado->assertHeader('Cache-Control', 'no-store, private');
        self::assertSame($contenido, $resultado->response()->getBody());
    }
}
