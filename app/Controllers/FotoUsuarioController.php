<?php

namespace App\Controllers;

use App\Models\UsuarioModel;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesModel;
use Aws\Exception\AwsException;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use App\Libraries\CargaImagen;
use App\Libraries\ValidacionRostro;
use App\Libraries\GeneradorPDF;
use App\Libraries\RutasArchivos;
use App\Libraries\RekognitionFactory;
use App\Libraries\RegistroIntentosAcreditacion;

class FotoUsuarioController extends BaseController
{
    private const SESSION_VALIDACIONES_CALIDAD = 'validaciones_calidad_registro';
    private const VIGENCIA_VALIDACION_SEGUNDOS = 300;

    private $rekognition;
    private $collectionId;

    public function __construct()
    {
        $this->rekognition = RekognitionFactory::crearCliente(sinReintentos: true);
        $this->collectionId = RekognitionFactory::obtenerCollectionId();
    }

    public function index(?int $userId = null)
    {
        if (!$userId) {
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
        $contexto = $this->prepararSolicitudImagen();
        if (!$contexto['success']) {
            return $this->responderJson($contexto);
        }

        $tokenValidacion = trim((string) ($contexto['token_validacion'] ?? ''));
        if (!$this->consumirComprobanteValidacion($tokenValidacion, $contexto)) {
            return $this->responderJson([
                'success' => false,
                'message' => 'La validación de calidad expiró o no corresponde con la fotografía. Capture la imagen nuevamente.',
            ]);
        }

        $usuarioId = $contexto['usuario_id'];
        $periodoActivo = $contexto['periodo_activo'];
        $faceIdExistente = $contexto['face_id_existente'];
        $tipo = $contexto['tipo'];
        $imagenBytes = $contexto['imagen_bytes'];

        // ================= 1. Indexar en Rekognition (sin haber guardado archivo) =================
        try {
            $nuevoFaceId = $this->indexarEnRekognition($imagenBytes, (string) $usuarioId);
        } catch (AwsException $e) {
            log_message('error', 'Error al indexar en Rekognition: ' . $e->getAwsErrorMessage());
            $this->registrarFalloEspecialPresencial($contexto, RegistroIntentosAcreditacion::MOTIVO_FALLO_AWS);
            return $this->responderJson([
                'success' => false,
                'razon' => 'aws',
                'message' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
            ]);
        }
        if (!$nuevoFaceId) {
            $mensaje = 'No se pudo indexar el rostro en el servicio de verificación. Intente de nuevo.';
            $this->registrarFalloEspecialPresencial($contexto, $mensaje);
            return $this->responderJson(['success' => false, 'message' => $mensaje]);
        }

        // ================= 2. Si es cambio, eliminar face anterior =================
        if ($tipo === 'C' && !empty($faceIdExistente)) {
            $eliminado = $this->eliminarFaceDeRekognition($faceIdExistente);
            if (!$eliminado) {
                // No revertimos la indexación nueva; solo registramos el error y continuamos
                log_message('error', 'No se pudo eliminar la face anterior de Rekognition (face_id: ' . $faceIdExistente . ') para el ID de usuario ' . $usuarioId . '. Se continúa con la nueva face.');
            }
        }

        // ================= 3. Guardar imagen de perfil en disco =================
        $rutaPerfil = $this->guardarImagenPerfil($imagenBytes, $usuarioId);
        if (!$rutaPerfil) {
            // Revertir la indexación en Rekognition
            $this->eliminarFaceDeRekognition($nuevoFaceId);
            return $this->responderJson(['success' => false, 'message' => 'No se pudo guardar la imagen en el servidor.']);
        }

        // ================= 4. Copiar a antecedentes, insertar en BD, generar PDF =================
        $nombreAntecedente = GeneradorPDF::generarNombreFotoAntecedente();
        $rutaAntecedente = RutasArchivos::rutaAntecedente($periodoActivo, $nombreAntecedente);
        if ($rutaAntecedente === null || !RutasArchivos::guardarNuevo($rutaAntecedente, $imagenBytes)) {
            log_message('error', 'No se pudo guardar la imagen privada de antecedentes.');
            return $this->responderJson(['success' => false, 'message' => 'Error al archivar la imagen de verificación.']);
        }

        // Registrar verificación automática (insert, PDF, actualización tabla de verdad)
        $resultado = $this->registrarVerificacionAutomatica($usuarioId, $nuevoFaceId, $tipo, $rutaAntecedente, $nombreAntecedente, $periodoActivo);

        if (!$resultado['success']) {
            return $this->responderJson($resultado);
        }

        return $this->responderJson([
            'success'   => true,
            'message'   => 'Imagen procesada correctamente.',
            'face_id'   => $nuevoFaceId,
            'tipo'      => $tipo,
            'ruta_foto' => base_url('usuario/foto/' . $usuarioId),
            'pdf_url'   => $resultado['pdf_url'] ?? null,
        ]);
    }

    public function puedeCambiarFoto($userId)
    {
        $userIdInput = trim((string) $userId);
        $normalizedUserId = filter_var($userIdInput, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($normalizedUserId === false || !preg_match('/^[1-9]\d*$/', $userIdInput)) {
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

    // ----------------------------------------------------------------
    // Métodos privados
    // ----------------------------------------------------------------

    private function prepararSolicitudImagen(): array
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

        if (!is_int($json->user_id) && !is_string($json->user_id)) {
            return ['success' => false, 'message' => 'ID de usuario inválido.'];
        }
        $usuarioIdEntrada = trim((string) $json->user_id);
        $usuarioId = filter_var($usuarioIdEntrada, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($usuarioId === false || !preg_match('/^[1-9]\d*$/', $usuarioIdEntrada)) {
            return ['success' => false, 'message' => 'ID de usuario inválido.'];
        }

        $elegibilidad = $this->resolveUserEligibility($usuarioId);
        if (!$elegibilidad['success']) {
            return $elegibilidad;
        }

        $periodoActivo = $elegibilidad['periodo_activo'];
        $faceIdExistente = $elegibilidad['face_id_existente'];
        $tipo = $elegibilidad['tipo'];

        if (RutasArchivos::partesPeriodo($periodoActivo) === null) {
            log_message('error', 'Formato de periodo incorrecto: ' . $periodoActivo);
            return ['success' => false, 'message' => 'Formato de periodo incorrecto. Contacte al administrador.'];
        }

        $carga = CargaImagen::desdeBase64($json->imagen, requiereDataUrlPng: true);
        if (!$carga['success']) {
            return $carga;
        }

        return [
            'success' => true,
            'usuario_id' => $usuarioId,
            'periodo_activo' => $periodoActivo,
            'face_id_existente' => $faceIdExistente,
            'tipo' => $tipo,
            'imagen_bytes' => $carga['imagen_bytes'],
            'imagen_hash_original' => $carga['imagen_hash_original'],
            'token_validacion' => is_string($json->token_validacion ?? null) ? $json->token_validacion : '',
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

        $faceIdExistente = !empty($user->face_id) ? (string) $user->face_id : null;
        $tipo = $faceIdExistente === null ? 'R' : 'C';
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
            'face_id_existente' => $faceIdExistente,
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
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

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

    private function responderJson(array $datos)
    {
        $datos['csrf_token'] = csrf_hash();
        return $this->response->setJSON($datos);
    }

    /**
     * Realiza la inserción en asistencias_history, genera el PDF y actualiza users.
     *
     * @return array Éxito o fallo con mensaje y url del PDF.
     */
    private function registrarVerificacionAutomatica(int $usuarioId, string $faceId, string $tipo, string $rutaAntecedente, string $nombreAntecedente, string $periodoActivo): array
    {
        $pdfNombre = GeneradorPDF::generarNombreComprobante();

        $usuarioModel = new \App\Models\UsuarioModel();
        $user = $usuarioModel->find($usuarioId);

        $pdfGenerado = GeneradorPDF::generarComprobantePDF([
            'ruta_foto'       => $rutaAntecedente,
            'nombre_completo' => trim($user->user_names . ' ' . $user->first_last_name . ' ' . $user->second_last_name),
            'curp'            => $user->curp ?? 'N/A',
            'rfc'             => $user->rfc ?? 'N/A',
            'face_id'         => $faceId,
            'periodo'         => $periodoActivo,
            'fecha_hora'      => date('d/m/Y H:i:s'),
            'ruta_pdf'        => RutasArchivos::rutaComprobante($periodoActivo, $pdfNombre),
        ]);

        if (!$pdfGenerado) {
            log_message('error', 'No se pudo generar el PDF para la verificación de registro/cambio de ' . $usuarioId);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $acreditacionModel = new CtrlAcreditacionesModel();
        $intentoId = $acreditacionModel->insert([
            'usuario_id' => $usuarioId,
            'operario_id'     => session()->get('id_usuario') ?: null,
            'periodo_numero'  => $periodoActivo,
            'exito'           => $tipo,
            'contador_fallos' => null,
            'foto_nombre'     => $nombreAntecedente,
            'face_id'         => $faceId,
            'pdf_nombre'      => $pdfGenerado ? $pdfNombre : null,
        ]);

        if (!$intentoId) {
            $db->transRollback();
            return ['success' => false, 'message' => 'Error al registrar la verificación.'];
        }

        $usuarioModel->update($usuarioId, [
            'face_id'            => $faceId,
            'verified'           => 'S',
            'last_attendance_id' => $intentoId,
            'verified_period'    => $periodoActivo,
        ]);

        $db->transComplete();

        if ($db->transStatus() === false) {
            return ['success' => false, 'message' => 'Error interno al guardar los cambios.'];
        }

        return [
            'success' => true,
            'pdf_url' => $pdfGenerado ? base_url('verificacion/comprobante/' . $intentoId) : null,
        ];
    }

    private function guardarImagenPerfil(string $contenido, int $userId): ?string
    {
        $rutaCompleta = RutasArchivos::rutaFotoPerfil($userId);
        return RutasArchivos::guardar($rutaCompleta, $contenido) ? $rutaCompleta : null;
    }

    private function indexarEnRekognition(string $imageData, string $externalId): ?string
    {
        $result = $this->rekognition->indexFaces([
            'CollectionId'        => $this->collectionId,
            'DetectionAttributes' => ['ALL'],
            'ExternalImageId'     => $externalId,
            'Image'               => ['Bytes' => $imageData],
        ]);
        return $result['FaceRecords'][0]['Face']['FaceId'] ?? null;
    }

    private function eliminarFaceDeRekognition(string $faceId): bool
    {
        try {
            $this->rekognition->deleteFaces([
                'CollectionId' => $this->collectionId,
                'FaceIds'      => [$faceId],
            ]);
            return true;
        } catch (AwsException $e) {
            log_message('error', 'Error al eliminar face de Rekognition: ' . $e->getAwsErrorMessage());
            return false;
        }
    }
}
