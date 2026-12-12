<?php

namespace App\Controllers;

use App\Libraries\RespuestaArchivoPrivado;
use App\Libraries\RutasArchivos;
use App\Libraries\ValidacionEntrada;
use App\Models\UsuarioModel;
use CodeIgniter\HTTP\ResponseInterface;

class FotoPerfilController extends BaseController
{
    public function mostrar(string $userId): ResponseInterface
    {
        $userId = ValidacionEntrada::idPersona($userId);
        if ($userId === null || ((string) session()->get('rol') === 'USER' && $userId !== (int) session()->get('id_usuario'))) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        $usuario = model(UsuarioModel::class)->find($userId);
        if (!$usuario || $usuario->user_state !== 'A' || $usuario->role !== 'USER') {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        return RespuestaArchivoPrivado::imagen($this->response, RutasArchivos::rutaFotoPerfil($userId));
    }
}
