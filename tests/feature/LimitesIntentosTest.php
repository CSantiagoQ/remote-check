<?php

declare(strict_types=1);

use App\Libraries\AuthenticatedSession;
use App\Models\AuthSessionModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\TestResponse;
use CodeIgniter\Throttle\Throttler;
use Config\Database;
use Config\Security;
use Config\Services;
use Config\SessionPolicy;

final class LimitesIntentosTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const RUTA = 'admin/limites-intentos';
    private const CORREO = 'admin-limites@example.invalid';
    private const CLAVE = ' contraseña sintética ';
    private const SESION = 'sesion-confirma-limites-de-prueba';
    private const CSRF = 'fedcba0987654321fedcba0987654321';

    private BaseConnection $base;
    private Throttler $throttler;

    protected function setUp(): void
    {
        parent::setUp();
        $config = config(Database::class);
        if ($config->defaultGroup !== 'tests' || $config->tests['DBDriver'] !== 'SQLite3' || $config->tests['database'] !== ':memory:') {
            self::markTestSkipped('Esta prueba requiere el grupo tests con SQLite en memoria.');
        }

        $this->base = Database::connect('tests');
        $usuarios = $this->base->prefixTable('users');
        $sesiones = $this->base->prefixTable('auth_sessions');
        $asistencias = $this->base->prefixTable('cfg_asistencias');
        $this->base->query("CREATE TABLE {$usuarios} (user_id INTEGER PRIMARY KEY, email TEXT NOT NULL,
            user_names TEXT NOT NULL, role TEXT NOT NULL, user_state TEXT NOT NULL, password TEXT NOT NULL)");
        $this->base->query("CREATE TABLE {$sesiones} (token_hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL, expires_at INTEGER NOT NULL)");
        $this->base->query("CREATE TABLE {$asistencias} (id INTEGER PRIMARY KEY, max_intentos_remotos INTEGER NOT NULL,
            max_intentos_locales INTEGER NOT NULL, periodo_activo TEXT NOT NULL)");
        $this->crearAdministrador(1, self::CORREO);
        $this->base->table('cfg_asistencias')->insert([
            'id' => 1, 'max_intentos_remotos' => 5, 'max_intentos_locales' => 3, 'periodo_activo' => '2026-01',
        ]);

        $registro = new AuthSessionModel($this->base);
        $registro->registrar(1, hash('sha256', self::SESION), 1000, 1900);
        Services::injectMock('authenticatedSession', new AuthenticatedSession($registro, new SessionPolicy(), static fn (): int => 1000));
        $this->throttler = new Throttler(new MockCache());
        $this->throttler->setTestTime(1000);
        Services::injectMock('throttler', $this->throttler);
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            $this->base->close();
        }
        parent::tearDown();
    }

    public function testLaContraseñaActualAplicaSoloLosNuevosLimites(): void
    {
        $this->guardar(['confirmacion_password' => self::CLAVE])->assertStatus(303);
        self::assertSame(['guardado' => true], session()->getFlashdata('limitesIntentos'));
        $this->assertLimites(7, 4);
    }

    public function testRechazaContraseñaAusenteVaciaOInvalidaSinConservarla(): void
    {
        foreach ([[], ['confirmacion_password' => ''], ['confirmacion_password' => ['no válida']]] as $campos) {
            $this->guardar($campos)->assertStatus(303);
            self::assertSame([
                'valores' => ['max_intentos_remotos' => 7, 'max_intentos_locales' => 4],
                'errorConfirmacion' => 'Ingrese su contraseña actual para confirmar los cambios.',
                'codigoConfirmacion' => 'password_required',
            ], session()->getFlashdata('limitesIntentos'));
            $this->assertLimites(5, 3);
        }

        $this->guardar(['confirmacion_password' => 'incorrecta'])->assertStatus(303);
        self::assertSame([
            'valores' => ['max_intentos_remotos' => 7, 'max_intentos_locales' => 4],
            'errorConfirmacion' => 'La contraseña no es correcta. Vuelva a intentarlo.',
            'codigoConfirmacion' => 'invalid_credentials',
        ], session()->getFlashdata('limitesIntentos'));
        $this->assertLimites(5, 3);
    }

    public function testRespondeJsonAlDialogoSinModificarLimitesHastaQueSeConfirma(): void
    {
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
        $faltaContraseña = $this->guardar([]);
        $faltaContraseña->assertStatus(200);
        $faltaContraseña->assertJSONExact([
            'success' => false, 'code' => 'password_required', 'message' => 'Ingrese su contraseña actual para confirmar los cambios.',
        ]);

        $incorrecta = $this->guardar(['confirmacion_password' => 'incorrecta']);
        $incorrecta->assertStatus(200);
        $incorrecta->assertJSONExact([
            'success' => false, 'code' => 'invalid_credentials', 'message' => 'La contraseña no es correcta. Vuelva a intentarlo.',
        ]);
        self::assertNull(session()->getFlashdata('limitesIntentos'));
        $this->assertLimites(5, 3);

        $invalido = $this->guardar(['confirmacion_password' => self::CLAVE, 'max_intentos_remotos' => '0']);
        $invalido->assertStatus(200);
        $invalido->assertJSONFragment(['success' => false, 'code' => 'invalid_limits']);
        $this->assertLimites(5, 3);

        $confirmada = $this->guardar(['confirmacion_password' => self::CLAVE]);
        $confirmada->assertStatus(200);
        $confirmada->assertJSONExact(['success' => true]);
        self::assertSame(['guardado' => true], session()->getFlashdata('limitesIntentos'));
        $this->assertLimites(7, 4);
    }

    public function testLaCredencialDebeSerDelMismoAdministradorActivo(): void
    {
        $otroCorreo = 'otro-admin-limites@example.invalid';
        $this->crearAdministrador(2, $otroCorreo);
        $this->guardar(['confirmacion_password' => self::CLAVE], ['correo' => $otroCorreo])->assertStatus(303);
        self::assertSame('invalid_credentials', session()->getFlashdata('limitesIntentos')['codigoConfirmacion']);
        $this->assertLimites(5, 3);

        $usuarios = $this->base->table('users');
        $usuarios->where('user_id', 1)->update(['role' => 'OPERADOR']);
        $this->guardar(['confirmacion_password' => self::CLAVE])->assertStatus(303);
        self::assertSame('invalid_credentials', session()->getFlashdata('limitesIntentos')['codigoConfirmacion']);
        $this->assertLimites(5, 3);

        $usuarios->where('user_id', 1)->update(['role' => 'ADMIN', 'user_state' => 'I']);
        $this->guardar(['confirmacion_password' => self::CLAVE])->assertStatus(303);
        self::assertSame('invalid_credentials', session()->getFlashdata('limitesIntentos')['codigoConfirmacion']);
        $this->assertLimites(5, 3);
    }

    public function testDemasiadosFallosBloqueanLaConfirmacionHastaQueSeHabilitaOtroIntento(): void
    {
        for ($intento = 0; $intento < 5; ++$intento) {
            $this->guardar(['confirmacion_password' => 'incorrecta'])->assertStatus(303);
        }
        $this->guardar(['confirmacion_password' => self::CLAVE])->assertStatus(303);
        self::assertSame('confirmation_throttled', session()->getFlashdata('limitesIntentos')['codigoConfirmacion']);
        $this->assertLimites(5, 3);

        $this->throttler->setTestTime(1060);
        $this->guardar(['confirmacion_password' => self::CLAVE])->assertStatus(303);
        self::assertSame(['guardado' => true], session()->getFlashdata('limitesIntentos'));
        $this->assertLimites(7, 4);
    }

    public function testLaContraseñaNoSustituyeElPermisoAdminNiElTokenCsrf(): void
    {
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
        $this->guardar(['confirmacion_password' => self::CLAVE], ['rol' => 'OPERADOR'])->assertStatus(403);
        $this->guardar(['confirmacion_password' => self::CLAVE], [], false)->assertStatus(403);
        $this->assertLimites(5, 3);
    }

    private function guardar(array $campos, array $sesion = [], bool $conCsrf = true): TestResponse
    {
        Services::resetSingle('security');
        $csrf = [config(Security::class)->tokenName => self::CSRF];
        return $this->withSession($sesion + $csrf + [
            'id_usuario' => 1, 'correo' => self::CORREO, 'rol' => 'ADMIN', 'logged_in' => true, 'auth_session_key' => self::SESION,
        ])->post(self::RUTA, $campos + ($conCsrf ? $csrf : []) + [
            'max_intentos_remotos' => '7', 'max_intentos_locales' => '4',
        ]);
    }

    private function crearAdministrador(int $id, string $correo): void
    {
        $this->base->table('users')->insert([
            'user_id' => $id, 'email' => $correo, 'user_names' => 'Admin de prueba', 'user_state' => 'A', 'role' => 'ADMIN',
            'password' => password_hash(self::CLAVE, PASSWORD_ARGON2ID, ['memory_cost' => 1024, 'time_cost' => 2, 'threads' => 1]),
        ]);
    }

    private function assertLimites(int $remoto, int $local): void
    {
        $config = $this->base->table('cfg_asistencias')->where('id', 1)->get()->getRow();
        self::assertSame([$remoto, $local, '2026-01'], [(int) $config->max_intentos_remotos, (int) $config->max_intentos_locales, $config->periodo_activo]);
    }
}
