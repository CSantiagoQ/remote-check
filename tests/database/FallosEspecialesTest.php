<?php

declare(strict_types=1);

use App\Models\CtrlAcreditacionesModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FallosEspecialesTest extends TestCase
{
    public function testLosFallosDelRegistroPresencialNoConsumenNiReinicianOtrosCupos(): void
    {
        $db = $this->crearHistorial();
        try {
            $modelo = new CtrlAcreditacionesModel($db);

            $insertar = function (string $tipo, ?int $operario, int $segundo, int $persona = 7, string $periodo = '2040-01') use ($db): void {
                $this->insertarIntento($db, $tipo, $operario, $segundo, 1, $persona, $periodo);
            };
            $insertar('X', null, 1);
            $insertar('F', null, 2);
            self::assertSame(1, $modelo->contarFallosConsecutivos(7, '2040-01'));
            $insertar('X', 5, 3);
            self::assertSame(1, $modelo->contarFallosConsecutivos(7, '2040-01'));
            self::assertSame(2, $modelo->siguienteContadorFallos(7, '2040-01', 'F'));
            $insertar('I', 5, 4);
            $insertar('X', 5, 5);
            $insertar('X', 9, 6, 8);
            $insertar('X', 9, 7, 7, '2040-02');

            self::assertSame(1, $modelo->contarFallosLocales(7, '2040-01'));
            self::assertSame(2, $modelo->siguienteContadorFallos(7, '2040-01', 'I', 5));
            self::assertSame(1, $modelo->contarFallosEspeciales(7, '2040-01'));
            self::assertSame(2, $modelo->siguienteContadorFallos(7, '2040-01', 'X'));
            self::assertSame(2, $modelo->contarFallosEspeciales(7, '2040-01', true));
            self::assertSame(3, $modelo->siguienteContadorFallos(7, '2040-01', 'X', 9));
        } finally {
            $db->close();
        }
    }

    public static function secuenciasMixtas(): array
    {
        $remoto = ['F', null];
        $presencial = ['I', 5];
        $enlace = ['X', null];
        $registroPresencial = ['X', 5];

        return [
            'remoto agotado y fallo presencial' => [[...array_fill(0, 5, $remoto), $presencial], 5, 1],
            'remoto agotado y fallo por enlace' => [[...array_fill(0, 5, $remoto), $enlace], 5, 0],
            'remoto agotado y fallo de registro presencial' => [[...array_fill(0, 5, $remoto), $registroPresencial], 5, 0],
            'presencial agotado y fallo remoto' => [[...array_fill(0, 5, $presencial), $remoto], 1, 5],
            'presencial agotado y fallo por enlace' => [[...array_fill(0, 5, $presencial), $enlace], 0, 5],
            'presencial agotado y fallo de registro presencial' => [[...array_fill(0, 5, $presencial), $registroPresencial], 0, 5],
            'tipos alternados' => [[$remoto, $presencial, $enlace, $remoto, $presencial, $registroPresencial, $remoto, $presencial], 3, 3],
        ];
    }

    #[DataProvider('secuenciasMixtas')]
    public function testUnFalloDeOtroTipoNoReiniciaElConteo(array $intentos, int $remotos, int $presenciales): void
    {
        $db = $this->crearHistorial();
        try {
            $modelo = new CtrlAcreditacionesModel($db);
            $esperados = [];
            foreach ($intentos as $segundo => [$tipo, $operario]) {
                $flujo = $tipo . ($operario ?? '');
                $esperados[$flujo] = ($esperados[$flujo] ?? 0) + 1;
                $contador = $modelo->siguienteContadorFallos(7, '2040-01', $tipo, $operario);
                self::assertSame($esperados[$flujo], $contador);
                $this->insertarIntento($db, $tipo, $operario, $segundo, $contador);
            }

            self::assertSame($remotos, $modelo->contarFallosConsecutivos(7, '2040-01'));
            self::assertSame($presenciales, $modelo->contarFallosLocales(7, '2040-01'));
        } finally {
            $db->close();
        }
    }

    public static function exitos(): array
    {
        return [
            'autoservicio' => ['A'],
            'presencial' => ['P'],
            'registro' => ['R'],
            'cambio de foto' => ['C'],
            'especial' => ['E'],
        ];
    }

    #[DataProvider('exitos')]
    public function testUnExitoReiniciaAmbosConteos(string $exito): void
    {
        $db = $this->crearHistorial();
        try {
            $modelo = new CtrlAcreditacionesModel($db);
            $this->insertarIntento($db, 'F', null, 1, 1);
            $this->insertarIntento($db, 'I', 5, 2, 1);
            $this->insertarIntento($db, $exito, null, 3, null);

            self::assertSame(0, $modelo->contarFallosConsecutivos(7, '2040-01'));
            self::assertSame(0, $modelo->contarFallosLocales(7, '2040-01'));
            self::assertSame(1, $modelo->siguienteContadorFallos(7, '2040-01', 'F'));
            self::assertSame(1, $modelo->siguienteContadorFallos(7, '2040-01', 'I', 5));

            $this->insertarIntento($db, 'F', null, 4, 1);
            self::assertSame(1, $modelo->contarFallosConsecutivos(7, '2040-01'));
            self::assertSame(0, $modelo->contarFallosLocales(7, '2040-01'));
        } finally {
            $db->close();
        }
    }

    private function crearHistorial(): BaseConnection
    {
        $db = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBPrefix' => ''], false);
        $db->query('CREATE TABLE asistencias_history (usuario_id INT, periodo_numero TEXT, operario_id INT, exito TEXT, contador_fallos INT, created_at TEXT)');
        return $db;
    }

    private function insertarIntento(BaseConnection $db, string $tipo, ?int $operario, int $segundo, ?int $contador, int $persona = 7, string $periodo = '2040-01'): void
    {
        $db->table('asistencias_history')->insert([
            'usuario_id' => $persona,
            'periodo_numero' => $periodo,
            'operario_id' => $operario,
            'exito' => $tipo,
            'contador_fallos' => $contador,
            'created_at' => sprintf('2040-01-01 00:00:%02d', $segundo),
        ]);
    }
}
