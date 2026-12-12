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
        $ultimoExito = $this->sinFallosDeRegistroPresencial()->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito !=', 'F')
            ->orderBy('created_at', 'DESC')
            ->first();

        $builder = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito', 'F');

        if ($ultimoExito) {
            $builder->where('created_at >', $ultimoExito->created_at);
        }

        return $builder->countAllResults();
    }

    /**
     * Cuenta los fallos locales consecutivos (exito = 'I') de un usuario en un periodo.
     * Similar a contarFallosConsecutivos pero para el tipo 'I'.
     */
    public function contarFallosLocales($usuarioId, $periodoNumero)
    {
        // Último registro que no sea fallo local (éxito real o cambio de foto)
        $ultimoExito = $this->sinFallosDeRegistroPresencial()->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito !=', 'I')
            ->orderBy('created_at', 'DESC')
            ->first();

        $builder = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito', 'I');

        if ($ultimoExito) {
            $builder->where('created_at >', $ultimoExito->created_at);
        }

        return $builder->countAllResults();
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

        $ultimo = $this->sinFallosDeRegistroPresencial()->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->orderBy('created_at', 'DESC')
            ->first();

        return ($ultimo && $ultimo->exito == $tipoFallo) ? ((int) $ultimo->contador_fallos + 1) : 1;
    }

    private function sinFallosDeRegistroPresencial(): self
    {
        $this->groupStart()->where('exito !=', 'X')->orWhere('operario_id', null)->groupEnd();
        return $this;
    }
}
