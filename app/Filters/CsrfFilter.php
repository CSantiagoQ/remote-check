<?php

namespace App\Filters;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Security\Exceptions\SecurityException;

class CsrfFilter extends CSRF
{
    public function before(RequestInterface $request, $arguments = null)
    {
        try {
            return parent::before($request, $arguments);
        } catch (SecurityException $e) {
            if (! $request instanceof IncomingRequest || ! $request->isAJAX()) {
                throw $e;
            }

            return service('response')->setStatusCode(403)->setJSON([
                'success' => false,
                'code'    => 'csrf_invalid',
                'message' => 'Recargue la página antes de volver a intentar la operación.',
            ]);
        }
    }
}
