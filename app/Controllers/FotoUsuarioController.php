<?php

namespace App\Controllers;

use App\Models\UsuarioModel;
use App\Models\ConfAcreditacionesModel;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use App\Libraries\CargaImagen;
use App\Libraries\ValidacionRostro;
use App\Libraries\ReferenciaFacial;
use App\Libraries\RutasArchivos;
use App\Libraries\RekognitionFactory;
use App\Libraries\RegistroIntentosAcreditacion;
use App\Libraries\ValidacionEntrada;

class FotoUsuarioController extends BaseController
{
    private const SESSION_VALIDACIONES_CALIDAD = 'validaciones_calidad_registro';
    private const VIGENCIA_VALIDACION_SEGUNDOS = 300;

    private $rekognition;

    public function __construct()
    {
        $this->rekognition = RekognitionFactory::crearCliente(sinReintentos: true);
    }

    public function index(?string $userId = null)
    {
        $userId = ValidacionEntrada::idPersona($userId);
        if ($userId === null) {
            return redirect()->to('/listado-personal')->with('error', 'Seleccione a una persona del listado de personal.');
        }
        $usuarioModel = new UsuarioModel();
        $user = $usuarioModel->find($userId);
        return view('operador/VW_fotoUsuario', [
            'user' => $user,
            'userId' => $userId,
        ]);
    }

    public function validarCalidadImagen()
    {
        $contexto = $this->prepararSolicitudImagen();
        if (!$contexto['success']) {
            return $this->responderJson($contexto);
        }

        $validacionRostro = ValidacionRostro::detectarYValidar(
            $this->rekognition,
            $contexto['imagen_bytes'],
            80,
            'prevalidación de registro'
        );
        if (!$validacionRostro['success']) {
            $this->registrarFalloEspecialPresencial(
                $contexto,
                $validacionRostro['reason'] === 'aws' ? RegistroIntentosAcreditacion::MOTIVO_FALLO_AWS : $validacionRostro['message']
            );
            return $this->responderJson([
                'success' => false,
                'razon' => $validacionRostro['reason'],
                'message' => $validacionRostro['message'],
            ]);
        }

        $tokenValidacion = $this->crearComprobanteValidacion($contexto);

        return $this->responderJson([
            'success' => true,
            'message' => 'La fotografía cumple los requisitos de calidad.',
            'token_validacion' => $tokenValidacion,
        ]);
    }

    public function procesarImagen()
    {
        $contexto = $this->prepararSolicitudImagen(requiereToken: true);
        if (!$contexto['success']) {
            return $this->responderJson($contexto);
        }

        if (!$this->consumirComprobanteValidacion($contexto['token_validacion'], $contexto)) {
            return $this->responderJson($this->rechazoTokenValidacion());
        }

        $usuarioId = $contexto['usuario_id'];
        $tipo = $contexto['tipo'];
        $referencia = new ReferenciaFacial($this->rekognition, RekognitionFactory::obtenerCollectionId());
        $resultado = $referencia->guardar(
            $contexto['persona'],
            $contexto['imagen_bytes'],
            $contexto['periodo_activo'],
            $tipo,
            session()->get('id_usuario') ? (int) session()->get('id_usuario') : null,
        );

        if (!$resultado['success']) {
            $falloAws = $resultado['razon'] === 'aws';
            if ($falloAws || $resultado['razon'] === 'sin_rostro') {
                $this->registrarFalloEspecialPresencial(
                    $contexto,
                    $falloAws ? RegistroIntentosAcreditacion::MOTIVO_FALLO_AWS : $resultado['message']
                );
            }
            $respuesta = ['success' => false, 'message' => $resultado['message']];
            if ($falloAws) {
                $respuesta['razon'] = 'aws';
            }
            return $this->responderJson($respuesta);
        }

        return $this->responderJson([
            'success'   => true,
            'message'   => 'Imagen procesada correctamente.',
            'face_id'   => $resultado['face_id'],
            'tipo'      => $tipo,
            'ruta_foto' => base_url('usuario/foto/' . $usuarioId),
            'pdf_url'   => $resultado['pdf_generado'] ? base_url('verificacion/comprobante/' . $resultado['intento_id']) : null,
        ]);
    }

    public function puedeCambiarFoto(string $userId)
    {
        $normalizedUserId = ValidacionEntrada::idPersona($userId);
        if ($normalizedUserId === null) {
            return $this->response->setJSON([
                'permitido' => false,
                'razon' => 'usuario_invalido',
                'mensaje' => 'El identificador de la persona seleccionada no es válido.',
            ]);
        }

        $elegibilidad = $this->resolveUserEligibility($normalizedUserId);
        if (!$elegibilidad['success']) {
            return $this->response->setJSON([
                'permitido' => false,
                'razon' => $elegibilidad['razon'],
                'mensaje' => $elegibilidad['message'],
            ]);
        }

        return $this->response->setJSON([
            'permitido' => true,
            'razon' => 'ok',
            'periodo_activo' => $elegibilidad['periodo_activo'],
        ]);
    }

    private function prepararSolicitudImagen(bool $requiereToken = false): array
    {
        if (!$this->request->isAJAX()) {
            return ['success' => false, 'message' => 'Acceso no permitido.'];
        }

        if (!CargaImagen::solicitudTieneTamanoAdmitido($this->request)) {
            return ['success' => false, 'message' => CargaImagen::MENSAJE_TAMANO_SOLICITUD];
        }

        try {
            $json = $this->request->getJSON();
        } catch (HTTPException) {
            return ['success' => false, 'message' => 'El cuerpo de la solicitud no es JSON válido.'];
        }
        if (!is_object($json) || !isset($json->imagen, $json->user_id)) {
            return ['success' => false, 'message' => 'Faltan datos: imagen o user_id.'];
        }

        $usuarioId = ValidacionEntrada::idPersona($json->user_id);
        if ($usuarioId === null) {
            return ['success' => false, 'message' => 'ID de usuario inválido.'];
        }

        $elegibilidad = $this->resolveUserEligibility($usuarioId);
        if (!$elegibilidad['success']) {
            return $elegibilidad;
        }

        $periodoActivo = $elegibilidad['periodo_activo'];

        if (RutasArchivos::partesPeriodo($periodoActivo) === null) {
            log_message('error', 'Formato de periodo incorrecto: ' . $periodoActivo);
            return ['success' => false, 'message' => 'Formato de periodo incorrecto. Contacte al administrador.'];
        }

        $carga = CargaImagen::desdeBase64($json->imagen, requiereDataUrlPng: true);
        if (!$carga['success']) {
            return $carga;
        }

        $tokenValidacion = $requiereToken ? ($json->token_validacion ?? null) : null;
        if ($requiereToken && !ValidacionEntrada::token($tokenValidacion)) {
            return $this->rechazoTokenValidacion();
        }

        return [
            'success' => true,
            'usuario_id' => $usuarioId,
            'periodo_activo' => $periodoActivo,
            'persona' => $elegibilidad['persona'],
            'tipo' => $elegibilidad['tipo'],
            'imagen_bytes' => $carga['imagen_bytes'],
            'imagen_hash_original' => $carga['imagen_hash_original'],
            'token_validacion' => $tokenValidacion,
        ];
    }

    private function registrarFalloEspecialPresencial(array $contexto, string $motivo): void
    {
        RegistroIntentosAcreditacion::registrarFallo(
            $contexto['usuario_id'],
            $contexto['periodo_activo'],
            $motivo,
            'X',
            (int) session()->get('id_usuario')
        );
    }

    private function resolveUserEligibility(int $usuarioId): array
    {
        $usuarioModel = new UsuarioModel();
        $user = $usuarioModel->find($usuarioId);
        if (!$user || $user->user_state !== 'A') {
            return [
                'success' => false,
                'razon' => 'usuario_invalido',
                'message' => 'El registro de la persona seleccionada no existe o está inactivo.',
            ];
        }

        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);
        if (!$periodoActivo) {
            return [
                'success' => false,
                'razon' => 'sin_periodo',
                'message' => 'No hay un periodo de verificación activo.',
            ];
        }

        $tipo = empty($user->face_id) ? 'R' : 'C';
        if ($tipo === 'C' && $usuarioModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return [
                'success' => false,
                'razon' => 'ya_verifico_periodo',
                'message' => 'No se puede cambiar la foto: la persona seleccionada ya completó la verificación en este periodo.',
            ];
        }

        return [
            'success' => true,
            'periodo_activo' => $periodoActivo,
            'persona' => $user,
            'tipo' => $tipo,
        ];
    }

    private function crearComprobanteValidacion(array $contexto): string
    {
        $sesion = session();
        $validaciones = $sesion->get(self::SESSION_VALIDACIONES_CALIDAD);
        $validaciones = is_array($validaciones) ? $validaciones : [];
        $ahora = time();

        foreach ($validaciones as $token => $validacion) {
            $expirada = !is_array($validacion) || (int) ($validacion['expira_en'] ?? 0) <= $ahora;
            $sameUser = is_array($validacion)
                && (int) ($validacion['usuario_id'] ?? 0) === $contexto['usuario_id'];
            if ($expirada || $sameUser) {
                unset($validaciones[$token]);
            }
        }

        $token = bin2hex(random_bytes(32));
        $validaciones[$token] = [
            'usuario_id' => $contexto['usuario_id'],
            'periodo_activo' => $contexto['periodo_activo'],
            'imagen_hash' => $contexto['imagen_hash_original'],
            'expira_en' => $ahora + self::VIGENCIA_VALIDACION_SEGUNDOS,
        ];
        $sesion->set(self::SESSION_VALIDACIONES_CALIDAD, $validaciones);

        return $token;
    }

    private function consumirComprobanteValidacion(string $token, array $contexto): bool
    {
        $sesion = session();
        $validaciones = $sesion->get(self::SESSION_VALIDACIONES_CALIDAD);
        $validaciones = is_array($validaciones) ? $validaciones : [];
        $comprobante = $validaciones[$token] ?? null;
        unset($validaciones[$token]);

        $ahora = time();
        foreach ($validaciones as $tokenGuardado => $validacion) {
            if (!is_array($validacion) || (int) ($validacion['expira_en'] ?? 0) <= $ahora) {
                unset($validaciones[$tokenGuardado]);
            }
        }
        $sesion->set(self::SESSION_VALIDACIONES_CALIDAD, $validaciones);

        if (!is_array($comprobante)
            || (int) ($comprobante['expira_en'] ?? 0) <= $ahora
            || (int) ($comprobante['usuario_id'] ?? 0) !== $contexto['usuario_id']
            || (string) ($comprobante['periodo_activo'] ?? '') !== $contexto['periodo_activo']
        ) {
            return false;
        }

        $hashEsperado = (string) ($comprobante['imagen_hash'] ?? '');
        return $hashEsperado !== ''
            && hash_equals($hashEsperado, $contexto['imagen_hash_original']);
    }

    private function rechazoTokenValidacion(): array
    {
        return [
            'success' => false,
            'message' => 'La validación de calidad expiró o no corresponde con la fotografía. Capture la imagen nuevamente.',
        ];
    }

    private function responderJson(array $datos)
    {
        $datos['csrf_token'] = csrf_hash();
        return $this->response->setJSON($datos);
    }
}
