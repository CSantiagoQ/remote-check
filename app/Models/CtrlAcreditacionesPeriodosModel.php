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

    public function obtenerPorNumeroBloqueado(string $numeroPeriodo): ?object
    {
        $sql = $this->builder()->where('numero_periodo', $numeroPeriodo)->getCompiledSelect();

        return $this->db->query($sql . ' FOR UPDATE')->getRow();
    }

    public function existePorNumero(string $numeroPeriodo): bool
    {
        return $this->builder()->where('numero_periodo', $numeroPeriodo)->countAllResults() > 0;
    }

    public function desactivarPorNumero(string $numeroPeriodo): void
    {
        $this->builder()->where('numero_periodo', $numeroPeriodo)->update(['activo' => 0]);
    }

    public function registrarApertura(
        string $nuevoPeriodo,
        string $periodoAnterior,
        string $fechaInicio,
        string $fechaFin,
        int $idUsuario,
        string $rol,
        int $usuariosReseteados,
        int $tokensExpirados
    ): void {
        $this->builder()->insert([
            'numero_periodo' => $nuevoPeriodo,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'activo' => 1,
            'periodo_anterior' => $periodoAnterior,
            'id_usuario_apertura' => $idUsuario,
            'rol_usuario_apertura' => $rol,
            'usuarios_reseteados' => $usuariosReseteados,
            'tokens_expirados' => $tokensExpirados,
        ]);
    }
}
