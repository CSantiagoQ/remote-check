<?php

use App\Libraries\AuthenticatedSession;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;

#[BackupGlobals(true)]
final class ValidacionEntradasTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const CSRF = '1f1e1d1c1b1a19181716151413121110';

    protected function setUp(): void
    {
        parent::setUp();
        $db = config(Database::class);
        if ($db->defaultGroup !== 'tests' || $db->tests['DBDriver'] !== 'SQLite3' || $db->tests['database'] !== ':memory:') {
            self::markTestSkipped('Se requiere la base de datos de pruebas en memoria.');
        }

        // Estos rechazos no deben llegar al SDK; no usar credenciales ni un destino real.
        $_ENV['AWS_REGION'] = 'us-east-1';
        $_ENV['AWS_ACCESS_KEY_ID'] = 'fixture-key';
        $_ENV['AWS_SECRET_ACCESS_KEY'] = 'fixture-secret';
        $_ENV['AWS_ENDPOINT_URL_REKOGNITION'] = 'http://127.0.0.1:1';

        Services::resetSingle('security');
        $sesion = $this->createStub(AuthenticatedSession::class);
        $sesion->method('validar')->willReturn(true);
        Services::injectMock('authenticatedSession', $sesion);
    }

    private function preparar(?string $rol): void
    {
        $seguridad = config(Security::class);
        $sesion = [$seguridad->tokenName => self::CSRF];
        if ($rol !== null) {
            $sesion += ['logged_in' => true, 'rol' => $rol, 'id_usuario' => 1, 'correo' => 'admin@example.invalid'];
        }
        $this->withSession($sesion)->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            $seguridad->headerName => self::CSRF,
        ]);
    }

    public static function postsInvalidos(): array
    {
        return [
            'correo fuera de formato' => ['login', null, ['email' => 'formato inválido', 'password' => 'clave'], ['code' => 'incomplete_data']],
            'contraseña demasiado larga' => ['login', null, ['email' => 'persona@example.invalid', 'password' => str_repeat('x', 1025)], ['code' => 'incomplete_data']],
            'fecha no escalar' => ['admin/periodos/abrir', 'ADMIN', ['fecha_inicio' => ['2026-01-01'], 'fecha_fin' => '2026-01-31'], ['message' => 'Formato de fechas inválido.']],
            'fecha inexistente' => ['admin/periodos/abrir', 'ADMIN', ['fecha_inicio' => '2026-02-29', 'fecha_fin' => '2026-03-31'], ['message' => 'Formato de fechas inválido.']],
            'confirmación no escalar' => ['admin/periodos/abrir', 'ADMIN', ['fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-01-31', 'confirmacion' => ['ABRIR 2026-01']], ['message' => 'Escriba la confirmación con el formato ABRIR AAAA-NN.']],
            'motivo no escalar' => ['admin/aprobaciones/rechazar/1', 'ADMIN', ['motivo' => ['motivo']], ['message' => 'El motivo debe tener como máximo 255 caracteres.']],
            'motivo fuera de límite' => ['admin/aprobaciones/rechazar/1', 'ADMIN', ['motivo' => str_repeat('á', 256)], ['message' => 'El motivo debe tener como máximo 255 caracteres.']],
            'contraseña de confirmación fuera de límite' => ['admin/limites-intentos', 'ADMIN', [
                'max_intentos_locales' => '3', 'max_intentos_remotos' => '5', 'confirmacion_password' => str_repeat('a', 1025),
            ], ['code' => 'invalid_credentials']],
            'solicitud fuera de rango' => ['admin/aprobaciones/aprobar/4294967296', 'ADMIN', [], ['message' => 'Solicitud no válida']],
            'destinatario fuera de rango' => ['admin/generar-enlace/2147483648', 'ADMIN', [], ['message' => 'No se encontró el registro del trabajador.']],
            'token no escalar' => ['registro-remoto/procesar-foto', null, ['token' => ['abc']], ['message' => 'Enlace inválido']],
            'token demasiado largo' => ['registro-remoto/procesar-foto', null, ['token' => str_repeat('a', 65)], ['message' => 'Enlace inválido']],
            'id no escalar' => ['rekognition/verificar-1a1', 'USER', ['user_id' => ['1']], ['razon' => 'usuario_invalido']],
            'id con sufijo' => ['rekognition/verificar-1a1-presencial', 'OPERADOR', ['user_id' => '1x'], ['razon' => 'usuario_invalido']],
        ];
    }

    #[DataProvider('postsInvalidos')]
    public function testRechazaAntesDeConsultarTablas(string $ruta, ?string $rol, array $datos, array $esperado): void
    {
        // No se crean tablas: si una entrada inválida llega a una consulta, falla la prueba.
        $this->preparar($rol);
        $respuesta = $this->post($ruta, $datos);
        $respuesta->assertStatus(200);
        $respuesta->assertJSONFragment(['success' => false] + $esperado);
    }

    public function testLoginValidoNoRecortaLaContrasena(): void
    {
        $this->preparar(null);
        $servicio = $this->createMock(AuthenticatedSession::class);
        $servicio->expects(self::once())->method('iniciar')->with(1, 'USER');
        Services::injectMock('authenticatedSession', $servicio);
        $db = Database::connect('tests');
        try {
            $usuarios = $db->prefixTable('users');
            $db->query("CREATE TABLE {$usuarios} (user_id INTEGER PRIMARY KEY, email TEXT, user_names TEXT,
                password TEXT, role TEXT, user_state TEXT)");
            $clave = ' contraseña sintética ';
            $db->table('users')->insert([
                'user_id' => 1, 'email' => 'persona@example.invalid', 'user_names' => 'Persona de prueba',
                'role' => 'USER', 'user_state' => 'A',
                'password' => password_hash($clave, PASSWORD_ARGON2ID, ['memory_cost' => 1024, 'time_cost' => 2, 'threads' => 1]),
            ]);

            $respuesta = $this->post('login', ['email' => 'persona@example.invalid', 'password' => $clave]);
            $respuesta->assertStatus(200);
            $respuesta->assertJSONExact(['success' => true, 'redirect' => site_url('/')]);
        } finally {
            $db->close();
        }
    }

    public static function motivosValidos(): array
    {
        return [
            'motivo opcional' => [[], ''],
            'motivo con 255 caracteres UTF-8' => [['motivo' => str_repeat('á', 255)], str_repeat('á', 255)],
        ];
    }

    #[DataProvider('motivosValidos')]
    public function testMotivoValidoConservaElFlujoDeRechazo(array $campos, string $motivo): void
    {
        $this->preparar('ADMIN');
        $db = Database::connect('tests');
        try {
            $aprobaciones = $db->prefixTable('aprobaciones_fotos');
            $tokens = $db->prefixTable('tokens_registro');
            $db->query("CREATE TABLE {$aprobaciones} (id INTEGER PRIMARY KEY, id_token INTEGER,
                id_admin_generador INTEGER, foto_nombre TEXT, estado TEXT, motivo_rechazo TEXT)");
            $db->query("CREATE TABLE {$tokens} (id INTEGER PRIMARY KEY, estado TEXT)");
            $db->table('tokens_registro')->insert(['id' => 1, 'estado' => 'esperando']);
            $db->table('aprobaciones_fotos')->insert(['id' => 1, 'id_token' => 1, 'id_admin_generador' => 1, 'estado' => 'pendiente']);

            $respuesta = $this->post('admin/aprobaciones/rechazar/1', $campos);
            $respuesta->assertStatus(200);
            $respuesta->assertJSONFragment(['success' => true]);
            $solicitud = $db->table('aprobaciones_fotos')->get()->getRow();
            self::assertSame('rechazada', $solicitud->estado);
            self::assertSame($motivo, $solicitud->motivo_rechazo);
            self::assertSame('fallo', $db->table('tokens_registro')->get()->getRow()->estado);
        } finally {
            $db->close();
        }
    }

    public function testValidaIdDeFotoAntesDeLaConsultaYConservaCsrf(): void
    {
        $this->preparar('OPERADOR');
        $respuesta = $this->withBodyFormat('json')->post('foto-usuario/validar-calidad', [
            'user_id' => '2147483648', 'imagen' => 'captura',
        ]);
        $respuesta->assertStatus(200);
        $respuesta->assertJSONFragment([
            'success' => false, 'message' => 'ID de usuario inválido.', 'csrf_token' => self::CSRF,
        ]);
    }

    public static function fotosConTokenInvalido(): array
    {
        $rechazoToken = 'La validación de calidad expiró o no corresponde con la fotografía. Capture la imagen nuevamente.';
        return [
            'Base64 inválido y token ausente' => [false, [], 'La imagen no contiene Base64 válido.'],
            'Base64 inválido y token no escalar' => [false, ['token_validacion' => ['abc']], 'La imagen no contiene Base64 válido.'],
            'PNG válido y token ausente' => [true, [], $rechazoToken],
            'PNG válido y token no escalar' => [true, ['token_validacion' => ['abc']], $rechazoToken],
        ];
    }

    #[DataProvider('fotosConTokenInvalido')]
    public function testProcesarFotoValidaLaCargaAntesDelToken(bool $pngValido, array $token, string $mensaje): void
    {
        $this->preparar('OPERADOR');
        $db = Database::connect('tests');
        try {
            $usuarios = $db->prefixTable('users');
            $configuracion = $db->prefixTable('cfg_asistencias');
            $db->query("CREATE TABLE {$usuarios} (user_id INTEGER PRIMARY KEY, user_state TEXT)");
            $db->query("CREATE TABLE {$configuracion} (id INTEGER PRIMARY KEY, periodo_activo TEXT)");
            $db->table('users')->insert(['user_id' => 1, 'user_state' => 'A']);
            $db->table('cfg_asistencias')->insert(['id' => 1, 'periodo_activo' => '2026-01']);

            $base64 = '!!!!';
            if ($pngValido) {
                $imagen = imagecreatetruecolor(80, 80);
                ob_start();
                imagepng($imagen);
                $base64 = base64_encode(ob_get_clean());
            }
            $respuesta = $this->withBodyFormat('json')->post('foto-usuario/procesar-imagen', [
                'user_id' => 1, 'imagen' => 'data:image/png;base64,' . $base64,
            ] + $token);
            $respuesta->assertStatus(200);
            $respuesta->assertJSONFragment(['success' => false, 'message' => $mensaje, 'csrf_token' => self::CSRF]);
        } finally {
            $db->close();
        }
    }

    public static function filtrosInvalidos(): array
    {
        return [
            'filtro de personal' => ['listado-personal/obtener-datos', 'OPERADOR', ['draw' => '2', 'search_user_names' => ['nombre']], 2],
            'estado de aprobación' => ['admin/aprobaciones/obtener-datos', 'ADMIN', ['draw' => '3', 'estado' => 'ninguno'], 3],
            'orden de aprobaciones' => ['admin/aprobaciones/obtener-datos', 'ADMIN', ['draw' => ['3'], 'order' => [['dir' => ['asc']]]], 0],
            'periodo de historial' => ['mis-verificaciones/obtener-datos', 'USER', ['draw' => '4', 'periodo_filtro' => '2026-1'], 4],
            'periodo de historial del personal' => ['mis-verificaciones/1/obtener-datos', 'OPERADOR', ['draw' => '5', 'periodo_filtro' => ['2026-01']], 5],
            'id de historial' => ['mis-verificaciones/2147483648/obtener-datos', 'OPERADOR', ['draw' => '6'], 6],
        ];
    }

    #[DataProvider('filtrosInvalidos')]
    public function testConservaLaRespuestaDeDataTablesAnteUnRechazo(string $ruta, string $rol, array $query, int $draw): void
    {
        $this->preparar($rol);
        $respuesta = $this->get($ruta . '?' . http_build_query($query));
        $respuesta->assertStatus(200);
        $respuesta->assertJSONExact([
            'draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [],
            'error' => 'Los parámetros de la consulta no son válidos.',
        ]);
    }

    public function testAceptaUnaConsultaDataTablesConFiltroYOrden(): void
    {
        $this->preparar('OPERADOR');
        $db = Database::connect('tests');
        try {
            $usuarios = $db->prefixTable('users');
            $configuracion = $db->prefixTable('cfg_asistencias');
            $db->query("CREATE TABLE {$usuarios} (user_id INTEGER PRIMARY KEY, user_names TEXT, first_last_name TEXT,
                second_last_name TEXT, rfc TEXT, curp TEXT, email TEXT, role TEXT, user_state TEXT)");
            $db->query("CREATE TABLE {$configuracion} (id INTEGER PRIMARY KEY, periodo_activo TEXT)");
            $db->table('users')->insertBatch([
                ['user_id' => 1, 'user_names' => 'Alba', 'first_last_name' => 'Ruiz', 'role' => 'USER', 'user_state' => 'A'],
                ['user_id' => 2, 'user_names' => 'Bea', 'first_last_name' => 'Ruiz', 'role' => 'USER', 'user_state' => 'A'],
                ['user_id' => 3, 'user_names' => 'Celia', 'first_last_name' => 'López', 'role' => 'USER', 'user_state' => 'A'],
            ]);

            $respuesta = $this->get('listado-personal/obtener-datos?' . http_build_query([
                'draw' => '8', 'start' => '0', 'length' => '1',
                'order' => [['column' => '2', 'dir' => 'desc']],
                'search_first_last_name' => 'Rui',
            ]));
            $respuesta->assertStatus(200);
            $datos = json_decode($respuesta->getJSON(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(8, $datos['draw']);
            self::assertSame(3, $datos['recordsTotal']);
            self::assertSame(2, $datos['recordsFiltered']);
            self::assertCount(1, $datos['data']);
            self::assertSame('Bea', $datos['data'][0][2]);
        } finally {
            $db->close();
        }
    }

    public static function getInvalidos(): array
    {
        return [
            'id de ruta demasiado largo' => ['puede-cambiar-foto/' . str_repeat('9', 40), 'OPERADOR', ['permitido' => false, 'razon' => 'usuario_invalido']],
            'id de estado fuera de rango' => ['rekognition/estado-verificacion/0', 'OPERADOR', ['permitido' => false, 'razon' => 'usuario_invalido']],
            'tipo desconocido' => ['rekognition/estado-verificacion/1?tipo=otro', 'OPERADOR', ['permitido' => false, 'razon' => 'tipo_invalido']],
            'tipo no escalar' => ['rekognition/estado-verificacion/1?tipo%5B%5D=local', 'OPERADOR', ['permitido' => false, 'razon' => 'tipo_invalido']],
            'id de vivacidad inválido' => ['verificacion-liveness/resultados/invalido', 'USER', ['success' => false, 'error' => 'La sesión de vivacidad no está disponible. Inicie una nueva captura.']],
            'id de consulta de datos nulo' => ['actualizarDatos/getPersonaData/0', 'OPERADOR', ['success' => false, 'message' => 'Persona no encontrada']],
        ];
    }

    #[DataProvider('getInvalidos')]
    public function testRechazaIdsYParametrosInvalidos(string $ruta, string $rol, array $esperado): void
    {
        $this->preparar($rol);
        $respuesta = $this->get($ruta);
        $respuesta->assertStatus(200);
        $respuesta->assertJSONFragment($esperado);
    }

    public static function recursosInvalidos(): array
    {
        return [
            'foto de perfil fuera de rango' => ['usuario/foto/2147483648', 'USER'],
            'foto de acreditación fuera de rango' => ['mis-verificaciones/verificacion/foto/4294967296', 'OPERADOR'],
            'comprobante fuera de rango' => ['verificacion/comprobante/4294967296', 'OPERADOR'],
            'foto de aprobación fuera de rango' => ['admin/aprobaciones/ver-foto/4294967296', 'ADMIN'],
        ];
    }

    #[DataProvider('recursosInvalidos')]
    public function testConservaEl404DeRecursosPrivados(string $ruta, string $rol): void
    {
        $this->preparar($rol);
        $this->get($ruta)->assertStatus(404);
    }

    public static function rutasConSegmentosExtras(): array
    {
        return [
            'token con un segmento adicional' => ['registro-remoto/captura/' . str_repeat('a', 64) . '/extra', null],
            'sesión de vivacidad con un segmento adicional' => ['verificacion-liveness/resultados/22222222-2222-4222-8222-222222222222/extra', 'USER'],
        ];
    }

    #[DataProvider('rutasConSegmentosExtras')]
    public function testNoEnrutaSegmentosExtras(string $ruta, ?string $rol): void
    {
        $this->preparar($rol);
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->get($ruta);
    }
}
