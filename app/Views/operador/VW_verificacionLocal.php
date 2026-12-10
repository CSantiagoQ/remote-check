<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">

<?php
$userId = $userId ?? null;
$tieneFoto = $userId && \App\Libraries\RutasArchivos::archivoLegible(\App\Libraries\RutasArchivos::rutaFotoPerfil((int) $userId)) !== null;
$fotoSrc = base_url($tieneFoto ? 'usuario/foto/' . $userId : 'assets/imagenes/user-icon-holder.webp');
$nombreCompleto = trim((string) ($user->full_name ?? $userName ?? ''));
if ($nombreCompleto === '') {
    $nombreCompleto = $userId ? 'ID ' . $userId : 'Persona sin identificar';
}
$rfc = $user->rfc ?? 'N/A';
$curp = $user->curp ?? 'N/A';
$estadoFoto = $tieneFoto ? 'Fotografía de referencia' : 'Sin foto de referencia';
?>

<section class="camera-page camera-operator camera-local camera-verification">

    <header class="proceso-encabezado">
        <div class="proceso-icono" aria-hidden="true"><i class="fa-solid fa-user-check"></i></div>
        <h1 class="ui-title">Verificación Presencial</h1>
    </header>

    <div class="camera-grid">

        <!-- Columna izquierda: Cámara y controles -->
        <div>
            <div class="ui-panel camera-panel camara-card">
                <div class="camera-local-identity">
                    <img class="camera-local-identity__photo" src="<?= esc($fotoSrc) ?>" alt="" width="48" height="64">
                    <div class="camera-local-identity__copy">
                        <h2 class="camera-verification__identity-title">Datos del trabajador</h2>
                        <p class="camera-verification__identity-name"><?= esc($nombreCompleto) ?></p>
                        <p class="camera-local-identity__state"><?= esc($estadoFoto) ?></p>
                        <details class="camera-local-identity__details">
                            <summary>Ver datos</summary>
                            <dl>
                                <dt>RFC</dt>
                                <dd><?= esc($rfc) ?></dd>
                                <dt>CURP</dt>
                                <dd><?= esc($curp) ?></dd>
                            </dl>
                        </details>
                    </div>
                </div>
                <div id="estado" class="camera-status">
                    <div role="status" aria-atomic="true">
                        <div id="linea1" class="linea-texto">Validación de identidad</div>
                        <div id="linea2" class="linea-texto">Lista para comparar</div>
                    </div>
                    <div id="intentosVerificacion" role="status"></div>
                    <a id="volverVerificacion" href="<?= base_url('listado-personal') ?>" hidden>Volver al listado</a>
                </div>
                <div id="contenedorCamara">
                    <div class="camara-wrapper">
                        <video id="video" autoplay muted playsinline></video>
                        <canvas id="overlay"></canvas>
                        <div class="mascaraOvalo"></div>
                        <div id="uiInicio">
                            <button id="btnAbrirCamara" class="ui-primary-button camera-start">
                                Iniciar verificación
                            </button>
                        </div>
                        <!-- BARRA DE PROGRESO UNIFICADA -->
                        <div id="barraCargaContainer" class="w3-hide barra-contenedor">
                            <span id="nombreUsuarioBarra" class="barra-etiqueta"></span>
                            <div class="barra-fondo">
                                <div id="barraCarga" class="w3-indigo barra-relleno"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="camera-verification__support">
            <section class="ui-panel camera-panel camera-profile camera-local-profile-desktop" aria-labelledby="identidad-verificacion">
                <div>
                    <h2 id="identidad-verificacion" class="camera-verification__identity-title">Datos del trabajador</h2>
                    <p class="camera-verification__identity-name"><?= esc($nombreCompleto) ?></p>
                </div>
                <div class="foto-contexto"><?= esc($estadoFoto) ?></div>
                <div class="contenedor-foto">
                    <img src="<?= esc($fotoSrc) ?>" alt="" class="foto-referencia">
                </div>
                <?php if ($tieneFoto): ?>
                    <p class="foto-ayuda">La captura se comparará con esta fotografía.</p>
                <?php endif; ?>
                <ul class="camera-list">
                    <li><strong>RFC:</strong> <?= esc($rfc) ?></li>
                    <li><strong>CURP:</strong> <?= esc($curp) ?></li>
                </ul>
            </section>

            <section class="camera-panel camera-verification__preparation" aria-labelledby="preparacion-verificacion">
                <h2 id="preparacion-verificacion" class="ui-section-title">Antes de iniciar</h2>
                <ul class="camera-verification__checklist">
                    <li>Fondo claro </li>
                    <li>Luz de frente </li>
                    <li>Rostro despejado </li>
                </ul>
                <details class="camera-verification__instructions">
                    <summary>Ver instrucciones</summary>
                    <ol>
                        <li><strong>Prepare el espacio.</strong> Use un fondo blanco o, si no es posible, uno claro. Encienda el aro de luz para iluminar el rostro sin sombras. Evite que quede una ventana iluminada detrás de la persona.</li>
                        <li><strong>Despeje el rostro.</strong> Pida a la persona que se quite lentes, gorra, cubrebocas y cualquier objeto que cubra su cara, y que recoja el cabello para dejar el rostro visible de la frente a la barbilla.</li>
                        <li><strong>Active la cámara.</strong> Seleccione <strong>Iniciar verificación</strong> y permita el acceso si el navegador lo solicita.</li>
                        <li><strong>Centre el rostro.</strong> Pídale que mire a la cámara con los ojos abiertos y centre su cara dentro del óvalo hasta que se ilumine en verde. Debe ser la única persona en pantalla.</li>
                        <li><strong>Siga las indicaciones.</strong> Lea los mensajes junto a la cámara y pídale que se mueva despacio. La captura se comparará automáticamente con la fotografía de referencia.</li>
                        <li><strong>Revise el resultado.</strong> Si no se confirma la identidad, puede volver al listado o reintentar si quedan intentos.</li>
                    </ol>
                </details>
            </section>
        </div>

    </div>

</section>

<script type="application/json" id="page-config">
    <?= json_encode([
        'csrfHash' => csrf_hash(),
        'currentUserId' => $userId ?? '',
        'BASE_URL' => base_url(),
        'MODELS_URL' => base_url('models'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/face-api.min.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script type="module" src="<?= base_url('js/verificacionLocal.js') ?>"></script>

<?= $this->endSection() ?>