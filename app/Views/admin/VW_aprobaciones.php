<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="ui-table-page aprobaciones-page">
    <header class="ui-table-heading">
        <div>
            <h1 class="ui-title">Aprobación de Fotografías</h1>
            <p class="ui-description">Revise y apruebe las fotografías del personal. Solo usted puede ver las solicitudes que generó.</p>
        </div>
    </header>

    <section class="ui-panel ui-table-panel" aria-labelledby="solicitudes-titulo">
        <h2 class="ui-section-title" id="solicitudes-titulo">Solicitudes</h2>

        <div class="ui-field ui-table-filter">
            <label for="filtroEstado">Estado</label>
            <select id="filtroEstado" class="ui-input">
                <option value="pendiente" selected>Pendientes</option>
                <option value="aprobada">Aprobadas</option>
                <option value="rechazada">Rechazadas</option>
                <option value="todas">Todas</option>
            </select>
        </div>

        <table id="tablaAprobaciones" class="ui-data-table display nowrap responsive">
            <thead>
                <tr>
                    <th></th>
                    <th scope="col">Acciones</th>
                    <th scope="col">Nombre</th>
                    <th scope="col">Primer Apellido</th>
                    <th scope="col">Segundo Apellido</th>
                    <th scope="col">Fecha Solicitud</th>
                    <th scope="col">Estado</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </section>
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