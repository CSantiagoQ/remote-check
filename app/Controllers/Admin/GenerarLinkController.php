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
    /**
     * Genera un enlace de registro remoto.
     * Endpoint: POST /admin/generar-enlace/{id_usuario}
     */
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

        // 3. Obtener el periodo activo antes de comprobar la verificación.
        $confModel = new ConfAcreditacionesModel();
        $configuracion = $confModel->obtenerConfiguracion(); // solo hay un registro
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

        // 4. Solo puede haber un enlace activo por persona y periodo.
        $tokenModel = new TokenRegistroModel();
        if ($tokenModel->existeTokenActivo($userId, $periodoActivo)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Ya existe un enlace activo para la persona seleccionada en este periodo.'
            ]);
        }

        // 5. Generar token único
        $token = bin2hex(random_bytes(32)); // 64 caracteres hexadecimales

        // 6. Insertar en la base de datos
        $idAdmin = session()->get('id_usuario');

        $tokenModel->crearToken([
            'token'             => $token,
            'id_usuario'   => $userId,
            'id_admin'          => $idAdmin,
            'periodo_numero'    => $periodoActivo,
            'fecha_expiracion'  => null, // se calculará en el modelo
            'estado'            => TokenRegistroModel::ESTADO_ACTIVO
        ]);

        // 7. Construir la URL y devolverla
        $url = base_url('registro-remoto/' . $token);

        return $this->response->setJSON([
            'success' => true,
            'url'     => $url,
            'message' => 'Enlace generado correctamente',
            'csrf_token' => csrf_hash()
        ]);
    }
}
