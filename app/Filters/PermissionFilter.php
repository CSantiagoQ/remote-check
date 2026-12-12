<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Permissions;

class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $permissions = array_values(array_filter($arguments ?? []));
        if ($permissions === []) {
            return null;
        }

        $teniaSesion = (bool) session()->get('logged_in');
        $role = (string) session()->get('rol');
        $permitido = $teniaSesion && config(Permissions::class)->roleHasAnyPermission($role, $permissions);

        if (!$teniaSesion || !service('authenticatedSession')->validar($request, $permitido)) {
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

        if ($permitido) {
            return null;
        }

        if ($this->expectsJson($request)) {
            return service('response')
                ->setStatusCode(403)
                ->setJSON([
                    'success' => false,
                    'message' => 'No tiene permiso para realizar esta acción.',
                ]);
        }

        return redirect()
            ->to($this->redirectPathForRole($role))
            ->with('error', 'No tiene permiso para acceder a esta sección.');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function redirectPathForRole(string $role): string
    {
        return $role === 'USER' ? '/' : '/Panel';
    }

    private function expectsJson(RequestInterface $request): bool
    {
        return $request->isAJAX()
            || str_contains((string) $request->getHeaderLine('Accept'), 'application/json')
            || str_contains((string) $request->getHeaderLine('Content-Type'), 'application/json');
    }
}
