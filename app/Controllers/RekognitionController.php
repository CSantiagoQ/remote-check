<?php

namespace App\Controllers;

use Aws\Exception\AwsException;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesModel;
use App\Models\UsuarioModel;
use App\Libraries\CargaImagen;
use App\Libraries\ValidacionRostro;
use App\Libraries\GeneradorPDF;
use App\Libraries\RutasArchivos;
use App\Libraries\RekognitionFactory;
use App\Libraries\RegistroIntentosAcreditacion;
use App\Libraries\ValidacionEntrada;

class RekognitionController extends BaseController
{
    private $rekognition;
    private $collectionId;

    public function __construct()
    {
        $this->rekognition = RekognitionFactory::crearCliente();
        $this->collectionId = RekognitionFactory::obtenerCollectionId();
    }

    /**
     * Setup: Crear la colección (ejecución única)
     */
    public function setup()
    {
        try {
            $result = $this->rekognition->createCollection([
                'CollectionId' => $this->collectionId,
            ]);
            return "Colección creada exitosamente. ARN: " . $result->get('CollectionArn');
        } catch (AwsException $e) {
            return "Error o la colección ya existe: " . $e->getAwsErrorMessage();
        }
    }

    /**
     * Indexar fotos desde el directorio privado de carga administrativa.
     */
    public function indexarFotosLocales()
    {
        $path = RutasArchivos::directorioFotosNoCargadas();
        if (!is_dir($path)) {
            return $this->response->setJSON(['error' => 'No existe el directorio de fotos para indexar.']);
        }

        $files = glob($path . '*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [];
        $resultados = [];

        foreach ($files as $filePath) {
            $file = basename($filePath);
            $archivo = RutasArchivos::archivoLegible($filePath);
            $imageData = $archivo !== null ? @file_get_contents($archivo) : false;
            if ($imageData === false || $imageData === '') {
                $resultados[] = "Omitido: $file -> No se pudo leer la imagen.";
                continue;
            }

            // El nombre del archivo (sin extensión) será el ID del empleado
            $externalId = pathinfo($file, PATHINFO_FILENAME);

            try {
                $result = $this->rekognition->indexFaces([
                    'CollectionId'        => $this->collectionId,
                    'DetectionAttributes' => ['ALL'],
                    'ExternalImageId'     => $externalId,
                    'Image'               => ['Bytes' => $imageData],
                ]);

                // Verificamos si realmente se detectó una cara en la foto
                if (!empty($result['FaceRecords'])) {
                    $faceId = $result['FaceRecords'][0]['Face']['FaceId'];
                    $resultados[] = "Procesado: $file -> FaceID: $faceId (ID Empleado: $externalId)";
                } else {
                    $resultados[] = "Omitido: $file -> No se detectó ningún rostro.";
                }
            } catch (AwsException $e) {
                $resultados[] = "Error en $file: " . $e->getAwsErrorMessage();
            }
        }

        return $this->response->setJSON($resultados);
    }

    // ----------------------------------------------------------------
    // Verificación 1:1 unificada (autoservicio / remoto / presencial)
    // ----------------------------------------------------------------
    public function verificarUnoAUno()
    {
        return $this->_verificar(false);
    }

    public function verificarPresencial()
    {
        return $this->_verificar(true);
    }

    /**
     * Método interno que orquesta la verificación.
     * @param bool $esPresencial Selecciona el flujo local y registra al operario.
     */
    private function _verificar(bool $esPresencial)
    {
        if (!CargaImagen::solicitudTieneTamanoAdmitido($this->request)) {
            return $this->response->setJSON(['success' => false, 'message' => CargaImagen::MENSAJE_TAMANO_SOLICITUD]);
        }

        $targetId = ValidacionEntrada::idPersona($this->request->getPost('user_id'));
        if ($targetId === null) {
            return $this->response->setJSON([
                'success' => false,
                'razon' => 'usuario_invalido',
                'message' => 'El identificador de la persona seleccionada no es válido.',
            ]);
        }
        $file = $this->request->getFile('foto_test');

        if (!$esPresencial && (string) session()->get('rol') === 'USER' && $targetId !== (int) session()->get('id_usuario')) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No tiene permiso para verificar la identidad de la persona seleccionada.',
            ]);
        }

        // Determinar operario y tipo de verificación
        $operarioId = $esPresencial ? (session()->get('id_usuario') ? (int) session()->get('id_usuario') : null) : null;
        $tipoVerificacion = $esPresencial ? 'P' : 'A';

        // Validación de disponibilidad
        $estado = $this->puedeVerificar($targetId, $esPresencial ? 'local' : 'autoservicio');
        if (!$estado['permitido']) {
            $respuesta = [
                'success' => false,
                'message' => $estado['mensaje'],
                'razon'   => $estado['razon'],
            ];
            if ($estado['razon'] === 'sin_registro') {
                $respuesta['redirect'] = base_url('registro/' . $targetId);
            }
            return $this->response->setJSON($respuesta);
        }

        $periodoActivo = $estado['periodo_activo'];

        // Validación de archivo
        $validacion = CargaImagen::desdeArchivo($file);
        if (!$validacion['success']) {
            return $this->response->setJSON($validacion);
        }
        $imageData = $validacion['imagen_bytes'];

        // Obtener imagen de referencia
        $imagenReferencia = $this->obtenerImagenReferencia($targetId);
        if (!$imagenReferencia) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No se pudo cargar la foto de referencia.'
            ]);
        }

        try {
            $resultado = $this->procesarVerificacion(
                $targetId,
                $imageData,
                $imagenReferencia,
                $operarioId,
                $periodoActivo,
                $tipoVerificacion
            );

            if ($resultado['success']) {
                return $this->response->setJSON([
                    'success'   => true,
                    'resultado' => 'MATCH_EXITOSO',
                    'similitud' => $resultado['similitud'],
                    'user_id'   => (string) $targetId,
                    'ruta_foto' => $resultado['ruta_foto'],
                    'pdf_url'   => $resultado['pdf_url'],
                    'csrf_token' => csrf_hash(),
                    'detalles_rostro' => $resultado['detalles_rostro'],
                ]);
            }

            $respuesta = [
                'success' => false,
                'message' => $resultado['message'],
            ];
            if (isset($resultado['razon'])) {
                $respuesta['razon'] = $resultado['razon'];
            }
            return $this->response->setJSON($respuesta);
        } catch (\Throwable $e) {
            log_message('error', 'Excepción en verificación: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Error interno del servidor al procesar la verificación.'
            ]);
        }
    }

    // ----------------------------------------------------------------
    // NÚCLEO DE VERIFICACIÓN (CompareFaces 1:1)
    // ----------------------------------------------------------------
    /**
     * Procesa la verificación facial 1:1 con CompareFaces.
     *
     * @param string $targetId    ID de la persona a verificar
     * @param string $imagenCapturada Bytes de la imagen de la cámara
     * @param string $imagenReferencia Bytes de la foto de perfil
     * @param int|null $operarioId
     * @param string $periodoActivo
     * @param string $tipoVerificacion A/P
     * @return array
     */
    private function procesarVerificacion(
        string $targetId,
        string $imagenCapturada,
        string $imagenReferencia,
        ?int $operarioId,
        string $periodoActivo,
        string $tipoVerificacion
    ): array {
        // 1. Detectar rostro en la imagen capturada y validar calidad
        //
        // El valor '60' que se envia a detectarYValidar(), es el Brillo Minimo que se necesita para la Verificación presencial y remota.
        //
        $rekognition = RekognitionFactory::crearCliente(sinReintentos: true);
        $validacionRostro = ValidacionRostro::detectarYValidar($rekognition, $imagenCapturada, 60, 'captura');
        if (!$validacionRostro['success']) {
            $motivo = match ($validacionRostro['reason']) {
                'aws' => RegistroIntentosAcreditacion::MOTIVO_FALLO_AWS,
                'no_face' => 'No hay rostros en la imagen',
                default => $validacionRostro['message'],
            };
            $this->registrarIntentoFallido($targetId, $periodoActivo, $motivo, $operarioId);
            $respuesta = ['success' => false, 'message' => $validacionRostro['message']];
            if ($validacionRostro['reason'] === 'aws') {
                $respuesta['razon'] = 'aws';
            }
            return $respuesta;
        }

        $faceDetail = $validacionRostro['faceDetail'];
        $quality = $validacionRostro['quality'];

        // CompareFaces recibe la foto de referencia como SourceImage y la captura como TargetImage.

        try {
            $compareResult = $rekognition->compareFaces([
                'SourceImage'      => ['Bytes' => $imagenReferencia],
                'TargetImage'      => ['Bytes' => $imagenCapturada],
                'SimilarityThreshold' => 90,
            ]);
        } catch (AwsException $e) {
            log_message('error', 'Error AWS compareFaces: ' . $e->getAwsErrorMessage());
            $this->registrarIntentoFallido($targetId, $periodoActivo, RegistroIntentosAcreditacion::MOTIVO_FALLO_AWS, $operarioId);
            return ['success' => false, 'razon' => 'aws', 'message' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE];
        }

        // Buscar coincidencia
        $matchEncontrado = false;
        $maximaSimilitud = 0;
        foreach ($compareResult['FaceMatches'] ?? [] as $match) {
            $sim = $match['Similarity'] ?? 0;
            if ($sim > $maximaSimilitud) {
                $maximaSimilitud = $sim;
            }
            if ($sim >= 90) {
                $matchEncontrado = true;
            }
        }

        if (!$matchEncontrado) {
            $detalleSimilitud = $maximaSimilitud > 0
                ? ' Similitud máxima: ' . round($maximaSimilitud, 2) . '%'
                : '';
            $motivoFallo = 'El rostro no coincide con la foto de referencia.' . $detalleSimilitud;
            $this->registrarIntentoFallido($targetId, $periodoActivo, $motivoFallo, $operarioId);
            return ['success' => false, 'message' => $motivoFallo];
        }

        // --- ÉXITO ---
        // Validar formato del periodo
        if (RutasArchivos::partesPeriodo($periodoActivo) === null) {
            log_message('error', 'Formato de periodo incorrecto: ' . $periodoActivo);
            return ['success' => false, 'message' => 'Formato de periodo incorrecto.'];
        }

        // Guardar imagen capturada como antecedente privado.
        $fotoNombre = GeneradorPDF::generarNombreFotoAntecedente();
        $rutaGuardado = RutasArchivos::rutaAntecedente($periodoActivo, $fotoNombre);
        if ($rutaGuardado === null || !RutasArchivos::guardarNuevo($rutaGuardado, $imagenCapturada)) {
            return ['success' => false, 'message' => 'No se pudo guardar la imagen de verificación.'];
        }

        $pdfNombre = GeneradorPDF::generarNombreComprobante();

        $usuarioModel = new \App\Models\UsuarioModel();
        $user = $usuarioModel->find($targetId);

        $pdfGenerado = GeneradorPDF::generarComprobantePDF([
            'ruta_foto'       => $rutaGuardado,
            'nombre_completo' => trim($user->user_names . ' ' . $user->first_last_name . ' ' . $user->second_last_name),
            'curp'            => $user->curp ?? 'N/A',
            'rfc'             => $user->rfc ?? 'N/A',
            'face_id'         => $user->face_id ?? 'N/A',
            'periodo'         => $periodoActivo,
            'fecha_hora'      => date('d/m/Y H:i:s'),
            'ruta_pdf'        => RutasArchivos::rutaComprobante($periodoActivo, $pdfNombre),
        ]);

        if (!$pdfGenerado) {
            log_message('error', 'No se pudo generar el PDF para la verificación exitosa de ' . $targetId);
        }

        // Transacción para persistencia y actualización de tabla de verdad
        $db = \Config\Database::connect();
        $db->transStart();

        $intentoId = $this->registrarIntentoExitoso(
            $targetId,
            $periodoActivo,
            $operarioId,
            $fotoNombre,
            $user->face_id ?? 'N/A',
            $pdfGenerado ? $pdfNombre : null,
            $tipoVerificacion
        );

        if (!$intentoId) {
            $db->transRollback();
            return ['success' => false, 'message' => 'Error al registrar el intento exitoso.'];
        }

        // Actualizar la tabla de verdad (users)
        $usuarioModel->update($targetId, [
            'verified'           => 'S',
            'last_attendance_id' => $intentoId,
            'verified_period'    => $periodoActivo,
        ]);

        $db->transComplete();

        if ($db->transStatus() === false) {
            return ['success' => false, 'message' => 'Error interno al actualizar el estado.'];
        }

        return [
            'success'         => true,
            'message'         => 'MATCH_EXITOSO',
            'similitud'       => round($maximaSimilitud, 2) . '%',
            'ruta_foto'       => base_url('mis-verificaciones/verificacion/foto/' . $intentoId),
            'pdf_url'         => $pdfGenerado ? base_url('verificacion/comprobante/' . $intentoId) : null,
            'detalles_rostro' => [
                'edad_estimada'  => $faceDetail['AgeRange']['Low'] . '-' . $faceDetail['AgeRange']['High'],
                'genero'         => $faceDetail['Gender']['Value'],
                'sonrisa'        => $faceDetail['Smile']['Value'] ? 'Sí' : 'No',
                'brillo'         => $quality['Brightness'] ?? 'N/A',
                'calidad_imagen' => $quality['Sharpness'] ?? 'N/A',
            ],
        ];
    }

    // ----------------------------------------------------------------
    // Métodos auxiliares
    // ----------------------------------------------------------------

    private function obtenerImagenReferencia(int $userId): ?string
    {
        $ruta = RutasArchivos::archivoLegible(RutasArchivos::rutaFotoPerfil($userId));
        return $ruta !== null ? (@file_get_contents($ruta) ?: null) : null;
    }

    private function registrarIntentoFallido($userId, $periodoActivo, $motivo, $operarioId = null)
    {
        $tipoFallo = is_null($operarioId) ? 'F' : 'I';
        RegistroIntentosAcreditacion::registrarFallo((int) $userId, (string) $periodoActivo, (string) $motivo, $tipoFallo, $operarioId ? (int) $operarioId : null);
    }

    private function registrarIntentoExitoso(int $userId, string $periodoActivo, ?int $operarioId, string $fotoNombre, string $faceId, ?string $pdfNombre, string $tipoVerificacion): int
    {
        $model = new CtrlAcreditacionesModel();
        $data = [
            'usuario_id' => $userId,
            'operario_id'     => $operarioId,
            'periodo_numero'  => $periodoActivo,
            'exito'           => $tipoVerificacion,
            'contador_fallos' => null,
            'foto_nombre'     => $fotoNombre,
            'face_id'         => $faceId,
            'pdf_nombre'      => $pdfNombre,
        ];
        $model->insert($data);
        return $model->getInsertID();
    }

    public function estadoVerificacion(string $usuarioId)
    {
        $usuarioId = ValidacionEntrada::idPersona($usuarioId);
        if ($usuarioId === null) {
            return $this->response->setJSON([
                'permitido' => false,
                'razon' => 'usuario_invalido',
                'mensaje' => 'El identificador de la persona seleccionada no es válido.',
            ]);
        }

        if ((string) session()->get('rol') === 'USER' && $usuarioId !== (int) session()->get('id_usuario')) {
            return $this->response->setJSON([
                'permitido' => false,
                'razon' => 'acceso_denegado',
                'mensaje' => 'No tiene permiso para consultar el registro de la persona seleccionada.',
            ]);
        }

        $tipo = $this->request->getGet('tipo') ?? 'autoservicio';
        if (!in_array($tipo, ['local', 'autoservicio'], true)) {
            return $this->response->setJSON([
                'permitido' => false,
                'razon' => 'tipo_invalido',
                'mensaje' => 'El tipo de verificación no es válido.',
            ]);
        }

        return $this->response->setJSON($this->puedeVerificar($usuarioId, $tipo));
    }

    private function puedeVerificar($userId, $tipo = 'autoservicio')
    {
        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();

        // 1. ¿Tiene foto registrada?
        $rutaFoto = RutasArchivos::rutaFotoPerfil((int) $userId);
        if (RutasArchivos::archivoLegible($rutaFoto) === null) {
            return [
                'permitido'      => false,
                'razon'          => 'sin_registro',
                'mensaje'        => 'Aún no hay una foto de referencia registrada.',
                'periodo_activo' => null,
                'redirect'       => base_url('registro/' . $userId),
            ];
        }

        // 2. ¿Hay periodo activo?
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);
        if (!$periodoActivo) {
            return [
                'permitido'      => false,
                'razon'          => 'sin_periodo',
                'mensaje'        => 'No hay un periodo de verificación activo.',
                'periodo_activo' => null,
            ];
        }

        // Seleccionar límite y método de conteo según el tipo de verificación
        if ($tipo === 'local') {
            $maxIntentos   = (int) $config->max_intentos_locales;
            $metodoConteo  = 'contarFallosLocales';
            $razonLimite   = 'limite_intentos_locales';
        } else { // autoservicio
            $maxIntentos   = (int) $config->max_intentos_remotos;
            $metodoConteo  = 'contarFallosConsecutivos';
            $razonLimite   = 'limite_intentos';
        }

        // 3. ¿Ya verificó exitosamente en este periodo?
        $usuarioModel = new UsuarioModel();
        $user = $usuarioModel->find($userId);
        if ($usuarioModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return [
                'permitido' => false,
                'razon'     => 'ya_verifico_periodo',
                'mensaje'   => 'Usted ya realizó su verificación en el periodo actual.',
            ];
        }

        // 4. Contar fallos del tipo correspondiente
        $acredModel = new CtrlAcreditacionesModel();
        $fallos = $acredModel->$metodoConteo($userId, $periodoActivo);
        if ($fallos >= $maxIntentos) {
            return [
                'permitido' => false,
                'razon'     => $razonLimite,
                'mensaje'   => "Ha superado el límite de {$maxIntentos} intentos fallidos.",
            ];
        }

        return [
            'permitido'         => true,
            'intentosRestantes' => $maxIntentos - $fallos,
            'maxIntentos'       => $maxIntentos,
            'periodo_activo'    => $periodoActivo,
        ];
    }
}
