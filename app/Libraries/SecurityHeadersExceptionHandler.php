<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Filters\PermissionsPolicyFilter;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use CodeIgniter\Filters\SecureHeaders;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class SecurityHeadersExceptionHandler implements ExceptionHandlerInterface
{
    public const STATUS_CODES = [400, 404, 500];

    public function __construct(private readonly ExceptionHandlerInterface $handler)
    {
    }

    public function handle(
        Throwable $exception,
        RequestInterface $request,
        ResponseInterface $response,
        int $statusCode,
        int $exitCode,
    ): void {
        if ($request instanceof IncomingRequest && in_array($statusCode, self::STATUS_CODES, true)) {
            $response->setStatusCode($statusCode);
            (new SecureHeaders())->after($request, $response);
            (new PermissionsPolicyFilter())->after($request, $response);

            // El manejador imprime la vista HTML sin llamar a Response::send().
            // Para otros formatos, send() se encarga de finalizar y emitir la CSP.
            if (str_contains($request->getHeaderLine('Accept'), 'text/html')) {
                $response->setContentType('text/html');
                $response->setProtocolVersion($request->getProtocolVersion());
                $response->getCSP()->finalize($response);
                $response->sendHeaders();
            }
        }

        $this->handler->handle($exception, $request, $response, $statusCode, $exitCode);
    }
}
