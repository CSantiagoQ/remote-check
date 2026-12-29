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

    public function validarCredenciales(string $correo, #[\SensitiveParameter] string $password): ?object
    {
        $cuentas = $this->select('user_id, email, user_names, role, password')
            ->where('email', $correo)
            ->where('user_state', 'A')
            ->findAll(2);
        if (count($cuentas) !== 1) {
            return null;
        }

        $usuario = $cuentas[0];
        $hash = $usuario->password;
        if (!is_string($hash) || password_get_info($hash)['algoName'] !== 'argon2id'
            || !password_verify($password, $hash)) {
            return null;
        }

        unset($usuario->password);
        return $usuario;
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

    public function obtenerRostros(): array
    {
        $filas = $this->builder()->select('face_id')
            ->where('face_id IS NOT NULL')->where('face_id !=', '')
            ->get()->getResultArray();

        return array_column($filas, 'face_id');
    }

    public function rostroEnUso(string $faceId): bool
    {
        return $this->builder()->where('face_id', $faceId)->countAllResults() > 0;
    }

    public function registrarReferencia(object $usuario, string $faceId, string $periodo, int $intentoId): bool
    {
        $builder = $this->builder()->where('user_id', $usuario->user_id);
        $rostroAnterior = (string) ($usuario->face_id ?? '');
        if ($rostroAnterior === '') {
            $builder->groupStart()->where('face_id', null)->orWhere('face_id', '')->groupEnd();
        } else {
            $builder->where('face_id', $rostroAnterior);
        }
        $builder->groupStart()
            ->where('verified', null)->orWhere('verified !=', 'S')
            ->orWhere('verified_period', null)->orWhere('verified_period !=', $periodo)
            ->groupEnd();

        return $builder->update([
            'face_id'            => $faceId,
            'verified'           => 'S',
            'last_attendance_id' => $intentoId,
            'verified_period'    => $periodo,
        ]) && $this->db->affectedRows() === 1;
    }

    public function estaVerificadoEnPeriodo(?object $usuario, ?string $periodoActivo): bool
    {
        return $usuario !== null
            && $periodoActivo !== null
            && $usuario->verified === 'S'
            && $usuario->verified_period === $periodoActivo;
    }
}
