<?php

namespace App\Controllers;

use App\Libraries\ValidacionEntrada;
use App\Models\UsuarioModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class ActualizarDatosController extends BaseController
{
    public function index(?string $userId = null): string
    {
        $id = ValidacionEntrada::idPersona($userId);
        if ($userId !== null && $id === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $personaModel = new UsuarioModel();

        $data['personas'] = $personaModel->findALL();
        $data['userId'] = $id;

        return view('operador/VW_actualizarDatos', $data);
    }

    public function getPersonaData(?string $id_usuario = null)
    {
        $id = ValidacionEntrada::idPersona($id_usuario);
        $persona = $id === null ? null : (new UsuarioModel())->find($id);

        if ($persona) {
            // Devuelve los campos que necesitas
            return $this->response->setJSON([
                'success' => true,
                'user_names' => $persona->user_names ?? '',
                'phone_number' => $persona->phone_number ?? '',
                'email' => $persona->email ?? '',
                'rfc' => $persona->rfc ?? ''
            ]);
        } else {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Persona no encontrada'
            ]);
        }
    }
}
