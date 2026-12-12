<?php

use App\Libraries\AuthenticatedSession;
use App\Libraries\GeneradorPDF;
use App\Libraries\RutasArchivos;
use App\Models\AprobacionesFotoModel;
use App\Models\CtrlAcreditacionesModel;
use App\Models\UsuarioModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;

final class ArchivosPrivadosTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const PERIODO = '2099-99';
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    private const PDF = "%PDF-1.4\n%%EOF\n";

    /** @var list<string> */
    private array $archivos = [];

    /** @var list<string> */
    private array $directoriosNuevos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            if (is_file($archivo)) {
                unlink($archivo);
            }
        }
        foreach (array_reverse($this->directoriosNuevos) as $directorio) {
            if (is_dir($directorio) && scandir($directorio) === ['.', '..']) {
                rmdir($directorio);
            }
        }
        parent::tearDown();
    }

    public function testPerfilSinSesionEsDenegado(): void
    {
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('usuario/foto/1')->assertStatus(401);
    }

    public static function accesoPerfil(): array
    {
        return [
            'titular' => ['USER', true, 200],
            'usuario ajeno' => ['USER', false, 404],
            'operador' => ['OPERADOR', false, 200],
            'administrador' => ['ADMIN', false, 200],
            'rol sin permiso' => ['OTRO', false, 403],
        ];
    }

    #[DataProvider('accesoPerfil')]
    public function testAccesoYEntregaDePerfil(string $rol, bool $titular, int $estado): void
    {
        $id = random_int(1000000000, 1900000000);
        $foto = base64_decode(self::PNG, true);
        $this->crearArchivo(RutasArchivos::rutaFotoPerfil($id), $foto);
        $this->simularPersona($id);

        $response = $this->autenticado($rol, $titular ? $id : 25)->get('usuario/foto/' . $id);
        $response->assertStatus($estado);
        if ($estado === 200) {
            $this->assertArchivoPrivado($response, 'image/png', 'foto.png', $foto);
        }
    }

    public function testPerfilAusenteNoSeSirve(): void
    {
        do {
            $id = random_int(1000000000, 1900000000);
        } while (is_file(RutasArchivos::rutaFotoPerfil($id)));

        $this->simularPersona($id);
        $this->autenticado('USER', $id)->get('usuario/foto/' . $id)->assertStatus(404);
    }

    public function testPerfilInactivoNoSeSirveAunqueExistaElArchivo(): void
    {
        $id = random_int(1000000000, 1900000000);
        $this->crearArchivo(RutasArchivos::rutaFotoPerfil($id), base64_decode(self::PNG, true));
        $this->simularPersona($id, 'B');

        $this->autenticado('OPERADOR', 25)->get('usuario/foto/' . $id)->assertStatus(404);
    }

    public function testNoSirveUnArchivoQueNoSeaPngOJpegComoFoto(): void
    {
        $id = random_int(1000000000, 1900000000);
        $this->crearArchivo(RutasArchivos::rutaFotoPerfil($id), '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->simularPersona($id);

        $this->autenticado('USER', $id)->get('usuario/foto/' . $id)->assertStatus(404);
    }

    public static function accesoComprobantes(): array
    {
        return [
            'titular de verificación remota' => ['USER', 10, 'A', 200],
            'titular de verificación presencial' => ['USER', 10, 'P', 200],
            'usuario ajeno' => ['USER', 11, 'A', 404],
            'operador que verificó' => ['OPERADOR', 20, 'P', 200],
            'operador que registró' => ['OPERADOR', 20, 'R', 200],
            'administrador que cambió la foto' => ['ADMIN', 20, 'C', 200],
            'operador ajeno' => ['OPERADOR', 21, 'P', 404],
            'administrador ajeno' => ['ADMIN', 21, 'P', 404],
            'intento fallido' => ['USER', 10, 'F', 404],
        ];
    }

    #[DataProvider('accesoComprobantes')]
    public function testAccesoYEntregaDeComprobante(string $rol, int $idSesion, string $resultado, int $estado): void
    {
        $nombre = GeneradorPDF::generarNombreComprobante();
        $this->crearArchivo(RutasArchivos::rutaComprobante(self::PERIODO, $nombre), self::PDF);
        $this->simularAcreditacion($resultado, null, $nombre);

        $response = $this->autenticado($rol, $idSesion)->get('verificacion/comprobante/1');
        $response->assertStatus($estado);
        if ($estado === 200) {
            $this->assertArchivoPrivado($response, 'application/pdf', 'comprobante.pdf', self::PDF);
        }
    }

    public function testComprobanteAusenteNoSeSirve(): void
    {
        $this->simularAcreditacion('A', null, GeneradorPDF::generarNombreComprobante());
        $this->autenticado('USER', 10)->get('verificacion/comprobante/1')->assertStatus(404);
    }

    public function testAntecedenteDeOtroTitularNoSeSirve(): void
    {
        $nombre = GeneradorPDF::generarNombreFotoAntecedente();
        $this->crearArchivo(RutasArchivos::rutaAntecedente(self::PERIODO, $nombre), base64_decode(self::PNG, true));
        $this->simularAcreditacion('P', $nombre, null);

        $this->autenticado('USER', 11)->get('mis-verificaciones/verificacion/foto/1')->assertStatus(404);
    }

    public function testTitularPuedeVerSuAntecedente(): void
    {
        $nombre = GeneradorPDF::generarNombreFotoAntecedente();
        $foto = base64_decode(self::PNG, true);
        $this->crearArchivo(RutasArchivos::rutaAntecedente(self::PERIODO, $nombre), $foto);
        $this->simularAcreditacion('P', $nombre, null);

        $this->assertArchivoPrivado($this->autenticado('USER', 10)->get('mis-verificaciones/verificacion/foto/1'), 'image/png', 'foto.png', $foto);
    }

    public static function accesoAprobacion(): array
    {
        return [
            'administrador generador' => ['ADMIN', 30, AprobacionesFotoModel::ESTADO_PENDIENTE, 200],
            'otro administrador' => ['ADMIN', 31, AprobacionesFotoModel::ESTADO_PENDIENTE, 404],
            'solicitud rechazada' => ['ADMIN', 30, AprobacionesFotoModel::ESTADO_RECHAZADA, 404],
            'operador sin permiso' => ['OPERADOR', 30, AprobacionesFotoModel::ESTADO_PENDIENTE, 403],
        ];
    }

    #[DataProvider('accesoAprobacion')]
    public function testAccesoDeFotoPendiente(string $rol, int $idSesion, string $estado, int $codigo): void
    {
        $tokenId = random_int(1000000000, 1900000000);
        $nombre = bin2hex(random_bytes(16)) . '.jpg';
        $foto = base64_decode(self::PNG, true);
        $this->crearArchivo(RutasArchivos::rutaFotoPendiente($tokenId, $nombre), $foto);
        $model = $this->createMock(AprobacionesFotoModel::class);
        $model->method('find')->with(1)->willReturn((object) [
            'id_token' => $tokenId,
            'id_admin_generador' => 30,
            'foto_nombre' => $nombre,
            'estado' => $estado,
        ]);
        Factories::injectMock('models', AprobacionesFotoModel::class, $model);

        $response = $this->autenticado($rol, $idSesion)->get('admin/aprobaciones/ver-foto/1');
        $response->assertStatus($codigo);
        if ($codigo === 200) {
            // La cabecera corresponde al contenido, no al sufijo guardado.
            $this->assertArchivoPrivado($response, 'image/png', 'foto.png', $foto);
        }
    }

    public function testValidaComponentesYContencionDeRutas(): void
    {
        $this->assertNull(RutasArchivos::rutaComprobante('2099-..', 'foto.pdf'));
        $this->assertNull(RutasArchivos::rutaComprobante(self::PERIODO, 'comprobante.pdf.php'));
        $this->assertNull(RutasArchivos::rutaAntecedente(self::PERIODO, '../foto.png'));
        $this->assertNull(RutasArchivos::rutaFotoPendiente(1, 'sub\\foto.jpg'));
        $this->assertNull(RutasArchivos::archivoLegible(FCPATH . 'index.php'));
    }

    public function testUnNombreRepetidoNoSobrescribeElArchivoExistente(): void
    {
        $ruta = RutasArchivos::rutaComprobante(self::PERIODO, GeneradorPDF::generarNombreComprobante());
        $this->crearArchivo($ruta, self::PDF);

        $this->assertFalse(RutasArchivos::guardarNuevo($ruta, 'otro contenido'));
        $this->assertSame(self::PDF, file_get_contents($ruta));
    }

    public function testGeneraComprobanteDesdeAntecedentePrivado(): void
    {
        $foto = RutasArchivos::rutaAntecedente(self::PERIODO, GeneradorPDF::generarNombreFotoAntecedente());
        $pdf = RutasArchivos::rutaComprobante(self::PERIODO, GeneradorPDF::generarNombreComprobante());
        $this->crearArchivo($foto, base64_decode(self::PNG, true));
        $this->registrarArchivoNuevo($pdf);

        $this->assertTrue(GeneradorPDF::generarComprobantePDF([
            'ruta_foto' => $foto,
            'ruta_pdf' => $pdf,
            'nombre_completo' => 'Persona de prueba',
            'curp' => 'N/A',
            'rfc' => 'N/A',
            'face_id' => 'N/A',
            'periodo' => self::PERIODO,
            'fecha_hora' => '01/01/2099 00:00:00',
        ]));
        $this->assertStringStartsWith('%PDF-', file_get_contents($pdf));
    }

    private function autenticado(string $rol, int $id): self
    {
        $sesion = $this->createStub(AuthenticatedSession::class);
        $sesion->method('validar')->willReturn(true);
        Services::injectMock('authenticatedSession', $sesion);

        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->withSession(['logged_in' => true, 'rol' => $rol, 'id_usuario' => $id]);
    }

    private function simularPersona(int $id, string $estado = 'A'): void
    {
        $model = $this->createMock(UsuarioModel::class);
        $model->method('find')->with($id)->willReturn((object) ['user_state' => $estado, 'role' => 'USER']);
        Factories::injectMock('models', UsuarioModel::class, $model);
    }

    private function simularAcreditacion(string $resultado, ?string $foto, ?string $pdf): void
    {
        $model = $this->createMock(CtrlAcreditacionesModel::class);
        $model->method('find')->with(1)->willReturn((object) [
            'usuario_id' => 10,
            'operario_id' => 20,
            'periodo_numero' => self::PERIODO,
            'exito' => $resultado,
            'pdf_nombre' => $pdf,
            'foto_nombre' => $foto,
        ]);
        Factories::injectMock('models', CtrlAcreditacionesModel::class, $model);
    }

    private function assertArchivoPrivado(TestResponse $response, string $tipo, string $nombre, string $bytes): void
    {
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', $tipo);
        $response->assertHeader('Cache-Control', 'no-store, private');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Disposition', 'inline; filename="' . $nombre . '"');
        $this->assertSame($bytes, $response->response()->getBody());
    }

    private function crearArchivo(string $ruta, string $bytes): void
    {
        $this->registrarArchivoNuevo($ruta);
        $this->assertTrue(RutasArchivos::guardarNuevo($ruta, $bytes));
    }

    private function registrarArchivoNuevo(string $ruta): void
    {
        $this->assertFileDoesNotExist($ruta);
        $this->archivos[] = $ruta;
        $directorios = [];
        for ($dir = dirname($ruta); !is_dir($dir); $dir = dirname($dir)) {
            $directorios[] = $dir;
        }
        array_push($this->directoriosNuevos, ...array_reverse($directorios));
    }
}
