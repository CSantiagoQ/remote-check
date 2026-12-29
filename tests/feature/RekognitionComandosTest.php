<?php

declare(strict_types=1);

use App\Commands\IndexarFotos;
use App\Commands\LimpiarRostros;
use App\Libraries\RutasArchivos;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockInputOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Libraries\ColeccionSimulada;
use Tests\Support\Libraries\EscenarioReferencia;

final class RekognitionComandosTest extends CIUnitTestCase
{
    use EscenarioReferencia;

    private string $salida = '';

    public function testIndexarSinEjecutarSoloInforma(): void
    {
        $persona = $this->crearPersona();
        $ruta = $this->dejarFoto($persona->user_id . '.png');

        self::assertSame(EXIT_SUCCESS, $this->indexar([]));

        self::assertStringContainsString("Por procesar: {$persona->user_id}.png -> registro del usuario {$persona->user_id}", $this->salida);
        self::assertSame([], $this->coleccion->comandos);
        self::assertFileExists($ruta);
        self::assertEquals($persona, $this->persona((int) $persona->user_id));
    }

    public static function referencias(): array
    {
        return [
            'persona nueva con PNG' => [null, 'png', 'R'],
            'reemplazo con JPG' => ['anterior', 'jpg', 'C'],
            'reemplazo con extensión JPEG en mayúsculas' => ['anterior', 'JPEG', 'C'],
        ];
    }

    #[DataProvider('referencias')]
    public function testIndexarGuardaLaReferenciaVerificaALaPersonaYBorraElOriginal(?string $anterior, string $extension, string $resultado): void
    {
        $persona = $this->crearPersona($anterior);
        $id = (int) $persona->user_id;
        $ruta = $this->dejarFoto("{$id}.{$extension}", self::foto(0, $extension === 'png' ? 'png' : 'jpeg'));

        self::assertSame(EXIT_SUCCESS, $this->indexar());

        $actual = $this->persona($id);
        self::assertSame([$actual->face_id => (string) $id], $this->coleccion->rostros);
        self::assertSame(['S', self::PERIODO], [$actual->verified, $actual->verified_period]);
        [$intento] = $this->historial($id);
        self::assertSame([$resultado, null], [$intento->exito, $intento->operario_id]);
        self::assertSame((int) $actual->last_attendance_id, (int) $intento->id);
        self::assertFileExists(RutasArchivos::rutaComprobante(self::PERIODO, $intento->pdf_nombre));
        self::assertSame(
            $extension === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG,
            getimagesize(RutasArchivos::rutaFotoPerfil($id))[2],
        );
        self::assertFileDoesNotExist($ruta);
    }

    public static function omisiones(): array
    {
        return [
            'inactiva' => [['user_state' => 'B'], 'no existe o está inactiva'],
            'verificada' => [['verified' => 'S', 'verified_period' => self::PERIODO], 'ya está verificada'],
            'pendiente' => [[], 'pendiente de aprobación'],
            'duplicada' => [[], 'más de una foto'],
            'dañada' => [[], 'Formato de imagen no permitido'],
        ];
    }

    #[DataProvider('omisiones')]
    public function testIndexarOmiteSinLlamarAAwsYConservaElOriginal(array $datos, string $motivo): void
    {
        $persona = $this->crearPersona(null, $datos);
        $id = (int) $persona->user_id;
        $caso = $this->dataName();
        $ruta = $this->dejarFoto("{$id}.png", $caso === 'dañada' ? 'no es una imagen' : null);
        if ($caso === 'duplicada') {
            $this->dejarFoto("{$id}.jpg", self::foto(0, 'jpeg'));
        }
        if ($caso === 'pendiente') {
            $this->base->table('aprobaciones_fotos')->insert(['id_usuario' => $id, 'estado' => 'pendiente']);
        }

        self::assertSame(EXIT_SUCCESS, $this->indexar());

        self::assertStringContainsString($motivo, $this->salida);
        self::assertSame([], $this->coleccion->comandos);
        self::assertFileExists($ruta);
        self::assertEquals($persona, $this->persona($id));
    }

    public function testIndexarConservaElOriginalSiHayVariosRostrosOFallaElGuardado(): void
    {
        $persona = $this->crearPersona('anterior');
        $ruta = $this->dejarFoto($persona->user_id . '.png');
        $this->coleccion->detectados = [ColeccionSimulada::rostro(), ColeccionSimulada::rostro(0.1)];

        self::assertSame(EXIT_ERROR, $this->indexar());
        self::assertStringContainsString('más de un rostro', $this->salida);
        self::assertCount(1, $this->coleccion->comandos);

        $this->coleccion->detectados = [];
        $this->base->query("CREATE TRIGGER falla BEFORE UPDATE ON db_users BEGIN SELECT RAISE(ABORT, 'fallo'); END");
        self::assertSame(EXIT_ERROR, $this->indexar());

        self::assertFileExists($ruta);
        self::assertSame(['anterior'], array_keys($this->coleccion->rostros));
        self::assertEquals($persona, $this->persona((int) $persona->user_id));
    }

    public function testIndexarSeDetieneSinPeriodoActivo(): void
    {
        $this->base->table('cfg_asistencias')->where('id', 1)->update(['periodo_activo' => null]);
        $persona = $this->crearPersona();
        $ruta = $this->dejarFoto($persona->user_id . '.png');

        self::assertSame(EXIT_ERROR, $this->indexar());
        self::assertFileExists($ruta);
    }

    public function testLimpiarSinEjecutarSoloInforma(): void
    {
        $this->crearSobrantes();

        self::assertSame(EXIT_SUCCESS, $this->limpiar([]));

        self::assertStringContainsString('Sobrantes: 3', $this->salida);
        self::assertStringContainsString('sobrante-1 (ExternalImageId: 7)', $this->salida);
        self::assertCount(5, $this->coleccion->rostros);
    }

    public function testLimpiarBorraSoloLosQueSiguenSobrandoDespuesDeEsperar(): void
    {
        $this->crearSobrantes();
        $enCurso = $this->crearPersona();
        $espera = null;

        self::assertSame(EXIT_SUCCESS, $this->limpiar(['ejecutar' => null], 's', function (int $segundos) use (&$espera, $enCurso): void {
            $espera = $segundos;
            $this->base->table('users')->where('user_id', $enCurso->user_id)->update(['face_id' => 'sobrante-2']);
        }));

        self::assertSame(120, $espera);
        self::assertSame(['registrado-1', 'registrado-2', 'sobrante-2'], array_keys($this->coleccion->rostros));
        self::assertStringContainsString('Rostros eliminados: 2', $this->salida);
    }

    public function testLimpiarNoBorraSinConfirmacion(): void
    {
        $this->crearSobrantes();

        self::assertSame(EXIT_SUCCESS, $this->limpiar(['ejecutar' => null], ''));

        self::assertCount(5, $this->coleccion->rostros);
    }

    public function testLimpiarSeDetieneSiLaBaseNoCorrespondeALaColeccion(): void
    {
        $this->crearPersona('de-otro-entorno');
        $this->coleccion->rostros = ['ajeno-1' => '1', 'ajeno-2' => '2'];

        self::assertSame(EXIT_ERROR, $this->limpiar());

        self::assertCount(2, $this->coleccion->rostros);
    }

    public function testLimpiarSeDetieneSiNingunaPersonaTieneRostro(): void
    {
        $this->coleccion->rostros = ['ajeno-1' => '1'];

        self::assertSame(EXIT_ERROR, $this->limpiar());

        self::assertCount(1, $this->coleccion->rostros);
    }

    public function testLimpiarInformaLosBorradosQueFallan(): void
    {
        $this->crearSobrantes();
        $this->coleccion->rechazos = ['sobrante-3' => 'ASSOCIATED_TO_AN_EXISTING_USER'];

        self::assertSame(EXIT_ERROR, $this->limpiar(['ejecutar' => null], 's'));

        self::assertStringContainsString('Rostros eliminados: 2', $this->salida);
        self::assertStringContainsString('No se pudo eliminar sobrante-3', $this->salida);
    }

    private function crearSobrantes(): void
    {
        $this->crearPersona('registrado-1');
        $this->crearPersona('registrado-2');
        $this->coleccion->rostros += ['sobrante-1' => '7', 'sobrante-2' => '8', 'sobrante-3' => '9'];
    }

    private function dejarFoto(string $nombre, ?string $contenido = null): string
    {
        $ruta = RutasArchivos::directorioFotosNoCargadas() . $nombre;
        self::assertTrue(RutasArchivos::guardarNuevo($ruta, $contenido ?? self::foto()));

        return $ruta;
    }

    private function indexar(array $params = ['ejecutar' => null]): int
    {
        return $this->capturar([], fn (): int => (new IndexarFotos(service('logger'), service('commands'), $this->coleccion->cliente()))->run($params));
    }

    private function limpiar(array $params = ['ejecutar' => null], ?string $respuesta = null, ?Closure $esperar = null): int
    {
        return $this->capturar($respuesta === null ? [] : [$respuesta], fn (): int => (new LimpiarRostros(
            service('logger'),
            service('commands'),
            $this->coleccion->cliente(),
            $esperar ?? static function (): void {
            },
        ))->run($params));
    }

    private function capturar(array $entradas, Closure $comando): int
    {
        $io = new MockInputOutput();
        $io->setInputs($entradas);
        CLI::setInputOutput($io);
        try {
            return $comando();
        } finally {
            $this->salida = $io->getOutput();
            CLI::resetInputOutput();
        }
    }
}
