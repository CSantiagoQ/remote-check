<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="ui-table-page historial-page">
    <header>
        <h1 class="ui-title">Historial de Verificaciones</h1>
        <p class="ui-description">
            <?php if (($modoAcceso ?? 'USER') === 'OPERADOR'): ?>
                Consulte los intentos de verificación de la persona seleccionada.
            <?php else: ?>
                Revise sus intentos de verificación facial, resultados y motivos.
            <?php endif; ?>
        </p>
    </header>

    <section class="ui-panel ui-table-panel historial-profile" aria-labelledby="historial-perfil-titulo">
        <?php
        $photoUserId = $userId ?? 0;
        $tieneFoto = $photoUserId && \App\Libraries\RutasArchivos::archivoLegible(\App\Libraries\RutasArchivos::rutaFotoPerfil((int) $photoUserId)) !== null;
        $fotoUrl = base_url('usuario/foto/' . $photoUserId);
        ?>
        <?php if ($tieneFoto): ?>
            <img src="<?= esc($fotoUrl) ?>" alt="Foto de referencia" class="historial-profile-photo">
        <?php else: ?>
            <img src="<?= base_url('assets/imagenes/user-icon-holder.webp') ?>" alt="Sin foto de referencia" class="historial-profile-photo">
        <?php endif; ?>
        <div class="historial-profile-details">
            <h2 class="ui-section-title" id="historial-perfil-titulo">Datos de la persona</h2>
            <dl>
                <div>
                    <dt>Nombre</dt>
                    <dd><?= esc($userName ?? '—') ?></dd>
                </div>
                <div>
                    <dt>RFC</dt>
                    <dd><?= esc($userRfc ?? 'N/A') ?></dd>
                </div>
                <div>
                    <dt>CURP</dt>
                    <dd><?= esc($userCurp ?? 'N/A') ?></dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="ui-panel ui-table-panel" aria-labelledby="historial-intentos-titulo">
        <h2 class="ui-section-title" id="historial-intentos-titulo">Intentos de verificación</h2>
        <div class="ui-field ui-table-filter">
            <label for="filtroPeriodo">Filtrar por periodo:</label>
            <select id="filtroPeriodo" class="ui-input">
                <option value="*" selected>Todos</option>
                <?php foreach ($periodos as $p): ?>
                    <option value="<?= esc($p) ?>"><?= esc($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div aria-live="polite">
            <table id="tablaHistorial" class="ui-data-table display nowrap responsive">
                <thead>
                    <tr>
                        <th></th>
                        <th scope="col">Acciones</th>
                        <th scope="col">Periodo</th>
                        <th scope="col">Resultado</th>
                        <th scope="col">Fecha y hora</th>
                        <th scope="col">Contador fallos</th>
                        <th scope="col">Motivo</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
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
    'historicoIntentosConfig' => [
        'usuarioId' => (int) ($userId ?? 0),
        'datosUrl' => (($modoAcceso ?? 'USER') === 'USER')
            ? base_url('mis-verificaciones/obtener-datos')
            : base_url('mis-verificaciones/' . (int) ($userId ?? 0) . '/obtener-datos'),
        'datatablesLangUrl' => base_url('assets/datatables/es-MX.json'),
    ],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/historicoIntentosVerificacion.js') ?>"></script>

<?= $this->endSection() ?>