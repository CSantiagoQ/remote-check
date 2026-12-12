<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AuthSessionModel;
use Closure;
use CodeIgniter\HTTP\RequestInterface;
use Config\SessionPolicy;

class AuthenticatedSession
{
    private const SESSION_KEY = 'auth_session_key';

    public function __construct(
        private readonly AuthSessionModel $registro,
        private readonly SessionPolicy $politica,
        private readonly Closure $reloj,
    ) {
    }

    public function iniciar(int $usuario, string $rol): void
    {
        $sesion = session();
        $anterior = $this->identidad();
        if ($anterior !== null) {
            $this->registro->revocar($anterior['usuario'], $anterior['hash']);
        }

        $clave = bin2hex(random_bytes(32));
        $ahora = ($this->reloj)();
        $this->registro->registrar($usuario, hash('sha256', $clave), $ahora, $ahora + $this->limite($rol));

        $sesion->remove(array_keys($_SESSION ?? []));
        $sesion->regenerate(true);
        $sesion->set(self::SESSION_KEY, $clave);
    }

    public function validar(RequestInterface $request, bool $renovar = true): bool
    {
        if (!session()->get('logged_in')) {
            return false;
        }

        $identidad = $this->identidad();
        if ($identidad !== null) {
            $ahora = ($this->reloj)();
            $vence = $renovar && $this->cuentaComoActividad($request)
                ? $ahora + $this->limite((string) session()->get('rol'))
                : null;
            if ($this->registro->validar($identidad['usuario'], $identidad['hash'], $ahora, $vence)) {
                return true;
            }
        }

        $this->destruirSesionLocal();
        return false;
    }

    public function cerrar(bool $todas = false): void
    {
        $identidad = $this->identidad();
        if ($identidad !== null) {
            $this->registro->revocar($identidad['usuario'], $todas ? null : $identidad['hash']);
        }

        $this->destruirSesionLocal();
    }

    public function otrasSesionesAdmin(): int
    {
        if (session()->get('rol') !== 'ADMIN') {
            return 0;
        }

        $identidad = $this->identidad();
        return $identidad === null ? 0 : $this->registro->contarOtras(
            $identidad['usuario'],
            $identidad['hash'],
            ($this->reloj)(),
        );
    }

    /** @return array{usuario: int, hash: string}|null */
    private function identidad(): ?array
    {
        $sesion = session();
        $usuario = (int) $sesion->get('id_usuario');
        $clave = $sesion->get(self::SESSION_KEY);

        if (!$sesion->get('logged_in') || $usuario < 1 || !is_string($clave) || $clave === '') {
            return null;
        }

        return ['usuario' => $usuario, 'hash' => hash('sha256', $clave)];
    }

    private function limite(string $rol): int
    {
        return max(1, $rol === 'ADMIN' ? $this->politica->adminIdleSeconds : $this->politica->idleSeconds);
    }

    private function cuentaComoActividad(RequestInterface $request): bool
    {
        if (!in_array(strtoupper($request->getMethod()), ['GET', 'HEAD'], true)) {
            return true;
        }

        $destino = $request->getHeaderLine('Sec-Fetch-Dest');
        return ($destino === '' || in_array($destino, ['document', 'empty'], true))
            && $request->getHeaderLine('X-Session-Activity') !== 'passive'
            && !str_contains($request->getHeaderLine('Sec-Purpose'), 'prefetch')
            && !str_contains($request->getHeaderLine('Purpose'), 'prefetch');
    }

    private function destruirSesionLocal(): void
    {
        $sesion = session();
        $sesion->remove(array_keys($_SESSION ?? []));
        $sesion->destroy();
    }
}
