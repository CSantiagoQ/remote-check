<?php

namespace App\Models;

use CodeIgniter\Model;

class UsuarioModel extends Model
{
    protected $table = 'cat_usuarios';
    protected $primaryKey = 'id_usuario';

    protected $allowedFields = [
        'benerfc',
        'cbennombre',
        'benecorreo',
        'benetelefono',
        'password',
        'edo_usuario',
        'rol',
        'periodo_numero',
        'face_id',
        'ya_verificado',
        'ultima_acreditacion_id',
        'benenombre'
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
        return $this->where('benecorreo', $correo)
            ->where('password', $password) // SOLO DEMO
            ->where('edo_usuario', 'A')
            ->first();
    }

    public function contarUsuarios(): int
    {
        return (int) $this->builder()->countAllResults();
    }

    public function reiniciarVerificacion(): void
    {
        $this->builder()->update([
            'periodo_numero' => null,
            'ya_verificado' => null,
            'ultima_acreditacion_id' => null,
        ]);
    }

    public function estaVerificadoEnPeriodo(?object $usuario, ?string $periodoActivo): bool
    {
        return $usuario !== null
            && $periodoActivo !== null
            && $usuario->ya_verificado === 'S'
            && $usuario->periodo_numero === $periodoActivo;
    }
}
