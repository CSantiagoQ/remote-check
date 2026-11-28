<?php

namespace App\Controllers;

class NombreUsuarioController extends BaseController
{
    public function nombre(int $userId)
    {
        $rol = (string) session()->get('rol');

        if ($rol === 'USER' && $userId !== (int) session()->get('id_usuario')) {
            return $this->response
                ->setJSON(['success' => false, 'message' => 'Acceso denegado']);
        }

        $user = \Config\Database::connect()
            ->table('cat_usuarios')
            ->select('cbennombre')
            ->where('id_usuario', $userId)
            ->where('rol', 'USER')
            ->where('edo_usuario', 'A')
            ->get()
            ->getRowArray();

        if (!$user) {
            return $this->response
                ->setJSON(['success' => false, 'message' => 'No se encontró el registro de la persona trabajadora.']);
        }

        return $this->response->setJSON([
            'success' => true,
            'cbennombre' => $user['cbennombre'] ?? '',
        ]);
    }
}
