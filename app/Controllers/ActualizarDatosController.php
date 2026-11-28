<?php

namespace App\Controllers;

use App\Models\UsuarioModel;

class ActualizarDatosController extends BaseController
{
    public function index(?int $userId = null): string
    {
        $personaModel = new UsuarioModel();

        $data['personas'] = $personaModel->findALL();
        $data['userId'] = $userId;

        return view('operador/VW_actualizarDatos', $data);
    }

    public function getPersonaData($id_usuario = null)
    {
        $usuarioModel = new UsuarioModel();
        $persona = $usuarioModel->find($id_usuario);

        if ($persona) {
            // Devuelve los campos que necesitas
            return $this->response->setJSON([
                'success' => true,
                'cbennombre' => $persona->cbennombre ?? '',
                'benetelefono' => $persona->benetelefono ?? '',
                'benecorreo' => $persona->benecorreo ?? '',
                'benerfc' => $persona->benerfc ?? ''
            ]);
        } else {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Persona no encontrada'
            ]);
        }
    }
}
