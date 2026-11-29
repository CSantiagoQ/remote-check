<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="ui-table-page personal-page">
    <header class="ui-table-heading">
        <div>
            <h1 class="ui-title">Personal</h1>
            <p class="ui-description">Consulta el directorio de personal activo.</p>
        </div>

        <dl class="ui-panel personal-period" aria-label="Periodo de acreditación">
            <div>
                <dt>Periodo activo</dt>
                <dd><?= esc($periodoActivo ?? 'Sin configurar') ?></dd>
            </div>
            <div>
                <dt>Vigencia</dt>
                <dd>
                    <?php if ($periodoActivoRow): ?>
                        <?= esc($periodoActivoRow->fecha_inicio) ?> al <?= esc($periodoActivoRow->fecha_fin) ?>
                    <?php else: ?>
                        Sin fechas registradas
                    <?php endif; ?>
                </dd>
            </div>
        </dl>
    </header>

    <section class="ui-panel ui-table-panel" aria-labelledby="directorio-titulo">
        <h2 class="ui-section-title" id="directorio-titulo">Directorio</h2>

        <details class="personal-filters">
            <summary>Filtros por columna</summary>
            <div class="personal-filter-grid">
                <div class="ui-field">
                    <label for="search_id">ID</label>
                    <input id="search_id" class="ui-input col-search" type="text">
                </div>
                <div class="ui-field">
                    <label for="search_nombre">Nombre</label>
                    <input id="search_nombre" class="ui-input col-search" type="text">
                </div>
                <div class="ui-field">
                    <label for="search_primer_apellido">Primer apellido</label>
                    <input id="search_primer_apellido" class="ui-input col-search" type="text">
                </div>
                <div class="ui-field">
                    <label for="search_segundo_apellido">Segundo apellido</label>
                    <input id="search_segundo_apellido" class="ui-input col-search" type="text">
                </div>
                <div class="ui-field">
                    <label for="search_rfc">RFC</label>
                    <input id="search_rfc" class="ui-input col-search" type="text">
                </div>
                <div class="ui-field">
                    <label for="search_curp">CURP</label>
                    <input id="search_curp" class="ui-input col-search" type="text">
                </div>
                <div class="ui-field">
                    <label for="search_correo">Correo</label>
                    <input id="search_correo" class="ui-input col-search" type="text">
                </div>
            </div>
        </details>

        <table id="tablaPersonal" class="ui-data-table display nowrap responsive">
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
            <tbody></tbody>
        </table>
    </section>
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