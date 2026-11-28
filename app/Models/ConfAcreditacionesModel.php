<?php

namespace App\Models;

use CodeIgniter\Model;

class ConfAcreditacionesModel extends Model
{
    protected $table = 'conf_acreditaciones';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'max_intentos',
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

    /**
     * Obtiene el periodo activo desde la configuración global.
     *
     * conf_acreditaciones.periodo_activo es la fuente de verdad del periodo activo.
     */
    public function obtenerPeriodoActivo(?object $configuracion = null): ?string
    {
        $configuracion ??= $this->obtenerConfiguracion();
        return $configuracion->periodo_activo ?? null;
    }
}
