<?php

namespace App\Controllers;

class ComprobanteController extends BaseController
{
    /**
     * Muestra el comprobante PDF de una verificación exitosa en el navegador.
     *
     * @param int $id ID del registro en ctrl_acreditaciones
     * @return \CodeIgniter\HTTP\Response|mixed
     */
    public function consultarComprobante($id)
    {
        $db = \Config\Database::connect();
        $builder = $db->table('ctrl_acreditaciones');
        $acreditacion = $builder->select(['id', 'usuario_id', 'periodo_numero', 'pdf_nombre', 'exito'])
            ->where('id', (int) $id)
            ->get()
            ->getRow();

        if (!$acreditacion) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'La verificación solicitada no existe.'
            ]);
        }

        if ((string) session()->get('rol') === 'USER' && (int) $acreditacion->usuario_id !== (int) session()->get('id_usuario')) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No tiene permiso para consultar este comprobante.'
            ]);
        }

        if (empty($acreditacion->pdf_nombre)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Esta verificación no tiene comprobante PDF asociado.'
            ]);
        }

        // Reconstruir ruta: uploads/comprobantesVerificaciones/{año}/{periodo}/{archivo}
        $partes = explode('-', $acreditacion->periodo_numero);
        if (count($partes) !== 2) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Formato de periodo incorrecto en el registro.'
            ]);
        }
        $anio    = $partes[0];
        $periodo = $partes[1];
        $archivo = $acreditacion->pdf_nombre;

        $ruta = FCPATH . 'uploads/comprobantesVerificaciones/' . $anio . '/' . $periodo . '/' . $archivo;

        if (!file_exists($ruta)) {
            log_message('error', 'Comprobante no encontrado: ' . $ruta);
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El archivo del comprobante no se encuentra en el servidor.'
            ]);
        }

        // Servir el PDF en el navegador (se abre en nueva pestaña gracias a inline)
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $archivo . '"')
            ->setBody(file_get_contents($ruta));
    }
}
