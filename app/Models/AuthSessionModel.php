<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use RuntimeException;

class AuthSessionModel extends Model
{
    protected $table = 'auth_sessions';
    protected $primaryKey = 'token_hash';
    protected $useAutoIncrement = false;

    public function registrar(int $usuario, string $hash, int $ahora, int $vence): void
    {
        $this->comprobarEscritura($this->builder()->where('user_id', $usuario)
            ->where('expires_at <=', $ahora)->delete());

        $this->comprobarEscritura($this->builder()->insert([
            'token_hash' => $hash,
            'user_id'    => $usuario,
            'expires_at' => $vence,
        ]));
    }

    public function validar(int $usuario, string $hash, int $ahora, ?int $vence): bool
    {
        if ($vence !== null) {
            // Solo extiende un registro aún vigente; no lo recrea si otra petición lo revocó.
            $this->comprobarEscritura($this->vigentes($usuario, $ahora)
                ->where('token_hash', $hash)->where('expires_at <', $vence)
                ->update(['expires_at' => $vence]));

            if ($this->db->affectedRows() > 0) {
                return true;
            }
        }

        return $this->vigentes($usuario, $ahora)->where('token_hash', $hash)->countAllResults() === 1;
    }

    public function contarOtras(int $usuario, string $hash, int $ahora): int
    {
        return $this->vigentes($usuario, $ahora)->where('token_hash !=', $hash)->countAllResults();
    }

    public function revocar(int $usuario, ?string $hash = null): void
    {
        $query = $this->builder()->where('user_id', $usuario);
        if ($hash !== null) {
            $query->where('token_hash', $hash);
        }

        $this->comprobarEscritura($query->delete());
    }

    private function vigentes(int $usuario, int $ahora): BaseBuilder
    {
        return $this->builder()->where('user_id', $usuario)->where('expires_at >', $ahora);
    }

    private function comprobarEscritura(bool $ok): void
    {
        if (!$ok) {
            throw new RuntimeException('No se pudo actualizar el registro de sesiones.');
        }
    }
}
