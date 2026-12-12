<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $teniaSesion = (bool) session()->get('logged_in');
        if ($teniaSesion && service('authenticatedSession')->validar($request)) {
            return null;
        }

        if ($this->expectsJson($request)) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'success' => false,
                    'message' => 'Debe iniciar sesión.',
                ]);
        }

        $login = redirect()->to('/login');
        return $teniaSesion ? $login : $login->with('error', 'Inicie Sesión');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function expectsJson(RequestInterface $request): bool
    {
        return $request->isAJAX()
            || str_contains((string) $request->getHeaderLine('Accept'), 'application/json')
            || str_contains((string) $request->getHeaderLine('Content-Type'), 'application/json');
    }
}
