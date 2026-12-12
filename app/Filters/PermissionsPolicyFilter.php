<?php

namespace App\Filters;

use App\Controllers\FotoUsuarioController;
use App\Controllers\RegistroRemotoController;
use App\Controllers\VerificacionLivenessController;
use App\Controllers\VerificacionLocalController;
use App\Controllers\VerificacionSinLivenessController;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class PermissionsPolicyFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $camara = false;
        $microfono = false;

        if ($request->getMethod() === 'GET' && $response->getStatusCode() === 200
            && str_starts_with($response->getHeaderLine('Content-Type'), 'text/html')) {
            $router = service('router');
            $controlador = $router->controllerName();
            $accion = is_string($controlador) ? ltrim($controlador, '\\') . '::' . $router->methodName() : '';

            [$camara, $microfono] = match ($accion) {
                // El anfitrión delega ambos permisos al detector del mismo origen.
                VerificacionLivenessController::class . '::index' => [true, true],
                FotoUsuarioController::class . '::index',
                VerificacionLocalController::class . '::index',
                VerificacionSinLivenessController::class . '::index' => [true, false],
                // La misma acción presenta estados y errores de enlace con HTTP 200, sin video.
                RegistroRemotoController::class . '::captura' => [
                    preg_match('/<video\b/i', (string) $response->getBody()) === 1, false,
                ],
                default => [false, false],
            };
        }

        return $response->setHeader('Permissions-Policy', sprintf(
            'camera=(%s), microphone=(%s), geolocation=(), payment=(), usb=(), display-capture=()',
            $camara ? 'self' : '',
            $microfono ? 'self' : ''
        ));
    }
}
