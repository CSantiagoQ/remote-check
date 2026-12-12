<?php

namespace App\Controllers;

use App\Libraries\EntradaDataTables;
use App\Libraries\RutasArchivos;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesPeriodosModel;
use App\Models\TokenRegistroModel;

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
        $query = $this->request->getGet();
        // El índice 0 es Acciones; conserva el ID como orden alternativo.
        $columns = ['user_id', 'user_id', 'user_names', 'first_last_name', 'second_last_name', 'rfc', 'curp', 'email'];
        $tabla = EntradaDataTables::leer($query, array_keys($columns), 1, 'asc');
        if ($tabla === null) {
            return $this->response->setJSON(EntradaDataTables::error($query));
        }

        $filtros = [];
        foreach (array_unique($columns) as $campo) {
            $valor = EntradaDataTables::busqueda($query['search_' . $campo] ?? '');
            if ($valor === null) {
                return $this->response->setJSON(EntradaDataTables::error($query));
            }
            $filtros[$campo] = $valor;
        }

        $draw = $tabla['draw'];
        $start = $tabla['start'];
        $length = $tabla['length'];
        $orderCol = $columns[$tabla['column']];
        $orderDir = $tabla['dir'];
        $globalSearch = $tabla['search'];

        $rol = (string) session()->get('rol');
        $puedeGenerarEnlace = config(\Config\Permissions::class)->roleHasPermission($rol, 'admin.remote_links.create');

        // Base de datos
        $db = \Config\Database::connect();
        $builder = $db->table('users');

        // Filtros obligatorios: solo USER activos
        $builder->where('role', 'USER')->where('user_state', 'A');
        $builder->select(['user_id', 'user_names', 'first_last_name', 'second_last_name', 'rfc', 'curp', 'email']);

        // Contar total sin filtros
        $totalRecords = $builder->countAllResults(false);

        foreach ($filtros as $campo => $valor) {
            if (!empty($valor)) {
                $builder->like($campo, $valor);
            }
        }

        if (!empty($globalSearch)) {
            $builder->groupStart()
                ->like('user_id', $globalSearch)
                ->orLike('user_names', $globalSearch)
                ->orLike('first_last_name', $globalSearch)
                ->orLike('second_last_name', $globalSearch)
                ->orLike('rfc', $globalSearch)
                ->orLike('curp', $globalSearch)
                ->orLike('email', $globalSearch)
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
            $verifiedUserIds = $db->table('users')
                ->select('user_id')
                ->where('verified_period', $periodoActivo)
                ->where('verified', 'S')
                ->get()
                ->getResultArray();
            $verifiedUserIds = array_column($verifiedUserIds, 'user_id');


            // Contar los fallos locales (exito = 'I') de cada persona en el periodo activo.
            $fallosLocalesQuery = $db->table('asistencias_history')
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
                $tokenModel = new TokenRegistroModel();
                $tokensActivos = $tokenModel->obtenerUsuariosConEnlaceVigente($periodoActivo);
            }
        }

        // Ordenamiento y paginación
        $builder->orderBy($orderCol, $orderDir)->limit($length, $start);
        $datos = $builder->get()->getResultArray();

        // Construir filas con iconos de acción
        $aData = [];
        foreach ($datos as $row) {
            $id = $row['user_id'];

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
            $rutaFotoRegistro = RutasArchivos::rutaFotoPerfil((int) $id);
            $fallosLocalesBenef = $fallosLocales[$id] ?? 0;
            if (RutasArchivos::archivoLegible($rutaFotoRegistro) !== null && $periodoActivo && !in_array($id, $verifiedUserIds) && $fallosLocalesBenef < $maxIntentosLocales) {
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
                $row['user_id'],
                $row['user_names'] ?? '',
                $row['first_last_name'] ?? '',
                $row['second_last_name'] ?? '',
                $row['rfc'] ?? '',
                $row['curp'] ?? '',
                $row['email'] ?? ''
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
