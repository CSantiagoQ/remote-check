<?php

namespace App\Libraries;

use App\Models\CtrlAcreditacionesModel;
use App\Models\CtrlAcreditacionesMotivosModel;
use InvalidArgumentException;
use RuntimeException;

class RegistroIntentosAcreditacion
{
    public const MOTIVO_FALLO_AWS = 'Error AWS/Rekognition al analizar la imagen.';
    /**
     * Registra un intento fallido en asistencias_history y su motivo asociado.
     *
     * @return array{id:int, contador:int}
     */
    public static function registrarFallo(int $userId, string $periodoNumero, string $motivo, string $tipoFallo = 'F', ?int $operarioId = null): array
    {
        $tipoFallo = strtoupper($tipoFallo);
        if (!in_array($tipoFallo, ['F', 'I', 'X'], true)) {
            throw new InvalidArgumentException('Tipo de fallo no válido.');
        }

        $motivo = self::normalizarMotivo($motivo);

        $db = \Config\Database::connect();
        $db->transStart();

        $acreditacionModel = new CtrlAcreditacionesModel();
        $contador = $acreditacionModel->siguienteContadorFallos($userId, $periodoNumero, $tipoFallo, $operarioId);

        $intentoId = $acreditacionModel->insert([
            'usuario_id' => $userId,
            'operario_id'     => $operarioId,
            'periodo_numero'  => $periodoNumero,
            'exito'           => $tipoFallo,
            'contador_fallos' => $contador,
            'foto_nombre'     => null,
        ], true);

        if (!$intentoId) {
            $db->transComplete();
            throw new RuntimeException('No fue posible registrar el intento fallido.');
        }

        $motivoModel = new CtrlAcreditacionesMotivosModel();
        $motivoModel->insert([
            'acreditacion_id' => $intentoId,
            'motivo'          => $motivo,
            'operario_id'     => $operarioId,
        ]);

        $db->transComplete();

        if ($db->transStatus() === false) {
            throw new RuntimeException('No fue posible registrar el motivo del intento fallido.');
        }

        return [
            'id' => (int) $intentoId,
            'contador' => (int) $contador,
        ];
    }

    private static function normalizarMotivo(string $motivo): string
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            $motivo = 'Intento fallido.';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($motivo, 0, 255);
        }

        return substr($motivo, 0, 255);
    }
}
