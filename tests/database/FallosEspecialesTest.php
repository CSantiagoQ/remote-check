<?php

declare(strict_types=1);

use App\Models\CtrlAcreditacionesModel;
use Config\Database;
use PHPUnit\Framework\TestCase;

final class FallosEspecialesTest extends TestCase
{
    public function testLosFallosDelRegistroPresencialNoConsumenNiReinicianOtrosCupos(): void
    {
        $db = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBPrefix' => ''], false);
        try {
            $db->query('CREATE TABLE asistencias_history (usuario_id INT, periodo_numero TEXT, operario_id INT, exito TEXT, contador_fallos INT, created_at TEXT)');
            $modelo = new CtrlAcreditacionesModel($db);

            $insertar = static function (string $tipo, ?int $operario, int $segundo, int $persona = 7, string $periodo = '2040-01') use ($db): void {
                $db->table('asistencias_history')->insert([
                    'usuario_id' => $persona,
                    'periodo_numero' => $periodo,
                    'operario_id' => $operario,
                    'exito' => $tipo,
                    'contador_fallos' => 1,
                    'created_at' => sprintf('2040-01-01 00:00:%02d', $segundo),
                ]);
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
}
