<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="periodos-page">
    <header>
        <h1 class="ui-title">Administración de Periodos</h1>
        <p class="ui-description">Abra el siguiente periodo de acreditación. Solo puede existir un periodo activo a la vez.</p>
    </header>

    <section class="ui-panel periodos-panel" aria-labelledby="estado-periodos-titulo">
        <h2 class="ui-section-title" id="estado-periodos-titulo">Estado actual</h2>

        <dl class="periodos-metrics">
            <div class="periodos-metric periodos-current">
                <dt>Periodo activo</dt>
                <dd><?= esc($periodoActivo ?? 'Sin configurar') ?></dd>
            </div>
            <div class="periodos-metric periodos-range">
                <dt>Rango actual</dt>
                <dd>
                    <?php if ($periodoActivoRow): ?>
                        <?= esc($periodoActivoRow->fecha_inicio) ?><br>
                        <?= esc($periodoActivoRow->fecha_fin) ?>
                    <?php else: ?>
                        No encontrado
                    <?php endif; ?>
                </dd>
            </div>
            <div class="periodos-metric">
                <dt>Siguiente periodo</dt>
                <dd><?= esc($siguientePeriodo ?? 'No calculable') ?></dd>
            </div>
            <div class="periodos-metric">
                <dt>Personal afectado por el reinicio</dt>
                <dd><?= number_format((int) $totalUsers) ?></dd>
            </div>
            <div class="periodos-metric">
                <dt>Tokens activos a expirar</dt>
                <dd><?= number_format((int) $tokensActivosPeriodo) ?></dd>
            </div>
            <div class="periodos-metric">
                <dt>Aprobaciones pendientes</dt>
                <dd><?= number_format((int) $aprobacionesPendientes) ?></dd>
            </div>
        </dl>
    </section>

    <section class="ui-panel periodos-panel" aria-labelledby="abrir-periodos-titulo">
        <h2 class="ui-section-title" id="abrir-periodos-titulo">Abrir siguiente periodo</h2>

        <?php if ((int) $aprobacionesPendientes > 0): ?>
            <p class="periodos-alert">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <span>No se puede abrir un nuevo periodo porque existen solicitudes de aprobación pendientes.</span>
            </p>
        <?php endif; ?>

        <form id="formAbrirPeriodo" class="periodos-form">
            <div class="ui-field">
                <label for="periodo-asignado">Nuevo periodo asignado automáticamente</label>
                <input type="text" id="periodo-asignado" class="ui-input" value="<?= esc($siguientePeriodo ?? '') ?>" readonly>
            </div>

            <div class="periodos-dates">
                <div class="ui-field">
                    <label for="fecha_inicio">Fecha de inicio</label>
                    <input type="date" id="fecha_inicio" class="ui-input" name="fecha_inicio" required>
                </div>
                <div class="ui-field">
                    <label for="fecha_fin">Fecha de fin</label>
                    <input type="date" id="fecha_fin" class="ui-input" name="fecha_fin"
                        aria-describedby="fecha-fin-ayuda" required>
                    <small id="fecha-fin-ayuda">La fecha fin se guardará automáticamente a las 23:59:59.</small>
                </div>
            </div>

            <div class="ui-field">
                <label for="confirmacion">Confirmación</label>
                <input type="text" id="confirmacion" class="ui-input" name="confirmacion"
                    placeholder="ABRIR <?= esc($siguientePeriodo ?? '') ?>" required>
            </div>

            <button class="ui-primary-button periodos-btn" type="submit" <?= ((int) $aprobacionesPendientes > 0 || empty($siguientePeriodo) || !$periodoActivoRow) ? 'disabled' : '' ?>>
                <i class="fa-solid fa-calendar-plus" aria-hidden="true"></i> Abrir periodo
            </button>
        </form>
    </section>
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
