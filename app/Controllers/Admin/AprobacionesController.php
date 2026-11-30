<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AprobacionesFotoModel;
use App\Models\TokenRegistroModel;
use App\Models\UsuarioModel;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesModel;
use App\Libraries\ValidacionRostro;
use App\Libraries\GeneradorPDF;
use App\Libraries\RutasArchivos;
use App\Libraries\RekognitionFactory;
use Aws\Exception\AwsException;

class AprobacionesController extends BaseController
{
    private $rekognition;
    private $collectionId;

    public function __construct()
    {
        $this->rekognition = RekognitionFactory::crearCliente();
        $this->collectionId = RekognitionFactory::obtenerCollectionId();
    }

    /**
     * Muestra la vista del panel de aprobaciones
     */
    public function index()
    {
        return view('admin/VW_aprobaciones');
    }

    /**
     * Endpoint server-side para DataTable
     */
    public function obtenerDatos()
    {
        $idAdmin = session()->get('id_usuario');

        // Parámetros DataTables
        $draw = (int)($this->request->getGet('draw') ?? 1);
        $start = (int)($this->request->getGet('start') ?? 0);
        $length = (int)($this->request->getGet('length') ?? 10);
        $orderColumn = (int)($this->request->getGet('order[0][column]') ?? 0);
        $orderDir = strtolower($this->request->getGet('order[0][dir]') ?? 'asc');
        $estado = $this->request->getGet('estado') ?? AprobacionesFotoModel::ESTADO_PENDIENTE; // por defecto pendiente

        // Validar
        if ($length > 100) $length = 100;
        if ($length < 1) $length = 10;
        if (!in_array($orderDir, ['asc', 'desc'])) $orderDir = 'asc';

        // Mapeo de columnas (0->Acciones, 1->Nombre, 2->Primer Apellido, 3->Segundo Apellido, 4->Fecha Solicitud, 5->Estado)
        $columns = ['', 'cbennombre', 'cbenprimerapellido', 'cbensegundoapellido', 'aprobaciones_fotos.fec_alta', 'estado'];
        $orderCol = $columns[$orderColumn] ?? 'aprobaciones_fotos.fec_alta';
        if ($orderCol === '') $orderCol = 'aprobaciones_fotos.fec_alta'; // no ordenar por acciones

        $db = \Config\Database::connect();
        $builder = $db->table('aprobaciones_fotos');
        $builder->select([
            'aprobaciones_fotos.id',
            'aprobaciones_fotos.estado',
            'aprobaciones_fotos.fec_alta',
            'aprobaciones_fotos.foto_nombre',
            'cat_usuarios.cbennombre',
            'cat_usuarios.cbenprimerapellido',
            'cat_usuarios.cbensegundoapellido',
            'cat_usuarios.id_usuario'
        ]);
        $builder->join('cat_usuarios', 'cat_usuarios.id_usuario = aprobaciones_fotos.id_usuario', 'left');
        $builder->where('aprobaciones_fotos.id_admin_generador', $idAdmin);

        // Filtro de estado
        if (!empty($estado) && $estado !== 'todas') {
            $builder->where('aprobaciones_fotos.estado', $estado);
        }

        // Búsqueda global
        $searchValue = $this->request->getGet('search[value]');
        if (!empty($searchValue)) {
            $builder->groupStart()
                ->like('cat_usuarios.cbennombre', $searchValue)
                ->orLike('cat_usuarios.cbenprimerapellido', $searchValue)
                ->orLike('cat_usuarios.cbensegundoapellido', $searchValue)
                ->groupEnd();
        }

        $totalRecords = $builder->countAllResults(false);

        // Orden y paginación
        $builder->orderBy($orderCol, $orderDir)
            ->limit($length, $start);
        $solicitudes = $builder->get()->getResultArray();

        $data = [];
        foreach ($solicitudes as $s) {
            $acciones = '<div class="action-icons">';
            if ($s['estado'] !== AprobacionesFotoModel::ESTADO_RECHAZADA) {
                $acciones .= '<button class="icon-btn btn-visualizar" title="Visualizar foto" data-id="' . $s['id'] . '"><i class="fa-solid fa-eye"></i></button>';
            }
            $acciones .= '</div>';

            $data[] = [
                $acciones,
                $s['cbennombre'] ?? '',
                $s['cbenprimerapellido'] ?? '',
                $s['cbensegundoapellido'] ?? '',
                date('d/m/Y H:i', strtotime($s['fec_alta'])),
                $s['estado']
            ];
        }

        return $this->response->setJSON([
            'draw' => $draw,
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $totalRecords,
            'data' => $data
        ]);
    }

    /**
     * Servir la foto de la solicitud (solo para el admin generador).
     * Pendiente: foto temporal pendiente.
     * Aprobada: foto de perfil actual.
     */
    public function verFoto(int $idSolicitud)
    {
        $aprobModel = new AprobacionesFotoModel();
        $solicitud = $aprobModel->find($idSolicitud);

        if (!$solicitud || $solicitud->id_admin_generador != session()->get('id_usuario')) {
            return $this->response->setStatusCode(404)->setBody('No encontrado');
        }

        if ($solicitud->estado === AprobacionesFotoModel::ESTADO_APROBADA) {
            $ruta = RutasArchivos::rutaFotoPerfil((int) $solicitud->id_usuario);
        } else {
            $ruta = RutasArchivos::rutaFotoPendiente((int) $solicitud->id_token, $solicitud->foto_nombre);
        }

        if (!file_exists($ruta)) {
            return $this->response->setStatusCode(404)->setBody('Archivo no encontrado');
        }

        $mime = mime_content_type($ruta);
        return $this->response->setHeader('Content-Type', $mime)
            ->setBody(file_get_contents($ruta));
    }

    /**
     * Aprobar una solicitud
     * POST /admin/aprobaciones/aprobar/{id}
     */
    public function aprobar(int $idSolicitud)
    {
        $aprobModel = new AprobacionesFotoModel();
        $solicitud = $aprobModel->find($idSolicitud);

        if (!$solicitud || $solicitud->estado !== AprobacionesFotoModel::ESTADO_PENDIENTE || $solicitud->id_admin_generador != session()->get('id_usuario')) {
            return $this->response->setJSON(['success' => false, 'message' => 'Solicitud no válida']);
        }

        $tokenModel = new TokenRegistroModel();
        $token = $tokenModel->find($solicitud->id_token);
        if (!$token) {
            return $this->response->setJSON(['success' => false, 'message' => 'Token no encontrado']);
        }

        $usuarioModel = new UsuarioModel();
        $user = $usuarioModel->find($solicitud->id_usuario);
        if (!$user) {
            return $this->response->setJSON(['success' => false, 'message' => 'No se encontró el registro de la persona trabajadora.']);
        }

        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);

        // Verificar que no esté ya verificado en el periodo actual (por si acaso)
        if ($usuarioModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return $this->response->setJSON(['success' => false, 'message' => 'La verificación de la persona seleccionada ya se completó en este periodo.']);
        }

        // Mover imagen de pendientes a perfil
        $rutaPendiente = RutasArchivos::rutaFotoPendiente((int) $token->id, $solicitud->foto_nombre);
        $nuevaRutaPerfil = RutasArchivos::rutaFotoPerfil((int) $user->id_usuario);

        if (!file_exists($rutaPendiente)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Archivo de imagen no encontrado']);
        }

        // Indexar en Rekognition
        try {
            $imagenBytes = file_get_contents($rutaPendiente);
            $indexResult = $this->rekognition->indexFaces([
                'CollectionId' => $this->collectionId,
                'Image' => ['Bytes' => $imagenBytes],
                'ExternalImageId' => $user->id_usuario,
                'DetectionAttributes' => ['ALL']
            ]);

            $faceRecords = $indexResult->get('FaceRecords');
            if (empty($faceRecords)) {
                return $this->response->setJSON(['success' => false, 'message' => 'No se detectó rostro en la imagen']);
            }
            $nuevoFaceId = $faceRecords[0]['Face']['FaceId'];

            // Eliminar face anterior si existe
            $faceIdExistente = $user->face_id ?? null;
            if ($faceIdExistente) {
                try {
                    $this->rekognition->deleteFaces([
                        'CollectionId' => $this->collectionId,
                        'FaceIds' => [$faceIdExistente]
                    ]);
                } catch (AwsException $e) {
                    log_message('error', 'Error eliminando face anterior: ' . $e->getAwsErrorMessage());
                }
            }

            // Copiar a antecedentes
            $partes = explode('-', $periodoActivo);
            $anio = $partes[0] ?? date('Y');
            $numPeriodo = $partes[1] ?? '01';
            $dirAntecedentes = RutasArchivos::directorioAntecedentes($anio, $numPeriodo);
            if (!is_dir($dirAntecedentes)) mkdir($dirAntecedentes, 0777, true);

            $nombreAntecedente = GeneradorPDF::generarNombreFotoAntecedente($user->id_usuario);
            $rutaRelativaAntecedente = RutasArchivos::rutaAntecedenteRelativa($anio, $numPeriodo, $nombreAntecedente);
            copy($rutaPendiente, $dirAntecedentes . $nombreAntecedente);

            // Generar comprobante PDF
            $directorioPDF = 'uploads/comprobantesVerificaciones/' . $anio . '/' . $numPeriodo . '/';
            $pdfNombre = GeneradorPDF::generarNombreComprobante($user->id_usuario);
            $pdfGenerado = GeneradorPDF::generarComprobantePDF([
                'ruta_foto'       => $rutaRelativaAntecedente,
                'nombre_completo' => trim($user->cbennombre . ' ' . $user->cbenprimerapellido . ' ' . $user->cbensegundoapellido),
                'curp'            => $user->benecurp ?? 'N/A',
                'rfc'             => $user->benerfc ?? 'N/A',
                'face_id'         => $nuevoFaceId,
                'periodo'         => $periodoActivo,
                'fecha_hora'      => date('d/m/Y H:i:s'),
                'directorio'      => $directorioPDF,
                'nombre_archivo'  => $pdfNombre,
            ]);
            if (!$pdfGenerado) {
                log_message('error', 'No se pudo generar el PDF para la aprobación remota de ' . $user->id_usuario);
            }

            // Mover foto a perfil (sobrescribir)
            rename($rutaPendiente, $nuevaRutaPerfil);

            // Insertar en ctrl_acreditaciones (éxito especial)
            $ctrlModel = new CtrlAcreditacionesModel();
            $idAcreditacion = $ctrlModel->insert([
                'usuario_id' => $user->id_usuario,
                'periodo_numero'  => $periodoActivo,
                'exito'           => 'E',
                'foto_nombre'     => $nombreAntecedente,
                'face_id'         => $nuevoFaceId,
                'pdf_nombre'      => $pdfNombre,
                'fec_alta'        => date('Y-m-d H:i:s')
            ], true);

            // Actualizar cat_usuarios
            $usuarioModel->update($user->id_usuario, [
                'face_id' => $nuevoFaceId,
                'ya_verificado' => 'S',
                'periodo_numero' => $periodoActivo,
                'ultima_acreditacion_id' => $idAcreditacion
            ]);

            // Actualizar estado de solicitud y marcar token como aprobado
            $aprobModel->actualizarEstado($solicitud->id, AprobacionesFotoModel::ESTADO_APROBADA);
            $tokenModel->marcarAprobado($token->id);

            return $this->response->setJSON(['success' => true, 'message' => 'Foto aprobada correctamente']);
        } catch (AwsException $e) {
            log_message('error', 'Error AWS en aprobación: ' . $e->getAwsErrorMessage());
            return $this->response->setJSON([
                'success' => false,
                'message' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error en aprobación: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Error interno']);
        }
    }

    /**
     * Rechazar una solicitud
     * POST /admin/aprobaciones/rechazar/{id}
     */
    public function rechazar(int $idSolicitud)
    {
        $motivo = $this->request->getPost('motivo') ?? '';

        $aprobModel = new AprobacionesFotoModel();
        $solicitud = $aprobModel->find($idSolicitud);

        if (!$solicitud || $solicitud->estado !== AprobacionesFotoModel::ESTADO_PENDIENTE || $solicitud->id_admin_generador != session()->get('id_usuario')) {
            return $this->response->setJSON(['success' => false, 'message' => 'Solicitud no válida']);
        }

        // Eliminar imagen pendiente (opcional, liberar espacio)
        $ruta = RutasArchivos::rutaFotoPendiente((int) $solicitud->id_token, $solicitud->foto_nombre);
        if (file_exists($ruta)) unlink($ruta);

        $aprobModel->actualizarEstado($solicitud->id, AprobacionesFotoModel::ESTADO_RECHAZADA, $motivo);
        $tokenModel = new TokenRegistroModel();
        $tokenModel->marcarFallo((int) $solicitud->id_token);

        return $this->response->setJSON(['success' => true, 'message' => 'Foto rechazada']);
    }
}
