<?php

declare(strict_types=1);

use App\Libraries\ReferenciaFacial;
use App\Libraries\RutasArchivos;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Libraries\EscenarioReferencia;

final class ReferenciaFacialTest extends CIUnitTestCase
{
    use EscenarioReferencia;

    public function testUnRegistroDejaSoloElRostroGuardadoEnUsers(): void
    {
        $persona = $this->crearPersona();

        $resultado = $this->guardar($persona, 'R', 25);

        self::assertTrue($resultado['success']);
        $actual = $this->persona((int) $persona->user_id);
        self::assertSame([$actual->face_id => (string) $persona->user_id], $this->coleccion->rostros);
        self::assertSame(['S', self::PERIODO, $resultado['intento_id']], [$actual->verified, $actual->verified_period, (int) $actual->last_attendance_id]);
        [$intento] = $this->historial((int) $persona->user_id);
        self::assertSame(['R', $actual->face_id, 25], [$intento->exito, $intento->face_id, (int) $intento->operario_id]);
        self::assertFileExists(RutasArchivos::rutaAntecedente(self::PERIODO, $intento->foto_nombre));
        self::assertFileExists(RutasArchivos::rutaComprobante(self::PERIODO, $intento->pdf_nombre));
        self::assertStringEqualsFile(RutasArchivos::rutaFotoPerfil((int) $persona->user_id), self::foto());
        self::assertSame(1, $this->coleccion->comandos[0]['MaxFaces']);
    }

    public function testUnCambioBorraElRostroAnteriorDespuesDeGuardar(): void
    {
        $persona = $this->crearPersona('anterior');
        $rostroAlConfirmar = null;

        $resultado = $this->guardar($persona, 'C', alGuardar: function () use (&$rostroAlConfirmar): bool {
            $rostroAlConfirmar = $this->coleccion->rostros['anterior'] ?? null;
            return true;
        });

        self::assertTrue($resultado['success']);
        self::assertNotNull($rostroAlConfirmar);
        self::assertSame([$resultado['face_id']], array_keys($this->coleccion->rostros));
    }

    public static function borradosFallidos(): array
    {
        return ['error de AWS' => [true], 'rechazo dentro de una respuesta correcta' => [false]];
    }

    #[DataProvider('borradosFallidos')]
    public function testSiNoSeBorraElRostroAnteriorSeGuardaYQuedaRegistradoComoPendiente(bool $errorAws): void
    {
        $persona = $this->crearPersona('anterior');
        if ($errorAws) {
            $this->coleccion->fallos = ['DeleteFaces'];
        } else {
            $this->coleccion->rechazos = ['anterior' => 'ASSOCIATED_TO_AN_EXISTING_USER'];
        }

        $resultado = $this->guardar($persona, 'C');

        self::assertTrue($resultado['success']);
        self::assertSame($resultado['face_id'], $this->persona((int) $persona->user_id)->face_id);
        $this->assertLogged('error', "Rostro pendiente de borrado en Rekognition (face_id: anterior, usuario: {$persona->user_id}). Ejecute php spark rekognition:limpiar-rostros.");
    }

    public static function fallosPosteriores(): array
    {
        return [
            'archivo' => ['archivo', 'No se pudo guardar la imagen privada de antecedentes.'],
            'foto de perfil' => ['perfil', 'no se pudo actualizar la foto de perfil.'],
            'historial' => ['historial', 'no se registró el historial.'],
            'usuario' => ['usuario', 'la persona cambió durante el proceso.'],
            'solicitud' => ['solicitud', 'la solicitud cambió durante el proceso.'],
            'confirmación' => ['confirmacion', 'FOREIGN KEY constraint failed'],
        ];
    }

    #[DataProvider('fallosPosteriores')]
    public function testUnFalloPosteriorConservaLaReferenciaAnteriorYRetiraElRostroNuevo(string $fallo, string $motivo): void
    {
        $persona = $this->crearPersona('anterior');
        $id = (int) $persona->user_id;
        $rutaPerfil = RutasArchivos::rutaFotoPerfil($id);
        $fotoAnterior = self::foto(0xFFFFFF);
        if ($fallo === 'perfil') {
            mkdir($rutaPerfil, 0700, true);
        } else {
            RutasArchivos::guardarNuevo($rutaPerfil, $fotoAnterior);
        }
        match ($fallo) {
            'archivo' => RutasArchivos::guardarNuevo(dirname(RutasArchivos::rutaAntecedente(self::PERIODO, 'a.png')), 'bloqueo'),
            'historial' => $this->base->query("CREATE TRIGGER falla BEFORE INSERT ON db_asistencias_history BEGIN SELECT RAISE(ABORT, 'fallo'); END"),
            'usuario' => $this->base->query("CREATE TRIGGER falla BEFORE UPDATE ON db_users BEGIN SELECT RAISE(ABORT, 'fallo'); END"),
            'confirmacion' => $this->exigirConfirmacionImposible(),
            default => null,
        };
        $archivosPrevios = $this->rutasPrivadas();

        $resultado = $this->guardar($persona, 'C', alGuardar: static fn (): bool => $fallo !== 'solicitud');

        self::assertFalse($resultado['success']);
        $this->assertLogContains('error', $motivo);
        self::assertSame(['anterior'], array_keys($this->coleccion->rostros));
        self::assertEquals($persona, $this->persona($id));
        self::assertSame([], $this->historial($id));
        self::assertSame([], array_filter(array_diff($this->rutasPrivadas(), $archivosPrevios), is_file(...)));
        if ($fallo !== 'perfil') {
            self::assertStringEqualsFile($rutaPerfil, $fotoAnterior);
        }
    }

    public function testSiTampocoSeBorraElRostroNuevoQuedaRegistradoComoPendiente(): void
    {
        $persona = $this->crearPersona();
        $this->coleccion->fallos = ['DeleteFaces'];

        $resultado = $this->guardar($persona, 'R', alGuardar: static fn (): bool => false);

        self::assertFalse($resultado['success']);
        $this->assertLogged('error', "Rostro pendiente de borrado en Rekognition (face_id: nuevo-1, usuario: {$persona->user_id}). Ejecute php spark rekognition:limpiar-rostros.");
        self::assertFileDoesNotExist(RutasArchivos::rutaFotoPerfil((int) $persona->user_id));
    }

    public function testUnaSolicitudSimultaneaNoReemplazaALaQueYaGuardo(): void
    {
        $lectura = $this->crearPersona('anterior');

        $primera = $this->guardar($lectura, 'C');
        $segunda = $this->guardar($lectura, 'C');

        self::assertTrue($primera['success']);
        self::assertFalse($segunda['success']);
        self::assertSame([$primera['face_id']], array_keys($this->coleccion->rostros));
        self::assertSame($primera['face_id'], $this->persona((int) $lectura->user_id)->face_id);
        self::assertCount(1, $this->historial((int) $lectura->user_id));
    }

    public function testUnFalloNoImpideElSiguienteGuardado(): void
    {
        $this->base->query("CREATE TRIGGER falla BEFORE INSERT ON db_asistencias_history WHEN NEW.exito = 'C' BEGIN SELECT RAISE(ABORT, 'fallo'); END");

        self::assertFalse($this->guardar($this->crearPersona('anterior'), 'C')['success']);
        self::assertTrue($this->guardar($this->crearPersona(), 'R')['success']);
    }

    public function testUnErrorAlIndexarNoCambiaNada(): void
    {
        $persona = $this->crearPersona('anterior');
        $this->coleccion->fallos = ['IndexFaces'];

        self::assertSame('aws', $this->guardar($persona, 'C')['razon']);
        self::assertEquals($persona, $this->persona((int) $persona->user_id));
        self::assertCount(1, $this->coleccion->comandos);
    }

    private function guardar(object $persona, string $resultado, ?int $operario = null, ?callable $alGuardar = null): array
    {
        return (new ReferenciaFacial($this->coleccion->cliente(), 'coleccion'))
            ->guardar($persona, self::foto(), self::PERIODO, $resultado, $operario, $alGuardar);
    }

    private function exigirConfirmacionImposible(): void
    {
        $this->base->query('DROP TABLE db_asistencias_history');
        $this->base->query('CREATE TABLE db_asistencias_history (id INTEGER PRIMARY KEY, usuario_id INTEGER
            REFERENCES db_personas_confirmadas (user_id) DEFERRABLE INITIALLY DEFERRED, operario_id INTEGER,
            periodo_numero TEXT, exito TEXT, contador_fallos INTEGER, foto_nombre TEXT, face_id TEXT, pdf_nombre TEXT)');
    }
}
