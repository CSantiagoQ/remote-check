<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesPeriodosModel;

class PeriodosController extends BaseController
{
    public function index()
    {
        $confModel = new ConfAcreditacionesModel();
        $config = $confModel->obtenerConfiguracion();
        $periodoActivo = $confModel->obtenerPeriodoActivo($config);

        $periodoModel = new CtrlAcreditacionesPeriodosModel();
        $periodoActivoRow = $periodoActivo ? $periodoModel->obtenerPorNumero($periodoActivo) : null;
        $siguientePeriodo = $periodoActivo ? $this->calcularSiguientePeriodo($periodoActivo) : null;

        $db = \Config\Database::connect();
        $aprobacionesPendientes = (int) $db->table('aprobaciones_fotos')
            ->where('estado', 'pendiente')
            ->countAllResults();
        $tokensActivosPeriodo = $periodoActivo ? (int) $db->table('tokens_registro')
            ->whereIn('estado', ['activo', 'intentando', 'esperando', 'fallo'])
            ->where('periodo_numero', $periodoActivo)
            ->countAllResults() : 0;
        $totalUsers = (int) $db->table('cat_usuarios')->countAllResults();

        return view('admin/VW_periodos', [
            'periodoActivo' => $periodoActivo,
            'periodoActivoRow' => $periodoActivoRow,
            'siguientePeriodo' => $siguientePeriodo,
            'aprobacionesPendientes' => $aprobacionesPendientes,
            'tokensActivosPeriodo' => $tokensActivosPeriodo,
            'totalUsers' => $totalUsers,
        ]);
    }

    public function abrir()
    {
        $fechaInicioInput = trim((string) $this->request->getPost('fecha_inicio'));
        $fechaFinInput = trim((string) $this->request->getPost('fecha_fin'));
        $confirmacion = trim((string) $this->request->getPost('confirmacion'));

        if ($fechaInicioInput === '' || $fechaFinInput === '') {
            return $this->response->setJSON(['success' => false, 'message' => 'Debe seleccionar fecha de inicio y fecha fin.']);
        }

        $fechaInicio = $this->normalizarFechaInicio($fechaInicioInput);
        $fechaFin = $this->normalizarFechaFin($fechaFinInput);
        if ($fechaInicio === null || $fechaFin === null) {
            return $this->response->setJSON(['success' => false, 'message' => 'Formato de fechas inválido.']);
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $config = $db->query('SELECT * FROM conf_acreditaciones ORDER BY id ASC LIMIT 1 FOR UPDATE')->getRow();
            if (!$config || empty($config->periodo_activo)) {
                throw new \RuntimeException('No existe un periodo activo configurado.');
            }

            $periodoAnterior = $config->periodo_activo;
            $siguientePeriodo = $this->calcularSiguientePeriodo($periodoAnterior);
            if ($siguientePeriodo === null) {
                throw new \RuntimeException('El periodo activo actual no tiene un formato válido.');
            }

            if ($confirmacion !== 'ABRIR ' . $siguientePeriodo) {
                throw new \RuntimeException('La confirmación no coincide. Debe escribir: ABRIR ' . $siguientePeriodo);
            }

            $periodoActivoRow = $db->query('SELECT * FROM ctrl_acreditaciones_periodos WHERE numero_periodo = ? FOR UPDATE', [$periodoAnterior])->getRow();
            if (!$periodoActivoRow) {
                throw new \RuntimeException('No existe el registro del periodo activo configurado.');
            }

            $pendientes = (int) $db->table('aprobaciones_fotos')
                ->where('estado', 'pendiente')
                ->countAllResults();
            if ($pendientes > 0) {
                throw new \RuntimeException('No se puede abrir un nuevo periodo porque existen solicitudes de aprobación pendientes.');
            }

            if ($db->table('ctrl_acreditaciones_periodos')->where('numero_periodo', $siguientePeriodo)->countAllResults() > 0) {
                throw new \RuntimeException('El periodo ' . $siguientePeriodo . ' ya existe.');
            }

            if (strtotime($fechaInicio) > time()) {
                throw new \RuntimeException('La fecha de inicio no puede estar en el futuro.');
            }

            if (strtotime($fechaFin) <= strtotime($fechaInicio)) {
                throw new \RuntimeException('La fecha fin debe ser posterior a la fecha de inicio.');
            }

            if (strtotime($fechaInicio) <= strtotime($periodoActivoRow->fecha_fin)) {
                throw new \RuntimeException('El nuevo periodo no puede solaparse con el periodo activo anterior.');
            }

            $resetUserCount = (int) $db->table('cat_usuarios')->countAllResults();
            $tokensExpirados = (int) $db->table('tokens_registro')
                ->whereIn('estado', ['activo', 'intentando', 'esperando', 'fallo'])
                ->where('periodo_numero', $periodoAnterior)
                ->countAllResults();

            $db->table('ctrl_acreditaciones_periodos')->where('numero_periodo', $periodoAnterior)->update(['activo' => 0]);

            $db->table('ctrl_acreditaciones_periodos')->insert([
                'numero_periodo' => $siguientePeriodo,
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => $fechaFin,
                'activo' => 1,
                'periodo_anterior' => $periodoAnterior,
                'id_usuario_apertura' => (int) session()->get('id_usuario'),
                'rol_usuario_apertura' => (string) session()->get('rol'),
                'usuarios_reseteados' => $resetUserCount,
                'tokens_expirados' => $tokensExpirados,
            ]);

            $db->table('conf_acreditaciones')->where('id', $config->id)->update([
                'periodo_activo' => $siguientePeriodo,
            ]);

            $db->query('UPDATE cat_usuarios SET periodo_numero = NULL, ya_verificado = NULL, ultima_acreditacion_id = NULL');

            $db->table('tokens_registro')
                ->whereIn('estado', ['activo', 'intentando', 'esperando', 'fallo'])
                ->where('periodo_numero', $periodoAnterior)
                ->update(['estado' => 'expirado']);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('No fue posible guardar los cambios.');
            }

            $db->transCommit();
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Periodo ' . $siguientePeriodo . ' abierto correctamente.',
                'csrf_token' => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Error al abrir periodo: ' . $e->getMessage());
            return $this->response->setJSON([
                'success' => false,
                'message' => $e->getMessage(),
                'csrf_token' => csrf_hash(),
            ]);
        }
    }

    private function calcularSiguientePeriodo(string $periodo): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $periodo, $m)) {
            return null;
        }

        $anio = (int) $m[1];
        $numero = (int) $m[2];
        if ($numero < 1 || $numero > 12) {
            return null;
        }

        if ($numero === 12) {
            $anio++;
            $numero = 1;
        } else {
            $numero++;
        }

        return sprintf('%04d-%02d', $anio, $numero);
    }

    private function normalizarFechaInicio(string $fecha): ?string
    {
        $dt = \DateTime::createFromFormat('!Y-m-d H:i:s', $fecha . ' 00:00:00');
        $errors = \DateTime::getLastErrors();
        return $dt && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            ? $dt->format('Y-m-d H:i:s')
            : null;
    }

    private function normalizarFechaFin(string $fecha): ?string
    {
        $dt = \DateTime::createFromFormat('!Y-m-d H:i:s', $fecha . ' 23:59:59');
        $errors = \DateTime::getLastErrors();
        return $dt && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            ? $dt->format('Y-m-d H:i:s')
            : null;
    }
}
