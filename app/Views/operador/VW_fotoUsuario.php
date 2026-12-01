<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">

<?php
$userId = $userId ?? null;
$rutaFoto = 'uploads/fotos/' . $userId . '.png';
$tieneFoto = $userId && is_file(FCPATH . $rutaFoto);
$fotoSrc = base_url($tieneFoto ? $rutaFoto : 'assets/imagenes/user-icon-holder.webp');
$nombreCompleto = trim((string) ($user->benenombre ?? $userName ?? ''));
if ($nombreCompleto === '') {
    $nombreCompleto = $userId ? 'ID ' . $userId : 'Persona sin identificar';
}
$rfc = $user->benerfc ?? 'N/A';
$curp = $user->benecurp ?? 'N/A';
$estadoFoto = $tieneFoto ? 'Fotografía actual' : 'Sin fotografía registrada';
$accionFoto = $tieneFoto ? 'Reemplazar foto' : 'Registrar foto';
?>

<section class="camera-page camera-operator camera-local">

    <section class="proceso-encabezado ui-panel" aria-labelledby="titulo-proceso">
        <div class="proceso-icono" aria-hidden="true"><i class="fa-solid fa-user-plus"></i></div>
        <div class="proceso-resumen">
            <span class="proceso-etiqueta">Registro o cambio de foto</span>
            <h1 id="titulo-proceso" class="ui-title">Registro facial</h1>
        </div>
    </section>

    <div class="camera-grid">

        <!-- Columna izquierda: Cámara y controles -->
        <div>
            <div class="ui-panel camera-panel camara-card">
                <div class="camera-local-identity">
                    <img class="camera-local-identity__photo" src="<?= esc($fotoSrc) ?>" alt="" width="48" height="64">
                    <div class="camera-local-identity__copy">
                        <p class="camera-local-identity__name"><?= esc($nombreCompleto) ?></p>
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
                <div id="estado" class="camera-status" role="status" aria-atomic="true">
                    <div id="linea1" class="linea-texto">Nueva fotografía</div>
                    <div id="linea2" class="linea-texto">Lista para capturar</div>
                </div>
                <div id="contenedorCamara">
                    <div class="camara-wrapper">
                        <video id="video" autoplay muted playsinline></video>
                        <canvas id="overlay"></canvas>
                        <div class="mascaraOvalo"></div>
                        <div id="uiInicio">
                            <button id="btnAbrirCamara" class="ui-primary-button camera-start">
                                <i class="fa-solid fa-camera" aria-hidden="true"></i>
                                <?= esc($accionFoto) ?>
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

        <div class="camera-local-profile-desktop">
            <div class="ui-panel camera-panel camera-profile">
                <h2 class="ui-section-title card-titulo"><i class="fa-solid fa-address-card" aria-hidden="true"></i> Ⅰ. Datos del trabajador</h2>
                <div class="foto-contexto"><?= esc($estadoFoto) ?></div>
                <div class="contenedor-foto">
                    <img src="<?= esc($fotoSrc) ?>" alt="<?= esc($estadoFoto) ?>" class="foto-referencia">
                </div>
                <p class="foto-ayuda">La fotografía confirmada se guardará como nueva referencia facial.</p>
                <ul class="camera-list">
                    <li><strong>Nombre:</strong> <?= esc($nombreCompleto) ?></li>
                    <li><strong>RFC:</strong> <?= esc($rfc) ?></li>
                    <li><strong>CURP:</strong> <?= esc($curp) ?></li>
                </ul>
            </div>
        </div>

        <!-- Columna derecha: Instrucciones de Uso -->
        <div>
            <div class="ui-panel camera-panel camera-guide">
                <h2 class="ui-section-title card-titulo"><i class="fa-solid fa-camera-retro" aria-hidden="true"></i> Ⅱ. Requisitos de la fotografía</h2>
                <p class="ui-description">Capture y guarde una nueva fotografía de referencia.</p>
                <ol class="proceso-etapas" aria-label="Etapas del registro facial">
                    <li><span>1</span> Preparación</li>
                    <li><span>2</span> Captura</li>
                    <li><span>3</span> Confirmación</li>
                    <li><span>4</span> Guardado</li>
                </ol>
                <ul class="camera-list">
                    <li><span class="paso-numero">1.</span> <strong>Prepare al trabajador:</strong> Detrás de ella debe haber una <strong>superficie de color blanco,</strong> ya sea, un panel, biombo, mampara, telón, lona, cortina, sábana, o pared. De no ser posible colocar alguno de estos objetos de color blanco, es <strong>requisito mínimanente un fondo de color claro.</strong><br>Asegúrese de que se quite lentes de sol, lentes de graduación, gorra, cubrebocas y cualquier objeto que cubra su rostro. El cabello debe estar recogido, con todo el rostro visible, de frente a barbilla.</li>
                    <li><span class="paso-numero">2.</span> <strong>Iluminación:</strong> Recuerde <strong>encender el aro de luz</strong> para una iluminación uniforme, sin sombras en la cara. Evite que la luz directa de una ventana quede detrás de la persona.</li>
                    <li><span class="paso-numero">3.</span> <strong>Active la cámara:</strong> Seleccione <strong><?= esc($accionFoto) ?></strong> y permita el acceso si el navegador lo solicita.</li>
                    <li><span class="paso-numero">4.</span> <strong>Centrado del rostro:</strong> Pídale que mire directamente a la cámara y <strong>centre su cara dentro del óvalo hasta que este se ilumine de color verde.</strong> Debe ser la única persona en pantalla, no deben verse otros rostros.</li>
                    <li><span class="paso-numero">5.</span> <strong>Capture la referencia:</strong> En la parte superior aparecerán mensajes grandes. <strong>Pídale que se mueva despacio y con calma</strong>, manteniendo los ojos abiertos. El sistema tomará la fotografía automáticamente al completar las instrucciones.</li>
                    <li><span class="paso-numero">6.</span> <strong>Confirme antes de guardar:</strong> Revise la fotografía capturada. Si es correcta, confírmela para guardarla como referencia facial; en caso contrario, seleccione la opción para tomarla nuevamente.</li>
                </ul>
            </div>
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
<script type="module" src="<?= base_url('js/fotoUsuario.js') ?>"></script>

<?= $this->endSection() ?>