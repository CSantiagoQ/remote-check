<?php

namespace App\Controllers;

use App\Libraries\EntradaDataTables;
use App\Libraries\RespuestaArchivoPrivado;
use App\Libraries\RutasArchivos;
use App\Libraries\ValidacionEntrada;
use App\Models\CtrlAcreditacionesModel;
use App\Models\HistoricoIntentosVerificacionModel;

class HistoricoIntentosVerificacionController extends BaseController
{
    public function index(?string $selectedUserId = null)
    {
        $id = ValidacionEntrada::idPersona($selectedUserId);
        $contexto = $selectedUserId !== null && $id === null ? null : $this->resolveUserContext($id);
        if ($contexto === null) {
            return redirect()->to('/listado-personal')->with('error', 'No se encontró el registro de la persona seleccionada.');
        }

        $model = new HistoricoIntentosVerificacionModel();
        $periodos = $model->obtenerPeriodosPorUsuario($contexto['userId']);

        return view('user/VW_historicoIntentosVerificacion', [
            'periodos'           => $periodos,
            'userId'     => $contexto['userId'],
            'userName' => $contexto['userName'],
            'userRfc'    => $contexto['userRfc'] ?? 'N/A',
            'userCurp'   => $contexto['userCurp'] ?? 'N/A',
            'modoAcceso'         => $contexto['modoAcceso'],
        ]);
    }

    public function obtenerDatos(?string $selectedUserId = null)
    {
        $query = $this->request->getGet();
        $tabla = EntradaDataTables::leer($query, [0, 1, 2, 3, 4, 5], 3, 'desc');
        $periodoFiltro = $query['periodo_filtro'] ?? '*';
        $id = ValidacionEntrada::idPersona($selectedUserId);
        if ($tabla === null || ($selectedUserId !== null && $id === null)
            || ($periodoFiltro !== '*' && (!is_string($periodoFiltro) || strlen($periodoFiltro) !== 7
                || RutasArchivos::partesPeriodo($periodoFiltro) === null))) {
            return $this->response->setJSON(EntradaDataTables::error($query));
        }

        $contexto = $this->resolveUserContext($id);
        if ($contexto === null) {
            return $this->response->setJSON(['error' => 'No se encontró el registro de la persona seleccionada.']);
        }

        $model = new HistoricoIntentosVerificacionModel();
        $result = $model->obtenerIntentosDatatable($contexto['userId'], [
            'periodo_filtro' => $periodoFiltro,
            'global_search'  => $tabla['search'],
            'start'          => $tabla['start'],
            'length'         => $tabla['length'],
            'order_column'   => $tabla['column'],
            'order_dir'      => $tabla['dir'],
        ]);

        $aData = [];
        foreach ($result['data'] as $row) {
            // Logica de motivo
            $motivoTexto = $this->formatearMotivo($row);

            // Badge según el Valor de la columna virtual significado_exito
            $significado = $row['significado_exito'] ?? 'Desconocido';

            $esFallo = in_array($row['exito'], ['F', 'I', 'X'], true);
            if ($esFallo) {
                $badge = '<span class="badge-fallo">' . esc($significado) . '</span>';
            } else {
                $badge = '<span class="badge-exito">' . esc($significado) . '</span>';
            }

            $contador = is_null($row['contador_fallos']) ? '–' : $row['contador_fallos'];

            if ($contexto['modoAcceso'] === 'OPERADOR') {
                // Acciones: Botón para ver la foto de la verificación seleccionada como OPERADOR
                $acciones = '';
                $fotoNombre = $row['foto_nombre'] ?? '';
                $rutaFoto = RutasArchivos::rutaAntecedente($row['periodo_numero'], $fotoNombre);
                if (!$esFallo && RutasArchivos::archivoLegible($rutaFoto) !== null) {
                    $periodo = $row['periodo_numero'];

                    $urlImagen = base_url('mis-verificaciones/verificacion/foto/' . $row['id']);
                    $fecha = date('d/m/Y H:i:s', strtotime($row['created_at']));

                    $acciones = '<div class="action-icons">'
                        . '<a href="#" class="icon-btn ver-foto-btn" title="Ver foto de verificación"'
                        . ' data-foto="' . esc($urlImagen) . '" data-periodo="' . esc($periodo) . '" data-fecha="' . esc($fecha) . '">'
                        . '<i class="fa-solid fa-image" aria-hidden="true"></i>'
                        . '</a></div>';
                }
            } else {
                // Acciones: Botón de Ver Comprobante solo en éxito y role USUARIO
                $acciones = '';
                if (!$esFallo) {
                    $urlComprobante = base_url('verificacion/comprobante/' . $row['id']);
                    $acciones = '<div class="action-icons">'
                        . '<a href="' . $urlComprobante . '" target="_blank" class="icon-btn" title="Ver comprobante"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></a>'
                        . '</div>';
                }
            }

            // Formateo de Fecha
            $fecha = date('d/m/Y H:i:s', strtotime($row['created_at']));

            $aData[] = [
                $acciones,
                $row['periodo_numero'],
                $badge,
                $fecha,
                $contador,
                $motivoTexto,
            ];
        }

        return $this->response->setJSON([
            'draw'            => $tabla['draw'],
            'recordsTotal'    => $result['recordsTotal'],
            'recordsFiltered' => $result['recordsFiltered'],
            'data'            => $aData,
        ]);
    }

    /**
     * USER usa su propio registro; OPERADOR/ADMIN consultan a la persona seleccionada desde el listado.
     */
    private function resolveUserContext(?int $selectedUserId = null): ?array
    {
        $rol = (string) session()->get('rol');
        $db = \Config\Database::connect();

        if ($rol === 'USER') {
            $userId = (int) session()->get('id_usuario');
            if ($userId <= 0) {
                return null;
            }

            $user = $db->table('users')
                ->select('user_id, full_name, rfc, curp')
                ->where('user_id', $userId)
                ->where('role', 'USER')
                ->where('user_state', 'A')
                ->get()
                ->getRowArray();

            if (!$user) {
                return null;
            }

            return [
                'userId'     => $userId,
                'userName' => $user['full_name'] ?? '',
                'userRfc'    => $user['rfc'] ?? 'N/A',
                'userCurp'   => $user['curp'] ?? 'N/A',
                'modoAcceso'         => 'USER',
            ];
        }

        if (in_array($rol, ['OPERADOR', 'ADMIN'], true)) {
            $userId = (int) $selectedUserId;
            if ($userId <= 0) {
                return null;
            }

            $user = $db->table('users')
                ->select('user_id, full_name, rfc, curp')
                ->where('user_id', $userId)
                ->where('role', 'USER')
                ->where('user_state', 'A')
                ->get()
                ->getRowArray();

            if (!$user) {
                return null;
            }

            return [
                'userId'     => $userId,
                'userName' => $user['full_name'] ?? '',
                'userRfc'    => $user['rfc'] ?? 'N/A',
                'userCurp'   => $user['curp'] ?? 'N/A',
                'modoAcceso'         => 'OPERADOR',
            ];
        }

        return null;
    }

    /**
     * Construye el texto de la columna Motivo según las reglas de negocio.
     */
    private function formatearMotivo(array $row): string
    {
        $exito = $row['exito'];
        $operario = $row['operario_id'] ?? null;
        $motivo = $row['motivo'] ?? null;

        $esFallo = in_array($exito, ['F', 'I', 'X'], true);

        // Éxito Con operario
        if (!$esFallo && !is_null($operario)) {
            return 'Verificación Presencial';
        }

        // Éxito Sin operario
        if (!$esFallo) {
            return '–';
        }

        // Fallo Con operario
        if (!is_null($operario)) {
            if (!empty($motivo)) {
                return 'Presencial: ' . $motivo;
            }
            return 'Fallo en Presencial';
        }

        // Fallo Sin operario
        return $motivo ?? '–';
    }

    /**
     * Sirve la foto de una verificación exitosa.
     *
     * @param string $id ID de la acreditación
     * @return \CodeIgniter\HTTP\Response|mixed
     */
    public function foto(string $id)
    {
        $id = ValidacionEntrada::idRegistro($id);
        if ($id === null) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        $acreditacion = model(CtrlAcreditacionesModel::class)->find($id);
        if (!$acreditacion || !in_array($acreditacion->exito, ['A', 'P', 'R', 'C', 'E'], true)
            || ((string) session()->get('rol') === 'USER' && (int) $acreditacion->usuario_id !== (int) session()->get('id_usuario'))) {
            return RespuestaArchivoPrivado::noEncontrado($this->response);
        }

        return RespuestaArchivoPrivado::imagen(
            $this->response,
            RutasArchivos::rutaAntecedente($acreditacion->periodo_numero, $acreditacion->foto_nombre)
        );
    }
}
