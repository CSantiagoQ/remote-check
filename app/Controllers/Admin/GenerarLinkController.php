<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ValidacionEntrada;
use App\Models\TokenRegistroModel;
use App\Models\UsuarioModel;
use App\Models\ConfAcreditacionesModel;
use CodeIgniter\HTTP\ResponseInterface;

class GenerarLinkController extends BaseController
{
    public function generar(string $userId): ResponseInterface
    {
        $userId = ValidacionEntrada::idPersona($userId);
        $userModel = new UsuarioModel();
        $user = $userId === null ? null : $userModel->find($userId);
        if (!$user) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No se encontró el registro del trabajador.'
            ]);
        }

        $confModel = new ConfAcreditacionesModel();
        $configuracion = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($configuracion);
        if (!$periodoActivo) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No hay periodo activo configurado'
            ]);
        }

        if ($userModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'La verificación de la persona seleccionada ya se completó en este periodo.'
            ]);
        }

        $tokenModel = new TokenRegistroModel();
        if ($tokenModel->existeTokenActivo($userId, $periodoActivo)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Ya existe un enlace activo para la persona seleccionada en este periodo.'
            ]);
        }

        $token = bin2hex(random_bytes(32));

        $idAdmin = session()->get('id_usuario');

        $tokenModel->crearToken([
            'token'             => $token,
            'id_usuario'   => $userId,
            'id_admin'          => $idAdmin,
            'periodo_numero'    => $periodoActivo,
            'fecha_expiracion'  => null,
            'estado'            => TokenRegistroModel::ESTADO_ACTIVO
        ]);

        $url = base_url('registro-remoto/' . $token);

        return $this->response->setJSON([
            'success' => true,
            'url'     => $url,
            'message' => 'Enlace generado correctamente',
            'csrf_token' => csrf_hash()
        ]);
    }
}
