<?php

namespace App\Models;

use CodeIgniter\Model;

class CtrlAcreditacionesModel extends Model
{
    protected $table = 'ctrl_acreditaciones';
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
     * Registra un intento de verificación.
     *
     * @param array $datos
     * @return int|false  ID del registro insertado o false en error.
     */
    public function registrarIntento(array $datos)
    {
        return $this->insert($datos);
    }

    /**
     * Obtiene el último intento (éxito o fallo) de un usuario en un periodo.
     *
     * @param int    $usuarioId
     * @param string $periodoNumero  Número de periodo (YYYY-NN).
     * @return object|null
     */
    public function obtenerUltimoIntento($usuarioId, $periodoNumero)
    {
        return $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->orderBy('fec_alta', 'DESC')
            ->first();
    }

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
        $ultimoExito = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito !=', 'F')
            ->orderBy('fec_alta', 'DESC')
            ->first();

        $builder = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito', 'F');

        if ($ultimoExito) {
            $builder->where('fec_alta >', $ultimoExito->fec_alta);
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
        $ultimoExito = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito !=', 'I')
            ->orderBy('fec_alta', 'DESC')
            ->first();

        $builder = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->where('exito', 'I');

        if ($ultimoExito) {
            $builder->where('fec_alta >', $ultimoExito->fec_alta);
        }

        return $builder->countAllResults();
    }

    /**
     * Calcula el siguiente valor del contador de fallos para un usuario en un periodo dado.
     * Incrementa solo si el último intento corresponde al mismo tipo de fallo.
     *
     * @param int    $usuarioId
     * @param string $periodoNumero
     * @param string $tipoFallo
     * @return int
     */
    public function siguienteContadorFallos($usuarioId, $periodoNumero, string $tipoFallo = 'F')
    {
        $ultimo = $this->where('usuario_id', $usuarioId)
            ->where('periodo_numero', $periodoNumero)
            ->orderBy('fec_alta', 'DESC')
            ->first();

        return ($ultimo && $ultimo->exito == $tipoFallo) ? ((int) $ultimo->contador_fallos + 1) : 1;
    }
}
