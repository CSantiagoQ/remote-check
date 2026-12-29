<?php

namespace App\Models;

use CodeIgniter\Model;

class CtrlAcreditacionesModel extends Model
{
    protected $table = 'asistencias_history';
    protected $primaryKey = 'id';
    protected $returnType = 'object';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'usuario_id',
        'operario_id',
        'periodo_numero',
        'exito',
        'contador_fallos',
        'foto_nombre',
        'face_id',
        'pdf_nombre'
    ];

    /**
     * Cuenta los fallos consecutivos de un usuario en un periodo,
     * posteriores al último intento exitoso (o todos si no hay éxitos).
     *
     * @param int    $usuarioId
     * @param string $periodoNumero
     * @return int
     */
    public function contarFallosConsecutivos($usuarioId, $periodoNumero)
    {
        return $this->contarFallosDesdeUltimoExito((int) $usuarioId, (string) $periodoNumero, 'F');
    }

    public function contarFallosLocales($usuarioId, $periodoNumero)
    {
        return $this->contarFallosDesdeUltimoExito((int) $usuarioId, (string) $periodoNumero, 'I');
    }

    public function contarFallosEspeciales(int $usuarioId, string $periodoNumero, bool $presencial = false): int
    {
        return $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito', 'X')
            ->where($presencial ? 'operario_id !=' : 'operario_id', null)
            ->countAllResults();
    }

    public function siguienteContadorFallos(int $usuarioId, string $periodoNumero, string $tipoFallo = 'F', ?int $operarioId = null): int
    {
        if ($tipoFallo === 'X') {
            return $this->contarFallosEspeciales($usuarioId, $periodoNumero, $operarioId !== null) + 1;
        }

        return $this->contarFallosDesdeUltimoExito($usuarioId, $periodoNumero, $tipoFallo) + 1;
    }

    private function contarFallosDesdeUltimoExito(int $usuarioId, string $periodoNumero, string $tipoFallo): int
    {
        $ultimoExito = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->whereNotIn('exito', ['F', 'I', 'X'])
            ->orderBy('created_at', 'DESC')
            ->first();

        $builder = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito', $tipoFallo);

        if ($ultimoExito) {
            $builder->where('created_at >', $ultimoExito->created_at);
        }

        return $builder->countAllResults();
    }
}
