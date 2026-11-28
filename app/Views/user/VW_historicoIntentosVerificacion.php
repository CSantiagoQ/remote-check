<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- STYLES -->
<style>
    .historial-page {
        color: var(--gris-oscuro);
    }

    .historial-shell {
        display: grid;
        gap: 1rem;
    }

    .historial-hero,
    .historial-card,
    .historial-filter-card {
        border-radius: 16px;
        overflow: hidden;
    }

    .historial-hero {
        background: linear-gradient(135deg, var(--gris-oscuro), var(--tinto-oscuro));
        color: #fff;
        box-shadow: 0 8px 24px rgba(63, 63, 63, 0.14);
    }

    .historial-card {
        background: var(--blanco);
        border: 1px solid var(--borde);
        box-shadow: 0 10px 28px rgba(47, 52, 58, 0.08);
        padding: 1rem;
    }

    .historial-filter-card {
        background: var(--blanco);
        border: 1px solid var(--borde);
        box-shadow: 0 8px 20px rgba(47, 52, 58, 0.06);
        padding: 1rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .historial-filter-label {
        font-weight: 600;
        color: var(--gris-oscuro);
    }

    .historial-filter-select {
        min-width: 220px;
        border: 1px solid var(--borde);
        border-radius: 8px;
        padding: 8px 10px;
        background: var(--blanco);
        color: var(--gris-oscuro);
    }

    #tablaHistorial_wrapper {
        color: var(--gris-oscuro);
    }

    #tablaHistorial {
        margin: 0 !important;
        width: 100%;
    }

    #tablaHistorial thead th {
        background-color: var(--gris-oscuro);
        color: var(--blanco);
        font-weight: 600;
        padding: 14px 12px;
        text-align: left;
        border-bottom: 2px solid rgba(0, 0, 0, 0.1);
        font-size: 0.9rem;
        letter-spacing: 0.02em;
    }

    #tablaHistorial tbody tr {
        border-bottom: 1px solid var(--borde);
        background-color: var(--blanco);
        color: var(--gris-oscuro);
    }

    #tablaHistorial tbody tr:nth-child(even) {
        background-color: #f9f6f0;
    }

    #tablaHistorial tbody tr:hover {
        background-color: #f2ebe0 !important;
        transition: background-color 0.15s ease;
    }

    #tablaHistorial td {
        padding: 12px 10px;
        vertical-align: middle;
        color: var(--gris-medio);
    }

    #tablaHistorial_wrapper .dt-layout-row {
        gap: 0.75rem;
    }

    #tablaHistorial_wrapper .dt-length,
    #tablaHistorial_wrapper .dt-search {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    #tablaHistorial_wrapper .dt-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }

    #tablaHistorial_wrapper .dt-buttons .dt-button {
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

    #tablaHistorial_wrapper .dt-buttons .dt-button:hover,
    #tablaHistorial_wrapper .dt-buttons .dt-button:focus {
        background: var(--tinto-medio) !important;
        color: #ffffff !important;
        border-color: var(--tinto-medio) !important;
        box-shadow: 0 2px 8px rgba(108, 47, 54, 0.25) !important;
        outline: none !important;
    }

    #tablaHistorial_wrapper .dt-buttons .dt-button i {
        font-size: 1rem;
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

    .icon-btn:hover::after,
    .icon-btn:focus::after {
        opacity: 1;
    }

    .badge-exito {
        display: inline-block;
        background-color: var(--badge-exito);
        color: #fff;
        padding: 3px 10px;
        border-radius: 12px;
        font-weight: 600;
        font-size: 0.8rem;
    }

    .badge-fallo {
        display: inline-block;
        background-color: var(--badge-fallo);
        color: #fff;
        padding: 3px 10px;
        border-radius: 12px;
        font-weight: 600;
        font-size: 0.8rem;
    }

    .historial-hero h2 {
        margin: 0;
        font-weight: 600;
        letter-spacing: 0.5px;
    }

    .historial-hero p {
        margin: 8px 0 0;
        opacity: 0.95;
        font-size: 0.9rem;
    }

    .personal-info {
        margin-top: 1rem;
        text-align: left;
    }

    .personal-info .contenedor-foto {
        margin-bottom: 12px;
    }

    .personal-info .foto-referencia {
        max-width: 205px;
        max-height: 250px;
        border-radius: 8px;
        border: 1px solid var(--borde);
    }

    .personal-info .datos-lista {
        list-style-type: none;
        padding: 0;
        color: var(--blanco);
        /* texto blanco */
        font-size: 1.15rem;
        line-height: 1.6;
        text-align: left;
        margin: 0;
    }

    .personal-info .datos-lista li {
        margin-bottom: 8px;
    }

    .personal-info .datos-lista strong {
        color: var(--blanco);
        /* etiquetas también blancas, como elegiste */
    }

    @media (max-width: 768px) {

        #tablaHistorial thead th,
        #tablaHistorial td {
            padding: 10px 6px;
            font-size: 0.85rem;
        }

        .icon-btn {
            width: 32px;
            height: 32px;
            font-size: 1rem;
        }

        .historial-filter-select {
            min-width: 100%;
        }

        .personal-info .datos-lista {
            font-size: 1rem;
            line-height: 1.7;
        }
    }
</style>

<div class="w3-container w3-padding-24 historial-page">
    <div class="historial-shell">
        <div class="w3-card-4 w3-round-large w3-margin-bottom historial-hero">
            <div class="w3-container w3-padding-16">
                <h2 class="w3-xlarge">
                    <i class="w3-margin-right"></i>Historial de Verificaciones
                </h2>
                <p>
                    <?php if (($modoAcceso ?? 'USER') === 'OPERADOR'): ?>
                        Consulte los intentos de verificación de la persona seleccionada.
                    <?php else: ?>
                        Revise sus intentos de verificación facial, resultados y motivos.
                    <?php endif; ?>
                </p>

                <!-- Foto y datos visibles en el historial propio y en el de la persona seleccionada. -->
                <div class="personal-info">
                    <?php
                    $photoUserId = $userId ?? 0;
                    $fotoPath = FCPATH . 'uploads/fotos/' . $photoUserId . '.png';
                    $fotoUrl = base_url('uploads/fotos/' . $photoUserId . '.png');
                    ?>
                    <div class="contenedor-foto">
                        <?php if ($photoUserId && file_exists($fotoPath)): ?>
                            <img src="<?= esc($fotoUrl) ?>" alt="Foto de referencia" class="foto-referencia">
                        <?php else: ?>
                            <img src="<?= base_url('assets/imagenes/user-icon-holder.webp') ?>" alt="Sin foto de referencia" class="foto-referencia">
                        <?php endif; ?>
                    </div>
                    <ul class="datos-lista datos-lista-claro">
                        <li><strong>Nombre:</strong> <?= esc($userName ?? '—') ?></li>
                        <li><strong>RFC:</strong> <?= esc($userRfc ?? 'N/A') ?></li>
                        <li><strong>CURP:</strong> <?= esc($userCurp ?? 'N/A') ?></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="w3-card w3-round-large historial-filter-card">
            <label for="filtroPeriodo" class="historial-filter-label">
                Filtrar por periodo:
            </label>
            <select id="filtroPeriodo" class="w3-select w3-round historial-filter-select">
                <option value="*" selected>Todos</option>
                <?php foreach ($periodos as $p): ?>
                    <option value="<?= esc($p) ?>"><?= esc($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="w3-container historial-card" aria-live="polite">
            <table id="tablaHistorial" class="display nowrap responsive">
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