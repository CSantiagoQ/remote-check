<?php

declare(strict_types=1);

use App\Models\UsuarioModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class UsuarioCredencialesTest extends CIUnitTestCase
{
    private const CORREO = 'cuenta@example.invalid';
    private const CLAVE = '123';

    private BaseConnection $dbAislada;
    private UsuarioModel $usuarios;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dbAislada = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBDebug' => true], false);
        $this->dbAislada->query('CREATE TABLE users (
            user_id INTEGER PRIMARY KEY, email TEXT NOT NULL, user_names TEXT NOT NULL,
            role TEXT NOT NULL, user_state TEXT NOT NULL, password TEXT NOT NULL
        )');
        $this->usuarios = new UsuarioModel($this->dbAislada);
    }

    protected function tearDown(): void
    {
        $this->dbAislada->close();
        parent::tearDown();
    }

    public function testAceptaLaContraseñaOriginalConArgon2idYSinDevolverElHash(): void
    {
        $this->crearCuenta($this->argon2id());

        $usuario = $this->usuarios->validarCredenciales(self::CORREO, self::CLAVE);

        $this->assertNotNull($usuario);
        $this->assertSame('USER', $usuario->role);
        $this->assertObjectNotHasProperty('password', $usuario);
    }

    public function testRechazaContraseñaIncorrectaHashComoContraseñaYCuentaInexistente(): void
    {
        $hash = $this->argon2id();
        $this->crearCuenta($hash);

        $this->assertNull($this->usuarios->validarCredenciales(self::CORREO, 'incorrecta'));
        $this->assertNull($this->usuarios->validarCredenciales(self::CORREO, $hash));
        $this->assertNull($this->usuarios->validarCredenciales('otra@example.invalid', self::CLAVE));
    }

    public function testRechazaTextoClaroYOtrosAlgoritmosSinCompatibilidadHeredada(): void
    {
        $this->crearCuenta(self::CLAVE);
        $this->assertNull($this->usuarios->validarCredenciales(self::CORREO, self::CLAVE));

        $this->dbAislada->table('users')->update(['password' => password_hash(self::CLAVE, PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->assertNull($this->usuarios->validarCredenciales(self::CORREO, self::CLAVE));
    }

    public function testRechazaUnaCuentaInactivaOUnCorreoActivoAmbiguo(): void
    {
        $hash = $this->argon2id();
        $this->crearCuenta($hash, 'I');
        $this->assertNull($this->usuarios->validarCredenciales(self::CORREO, self::CLAVE));

        $this->crearCuenta($hash);
        $this->crearCuenta($hash);
        $this->assertNull($this->usuarios->validarCredenciales(self::CORREO, self::CLAVE));
    }

    private function argon2id(): string
    {
        if (!in_array('argon2id', password_algos(), true)) {
            self::markTestSkipped('Este PHP no dispone de Argon2id.');
        }
        return password_hash(self::CLAVE, PASSWORD_ARGON2ID);
    }

    private function crearCuenta(string $password, string $estado = 'A'): void
    {
        $this->dbAislada->table('users')->insert([
            'email' => self::CORREO, 'user_names' => 'Cuenta sintética',
            'role' => 'USER', 'user_state' => $estado, 'password' => $password,
        ]);
    }
}
