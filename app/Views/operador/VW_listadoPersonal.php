<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- STYLES -->
<style>
    .personal-page {
        color: var(--gris-oscuro);
    }

    .personal-shell {
        display: grid;
        gap: 1rem;
    }

    .personal-hero,
    .personal-card {
        border-radius: 16px;
        overflow: hidden;
    }

    .personal-hero {
        background: linear-gradient(135deg, var(--gris-oscuro), var(--tinto-oscuro));
        color: #fff;
        box-shadow: 0 8px 24px rgba(63, 63, 63, 0.14);
    }

    .personal-card {
        background: var(--blanco);
        border: 1px solid var(--borde);
        box-shadow: 0 10px 28px rgba(47, 52, 58, 0.08);
        padding: 1rem;
    }

    #tablaPersonal_wrapper {
        color: var(--gris-oscuro);
    }

    #tablaPersonal {
        margin: 0 !important;
        width: 100%;
    }

    #tablaPersonal_wrapper .dt-layout-row {
        gap: 0.75rem;
    }

    #tablaPersonal_wrapper .dt-length,
    #tablaPersonal_wrapper .dt-search {
        display: flex;
        align-items: center;
        gap: 0.5rem;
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
    }

    .icon-btn:hover,
    .icon-btn:focus {
        background: var(--tinto-medio);
        color: #ffffff;
        border-color: var(--tinto-medio);
        box-shadow: 0 2px 8px rgba(108, 47, 54, 0.25);
        outline: none;
    }

    .icon-btn:focus {
        box-shadow: 0 0 0 3px rgba(108, 47, 54, 0.32);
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

    .col-search {
        width: 100%;
        box-sizing: border-box;
        padding: 8px 10px;
        border: 1px solid var(--borde);
        border-radius: 6px;
        background: var(--blanco);
        color: var(--gris-oscuro);
        font-size: 0.9rem;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .col-search:focus {
        outline: none;
        border-color: var(--tinto-medio);
        box-shadow: 0 0 0 3px rgba(108, 47, 54, 0.2);
    }

    #tablaPersonal_wrapper .dt-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }

    #tablaPersonal_wrapper .dt-buttons .dt-button {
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

    #tablaPersonal_wrapper .dt-buttons .dt-button:hover,
    #tablaPersonal_wrapper .dt-buttons .dt-button:focus {
        background: var(--tinto-medio) !important;
        color: #ffffff !important;
        border-color: var(--tinto-medio) !important;
        box-shadow: 0 2px 8px rgba(108, 47, 54, 0.25) !important;
        outline: none !important;
    }

    #tablaPersonal_wrapper .dt-buttons .dt-button i {
        font-size: 1rem;
    }

    .personal-hero h2 {
        margin: 0;
        font-weight: 600;
        letter-spacing: 0.5px;
    }

    .personal-hero p {
        margin: 8px 0 0;
        opacity: 0.95;
        font-size: 0.9rem;
    }

    .metric-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 1rem;
        margin-top: 1rem;
    }

    .metric-box {
        background: #f8f5ef;
        border: 1px solid var(--borde);
        border-radius: 12px;
        padding: 1rem;
        color: var(--gris-oscuro);
    }

    .metric-label {
        color: var(--gris-medio);
        font-size: 0.9rem;
    }

    .metric-value {
        margin-top: 0.25rem;
        font-size: 1.4rem;
        font-weight: 700;
    }

    .metric-value.metric-range {
        font-size: 1rem;
    }
</style>

<div class="w3-container w3-padding-24 personal-page">
    <div class="personal-shell">
        <div class="w3-card-4 w3-round-large w3-margin-bottom personal-hero">
            <div class="w3-container w3-padding-16">
                <h2 class="w3-Xlarge">
                    <i class="w3-margin-right"></i>Listado de personal
                </h2>
                <p>
                    Usuarios activos de tipo <strong>USER</strong>. Filtre por columna o use los campos inferiores.
                </p>

                <div class="metric-grid" aria-label="Información del periodo de acreditación actual">
                    <div class="metric-box">
                        <div class="metric-label">Periodo activo</div>
                        <div class="metric-value"><?= esc($periodoActivo ?? 'Sin configurar') ?></div>
                    </div>
                    <div class="metric-box">
                        <div class="metric-label">Rango actual</div>
                        <div class="metric-value metric-range">
                            <?php if ($periodoActivoRow): ?>
                                <?= esc($periodoActivoRow->fecha_inicio) ?><br>
                                <?= esc($periodoActivoRow->fecha_fin) ?>
                            <?php else: ?>
                                No encontrado
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="w3-container personal-card">
            <table id="tablaPersonal" class="display nowrap responsive">
                <thead>
                    <tr>
                        <th></th>
                        <th scope="col">Acciones</th>
                        <th scope="col">ID</th>
                        <th scope="col">Nombre</th>
                        <th scope="col">Primer Apellido</th>
                        <th scope="col">Segundo Apellido</th>
                        <th scope="col">RFC</th>
                        <th scope="col">CURP</th>
                        <th scope="col">Correo</th>
                    </tr>
                </thead>
                <tfoot>
                    <tr>
                        <th></th>
                        <th><!-- acciones: sin filtro --></th>
                        <th><input id="search_id" class="col-search" type="text" placeholder="Buscar ID" aria-label="Buscar ID"></th>
                        <th><input id="search_nombre" class="col-search" type="text" placeholder="Buscar Nombre" aria-label="Buscar Nombre"></th>
                        <th><input id="search_primer_apellido" class="col-search" type="text" placeholder="Buscar 1er Apellido" aria-label="Buscar Primer Apellido"></th>
                        <th><input id="search_segundo_apellido" class="col-search" type="text" placeholder="Buscar 2o Apellido" aria-label="Buscar Segundo Apellido"></th>
                        <th><input id="search_rfc" class="col-search" type="text" placeholder="Buscar RFC" aria-label="Buscar RFC"></th>
                        <th><input id="search_curp" class="col-search" type="text" placeholder="Buscar CURP" aria-label="Buscar CURP"></th>
                        <th><input id="search_correo" class="col-search" type="text" placeholder="Buscar Correo" aria-label="Buscar Correo"></th>
                    </tr>
                </tfoot>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<link href="<?php echo base_url('assets/datatables/datatables.min.css'); ?>" rel="stylesheet" type="text/css" />

<script src="<?= base_url('assets/jquery/jquery-4.1.0.min.js') ?>"></script>
<script language="JavaScript" type="text/javascript" src="<?php echo base_url('assets/datatables/datatables.min.js'); ?>"></script>
<script language="JavaScript" type="text/javascript" src="<?php echo base_url('assets/datatables/js/jszip.min.js'); ?>"></script>
<script language="JavaScript" type="text/javascript" src="<?php echo base_url('assets/datatables/js/pdfmake.min.js'); ?>"></script>
<script language="JavaScript" type="text/javascript" src="<?php echo base_url('assets/datatables/js/vfs_fonts.js'); ?>"></script>

<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>

<script type="application/json" id="page-config"><?= json_encode([
    'BASE_URL' => base_url(),
    'listadoPersonalConfig' => [
        'csrfHash' => csrf_hash(),
        'datosUrl' => base_url('listado-personal/obtener-datos'),
        'generarEnlaceUrl' => base_url('admin/generar-enlace'),
        'datatablesLangUrl' => base_url('assets/datatables/es-MX.json'),
    ],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/listadoPersonal.js') ?>"></script>

<?= $this->endSection() ?>