<?php

namespace App\Models;

use CodeIgniter\Model;

class CtrlAcreditacionesMotivosModel extends Model
{
    protected $table = 'ctrl_acreditaciones_motivos';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'acreditacion_id',
        'motivo',
        'operario_id'
    ];

    protected $returnType = 'object';
    protected $useTimestamps = false;

    /**
     * Registra un motivo de fallo para un intento fallido.
     *
     * @param array $datos
     * @return int|false
     */
    public function registrarMotivo(array $datos)
    {
        return $this->insert($datos);
    }
}
