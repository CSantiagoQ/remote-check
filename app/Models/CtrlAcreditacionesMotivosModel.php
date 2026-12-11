<?php

namespace App\Models;

use CodeIgniter\Model;

class CtrlAcreditacionesMotivosModel extends Model
{
    protected $table = 'asistencias_motivos_history';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'acreditacion_id',
        'motivo',
        'operario_id'
    ];

    protected $returnType = 'object';
    protected $useTimestamps = false;
}
