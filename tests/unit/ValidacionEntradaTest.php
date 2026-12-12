<?php

use App\Libraries\ValidacionEntrada;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidacionEntradaTest extends TestCase
{
    public static function idsDePersona(): array
    {
        return [
            'cadena decimal' => ['42', 42],
            'entero JSON' => [42, 42],
            'límite' => ['2147483647', 2147483647],
            'excede el límite' => ['2147483648', null],
            'no cabe en un entero PHP' => [str_repeat('9', 30), null],
            'cero' => ['0', null],
            'negativo' => ['-1', null],
            'sufijo' => ['42x', null],
            'exponente' => ['4e2', null],
            'espacio' => [' 42', null],
            'decimal' => [42.0, null],
            'booleano' => [true, null],
            'array' => [['42'], null],
            'objeto' => [(object) ['id' => 42], null],
            'ausente' => [null, null],
        ];
    }

    #[DataProvider('idsDePersona')]
    public function testIdDePersona(mixed $entrada, ?int $esperado): void
    {
        self::assertSame($esperado, ValidacionEntrada::idPersona($entrada));
    }

    public function testIdDeRegistroSinSigno(): void
    {
        self::assertSame(1, ValidacionEntrada::idRegistro('1'));
        if (PHP_INT_SIZE >= 8) {
            self::assertSame(4_294_967_295, ValidacionEntrada::idRegistro('4294967295'));
        }
        self::assertNull(ValidacionEntrada::idRegistro('4294967296'));
        self::assertNull(ValidacionEntrada::idRegistro('0'));
    }

    public function testLimitesDeTextoYCredenciales(): void
    {
        self::assertTrue(ValidacionEntrada::texto('', 255));
        self::assertTrue(ValidacionEntrada::texto(str_repeat('🔹', 255), 255));
        self::assertFalse(ValidacionEntrada::texto(str_repeat('á', 256), 255));
        self::assertFalse(ValidacionEntrada::texto("\xFF", 255));
        self::assertFalse(ValidacionEntrada::texto("dato\0", 255));

        $correo = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 58) . '.io';
        self::assertSame(254, strlen($correo));
        self::assertTrue(ValidacionEntrada::correo($correo));
        self::assertFalse(ValidacionEntrada::correo($correo . 'o'));
        self::assertFalse(ValidacionEntrada::correo('no es un correo'));
        self::assertFalse(ValidacionEntrada::correo([$correo]));
        self::assertTrue(ValidacionEntrada::password(' contraseña con espacios '));
        self::assertTrue(ValidacionEntrada::password(str_repeat('á', 512)));
        self::assertFalse(ValidacionEntrada::password(str_repeat('á', 513)));
        self::assertFalse(ValidacionEntrada::password(''));
        self::assertFalse(ValidacionEntrada::password(['secreto']));
    }

    public function testFechaCalendarioYFormatoDeMariaDb(): void
    {
        self::assertTrue(ValidacionEntrada::fecha('2024-02-29'));
        self::assertTrue(ValidacionEntrada::fecha('1000-01-01'));
        self::assertTrue(ValidacionEntrada::fecha('9999-12-31'));
        foreach (['2026-02-29', '0999-12-31', '2026-1-01', '2026-01-01 ', '2026-13-01', ['2026-01-01']] as $fecha) {
            self::assertFalse(ValidacionEntrada::fecha($fecha));
        }
    }

    public function testTokensOpacosYFormatoDeVivacidad(): void
    {
        $token = str_repeat('a0', 32);
        self::assertTrue(ValidacionEntrada::token($token));
        foreach (['', strtoupper($token), $token . "\n", substr($token, 1), [$token]] as $alterado) {
            self::assertFalse(ValidacionEntrada::token($alterado));
        }

        $id = 'cafeda7a-dead-4000-8000-000000000001';
        self::assertTrue(ValidacionEntrada::idVivacidad($id));
        foreach ([$id . '/extra', strtoupper($id), str_replace('-', '', $id), [$id]] as $alterado) {
            self::assertFalse(ValidacionEntrada::idVivacidad($alterado));
        }
    }
}
