<?php

namespace App\Controllers;

use App\Models\TokenRegistroModel;
use App\Models\UsuarioModel;
use App\Models\ConfAcreditacionesModel;
use App\Models\AprobacionesFotoModel;
use App\Models\CtrlAcreditacionesModel;
use App\Libraries\CargaImagen;
use App\Libraries\ValidacionRostro;
use App\Libraries\RutasArchivos;
use App\Libraries\RekognitionFactory;
use App\Libraries\RegistroIntentosAcreditacion;
use App\Libraries\ValidacionEntrada;
use CodeIgniter\HTTP\ResponseInterface;

class RegistroRemotoController extends BaseController
{
    private $rekognition;

    public function __construct()
    {
        $this->rekognition = RekognitionFactory::crearCliente(sinReintentos: true);
    }
    /**
     * Muestra la bienvenida o el estado del registro remoto.
     * GET /registro-remoto/{token}
     */
    public function index(?string $token = null)
    {
        if (!ValidacionEntrada::token($token)) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'Enlace no válido.']);
        }

        $tokenModel = new TokenRegistroModel();
        $registroToken = $tokenModel->buscarPorToken($token);

        if (!$registroToken) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'Enlace no válido.']);
        }

        if ($this->tokenEstaExpirado($registroToken, $tokenModel)) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'El enlace ha expirado.']);
        }

        $userModel = new UsuarioModel();
        $user = $userModel->find($registroToken->id_usuario);
        if (!$user) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'No se encontró el registro del trabajador.']);
        }

        // Verificar si ya está verificado en el periodo actual
        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);
        if (!$this->tokenPerteneceAlPeriodoActivo($registroToken, $periodoActivo)) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'El enlace pertenece a un periodo cerrado.']);
        }

        if ($registroToken->estado === TokenRegistroModel::ESTADO_APROBADO || $userModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            // Mostrar mensaje de éxito (ya verificado)
            return view('user/registro_Remoto/VW_estado', [
                'titulo' => '¡Verificación exitosa!',
                'mensaje' => 'Usted ya ha sido verificado correctamente en el periodo actual.',
                'user' => $user,
                'tipo' => 'exito'
            ]);
        }

        if ($registroToken->estado === TokenRegistroModel::ESTADO_ESPERANDO) {
            return view('user/registro_Remoto/VW_estado', [
                'titulo' => 'Foto pendiente de revisión',
                'mensaje' => 'Su foto está siendo revisada por el administrador.',
                'user' => $user,
                'tipo' => 'info'
            ]);
        }

        if ($registroToken->estado === TokenRegistroModel::ESTADO_FALLO) {
            return view('user/registro_Remoto/VW_estado', [
                'titulo' => 'Verificación no completada',
                'mensaje' => 'Ha agotado sus intentos o su foto fue rechazada.',
                'user' => $user,
                'tipo' => 'error'
            ]);
        }

        if ($registroToken->estado === TokenRegistroModel::ESTADO_EXPIRADO) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'El enlace ha expirado.']);
        }

        // Verificar límite de intentos especiales (exito='X')
        $intentosFallidos = $this->contarIntentosFallidosEspeciales((int) $user->user_id, (string) $periodoActivo);

        $maxIntentos = (int) ($config->max_intentos_remotos ?? 5);
        if ($intentosFallidos >= $maxIntentos) {
            return view('user/registro_Remoto/VW_estado', [
                'titulo' => 'Límite de intentos alcanzado',
                'mensaje' => 'Ha agotado sus intentos.',
                'user' => $user,
                'tipo' => 'error'
            ]);
        }

        // Verificar si existe solicitud rechazada o pendiente para este token
        $aprobModel = new AprobacionesFotoModel();
        $solicitudExistente = $aprobModel->where('id_token', $registroToken->id)
            ->whereIn('estado', [
                AprobacionesFotoModel::ESTADO_PENDIENTE,
                AprobacionesFotoModel::ESTADO_RECHAZADA,
                AprobacionesFotoModel::ESTADO_APROBADA,
            ])
            ->first();

        if ($solicitudExistente) {
            if ($solicitudExistente->estado === AprobacionesFotoModel::ESTADO_APROBADA) {
                return view('user/registro_Remoto/VW_estado', [
                    'titulo' => '¡Verificación exitosa!',
                    'mensaje' => 'Su foto fue aprobada y usted fue verificado correctamente.',
                    'user' => $user,
                    'tipo' => 'exito'
                ]);
            }

            if ($solicitudExistente->estado === AprobacionesFotoModel::ESTADO_RECHAZADA) {
                return view('user/registro_Remoto/VW_estado', [
                    'titulo' => 'Foto rechazada',
                    'mensaje' => 'Su foto fue rechazada.',
                    'user' => $user,
                    'tipo' => 'error'
                ]);
            }

            return view('user/registro_Remoto/VW_estado', [
                'titulo' => 'Foto pendiente de revisión',
                'mensaje' => 'Su foto está siendo revisada por el administrador.',
                'user' => $user,
                'tipo' => 'info'
            ]);
        }

        return view('user/registro_Remoto/VW_bienvenida', [
            'user' => $user,
            'token' => $token
        ]);
    }

    /**
     * Procesar la foto enviada desde el flujo remoto
     * POST /registro-remoto/procesar-foto
     */
    public function procesarFoto(): ResponseInterface
    {
        if (!CargaImagen::solicitudTieneTamanoAdmitido($this->request)) {
            return $this->response->setJSON(['success' => false, 'message' => CargaImagen::MENSAJE_TAMANO_SOLICITUD]);
        }

        // Validar token
        $token = $this->request->getPost('token');
        if ($token === null || $token === '') {
            return $this->response->setJSON(['success' => false, 'message' => 'Token requerido']);
        }
        if (!ValidacionEntrada::token($token)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Enlace inválido']);
        }

        $tokenModel = new TokenRegistroModel();
        $registroToken = $tokenModel->buscarPorToken($token);

        if (!$registroToken) {
            return $this->response->setJSON(['success' => false, 'message' => 'Enlace inválido']);
        }

        if ($this->tokenEstaExpirado($registroToken, $tokenModel)) {
            $tokenModel->expirarToken((int) $registroToken->id);
            return $this->response->setJSON(['success' => false, 'message' => 'Enlace expirado']);
        }

        if (!$this->tokenPuedeProcesar($registroToken)) {
            return $this->response->setJSON(['success' => false, 'message' => $this->mensajeEstadoToken($registroToken->estado)]);
        }

        $userModel = new UsuarioModel();
        $user = $userModel->find($registroToken->id_usuario);
        if (!$user) {
            return $this->response->setJSON(['success' => false, 'message' => 'No se encontró el registro del trabajador.']);
        }

        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);
        if (!$this->tokenPerteneceAlPeriodoActivo($registroToken, $periodoActivo)) {
            $tokenModel->expirarToken((int) $registroToken->id);
            return $this->response->setJSON(['success' => false, 'message' => 'El enlace pertenece a un periodo cerrado']);
        }

        // Verificar que no haya sido verificado ya
        if ($userModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Ya ha sido verificado']);
        }

        // Límite de intentos
        $intentosFallidos = $this->contarIntentosFallidosEspeciales((int) $user->user_id, (string) $periodoActivo);
        $maxIntentos = (int) ($config->max_intentos_remotos ?? 5);
        if ($intentosFallidos >= $maxIntentos) {
            $tokenModel->marcarFallo((int) $registroToken->id);
            return $this->response->setJSON(['success' => false, 'message' => 'Límite de intentos alcanzado']);
        }

        // Verificar que no haya ya una solicitud pendiente o rechazada
        $aprobModel = new AprobacionesFotoModel();
        if ($aprobModel->existeSolicitudPorToken($registroToken->id)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Ya existe una solicitud para este enlace']);
        }

        // Mantener ambos formatos de envío; una entrada Base64 inválida no cae al archivo alternativo.
        $imagenBase64 = $this->request->getPost('imagen');
        $carga = $imagenBase64 !== null && $imagenBase64 !== ''
            ? CargaImagen::desdeBase64($imagenBase64)
            : CargaImagen::desdeArchivo($this->request->getFile('foto'));
        if (!$carga['success']) {
            return $this->response->setJSON($carga);
        }
        $imagenBytes = $carga['imagen_bytes'];

        // Validación de calidad facial
        try {
            //
            // El valor '80' que se envia a detectarYValidar(), es el Brillo Minimo que se necesita para el Registro Remoto del Usuario.
            //
            $validacionRostro = ValidacionRostro::detectarYValidar($this->rekognition, $imagenBytes, 80, 'registro remoto');
            if (!$validacionRostro['success']) {
                $motivo = ($validacionRostro['reason'] ?? '') === 'aws'
                    ? RegistroIntentosAcreditacion::MOTIVO_FALLO_AWS
                    : (string) $validacionRostro['message'];

                RegistroIntentosAcreditacion::registrarFallo(
                    (int) $user->user_id,
                    (string) $periodoActivo,
                    $motivo,
                    'X'
                );

                $intentosActuales = $intentosFallidos + 1;
                $intentosRestantes = max(0, $maxIntentos - $intentosActuales);
                if ($intentosRestantes <= 0) {
                    $tokenModel->marcarFallo((int) $registroToken->id);
                } else {
                    $tokenModel->marcarIntentando((int) $registroToken->id);
                }

                return $this->response->setJSON([
                    'success' => false,
                    'message' => $validacionRostro['message'],
                    'razon' => $validacionRostro['reason'],
                    'intentosRestantes' => $intentosRestantes,
                ]);
            }

            // Si pasa validación: guardar imagen en pendientes privados.
            $nombreArchivo = bin2hex(random_bytes(10)) . '.jpg';
            $rutaCompleta = RutasArchivos::rutaFotoPendiente((int) $registroToken->id, $nombreArchivo);
            if ($rutaCompleta === null || !RutasArchivos::guardarNuevo($rutaCompleta, $imagenBytes)) {
                log_message('error', 'No se pudo guardar la foto privada pendiente de revisión.');
                return $this->response->setJSON(['success' => false, 'message' => 'No se pudo guardar la imagen.']);
            }

            // Insertar en aprobaciones_fotos
            $aprobModel->crearSolicitud([
                'id_token'            => $registroToken->id,
                'id_usuario'     => $user->user_id,
                'id_admin_generador'  => $registroToken->id_admin,
                'foto_nombre'         => $nombreArchivo,
                'estado'              => AprobacionesFotoModel::ESTADO_PENDIENTE
            ]);
            $tokenModel->marcarEsperando((int) $registroToken->id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Foto enviada para revisión'
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error al procesar la foto de registro remoto: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Error al procesar la imagen.']);
        }
    }

    private function contarIntentosFallidosEspeciales(int $userId, string $periodoActivo): int
    {
        return (new CtrlAcreditacionesModel())->contarFallosEspeciales($userId, $periodoActivo);
    }

    private function tokenPerteneceAlPeriodoActivo(object $registroToken, ?string $periodoActivo): bool
    {
        return $periodoActivo !== null && $registroToken->periodo_numero === $periodoActivo;
    }

    private function tokenEstaExpirado(object $registroToken, TokenRegistroModel $tokenModel): bool
    {
        return $tokenModel->estaExpirado($registroToken);
    }

    private function tokenPuedeProcesar(object $registroToken): bool
    {
        return in_array($registroToken->estado, TokenRegistroModel::ESTADOS_PROCESABLES, true);
    }

    private function mensajeEstadoToken(string $estado): string
    {
        return match ($estado) {
            TokenRegistroModel::ESTADO_ESPERANDO => 'La foto ya fue enviada y está pendiente de revisión',
            TokenRegistroModel::ESTADO_APROBADO => 'La verificación ya fue aprobada',
            TokenRegistroModel::ESTADO_FALLO => 'Se agotaron los intentos de verificación remota',
            TokenRegistroModel::ESTADO_EXPIRADO => 'El enlace ha expirado',
            default => 'El enlace no permite realizar este proceso',
        };
    }

    public function captura(?string $token = null)
    {
        if ($token === null || $token === '') {
            return redirect()->to('/');
        }
        if (!ValidacionEntrada::token($token)) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'Enlace inválido.']);
        }

        $tokenModel = new TokenRegistroModel();
        $registroToken = $tokenModel->buscarPorToken($token);

        if (!$registroToken) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'Enlace inválido.']);
        }

        if ($this->tokenEstaExpirado($registroToken, $tokenModel)) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'Enlace expirado.']);
        }

        if (!$this->tokenPuedeProcesar($registroToken)) {
            return view('user/registro_Remoto/VW_estado', [
                'titulo' => 'Proceso no disponible',
                'mensaje' => $this->mensajeEstadoToken($registroToken->estado),
                'user' => null,
                'tipo' => $registroToken->estado === TokenRegistroModel::ESTADO_ESPERANDO ? 'info' : 'error'
            ]);
        }

        $userModel = new UsuarioModel();
        $user = $userModel->find($registroToken->id_usuario);
        if (!$user) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'No se encontró el registro del trabajador.']);
        }

        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);
        if (!$this->tokenPerteneceAlPeriodoActivo($registroToken, $periodoActivo)) {
            return view('user/registro_Remoto/VW_error', ['mensaje' => 'El enlace pertenece a un periodo cerrado.']);
        }

        // Verificar que no esté verificado ya
        if ($userModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return view('user/registro_Remoto/VW_estado', [
                'titulo' => 'Verificación exitosa',
                'mensaje' => 'Usted ya ha sido verificado en el periodo actual.',
                'user' => $user,
                'tipo' => 'exito'
            ]);
        }

        // Los fallos especiales ('X') se cuentan solo en el periodo activo.
        $fallos = $this->contarIntentosFallidosEspeciales((int) $user->user_id, (string) $periodoActivo);

        $maxIntentos = (int)($config->max_intentos_remotos ?? 5);
        $intentoActual = $fallos + 1;

        $nombreCompleto = trim($user->user_names . ' ' . $user->first_last_name . ' ' . $user->second_last_name);

        return view('user/registro_Remoto/VW_registroRemoto', [
            'token'        => $token,
            'nombre'       => $nombreCompleto,
            'maxIntentos'  => $maxIntentos,
            'intentoActual' => $intentoActual,
        ]);
    }
}
