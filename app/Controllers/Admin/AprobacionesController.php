<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AprobacionesFotoModel;
use App\Models\TokenRegistroModel;
use App\Models\UsuarioModel;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesModel;
use App\Libraries\EntradaDataTables;
use App\Libraries\GeneradorPDF;
use App\Libraries\RespuestaArchivoPrivado;
use App\Libraries\RutasArchivos;
use App\Libraries\RekognitionFactory;
use App\Libraries\ValidacionEntrada;
use Aws\Exception\AwsException;

class AprobacionesController extends BaseController
{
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

        $query = $this->request->getGet();
        $columns = [
            'aprobaciones_fotos.created_at', 'users.user_names', 'users.first_last_name',
            'users.second_last_name', 'aprobaciones_fotos.created_at', 'aprobaciones_fotos.estado',
        ];
        $tabla = EntradaDataTables::leer($query, array_keys($columns), 0, 'asc');
        $estado = $query['estado'] ?? AprobacionesFotoModel::ESTADO_PENDIENTE;
        if ($tabla === null || !in_array($estado, [
            AprobacionesFotoModel::ESTADO_PENDIENTE,
            AprobacionesFotoModel::ESTADO_APROBADA,
            AprobacionesFotoModel::ESTADO_RECHAZADA,
            'todas',
        ], true)) {
            return $this->response->setJSON(EntradaDataTables::error($query));
        }

        $db = \Config\Database::connect();
        $builder = $db->table('aprobaciones_fotos');
        $builder->select([
            'aprobaciones_fotos.id',
            'aprobaciones_fotos.estado',
            'aprobaciones_fotos.created_at',
            'aprobaciones_fotos.foto_nombre',
            'users.user_names',
            'users.first_last_name',
            'users.second_last_name',
            'users.user_id'
        ]);
        $builder->join('users', 'users.user_id = aprobaciones_fotos.id_usuario', 'left');
        $builder->where('aprobaciones_fotos.id_admin_generador', $idAdmin);

        // Filtro de estado
        if ($estado !== 'todas') {
            $builder->where('aprobaciones_fotos.estado', $estado);
        }

        // Búsqueda global
        $searchValue = $tabla['search'];
        if (!empty($searchValue)) {
            $builder->groupStart()
                ->like('users.user_names', $searchValue)
                ->orLike('users.first_last_name', $searchValue)
                ->orLike('users.second_last_name', $searchValue)
                ->groupEnd();
        }

        $totalRecords = $builder->countAllResults(false);

        // Orden y paginación
        $builder->orderBy($columns[$tabla['column']], $tabla['dir'])
            ->limit($tabla['length'], $tabla['start']);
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
                $s['user_names'] ?? '',
                $s['first_last_name'] ?? '',
                $s['second_last_name'] ?? '',
                date('d/m/Y H:i', strtotime($s['created_at'])),
                $s['estado']
            ];
        }

        return $this->response->setJSON([
            'draw' => $tabla['draw'],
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
    public function verFoto(string $idSolicitud)
    {
        $idSolicitud = ValidacionEntrada::idRegistro($idSolicitud);
        if ($idSolicitud === null) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        $solicitud = model(AprobacionesFotoModel::class)->find($idSolicitud);

        if (!$solicitud || $solicitud->id_admin_generador != session()->get('id_usuario')) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        $ruta = match ($solicitud->estado) {
            AprobacionesFotoModel::ESTADO_APROBADA => RutasArchivos::rutaFotoPerfil((int) $solicitud->id_usuario),
            AprobacionesFotoModel::ESTADO_PENDIENTE => RutasArchivos::rutaFotoPendiente((int) $solicitud->id_token, $solicitud->foto_nombre),
            default => null,
        };

        return RespuestaArchivoPrivado::imagen($this->response, $ruta);
    }

    /**
     * Aprobar una solicitud
     * POST /admin/aprobaciones/aprobar/{id}
     */
    public function aprobar(string $idSolicitud)
    {
        $idSolicitud = ValidacionEntrada::idRegistro($idSolicitud);
        if ($idSolicitud === null) {
            return $this->response->setJSON(['success' => false, 'message' => 'Solicitud no válida']);
        }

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
            return $this->response->setJSON(['success' => false, 'message' => 'No se encontró el registro del trabajador.']);
        }

        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);

        // Verificar que no esté ya verificado en el periodo actual (por si acaso)
        if ($usuarioModel->estaVerificadoEnPeriodo($user, $periodoActivo)) {
            return $this->response->setJSON(['success' => false, 'message' => 'La verificación de la persona seleccionada ya se completó en este periodo.']);
        }

        $rutaPendiente = RutasArchivos::rutaFotoPendiente((int) $token->id, $solicitud->foto_nombre);
        $archivoPendiente = RutasArchivos::archivoLegible($rutaPendiente);
        $nuevaRutaPerfil = RutasArchivos::rutaFotoPerfil((int) $user->user_id);
        $imagenBytes = $archivoPendiente !== null ? @file_get_contents($archivoPendiente) : false;

        if ($imagenBytes === false || $imagenBytes === '') {
            return $this->response->setJSON(['success' => false, 'message' => 'Archivo de imagen no encontrado']);
        }

        $nombreAntecedente = GeneradorPDF::generarNombreFotoAntecedente();
        $rutaAntecedente = RutasArchivos::rutaAntecedente($periodoActivo, $nombreAntecedente);
        if ($rutaAntecedente === null) {
            return $this->response->setJSON(['success' => false, 'message' => 'Formato de periodo incorrecto.']);
        }

        // Indexar en Rekognition
        try {
            $rekognition = RekognitionFactory::crearCliente();
            $collectionId = RekognitionFactory::obtenerCollectionId();
            $indexResult = $rekognition->indexFaces([
                'CollectionId' => $collectionId,
                'Image' => ['Bytes' => $imagenBytes],
                'ExternalImageId' => $user->user_id,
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
                    $rekognition->deleteFaces([
                        'CollectionId' => $collectionId,
                        'FaceIds' => [$faceIdExistente]
                    ]);
                } catch (AwsException $e) {
                    log_message('error', 'Error eliminando face anterior: ' . $e->getAwsErrorMessage());
                }
            }

            if (!RutasArchivos::guardarNuevo($rutaAntecedente, $imagenBytes)) {
                log_message('error', 'No se pudo guardar el antecedente privado de la aprobación remota.');
                return $this->response->setJSON(['success' => false, 'message' => 'No se pudo archivar la imagen.']);
            }

            // Generar comprobante PDF
            $pdfNombre = GeneradorPDF::generarNombreComprobante();
            $pdfGenerado = GeneradorPDF::generarComprobantePDF([
                'ruta_foto'       => $rutaAntecedente,
                'nombre_completo' => trim($user->user_names . ' ' . $user->first_last_name . ' ' . $user->second_last_name),
                'curp'            => $user->curp ?? 'N/A',
                'rfc'             => $user->rfc ?? 'N/A',
                'face_id'         => $nuevoFaceId,
                'periodo'         => $periodoActivo,
                'fecha_hora'      => date('d/m/Y H:i:s'),
                'ruta_pdf'        => RutasArchivos::rutaComprobante($periodoActivo, $pdfNombre),
            ]);
            if (!$pdfGenerado) {
                log_message('error', 'No se pudo generar el PDF para la aprobación remota de ' . $user->user_id);
            }

            // Mover foto a perfil (sobrescribir).
            if (!@rename($rutaPendiente, $nuevaRutaPerfil)) {
                log_message('error', 'No se pudo actualizar la foto privada de perfil en la aprobación remota.');
                return $this->response->setJSON(['success' => false, 'message' => 'No se pudo actualizar la foto de perfil.']);
            }

            // Insertar en asistencias_history (éxito especial)
            $ctrlModel = new CtrlAcreditacionesModel();
            $idAcreditacion = $ctrlModel->insert([
                'usuario_id' => $user->user_id,
                'periodo_numero'  => $periodoActivo,
                'exito'           => 'E',
                'foto_nombre'     => $nombreAntecedente,
                'face_id'         => $nuevoFaceId,
                'pdf_nombre'      => $pdfGenerado ? $pdfNombre : null,
            ], true);

            // Actualizar users
            $usuarioModel->update($user->user_id, [
                'face_id' => $nuevoFaceId,
                'verified' => 'S',
                'verified_period' => $periodoActivo,
                'last_attendance_id' => $idAcreditacion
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
    public function rechazar(string $idSolicitud)
    {
        $idSolicitud = ValidacionEntrada::idRegistro($idSolicitud);
        if ($idSolicitud === null) {
            return $this->response->setJSON(['success' => false, 'message' => 'Solicitud no válida']);
        }

        $motivo = $this->request->getPost('motivo') ?? '';
        if (!ValidacionEntrada::texto($motivo, 255)) {
            return $this->response->setJSON(['success' => false, 'message' => 'El motivo debe tener como máximo 255 caracteres.']);
        }

        $aprobModel = new AprobacionesFotoModel();
        $solicitud = $aprobModel->find($idSolicitud);

        if (!$solicitud || $solicitud->estado !== AprobacionesFotoModel::ESTADO_PENDIENTE || $solicitud->id_admin_generador != session()->get('id_usuario')) {
            return $this->response->setJSON(['success' => false, 'message' => 'Solicitud no válida']);
        }

        // Eliminar imagen pendiente (opcional, liberar espacio)
        $ruta = RutasArchivos::rutaFotoPendiente((int) $solicitud->id_token, $solicitud->foto_nombre);
        if (RutasArchivos::archivoLegible($ruta) !== null) {
            unlink($ruta);
        }

        $aprobModel->actualizarEstado($solicitud->id, AprobacionesFotoModel::ESTADO_RECHAZADA, $motivo);
        $tokenModel = new TokenRegistroModel();
        $tokenModel->marcarFallo((int) $solicitud->id_token);

        return $this->response->setJSON(['success' => true, 'message' => 'Foto rechazada']);
    }
}
