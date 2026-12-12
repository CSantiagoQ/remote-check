<?php

namespace App\Filters;

use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class DebugToolbarFilter extends DebugToolbar
{
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Omitir la barra en solicitudes con imágenes o credenciales sensibles.
        if ($request instanceof IncomingRequest) {
            $ruta = trim(urldecode($request->getPath()), '/ ');
            $omitirToolbar = match ($request->getMethod()) {
                'POST' => in_array($ruta, [
                    'foto-usuario/validar-calidad',
                    'foto-usuario/procesar-imagen',
                    'registro-remoto/procesar-foto',
                    'rekognition/verificar-1a1',
                    'rekognition/verificar-1a1-presencial',
                    'verificacion-liveness/crear-sesion',
                    'admin/limites-intentos',
                ], true) || preg_match('~^admin/aprobaciones/aprobar/[0-9]+$~D', $ruta) === 1,
                'GET' => str_starts_with($ruta, 'verificacion-liveness/resultados/')
                    || preg_match('~^(?:usuario/foto|mis-verificaciones/verificacion/foto|verificacion/comprobante|admin/aprobaciones/ver-foto)/[0-9]+$~D', $ruta) === 1,
                default => false,
            };

            if ($omitirToolbar) {
                return null;
            }
        }

        return parent::after($request, $response, $arguments);
    }
}
