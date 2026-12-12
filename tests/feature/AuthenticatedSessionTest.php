<?php

declare(strict_types=1);

use App\Libraries\AuthenticatedSession;
use App\Models\AuthSessionModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\SessionPolicy;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;

final class AuthenticatedSessionTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const CLAVE = 'clave-de-sesion-de-prueba';

    private int $ahora = 10000;
    private BaseConnection $basePruebas;
    private AuthSessionModel $registro;
    private AuthenticatedSession $sesiones;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePruebas = Database::connect('tests', false);
        $this->prepararEsquemaDePrueba();
        $this->registro = new AuthSessionModel($this->basePruebas);
        $this->sesiones = new AuthenticatedSession($this->registro, new SessionPolicy(), fn (): int => $this->ahora);
        Services::injectMock('authenticatedSession', $this->sesiones);
    }

    protected function tearDown(): void
    {
        if (isset($this->basePruebas)) {
            $this->basePruebas->close();
        }
        parent::tearDown();
    }

    public static function limites(): array
    {
        return [['ADMIN', 900], ['OPERADOR', 1800], ['USER', 1800]];
    }

    #[DataProvider('limites')]
    public function testActividadPermitidaRenuevaYElVencimientoEsEstricto(string $rol, int $limite): void
    {
        $vencimientoInicial = $this->ahora + 1;
        $this->registrar(self::CLAVE, $vencimientoInicial);
        session()->set($this->datosDeSesion($rol));

        $this->assertTrue($this->sesiones->validar($this->solicitud()));
        $esperado = $this->ahora + $limite;
        $this->assertSame($esperado, $this->vencimiento(self::CLAVE));
        $this->ahora = $esperado;
        $this->assertFalse($this->sesiones->validar($this->solicitud()));
        $this->assertNull(session()->get('logged_in'));
    }

    public function testConsultasPasivasYPrefetchNuncaRenuevanLaSesion(): void
    {
        $vence = $this->ahora + 1;
        $this->registrar(self::CLAVE, $vence);
        session()->set($this->datosDeSesion('USER'));

        foreach ([
            ['X-Session-Activity' => 'passive'],
            ['Sec-Fetch-Dest' => 'image'],
            ['Sec-Purpose' => 'prefetch'],
        ] as $cabeceras) {
            $this->assertTrue($this->sesiones->validar($this->solicitud($cabeceras)));
            $this->assertSame($vence, $this->vencimiento(self::CLAVE));
        }
        $this->ahora = $vence;
        $this->assertFalse($this->sesiones->validar($this->solicitud(['X-Session-Activity' => 'passive'])));
    }

    public function testPermisoDenegadoNoRenuevaYLaSesionVencidaResponde401(): void
    {
        $vence = $this->ahora + 1;
        $this->registrar(self::CLAVE, $vence);
        $datos = $this->datosDeSesion('USER');

        $this->withSession($datos)->withHeaders(['Accept' => 'application/json'])
            ->get('admin/periodos')->assertStatus(403);
        $this->assertSame($vence, $this->vencimiento(self::CLAVE));

        $this->ahora = $vence;
        $this->withSession($datos)->get('admin/periodos')->assertStatus(401);
    }

    public function testAuthYPermissionRechazanSesionesAnterioresSinRegistro(): void
    {
        Services::resetSingle('security');
        $datos = ['logged_in' => true, 'rol' => 'ADMIN', 'id_usuario' => 1];
        $key = config('Security')->tokenName;
        $token = str_repeat('a', 32);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->withSession($datos + [$key => $token])
            ->post('logout-all', [$key => $token])->assertStatus(401);
        $this->withSession($datos)->get('admin/periodos')->assertStatus(401);
    }

    public function testCuentaSoloSesionesPropiasVigentesYRevocaSegunElAlcance(): void
    {
        $this->registrar(self::CLAVE, $this->ahora + 90);
        $this->registrar('otra', $this->ahora + 90);
        $this->registrar('vencida', $this->ahora);
        $this->registrar('ajena', $this->ahora + 90, 2);
        session()->set($this->datosDeSesion('ADMIN'));
        $this->assertSame(1, $this->sesiones->otrasSesionesAdmin());

        $this->sesiones->cerrar();
        $this->assertNull(session()->get('logged_in'));
        $this->assertFalse($this->registro->validar(1, hash('sha256', self::CLAVE), $this->ahora, $this->ahora + 200));

        session()->set(['auth_session_key' => 'otra'] + $this->datosDeSesion('OPERADOR'));
        $this->assertTrue($this->sesiones->validar($this->solicitud()));
        $this->assertSame(0, $this->sesiones->otrasSesionesAdmin());

        $this->registrar('tercera', $this->ahora + 90);
        $this->sesiones->cerrar(true);
        $this->assertNull(session()->get('logged_in'));
        $this->assertFalse($this->registro->validar(1, hash('sha256', 'otra'), $this->ahora, null));
        $this->assertFalse($this->registro->validar(1, hash('sha256', 'tercera'), $this->ahora, null));
        $this->assertTrue($this->registro->validar(2, hash('sha256', 'ajena'), $this->ahora, null));
    }

    private function prepararEsquemaDePrueba(): void
    {
        $forge = Database::forge($this->basePruebas);
        $forge->addField(['user_id' => ['type' => 'INT']])->addKey('user_id', true)->createTable('users');

        $forge->addField([
            'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'user_id'    => ['type' => 'INT'],
            'expires_at' => ['type' => 'BIGINT'],
        ])->addKey('token_hash', true)
            ->addKey(['user_id', 'expires_at'])
            ->addForeignKey('user_id', 'users', 'user_id', '', 'CASCADE')
            ->createTable('auth_sessions');

        $this->basePruebas->table('users')->insertBatch([['user_id' => 1], ['user_id' => 2]]);
    }

    private function registrar(string $clave, int $vence, int $usuario = 1): void
    {
        $this->registro->registrar($usuario, hash('sha256', $clave), $this->ahora, $vence);
    }

    private function vencimiento(string $clave): int
    {
        $fila = $this->basePruebas->table('auth_sessions')
            ->where('token_hash', hash('sha256', $clave))->get()->getRowArray();

        return (int) $fila['expires_at'];
    }

    private function datosDeSesion(string $rol): array
    {
        return ['id_usuario' => 1, 'rol' => $rol, 'logged_in' => true, 'auth_session_key' => self::CLAVE];
    }

    private function solicitud(array $cabeceras = []): RequestInterface
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getMethod')->willReturn('GET');
        $request->method('getHeaderLine')->willReturnCallback(fn (string $nombre): string => $cabeceras[$nombre] ?? '');

        return $request;
    }
}
