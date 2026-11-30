<?php

namespace App\Models;

use CodeIgniter\Model;

class AprobacionesFotoModel extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';
    public const ESTADO_APROBADA = 'aprobada';
    public const ESTADO_RECHAZADA = 'rechazada';

    protected $table            = 'aprobaciones_fotos';
    protected $primaryKey       = 'id';
    protected $returnType       = 'object';
    protected $allowedFields    = [
        'id_token',
        'id_usuario',
        'id_admin_generador',
        'foto_nombre',
        'estado',
        'motivo_rechazo'
    ];

    public function contarPendientes(): int
    {
        return (int) $this->builder()->where('estado', self::ESTADO_PENDIENTE)->countAllResults();
    }

    /**
     * Buscar cualquier solicitud (pendiente/rechazada) por token, para bloquear nuevos intentos
     */
    public function existeSolicitudPorToken(int $idToken): bool
    {
        return $this->where('id_token', $idToken)
            ->whereIn('estado', [self::ESTADO_PENDIENTE, self::ESTADO_RECHAZADA])
            ->countAllResults() > 0;
    }

    /**
     * Crear solicitud de aprobación
     */
    public function crearSolicitud(array $data): int
    {
        $this->insert($data);
        return $this->getInsertID();
    }

    /**
     * Actualizar estado de una solicitud
     */
    public function actualizarEstado(int $id, string $estado, ?string $motivo = null): void
    {
        $datos = ['estado' => $estado];
        if ($motivo !== null) {
            $datos['motivo_rechazo'] = $motivo;
        }
        $this->update($id, $datos);
    }
}
