<?php

namespace App\Controllers;

use App\Libraries\RespuestaArchivoPrivado;
use App\Libraries\RutasArchivos;
use App\Libraries\ValidacionEntrada;
use App\Models\CtrlAcreditacionesModel;
use CodeIgniter\HTTP\ResponseInterface;

class ComprobanteController extends BaseController
{
    public function consultarComprobante(string $id): ResponseInterface
    {
        $id = ValidacionEntrada::idRegistro($id);
        if ($id === null) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        $acreditacion = model(CtrlAcreditacionesModel::class)->find($id);
        $rol = (string) session()->get('rol');
        $solicitante = (int) session()->get('id_usuario');

        if (!$acreditacion || $solicitante <= 0 || !in_array($acreditacion->exito, ['A', 'P', 'R', 'C', 'E'], true)) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        $permitido = match ($rol) {
            'USER' => $solicitante === (int) $acreditacion->usuario_id,
            'OPERADOR', 'ADMIN' => $solicitante === (int) $acreditacion->operario_id
                && in_array($acreditacion->exito, ['P', 'R', 'C'], true),
            default => false,
        };
        if (!$permitido) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        return RespuestaArchivoPrivado::pdf(
            $this->response,
            RutasArchivos::rutaComprobante($acreditacion->periodo_numero, $acreditacion->pdf_nombre)
        );
    }
}
