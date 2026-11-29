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
     * Buscar solicitud pendiente por token
     */
    public function buscarPendientePorToken(int $idToken): ?object
    {
        return $this->where('id_token', $idToken)
            ->where('estado', self::ESTADO_PENDIENTE)
            ->first();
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

    /**
     * Obtener todas las solicitudes para el DataTable del admin
     */
    public function obtenerSolicitudesPorAdmin(int $idAdmin, ?string $estado = null, ?string $periodo = null)
    {
        $builder = $this->select('aprobaciones_fotos.*, cat_usuarios.cbennombre, cat_usuarios.cbenprimerapellido, cat_usuarios.cbensegundoapellido')
            ->join('cat_usuarios', 'cat_usuarios.id_usuario = aprobaciones_fotos.id_usuario', 'left')
            ->where('aprobaciones_fotos.id_admin_generador', $idAdmin);

        if ($estado) {
            $builder->where('aprobaciones_fotos.estado', $estado);
        }

        if ($periodo) {
            // Asumiendo que unes con tokens_registro para filtrar por periodo
            $builder->join('tokens_registro', 'tokens_registro.id = aprobaciones_fotos.id_token', 'left')
                ->where('tokens_registro.periodo_numero', $periodo);
        }

        return $builder->orderBy('aprobaciones_fotos.fec_alta', 'DESC')->findAll();
    }
}
