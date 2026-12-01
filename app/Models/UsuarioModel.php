<?php

namespace App\Models;

use CodeIgniter\Model;

class UsuarioModel extends Model
{
    protected $table = 'users';
    protected $primaryKey = 'user_id';

    protected $allowedFields = [
        'rfc',
        'user_names',
        'email',
        'phone_number',
        'password',
        'user_state',
        'role',
        'verified_period',
        'face_id',
        'verified',
        'last_attendance_id',
    ];

    protected $returnType = 'object';
    protected $useTimestamps = false;

    /*
    |--------------------------------------------------------------------------
    | Validar credenciales (sin hash)
    |--------------------------------------------------------------------------
    */
    public function validarCredenciales(string $correo, string $password)
    {
        return $this->where('email', $correo)
            ->where('password', $password) // SOLO DEMO
            ->where('user_state', 'A')
            ->first();
    }

    public function contarUsuarios(): int
    {
        return (int) $this->builder()->countAllResults();
    }

    public function reiniciarVerificacion(): void
    {
        $this->builder()->update([
            'verified_period' => null,
            'verified' => null,
            'last_attendance_id' => null,
        ]);
    }

    public function estaVerificadoEnPeriodo(?object $usuario, ?string $periodoActivo): bool
    {
        return $usuario !== null
            && $periodoActivo !== null
            && $usuario->verified === 'S'
            && $usuario->verified_period === $periodoActivo;
    }
}
