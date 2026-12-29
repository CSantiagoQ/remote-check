<?php

declare(strict_types=1);

use App\Libraries\ValidacionRostro;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Libraries\ColeccionSimulada;

final class ValidacionRostroTest extends CIUnitTestCase
{
    public function testElRegistroRechazaVariosRostros(): void
    {
        $resultado = $this->validar([ColeccionSimulada::rostro(), ColeccionSimulada::rostro(0.1)], true);

        self::assertSame([false, 'validation'], [$resultado['success'], $resultado['reason']]);
        self::assertStringContainsString('más de un rostro', $resultado['message']);
    }

    public function testLaVerificacionValidaSoloElRostroMasGrande(): void
    {
        $fondo = ColeccionSimulada::rostro(0.1, lentes: true);
        $cercano = ColeccionSimulada::rostro(0.6);

        self::assertTrue($this->validar([$fondo, $cercano], false)['success']);
        self::assertFalse($this->validar([ColeccionSimulada::rostro(0.1), ColeccionSimulada::rostro(0.6, lentes: true)], false)['success']);
    }

    public static function comparaciones(): array
    {
        $coincide = static fn (float $lado, float $similitud): array => ['Similarity' => $similitud, 'Face' => ColeccionSimulada::rostro($lado)];

        return [
            'sin rostros' => [[], 0.0],
            'coincide el más cercano' => [['FaceMatches' => [$coincide(0.1, 20.0), $coincide(0.6, 97.0)]], 97.0],
            'coincide sólo alguien del fondo' => [['FaceMatches' => [$coincide(0.1, 99.0), $coincide(0.6, 12.0)]], 12.0],
            'el más cercano no tiene coincidencia' => [['FaceMatches' => [$coincide(0.1, 99.0)], 'UnmatchedFaces' => [ColeccionSimulada::rostro(0.6)]], 0.0],
        ];
    }

    #[DataProvider('comparaciones')]
    public function testLaSimilitudEsLaDelRostroMasGrande(array $comparacion, float $esperada): void
    {
        self::assertSame($esperada, ValidacionRostro::similitudRostroPrincipal($comparacion));
    }

    private function validar(array $rostros, bool $requiereUnaPersona): array
    {
        $coleccion = new ColeccionSimulada();
        $coleccion->detectados = $rostros;

        return ValidacionRostro::detectarYValidar($coleccion->cliente(), 'imagen', 60, requiereUnaPersona: $requiereUnaPersona);
    }
}
