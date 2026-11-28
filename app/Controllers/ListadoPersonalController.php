<?php

namespace App\Controllers;

use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesPeriodosModel;

class ListadoPersonalController extends BaseController
{
    public function index()
    {
        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);

        $periodoModel = new CtrlAcreditacionesPeriodosModel();
        $periodoActivoRow = $periodoActivo ? $periodoModel->obtenerPorNumero($periodoActivo) : null;

        return view('operador/VW_listadoPersonal', [
            'periodoActivo' => $periodoActivo,
            'periodoActivoRow' => $periodoActivoRow,
        ]);
    }

    public function obtenerDatos()
    {
        // Parámetros de DataTables
        $draw = (int)($this->request->getGet('draw') ?? 1);
        $start = (int)($this->request->getGet('start') ?? 0);
        $length = (int)($this->request->getGet('length') ?? 10);
        $orderColumn = (int)($this->request->getGet('order[0][column]') ?? 1);
        $columnIndex = $orderColumn - 1; // descartar columna Acciones
        $orderDir = strtolower($this->request->getGet('order[0][dir]') ?? 'asc');

        // Validar limites
        if ($length > 100) $length = 100;
        if ($length < 1) $length = 10;
        if (!in_array($orderDir, ['asc', 'desc'], true)) $orderDir = 'asc';

        // Mapeo de columnas (sin contar acciones)
        if ($columnIndex < 0) $columnIndex = 0;
        $columns = ['id_usuario', 'cbennombre', 'cbenprimerapellido', 'cbensegundoapellido', 'benerfc', 'benecurp', 'benecorreo'];
        $orderCol = $columns[$columnIndex] ?? 'id_usuario';

        $rol = (string) session()->get('rol');
        $puedeGenerarEnlace = config(\Config\Permissions::class)->roleHasPermission($rol, 'admin.remote_links.create');

        // Base de datos
        $db = \Config\Database::connect();
        $builder = $db->table('cat_usuarios');

        // Filtros obligatorios: solo USER activos
        $builder->where('rol', 'USER')->where('edo_usuario', 'A');
        $builder->select(['id_usuario', 'cbennombre', 'cbenprimerapellido', 'cbensegundoapellido', 'benerfc', 'benecurp', 'benecorreo']);

        // Contar total sin filtros
        $totalRecords = $builder->countAllResults(false);

        // Búsqueda individual por columna (realtime)
        $searchId = trim($this->request->getGet('search_id') ?? '');
        $searchNombre = trim($this->request->getGet('search_nombre') ?? '');
        $searchPrimerApellido = trim($this->request->getGet('search_primer_apellido') ?? '');
        $searchSegundoApellido = trim($this->request->getGet('search_segundo_apellido') ?? '');
        $searchRFC = trim($this->request->getGet('search_rfc') ?? '');
        $searchCURP = trim($this->request->getGet('search_curp') ?? '');
        $searchCorreo = trim($this->request->getGet('search_correo') ?? '');
        $globalSearch = '';
        $searchParam = $this->request->getGet('search');
        if (is_array($searchParam) && isset($searchParam['value'])) {
            $globalSearch = trim((string) $searchParam['value']);
        } else {
            $globalSearch = trim((string) ($this->request->getGet('search[value]') ?? ''));
        }

        // Aplicar filtros individuales
        if (!empty($searchId)) {
            $builder->like('id_usuario', $searchId);
        }
        if (!empty($searchNombre)) {
            $builder->like('cbennombre', $searchNombre);
        }
        if (!empty($searchPrimerApellido)) {
            $builder->like('cbenprimerapellido', $searchPrimerApellido);
        }
        if (!empty($searchSegundoApellido)) {
            $builder->like('cbensegundoapellido', $searchSegundoApellido);
        }
        if (!empty($searchRFC)) {
            $builder->like('benerfc', $searchRFC);
        }
        if (!empty($searchCURP)) {
            $builder->like('benecurp', $searchCURP);
        }
        if (!empty($searchCorreo)) {
            $builder->like('benecorreo', $searchCorreo);
        }

        if (!empty($globalSearch)) {
            $builder->groupStart()
                ->like('id_usuario', $globalSearch)
                ->orLike('cbennombre', $globalSearch)
                ->orLike('cbenprimerapellido', $globalSearch)
                ->orLike('cbensegundoapellido', $globalSearch)
                ->orLike('benerfc', $globalSearch)
                ->orLike('benecurp', $globalSearch)
                ->orLike('benecorreo', $globalSearch)
                ->groupEnd();
        }

        // Contar con filtros
        $filteredRecords = $builder->countAllResults(false);

        // Cargar el periodo activo y su límite de intentos locales.
        $confModel = new \App\Models\ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);
        $maxIntentosLocales = (int) ($config->max_intentos_locales ?? 3);

        $verifiedUserIds = [];
        $fallosLocales = [];

        if ($periodoActivo) {
            $verifiedUserIds = $db->table('cat_usuarios')
                ->select('id_usuario')
                ->where('periodo_numero', $periodoActivo)
                ->where('ya_verificado', 'S')
                ->get()
                ->getResultArray();
            $verifiedUserIds = array_column($verifiedUserIds, 'id_usuario');


            // Contar los fallos locales (exito = 'I') de cada persona en el periodo activo.
            $fallosLocalesQuery = $db->table('ctrl_acreditaciones')
                ->select('usuario_id, COUNT(*) as fallos')
                ->where('periodo_numero', $periodoActivo)
                ->where('exito', 'I')
                ->groupBy('usuario_id')
                ->get()
                ->getResultArray();
            foreach ($fallosLocalesQuery as $row) {
                $fallosLocales[$row['usuario_id']] = (int) $row['fallos'];
            }

            // Tokens activos para el botón de enlace (solo ADMIN)
            $tokensActivos = [];
            if ($periodoActivo && $puedeGenerarEnlace) {
                $tokenModel = new \App\Models\TokenRegistroModel();
                $tokensActivos = $tokenModel
                    ->select('id_usuario')
                    ->where('periodo_numero', $periodoActivo)
                    ->whereIn('estado', ['activo', 'intentando', 'esperando', 'fallo', 'aprobado'])
                    ->where('fecha_expiracion > NOW()', null, false)
                    ->findAll();
                // Extraer solo los IDs
                $tokensActivos = array_column($tokensActivos, 'id_usuario');
            }
        }

        // Ordenamiento y paginación
        $builder->orderBy($orderCol, $orderDir)->limit($length, $start);
        $datos = $builder->get()->getResultArray();

        // Construir filas con iconos de acción
        $aData = [];
        foreach ($datos as $row) {
            $id = $row['id_usuario'];

            // Iconos de acción (izquierda)
            $acciones = '<div class="action-icons">';

            $acciones .= '<a href="' . base_url("actualizarDatos/$id") . '" class="icon-btn" title="Editar datos" data-action="edit"><i class="fa-solid fa-pen-to-square"></i></a>';

            // Boton de Registro
            // Sin periodo activo o si la persona ya se verificó, no se muestra el botón de registro.
            if ($periodoActivo && !in_array($id, $verifiedUserIds)) {
                $acciones .= '<a href="' . base_url("registro/$id") . '" class="icon-btn" title="Registrar imagen" data-action="photo"><i class="fa-solid fa-camera"></i></a>';
            }

            // Boton de Verificacion.
            // Solo si tiene foto de registro, hay periodo activo,
            // NO ha verificado en este periodo y NO ha alcanzado el límite de intentos locales
            $rutaFotoRegistro = FCPATH . 'uploads/fotos/' . $id . '.png';
            $fallosLocalesBenef = $fallosLocales[$id] ?? 0;
            if (file_exists($rutaFotoRegistro) && $periodoActivo && !in_array($id, $verifiedUserIds) && $fallosLocalesBenef < $maxIntentosLocales) {
                $acciones .= '<a href="' . base_url("verificacion-local/$id") . '" class="icon-btn" title="Verificar usuario" data-action="verify"><i class="fa-solid fa-user-check" aria-hidden="true"></i></a>';
            }

            $acciones .= '<a href="' . base_url("mis-verificaciones/$id") . '" class="icon-btn" title="Ver historial" data-action="history"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></a>';

            // Botón "Generar enlace" solo para ADMIN cuando cumple condiciones
            if ($puedeGenerarEnlace && $periodoActivo && !in_array($id, $verifiedUserIds) && !in_array($id, $tokensActivos)) {
                $acciones .= '<button class="icon-btn btn-generar-enlace" title="Generar enlace remoto" data-id="' . $id . '"><i class="fa-solid fa-link"></i></button>';
            }

            $acciones .= '</div>';

            $aData[] = [
                $acciones,
                $row['id_usuario'],
                $row['cbennombre'] ?? '',
                $row['cbenprimerapellido'] ?? '',
                $row['cbensegundoapellido'] ?? '',
                $row['benerfc'] ?? '',
                $row['benecurp'] ?? '',
                $row['benecorreo'] ?? ''
            ];
        }

        return $this->response->setJSON([
            'draw' => $draw,
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $aData
        ]);
    }
}
