<?php

use App\Libraries\EntradaDataTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EntradaDataTablesTest extends TestCase
{
    public function testValoresPredeterminadosYLimites(): void
    {
        self::assertSame(
            ['draw' => 1, 'start' => 0, 'length' => 10, 'column' => 3, 'dir' => 'desc', 'search' => ''],
            EntradaDataTables::leer([], [1, 3], 3, 'desc'),
        );

        self::assertSame(
            ['draw' => 2147483647, 'start' => 100000, 'length' => 100, 'column' => 1, 'dir' => 'asc', 'search' => 'Muñoz'],
            EntradaDataTables::leer([
                'draw' => '2147483647',
                'start' => '100000',
                'length' => '100',
                'order' => [['column' => '1', 'dir' => 'ASC'], ['column' => '3', 'dir' => 'desc']],
                'search' => ['value' => ' Muñoz ', 'regex' => 'false'],
                'columns' => [['data' => 0]],
            ], [1, 3], 3, 'desc'),
        );
    }

    public static function consultasInvalidas(): array
    {
        return [
            'draw mal formado' => [['draw' => '1x']],
            'draw fuera de rango' => [['draw' => '2147483648']],
            'draw anidado' => [['draw' => ['1']]],
            'offset negativo' => [['start' => '-1']],
            'offset fuera de rango' => [['start' => '100001']],
            'sin paginar' => [['length' => '-1']],
            'página vacía' => [['length' => '0']],
            'página demasiado grande' => [['length' => '101']],
            'contenedor de orden' => [['order' => '1']],
            'primera instrucción de orden' => [['order' => ['asc']]],
            'dirección anidada' => [['order' => [['dir' => ['asc']]]]],
            'dirección ajena' => [['order' => [['dir' => 'otro']]]],
            'columna no permitida' => [['order' => [['column' => '2']]]],
            'contenedor de búsqueda' => [['search' => 'texto']],
            'búsqueda anidada' => [['search' => ['value' => ['texto']]]],
            'búsqueda demasiado larga' => [['search' => ['value' => str_repeat('ñ', 255)]]],
        ];
    }

    #[DataProvider('consultasInvalidas')]
    public function testNoConvierteParametrosInvalidos(array $query): void
    {
        self::assertNull(EntradaDataTables::leer($query, [1, 3], 3, 'desc'));
    }

    public function testRespuestaDeErrorNoReflejaLaEntradaInvalida(): void
    {
        $error = EntradaDataTables::error(['draw' => ['texto']]);
        self::assertSame(0, $error['draw']);
        self::assertSame(0, $error['recordsTotal']);
        self::assertSame(0, $error['recordsFiltered']);
        self::assertSame([], $error['data']);
        self::assertStringNotContainsString('texto', $error['error']);
        self::assertSame(42, EntradaDataTables::error(['draw' => '42'])['draw']);
    }
}
