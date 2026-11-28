<?php

namespace App\Models;

use CodeIgniter\Model;

class TokenRegistroModel extends Model
{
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
            ->whereIn('estado', ['activo', 'intentando'])
            ->first();
    }

    /**
     * Verificar si ya existe un token vigente/no terminal para un usuario en el periodo actual.
     */
    public function existeTokenActivo(int $idUsuario, string $periodo): bool
    {
        return $this->where('id_usuario', $idUsuario)
            ->where('periodo_numero', $periodo)
            ->whereIn('estado', ['activo', 'intentando', 'esperando', 'fallo', 'aprobado'])
            ->where('fecha_expiracion > NOW()', null, false)
            ->countAllResults() > 0;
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
        $this->update($idToken, ['estado' => 'expirado']);
    }

    /**
     * Validar expiración usando la hora de la base de datos.
     */
    public function estaExpirado(object $registroToken): bool
    {
        if ($registroToken->estado === 'expirado') {
            return true;
        }

        if (!in_array($registroToken->estado, ['activo', 'intentando'], true)) {
            return false;
        }

        return $this->where('id', (int) $registroToken->id)
            ->where('fecha_expiracion < NOW()', null, false)
            ->countAllResults() > 0;
    }

    public function marcarIntentando(int $idToken): void
    {
        $this->update($idToken, ['estado' => 'intentando']);
    }

    public function marcarEsperando(int $idToken): void
    {
        $this->update($idToken, ['estado' => 'esperando']);
    }

    public function marcarAprobado(int $idToken): void
    {
        $this->update($idToken, ['estado' => 'aprobado']);
    }

    public function marcarFallo(int $idToken): void
    {
        $this->update($idToken, ['estado' => 'fallo']);
    }

    /**
     * Obtener tokens expirados no terminales.
     */
    public function obtenerExpirados(): array
    {
        return $this->whereIn('estado', ['activo', 'intentando', 'esperando', 'fallo'])
            ->where('fecha_expiracion < NOW()', null, false)
            ->findAll();
    }
}
