<?php

namespace App\Models;

use CodeIgniter\Model;

class ConfAcreditacionesModel extends Model
{
    protected $table = 'cfg_asistencias';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'max_intentos_remotos',
        'max_intentos_locales',
        'periodo_meses',
        'periodo_activo'
    ];

    protected $returnType = 'object';
    protected $useTimestamps = false;

    /**
     * Obtiene la configuración global (única fila).
     *
     * @return object|null
     */
    public function obtenerConfiguracion()
    {
        return $this->first();
    }

    public function obtenerConfiguracionBloqueada(): ?object
    {
        $sql = $this->builder()->orderBy('id', 'ASC')->limit(1)->getCompiledSelect();

        return $this->db->query($sql . ' FOR UPDATE')->getRow();
    }

    public function actualizarPeriodoActivo(int $id, string $periodo): void
    {
        $this->builder()->where('id', $id)->update(['periodo_activo' => $periodo]);
    }

    /**
     * Obtiene el periodo activo desde la configuración global.
     *
     * cfg_asistencias.periodo_activo es la fuente de verdad del periodo activo.
     */
    public function obtenerPeriodoActivo(?object $configuracion = null): ?string
    {
        $configuracion ??= $this->obtenerConfiguracion();
        return $configuracion->periodo_activo ?? null;
    }
}
