<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AprobacionesFotoModel;
use App\Models\ConfAcreditacionesModel;
use App\Models\CtrlAcreditacionesPeriodosModel;
use App\Models\TokenRegistroModel;
use App\Models\UsuarioModel;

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

        $aprobacionesPendientes = (new AprobacionesFotoModel())->contarPendientes();
        $tokensActivosPeriodo = $periodoActivo ? (new TokenRegistroModel())->contarExpirablesPorPeriodo($periodoActivo) : 0;
        $totalUsers = (new UsuarioModel())->contarUsuarios();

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
            $confModel = new ConfAcreditacionesModel($db);
            $periodoModel = new CtrlAcreditacionesPeriodosModel($db);
            $aprobModel = new AprobacionesFotoModel($db);
            $tokenModel = new TokenRegistroModel($db);
            $userModel = new UsuarioModel($db);

            $config = $confModel->obtenerConfiguracionBloqueada();
            $periodoAnterior = $config ? $confModel->obtenerPeriodoActivo($config) : null;
            if (empty($periodoAnterior)) {
                throw new \RuntimeException('No existe un periodo activo configurado.');
            }

            $siguientePeriodo = $this->calcularSiguientePeriodo($periodoAnterior);
            if ($siguientePeriodo === null) {
                throw new \RuntimeException('El periodo activo actual no tiene un formato válido.');
            }

            if ($confirmacion !== 'ABRIR ' . $siguientePeriodo) {
                throw new \RuntimeException('La confirmación no coincide. Debe escribir: ABRIR ' . $siguientePeriodo);
            }

            $periodoActivoRow = $periodoModel->obtenerPorNumeroBloqueado($periodoAnterior);
            if (!$periodoActivoRow) {
                throw new \RuntimeException('No existe el registro del periodo activo configurado.');
            }

            if ($aprobModel->contarPendientes() > 0) {
                throw new \RuntimeException('No se puede abrir un nuevo periodo porque existen solicitudes de aprobación pendientes.');
            }

            if ($periodoModel->existePorNumero($siguientePeriodo)) {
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

            $resetUserCount = $userModel->contarUsuarios();
            $tokensExpirados = $tokenModel->contarExpirablesPorPeriodo($periodoAnterior);

            $periodoModel->desactivarPorNumero($periodoAnterior);
            $periodoModel->registrarApertura(
                $siguientePeriodo,
                $periodoAnterior,
                $fechaInicio,
                $fechaFin,
                (int) session()->get('id_usuario'),
                (string) session()->get('rol'),
                $resetUserCount,
                $tokensExpirados
            );

            $confModel->actualizarPeriodoActivo((int) $config->id, $siguientePeriodo);
            $userModel->reiniciarVerificacion();
            $tokenModel->expirarPorPeriodo($periodoAnterior);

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
