<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<style>
    .periodos-page { color: var(--gris-oscuro); }
    .periodos-shell { display: grid; gap: 1rem; }
    .periodos-hero, .periodos-card { border-radius: 16px; overflow: hidden; }
    .periodos-hero {
        background: linear-gradient(135deg, var(--gris-oscuro), var(--tinto-oscuro));
        color: #fff;
        box-shadow: 0 8px 24px rgba(63, 63, 63, 0.14);
    }
    .periodos-card {
        background: var(--blanco);
        border: 1px solid var(--borde);
        box-shadow: 0 10px 28px rgba(47, 52, 58, 0.08);
        padding: 1rem;
    }
    .metric-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 1rem;
    }
    .metric-box {
        background: #f8f5ef;
        border: 1px solid var(--borde);
        border-radius: 12px;
        padding: 1rem;
    }
    .metric-label { color: var(--gris-medio); font-size: 0.9rem; }
    .metric-value { font-size: 1.4rem; font-weight: 700; margin-top: 0.25rem; }
    .periodos-form { display: grid; gap: 1rem; max-width: 640px; }
    .periodos-form input {
        width: 100%;
        padding: 10px 12px;
        border-radius: 8px;
        border: 1px solid var(--borde);
    }
    .periodos-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 10px 16px;
        border-radius: 8px;
        border: 0;
        background: var(--tinto-medio);
        color: #fff;
        cursor: pointer;
        font-weight: 600;
    }
    .periodos-btn:disabled { background: #999; cursor: not-allowed; }
    .periodos-alert {
        padding: 0.9rem 1rem;
        border-radius: 10px;
        background: #fff1f1;
        border: 1px solid #e4b5b5;
        color: #8a1f2d;
    }
</style>

<div class="w3-container w3-padding-24 periodos-page">
    <div class="periodos-shell">
        <div class="w3-card-4 w3-round-large w3-margin-bottom periodos-hero">
            <div class="w3-container w3-padding-16">
                <h2 class="w3-Xlarge">Administración de Periodos</h2>
                <p>Abra el siguiente periodo de acreditación. Solo puede existir un periodo activo a la vez.</p>
            </div>
        </div>

        <div class="periodos-card">
            <h3>Estado actual</h3>
            <div class="metric-grid">
                <div class="metric-box">
                    <div class="metric-label">Periodo activo</div>
                    <div class="metric-value"><?= esc($periodoActivo ?? 'Sin configurar') ?></div>
                </div>
                <div class="metric-box">
                    <div class="metric-label">Rango actual</div>
                    <div class="metric-value" style="font-size:1rem;">
                        <?php if ($periodoActivoRow): ?>
                            <?= esc($periodoActivoRow->fecha_inicio) ?><br>
                            <?= esc($periodoActivoRow->fecha_fin) ?>
                        <?php else: ?>
                            No encontrado
                        <?php endif; ?>
                    </div>
                </div>
                <div class="metric-box">
                    <div class="metric-label">Siguiente periodo</div>
                    <div class="metric-value"><?= esc($siguientePeriodo ?? 'No calculable') ?></div>
                </div>
                <div class="metric-box">
                    <div class="metric-label">Personal afectado por el reinicio</div>
                    <div class="metric-value"><?= number_format((int) $totalUsers) ?></div>
                </div>
                <div class="metric-box">
                    <div class="metric-label">Tokens activos a expirar</div>
                    <div class="metric-value"><?= number_format((int) $tokensActivosPeriodo) ?></div>
                </div>
                <div class="metric-box">
                    <div class="metric-label">Aprobaciones pendientes</div>
                    <div class="metric-value"><?= number_format((int) $aprobacionesPendientes) ?></div>
                </div>
            </div>
        </div>

        <div class="periodos-card">
            <h3>Abrir siguiente periodo</h3>

            <?php if ((int) $aprobacionesPendientes > 0): ?>
                <div class="periodos-alert w3-margin-bottom">
                    No se puede abrir un nuevo periodo porque existen solicitudes de aprobación pendientes.
                </div>
            <?php endif; ?>

            <form id="formAbrirPeriodo" class="periodos-form">
                <div>
                    <label>Nuevo periodo asignado automáticamente</label>
                    <input type="text" value="<?= esc($siguientePeriodo ?? '') ?>" readonly>
                </div>
                <div>
                    <label for="fecha_inicio">Fecha inicio</label>
                    <input type="date" id="fecha_inicio" name="fecha_inicio" required>
                </div>
                <div>
                    <label for="fecha_fin">Fecha fin</label>
                    <input type="date" id="fecha_fin" name="fecha_fin" required>
                    <small>La fecha fin se guardará automáticamente a las 23:59:59.</small>
                </div>
                <div>
                    <label for="confirmacion">Confirmación</label>
                    <input type="text" id="confirmacion" name="confirmacion" placeholder="ABRIR <?= esc($siguientePeriodo ?? '') ?>" required>
                </div>
                <button class="periodos-btn" type="submit" <?= ((int) $aprobacionesPendientes > 0 || empty($siguientePeriodo) || !$periodoActivoRow) ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-calendar-plus"></i> Abrir periodo
                </button>
            </form>
        </div>
    </div>
</div>

<script type="application/json" id="page-config"><?= json_encode([
    'BASE_URL' => base_url(),
    'periodosConfig' => [
        'csrfTokenName' => csrf_token(),
        'csrfHash' => csrf_hash(),
        'abrirUrl' => base_url('admin/periodos/abrir'),
        'confirmacionEsperada' => 'ABRIR ' . ($siguientePeriodo ?? ''),
    ],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
<script src="<?= base_url('assets/jquery/jquery-4.1.0.min.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/adminPeriodos.js') ?>"></script>

<?= $this->endSection() ?>
