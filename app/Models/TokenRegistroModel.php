<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

class TokenRegistroModel extends Model
{
    public const ESTADO_ACTIVO = 'activo';
    public const ESTADO_INTENTANDO = 'intentando';
    public const ESTADO_ESPERANDO = 'esperando';
    public const ESTADO_APROBADO = 'aprobado';
    public const ESTADO_FALLO = 'fallo';
    public const ESTADO_EXPIRADO = 'expirado';

    public const ESTADOS_PROCESABLES = [self::ESTADO_ACTIVO, self::ESTADO_INTENTANDO];

    private const ESTADOS_EXPIRABLES = [...self::ESTADOS_PROCESABLES, self::ESTADO_ESPERANDO, self::ESTADO_FALLO];
    private const ESTADOS_ENLACE_VIGENTE = [...self::ESTADOS_EXPIRABLES, self::ESTADO_APROBADO];

    protected $table            = 'tokens_registro';
    protected $primaryKey       = 'id';
    protected $returnType       = 'object';
    protected $useTimestamps    = false; // manejamos fec_alta y fec_edit manualmente si queremos, pero con DEFAULT se insertan automáticamente
    protected $allowedFields    = [
        'token',
        'id_usuario',
        'id_admin',
        'periodo_numero',
        'fecha_expiracion',
        'estado',
    ];

    /**
     * Buscar un token por su valor, sin filtrar estado.
     */
    public function buscarPorToken(string $token): ?object
    {
        return $this->where('token', $token)->first();
    }

    /**
     * Buscar un token que todavía puede iniciar/procesar captura.
     */
    public function buscarProcesablePorToken(string $token): ?object
    {
        return $this->where('token', $token)
            ->whereIn('estado', self::ESTADOS_PROCESABLES)
            ->first();
    }

    /**
     * Verificar si ya existe un token vigente/no terminal para un usuario en el periodo actual.
     */
    public function existeTokenActivo(int $idUsuario, string $periodo): bool
    {
        return $this->enlacesVigentes($periodo)->where('id_usuario', $idUsuario)->countAllResults() > 0;
    }

    public function obtenerUsuariosConEnlaceVigente(string $periodo): array
    {
        $tokens = $this->enlacesVigentes($periodo)->select('id_usuario')->findAll();

        return array_column($tokens, 'id_usuario');
    }

    private function enlacesVigentes(string $periodo): self
    {
        return $this->where('periodo_numero', $periodo)
            ->whereIn('estado', self::ESTADOS_ENLACE_VIGENTE)
            ->where('fecha_expiracion > NOW()', null, false);
    }

    public function contarExpirablesPorPeriodo(string $periodo): int
    {
        return (int) $this->expirablesPorPeriodo($periodo)->countAllResults();
    }

    public function expirarPorPeriodo(string $periodo): void
    {
        $this->expirablesPorPeriodo($periodo)->update(['estado' => self::ESTADO_EXPIRADO]);
    }

    private function expirablesPorPeriodo(string $periodo): BaseBuilder
    {
        return $this->builder()->whereIn('estado', self::ESTADOS_EXPIRABLES)
            ->where('periodo_numero', $periodo);
    }

    /**
     * Crear un nuevo token
     */
    public function crearToken(array $data): int
    {
        // Quitar fecha_expiracion para que no intente insertarla
        unset($data['fecha_expiracion']);

        // Usar set() para forzar la función SQL
        $this->set('fecha_expiracion', "DATE_ADD(NOW(), INTERVAL 24 HOUR)", false);

        $this->insert($data);
        return $this->getInsertID();
    }

    /**
     * Marcar un token como expirado
     */
    public function expirarToken(int $idToken): void
    {
        $this->update($idToken, ['estado' => self::ESTADO_EXPIRADO]);
    }

    /**
     * Validar expiración usando la hora de la base de datos.
     */
    public function estaExpirado(object $registroToken): bool
    {
        if ($registroToken->estado === self::ESTADO_EXPIRADO) {
            return true;
        }

        if (!in_array($registroToken->estado, self::ESTADOS_PROCESABLES, true)) {
            return false;
        }

        return $this->where('id', (int) $registroToken->id)
            ->where('fecha_expiracion < NOW()', null, false)
            ->countAllResults() > 0;
    }

    public function marcarIntentando(int $idToken): void
    {
        $this->update($idToken, ['estado' => self::ESTADO_INTENTANDO]);
    }

    public function marcarEsperando(int $idToken): void
    {
        $this->update($idToken, ['estado' => self::ESTADO_ESPERANDO]);
    }

    public function marcarAprobado(int $idToken): void
    {
        $this->update($idToken, ['estado' => self::ESTADO_APROBADO]);
    }

    public function marcarFallo(int $idToken): void
    {
        $this->update($idToken, ['estado' => self::ESTADO_FALLO]);
    }

    /**
     * Obtener tokens expirados no terminales.
     */
    public function obtenerExpirados(): array
    {
        return $this->whereIn('estado', self::ESTADOS_EXPIRABLES)
            ->where('fecha_expiracion < NOW()', null, false)
            ->findAll();
    }
}
