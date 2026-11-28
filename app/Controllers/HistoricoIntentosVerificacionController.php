<?php

namespace App\Controllers;

use App\Models\HistoricoIntentosVerificacionModel;
use App\Libraries\RutasArchivos;

class HistoricoIntentosVerificacionController extends BaseController
{
    public function index(?int $selectedUserId = null)
    {
        $contexto = $this->resolveUserContext($selectedUserId);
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

    public function obtenerDatos(?int $selectedUserId = null)
    {
        $contexto = $this->resolveUserContext($selectedUserId);
        if ($contexto === null) {
            return $this->response->setJSON(['error' => 'No se encontró el registro de la persona seleccionada.']);
        }

        $userId = $contexto['userId'];

        $draw = (int)($this->request->getGet('draw') ?? 1);
        $start = (int)($this->request->getGet('start') ?? 0);
        $length = (int)($this->request->getGet('length') ?? 10);
        $orderColumn = (int)($this->request->getGet('order[0][column]') ?? 3);  // Ordenamiento por fecha por defecto
        $orderDir = strtoupper($this->request->getGet('order[0][dir]') ?? 'DESC');
        $periodoFiltro = $this->request->getGet('periodo_filtro') ?? '*';

        $searchParam = $this->request->getGet('search');
        if (is_array($searchParam) && isset($searchParam['value'])) {
            $globalSearch = trim((string) $searchParam['value']);
        } else {
            $globalSearch = trim((string) ($this->request->getGet('search[value]') ?? ''));
        }

        $model = new HistoricoIntentosVerificacionModel();
        $result = $model->obtenerIntentosDatatable($userId, [
            'periodo_filtro' => $periodoFiltro,
            'global_search'  => $globalSearch,
            'start'          => $start,
            'length'         => $length,
            'order_column'   => $orderColumn,
            'order_dir'      => $orderDir,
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
                $rutaFoto = $this->resolverRutaFotoIntento($row['periodo_numero'], $fotoNombre);
                if (!$esFallo && $rutaFoto !== null && file_exists($rutaFoto)) {
                    $periodo = $row['periodo_numero'];

                    $urlImagen = base_url('mis-verificaciones/verificacion/foto/' . $row['id']);
                    $fecha = date('d/m/Y H:i:s', strtotime($row['fec_alta']));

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
            $fecha = date('d/m/Y H:i:s', strtotime($row['fec_alta']));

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
            'draw'            => $draw,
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

            $user = $db->table('cat_usuarios')
                ->select('id_usuario, benenombre, benerfc, benecurp')
                ->where('id_usuario', $userId)
                ->where('rol', 'USER')
                ->where('edo_usuario', 'A')
                ->get()
                ->getRowArray();

            if (!$user) {
                return null;
            }

            return [
                'userId'     => $userId,
                'userName' => $user['benenombre'] ?? '',
                'userRfc'    => $user['benerfc'] ?? 'N/A',
                'userCurp'   => $user['benecurp'] ?? 'N/A',
                'modoAcceso'         => 'USER',
            ];
        }

        if (in_array($rol, ['OPERADOR', 'ADMIN'], true)) {
            $userId = (int) $selectedUserId;
            if ($userId <= 0) {
                return null;
            }

            $user = $db->table('cat_usuarios')
                ->select('id_usuario, benenombre, benerfc, benecurp')
                ->where('id_usuario', $userId)
                ->where('rol', 'USER')
                ->where('edo_usuario', 'A')
                ->get()
                ->getRowArray();

            if (!$user) {
                return null;
            }

            return [
                'userId'     => $userId,
                'userName' => $user['benenombre'] ?? '',
                'userRfc'    => $user['benerfc'] ?? 'N/A',
                'userCurp'   => $user['benecurp'] ?? 'N/A',
                'modoAcceso'         => 'OPERADOR',
            ];
        }

        return null;
    }

    private function resolverRutaFotoIntento(string $periodoNumero, ?string $fotoNombre): ?string
    {
        if (empty($fotoNombre)) {
            return null;
        }

        $partes = explode('-', $periodoNumero);
        if (count($partes) !== 2) {
            return null;
        }

        return RutasArchivos::rutaAntecedente($partes[0], $partes[1], $fotoNombre);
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
     * @param int $id ID de la acreditación
     * @return \CodeIgniter\HTTP\Response|mixed
     */
    public function foto($id)
    {
        $db = \Config\Database::connect();
        $acreditacion = $db->table('ctrl_acreditaciones')
            ->select('usuario_id, foto_nombre, periodo_numero, exito')
            ->where('id', (int) $id)
            ->get()
            ->getRow();

        if ($acreditacion && (string) session()->get('rol') === 'USER' && (int) $acreditacion->usuario_id !== (int) session()->get('id_usuario')) {
            return $this->response->setJSON(['error' => 'No tiene permiso para consultar esta foto.']);
        }

        if (!$acreditacion || in_array($acreditacion->exito, ['F', 'I', 'X'], true) || empty($acreditacion->foto_nombre)) {
            return $this->response->setJSON(['error' => 'No hubo éxito para este intento de registro/verificación facial']);
        }

        $partes = explode('-', $acreditacion->periodo_numero);
        if (count($partes) !== 2) {
            return $this->response->setJSON(['error' => 'Formato incorrecto del periodo de acreditacion']);
        }
        $anio = $partes[0];
        $periodo = $partes[1];
        $fotoNombre = $acreditacion->foto_nombre;

        $ruta = RutasArchivos::rutaAntecedente($anio, $periodo, $fotoNombre);

        if (!file_exists($ruta)) {
            return $this->response->setJSON(['error' => 'No se encontró la foto de este intento.']);
        }

        return $this->response
            ->setHeader('Content-Type', 'image/png')
            ->setBody(file_get_contents($ruta));
    }
}
