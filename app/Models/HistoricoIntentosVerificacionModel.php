<?php

namespace App\Models;

use CodeIgniter\Model;

class HistoricoIntentosVerificacionModel extends Model
{
    protected $table = 'asistencias_history';
    protected $primaryKey = 'id';
    protected $returnType = 'object';

    /**
     * Obtiene los periodos en los que el usuario ha registrado intentos.
     * Retorna un array indexado de strings (ej. ['2026-02', '2026-01']).
     */
    public function obtenerPeriodosPorUsuario(int $usuarioId): array
    {
        $db = \Config\Database::connect();
        $builder = $db->table('asistencias_history');
        $builder->select('periodo_numero')
            ->where('usuario_id', $usuarioId)
            ->groupBy('periodo_numero')
            ->orderBy('periodo_numero', 'DESC');

        $result = $builder->get()->getResultArray();
        return array_column($result, 'periodo_numero');
    }

    /**
     * Devuelve los datos paginados, filtrados y ordenados para el datatable del historial.
     *
     * @param int   $usuarioId
     * @param array $params  Claves: 'periodo_filtro', 'global_search', 'start', 'length', 'order_column', 'order_dir'
     * @return array         ['data' => array, 'recordsTotal' => int, 'recordsFiltered' => int]
     */
    public function obtenerIntentosDatatable(int $usuarioId, array $params): array
    {
        $db = \Config\Database::connect();

        $periodoFiltro = $params['periodo_filtro'] ?? '*';
        $globalSearch = trim((string) ($params['global_search'] ?? ''));
        $start = (int)($params['start'] ?? 0);
        $length = (int)($params['length'] ?? 10);
        $orderColumn = (int)($params['order_column'] ?? 3);
        $orderDir = strtoupper($params['order_dir'] ?? 'DESC');

        if ($length > 100) {
            $length = 100;
        }
        if ($length < 1) {
            $length = 10;
        }
        if (!in_array($orderDir, ['ASC', 'DESC'], true)) {
            $orderDir = 'DESC';
        }

        $columnasOrden = [
            1 => 'a.periodo_numero',
            2 => 'a.significado_exito',
            3 => 'a.created_at',
            4 => 'a.contador_fallos',
            5 => 'm.motivo',
        ];
        $orderField = $columnasOrden[$orderColumn] ?? 'a.created_at';

        $builderTotal = $db->table('asistencias_history');
        $builderTotal->where('usuario_id', $usuarioId);
        $recordsTotal = $builderTotal->countAllResults();

        $builderFiltrado = $db->table('asistencias_history a');
        $builderFiltrado->join('asistencias_motivos_history m', 'm.acreditacion_id = a.id', 'left');
        $builderFiltrado->where('a.usuario_id', $usuarioId);

        if ($periodoFiltro !== '*') {
            $builderFiltrado->where('a.periodo_numero', $periodoFiltro);
        }

        if ($globalSearch !== '') {
            $builderFiltrado->groupStart()
                ->like('a.periodo_numero', $globalSearch)
                ->orLike("CASE WHEN a.exito = 1 THEN 'Éxito' ELSE 'Fallido' END", $globalSearch, 'both', null, false)
                ->orLike('CAST(a.exito AS CHAR)', $globalSearch, 'both', null, false)
                ->orLike("DATE_FORMAT(a.created_at, '%d/%m/%Y %H:%i:%s')", $globalSearch, 'both', null, false)
                ->orLike('CAST(a.contador_fallos AS CHAR)', $globalSearch, 'both', null, false)
                ->orLike('m.motivo', $globalSearch)
                ->groupEnd();
        }

        $recordsFiltered = $builderFiltrado->countAllResults();

        $builder = $db->table('asistencias_history a');
        $builder->select([
            'a.id',
            'a.periodo_numero',
            'a.exito',
            'a.created_at',
            'a.contador_fallos',
            'a.operario_id',
            'a.foto_nombre',
            'a.significado_exito',
            'm.motivo',
        ]);
        $builder->join('asistencias_motivos_history m', 'm.acreditacion_id = a.id', 'left');
        $builder->where('a.usuario_id', $usuarioId);

        if ($periodoFiltro !== '*') {
            $builder->where('a.periodo_numero', $periodoFiltro);
        }

        if ($globalSearch !== '') {
            $builder->groupStart()
                ->like('a.periodo_numero', $globalSearch)
                ->orLike("CASE WHEN a.exito = 1 THEN 'Éxito' ELSE 'Fallido' END", $globalSearch, 'both', null, false)
                ->orLike('CAST(a.exito AS CHAR)', $globalSearch, 'both', null, false)
                ->orLike("DATE_FORMAT(a.created_at, '%d/%m/%Y %H:%i:%s')", $globalSearch, 'both', null, false)
                ->orLike('CAST(a.contador_fallos AS CHAR)', $globalSearch, 'both', null, false)
                ->orLike('m.motivo', $globalSearch)
                ->groupEnd();
        }

        $builder->orderBy($orderField, $orderDir);
        $builder->limit($length, $start);

        $data = $builder->get()->getResultArray();

        return [
            'data' => $data,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
        ];
    }
}
