<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ValidacionEntrada;
use App\Models\ConfAcreditacionesModel;
use App\Models\UsuarioModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class LimitesIntentosController extends BaseController
{
    private const MIN_INTENTOS = 1;
    private const MAX_INTENTOS = 255;
    private const MAX_CONFIRMACIONES = 5;
    private const VENTANA_CONFIRMACION = 300;

    public function index(): string
    {
        $configuracion = null;
        $errorCarga = null;

        try {
            $configuracion = (new ConfAcreditacionesModel())->obtenerConfiguracion();
            if ($configuracion === null) {
                $errorCarga = 'No existe una configuración de límites de intentos.';
            }
        } catch (\Throwable $e) {
            log_message('error', 'No se pudo consultar la configuración de límites de intentos: {exception}', ['exception' => $e]);
            $errorCarga = 'No se pudieron cargar los límites de intentos. Vuelva a intentarlo.';
        }

        return view('admin/VW_limitesIntentos', [
            'configuracion' => $configuracion,
            'errorCarga' => $errorCarga,
            'resultado' => session()->getFlashdata('limitesIntentos') ?? [],
            'minIntentos' => self::MIN_INTENTOS,
            'maxIntentos' => self::MAX_INTENTOS,
        ]);
    }

    public function guardar(): ResponseInterface
    {
        $limites = [];
        $errores = [];

        foreach (['max_intentos_remotos', 'max_intentos_locales'] as $campo) {
            $limite = ValidacionEntrada::entero($this->request->getPost($campo), self::MIN_INTENTOS, self::MAX_INTENTOS);
            if ($limite === null) {
                $errores[$campo] = 'Ingrese un número entero entre ' . self::MIN_INTENTOS . ' y ' . self::MAX_INTENTOS . '.';
            } else {
                $limites[$campo] = $limite;
            }
        }

        if ($errores !== []) {
            return $this->rechazar(
                'invalid_limits',
                'No se guardaron los cambios. Revise los campos indicados.',
                ['errores' => $errores, 'valores' => $limites],
            );
        }

        $resultado = ['valores' => $limites];
        $password = $this->request->getPost('confirmacion_password');
        if (!is_string($password) || $password === '') {
            return $this->rechazar('password_required', 'Ingrese su contraseña actual para confirmar los cambios.', $resultado);
        }
        if (!ValidacionEntrada::password($password)) {
            return $this->rechazar('invalid_credentials', 'La contraseña no es correcta. Vuelva a intentarlo.', $resultado);
        }

        try {
            $sesion = session();
            $idUsuario = (int) $sesion->get('id_usuario');
            $correo = $sesion->get('correo');
            $throttler = service('throttler');
            $claveConfirmacion = 'confirmar-limites-' . $idUsuario;
            if (!$throttler->check($claveConfirmacion, self::MAX_CONFIRMACIONES, self::VENTANA_CONFIRMACION)) {
                return $this->rechazar(
                    'confirmation_throttled',
                    'Demasiados intentos de confirmación. Espere antes de volver a intentarlo.',
                    $resultado,
                );
            }

            $administrador = is_string($correo) && $correo !== '' && $idUsuario > 0
                ? (new UsuarioModel())->validarCredenciales($correo, $password)
                : null;
            if ($administrador === null || (int) $administrador->user_id !== $idUsuario || $administrador->role !== 'ADMIN') {
                return $this->rechazar('invalid_credentials', 'La contraseña no es correcta. Vuelva a intentarlo.', $resultado);
            }

            $throttler->remove($claveConfirmacion);
            $modelo = new ConfAcreditacionesModel();
            $configuracion = $modelo->obtenerConfiguracion();
            if ($configuracion !== null && $modelo->update((int) $configuracion->id, $limites)) {
                $guardado = ['guardado' => true];
                if ($this->request->isAJAX()) {
                    session()->setFlashdata('limitesIntentos', $guardado);
                    return $this->response->setJSON(['success' => true]);
                }

                return $this->volver($guardado);
            }
        } catch (\Throwable $e) {
            log_message('error', 'No se pudieron confirmar o guardar los límites de intentos ({tipo}).', ['tipo' => $e::class]);
        }

        return $this->rechazar('save_failed', 'No se pudieron guardar los límites de intentos. Vuelva a intentarlo.', $resultado);
    }

    private function rechazar(string $codigo, string $mensaje, array $resultado): ResponseInterface
    {
        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['success' => false, 'code' => $codigo, 'message' => $mensaje]);
        }

        if ($codigo !== 'invalid_limits') {
            $resultado += ['errorConfirmacion' => $mensaje, 'codigoConfirmacion' => $codigo];
        }

        return $this->volver($resultado);
    }

    private function volver(array $resultado): RedirectResponse
    {
        return redirect()->to(base_url('admin/limites-intentos'), 303)->with('limitesIntentos', $resultado);
    }
}
