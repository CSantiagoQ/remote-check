<?php

namespace App\Controllers;

use App\Models\UsuarioModel;
use App\Libraries\ValidacionEntrada;

class VerificacionLocalController extends BaseController
{
    public function index(?string $userId = null)
    {
        $userId = ValidacionEntrada::idPersona($userId);
        if ($userId === null) {
            return redirect()->to('/listado-personal')->with('error', 'Seleccione a una persona del listado de personal para verificar su identidad.');
        }

        $usuarioModel = new UsuarioModel();
        $user = $usuarioModel->find($userId);

        return view('operador/VW_verificacionLocal', [
            'user' => $user,
            'userId' => $userId,
        ]);
    }
}
