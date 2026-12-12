<?php

namespace App\Libraries;

final class EntradaDataTables
{
    private const MAX_OFFSET = 100_000;
    private const MAX_PAGINA = 100;
    private const MAX_BUSQUEDA = 254;

    /**
     * Valida los campos que usa el servidor. No aplica orden secundario, expresiones
     * regulares ni metadatos de columnas enviados por DataTables.
     *
     * @param list<int> $columnas
     * @return array{draw: int, start: int, length: int, column: int, dir: string, search: string}|null
     */
    public static function leer(array $query, array $columnas, int $columnaPorDefecto, string $direccionPorDefecto): ?array
    {
        $draw = ValidacionEntrada::entero($query['draw'] ?? 1, 0, ValidacionEntrada::MAX_ID_PERSONA);
        $start = ValidacionEntrada::entero($query['start'] ?? 0, 0, self::MAX_OFFSET);
        $length = ValidacionEntrada::entero($query['length'] ?? 10, 1, self::MAX_PAGINA);
        $order = $query['order'] ?? [];
        $search = $query['search'] ?? [];

        if ($draw === null || $start === null || $length === null
            || !is_array($order) || ($order !== [] && !is_array($order[0] ?? null))
            || !is_array($search)) {
            return null;
        }

        $column = ValidacionEntrada::entero($order[0]['column'] ?? $columnaPorDefecto, 0, max($columnas));
        $dir = $order[0]['dir'] ?? $direccionPorDefecto;
        $texto = self::busqueda($search['value'] ?? '');
        if (!in_array($column, $columnas, true)
            || !is_string($dir) || strlen($dir) > 4 || !in_array(strtolower($dir), ['asc', 'desc'], true)
            || $texto === null) {
            return null;
        }

        return [
            'draw' => $draw,
            'start' => $start,
            'length' => $length,
            'column' => $column,
            'dir' => strtolower($dir),
            'search' => $texto,
        ];
    }

    public static function busqueda(mixed $valor, int $maxCaracteres = self::MAX_BUSQUEDA): ?string
    {
        return ValidacionEntrada::texto($valor, $maxCaracteres) ? trim($valor) : null;
    }

    public static function error(array $query): array
    {
        return [
            'draw' => ValidacionEntrada::entero($query['draw'] ?? 1, 0, ValidacionEntrada::MAX_ID_PERSONA) ?? 0,
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => 'Los parámetros de la consulta no son válidos.',
        ];
    }
}
