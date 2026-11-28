<?php

namespace App\Models;

use CodeIgniter\Model;

class CtrlAcreditacionesPeriodosModel extends Model
{
    protected $table = 'ctrl_acreditaciones_periodos';
    protected $primaryKey = 'id';
    protected $returnType = 'object';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'numero_periodo',
        'fecha_inicio',
        'fecha_fin',
        'activo',
        'periodo_anterior',
        'id_usuario_apertura',
        'rol_usuario_apertura',
        'usuarios_reseteados',
        'tokens_expirados',
    ];

    public function obtenerActivo(): ?object
    {
        return $this->where('activo', 1)->first();
    }

    public function obtenerPorNumero(string $numeroPeriodo): ?object
    {
        return $this->where('numero_periodo', $numeroPeriodo)->first();
    }
}
