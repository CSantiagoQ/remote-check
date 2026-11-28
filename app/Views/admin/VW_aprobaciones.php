<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<style>
    .aprobaciones-page {
        color: var(--gris-oscuro);
    }

    .aprobaciones-shell {
        display: grid;
        gap: 1rem;
    }

    .aprobaciones-hero,
    .aprobaciones-card {
        border-radius: 16px;
        overflow: hidden;
    }

    .aprobaciones-hero {
        background: linear-gradient(135deg, var(--gris-oscuro), var(--tinto-oscuro));
        color: #fff;
        box-shadow: 0 8px 24px rgba(63, 63, 63, 0.14);
    }

    .aprobaciones-card {
        background: var(--blanco);
        border: 1px solid var(--borde);
        box-shadow: 0 10px 28px rgba(47, 52, 58, 0.08);
        padding: 1rem;
    }

    #tablaAprobaciones_wrapper {
        color: var(--gris-oscuro);
    }

    #tablaAprobaciones {
        margin: 0 !important;
        width: 100%;
    }

    #tablaAprobaciones_wrapper .dt-layout-row {
        gap: 0.75rem;
    }

    .action-icons {
        display: flex;
        gap: 8px;
        align-items: center;
    }

    .icon-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 8px;
        text-decoration: none;
        color: var(--gris-oscuro);
        background: #f2ebe0;
        border: 1px solid rgba(0, 0, 0, 0.05);
        font-size: 1.1rem;
        transition: all 0.2s ease;
        position: relative;
        cursor: pointer;
    }

    .icon-btn:hover,
    .icon-btn:focus {
        background: var(--tinto-medio);
        color: #ffffff;
        border-color: var(--tinto-medio);
        box-shadow: 0 2px 8px rgba(108, 47, 54, 0.25);
        outline: none;
    }

    .icon-btn::after {
        content: attr(title);
        position: absolute;
        bottom: calc(100% + 6px);
        left: 50%;
        transform: translateX(-50%);
        background: var(--gris-oscuro);
        color: #fff;
        padding: 3px 8px;
        border-radius: 4px;
        font-size: 0.7rem;
        white-space: nowrap;
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.2s;
    }

    #tablaAprobaciones_wrapper .dt-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }

    #tablaAprobaciones_wrapper .dt-buttons .dt-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 36px;
        padding: 0 14px;
        border-radius: 8px;
        text-decoration: none !important;
        color: var(--gris-oscuro) !important;
        background: #f2ebe0 !important;
        border: 1px solid rgba(0, 0, 0, 0.05) !important;
        font-size: 0.95rem;
        transition: all 0.2s ease;
        box-shadow: none !important;
    }

    #tablaAprobaciones_wrapper .dt-buttons .dt-button:hover,
    #tablaAprobaciones_wrapper .dt-buttons .dt-button:focus {
        background: var(--tinto-medio) !important;
        color: #ffffff !important;
        border-color: var(--tinto-medio) !important;
        box-shadow: 0 2px 8px rgba(108, 47, 54, 0.25) !important;
        outline: none !important;
    }

    .filtro-estado {
        margin-bottom: 1rem;
    }

    .filtro-estado select {
        padding: 8px 12px;
        border-radius: 8px;
        border: 1px solid var(--borde);
        background: var(--blanco);
        color: var(--gris-oscuro);
        font-size: 0.95rem;
    }
</style>

<div class="w3-container w3-padding-24 aprobaciones-page">
    <div class="aprobaciones-shell">
        <div class="w3-card-4 w3-round-large w3-margin-bottom aprobaciones-hero">
            <div class="w3-container w3-padding-16">
                <h2 class="w3-Xlarge">
                    <i class="w3-margin-right"></i>Aprobación de Fotografías
                </h2>
                <p>
                    Revise y apruebe las fotografías del personal. Solo usted puede ver las solicitudes que generó.
                </p>
            </div>
        </div>

        <div class="w3-container aprobaciones-card">
            <div class="filtro-estado">
                <label for="filtroEstado">Estado: </label>
                <select id="filtroEstado">
                    <option value="pendiente" selected>Pendientes</option>
                    <option value="aprobada">Aprobadas</option>
                    <option value="rechazada">Rechazadas</option>
                    <option value="todas">Todas</option>
                </select>
            </div>

            <table id="tablaAprobaciones" class="display nowrap responsive">
                <thead>
                    <tr>
                        <th></th>
                        <th>Acciones</th>
                        <th>Nombre</th>
                        <th>Primer Apellido</th>
                        <th>Segundo Apellido</th>
                        <th>Fecha Solicitud</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<link href="<?= base_url('assets/datatables/datatables.min.css') ?>" rel="stylesheet">
<script src="<?= base_url('assets/jquery/jquery-4.1.0.min.js') ?>"></script>
<script src="<?= base_url('assets/datatables/datatables.min.js') ?>"></script>
<script src="<?= base_url('assets/datatables/js/jszip.min.js') ?>"></script>
<script src="<?= base_url('assets/datatables/js/pdfmake.min.js') ?>"></script>
<script src="<?= base_url('assets/datatables/js/vfs_fonts.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>

<script type="application/json" id="page-config"><?= json_encode([
    'BASE_URL' => base_url(),
    'aprobacionesConfig' => [
        'csrfTokenName' => csrf_token(),
        'csrfHash' => csrf_hash(),
        'datosUrl' => base_url('admin/aprobaciones/obtener-datos'),
        'verFotoUrl' => base_url('admin/aprobaciones/ver-foto'),
        'aprobarUrl' => base_url('admin/aprobaciones/aprobar'),
        'rechazarUrl' => base_url('admin/aprobaciones/rechazar'),
        'datatablesLangUrl' => base_url('assets/datatables/es-MX.json'),
    ],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/adminAprobaciones.js') ?>"></script>

<?= $this->endSection() ?>