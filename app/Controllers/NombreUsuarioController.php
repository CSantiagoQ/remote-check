<?php

namespace App\Controllers;

use App\Libraries\ValidacionEntrada;

class NombreUsuarioController extends BaseController
{
    public function nombre(string $userId)
    {
        $userId = ValidacionEntrada::idPersona($userId);
        if ($userId === null) {
            return $this->response->setJSON(['success' => false, 'message' => 'No se encontró el registro trabajador.']);
        }

        $rol = (string) session()->get('rol');

        if ($rol === 'USER' && $userId !== (int) session()->get('id_usuario')) {
            return $this->response
                ->setJSON(['success' => false, 'message' => 'Acceso denegado']);
        }

        $user = \Config\Database::connect()
            ->table('users')
            ->select('user_names')
            ->where('user_id', $userId)
            ->where('role', 'USER')
            ->where('user_state', 'A')
            ->get()
            ->getRowArray();

        if (!$user) {
            return $this->response
                ->setJSON(['success' => false, 'message' => 'No se encontró el registro trabajador.']);
        }

        return $this->response->setJSON([
            'success' => true,
            'user_names' => $user['user_names'] ?? '',
        ]);
    }
}
