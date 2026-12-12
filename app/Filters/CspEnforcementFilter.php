<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\ContentSecurityPolicy;

final class CspEnforcementFilter implements FilterInterface
{
    private const PANTALLAS_VALIDADAS = [
        'login',
        '/',
        'Panel',
        'mi-cuenta',
        'mis-verificaciones',
        'listado-personal',
        'admin/aprobaciones',
        'admin/periodos',
        'admin/limites-intentos',
    ];

    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (ENVIRONMENT !== 'production' || CI_DEBUG || !config(ContentSecurityPolicy::class)->enforceValidatedPages
            || !$request instanceof IncomingRequest || $request->getMethod() !== 'GET' || $response->getStatusCode() !== 200
            || strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'), 2)[0])) !== 'text/html') {
            return null;
        }

        // Usar la ruta resuelta, no prefijos de la URL ni el nombre del controlador.
        $ruta = service('router')->getMatchedRoute()[0] ?? null;
        if (in_array($ruta, self::PANTALLAS_VALIDADAS, true)) {
            // Response::send() compila y emite la política con sus directivas existentes.
            $response->getCSP()->reportOnly(false);
        }

        return null;
    }
}
