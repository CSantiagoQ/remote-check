<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">

<section class="camera-page camera-self-service">
    <header>
        <h1 class="ui-title">Verificación sin prueba de vida</h1>
        <p class="ui-description">Siga las instrucciones en pantalla para confirmar su identidad.</p>
    </header>

    <div id="verificacion-preparacion" class="ui-panel camera-panel">
        <div class="camera-guide">
            <h2 class="ui-section-title">Antes de activar la cámara</h2>
            <ul class="camera-list" role="list">
                <li>Busque un fondo blanco o claro y buena iluminación, sin sombras en el rostro.</li>
                <li>Retire lentes, gorra y cualquier objeto que cubra su rostro. Recoja su cabello.</li>
                <li>Si el navegador le pide acceso a la cámara, seleccione «Permitir».</li>
            </ul>
            <div>
                <button id="btnAbrirCamara" type="button" class="ui-primary-button camera-start">
                    Activar cámara
                </button>
            </div>
            <p id="verificacion-preparacion-estado" class="ui-description" role="status"></p>
        </div>
    </div>

    <div id="verificacion-captura" class="ui-panel camera-panel camara-card" hidden>
        <div id="estado" class="camera-status" role="status" aria-atomic="true" tabindex="-1">
            <div id="linea1" class="linea-texto">Preparando la cámara</div>
            <div id="linea2" class="linea-texto"></div>
        </div>
        <div id="contenedorCamara">
            <div class="camara-wrapper">
                <video id="video" autoplay muted playsinline></video>
                <canvas id="overlay"></canvas>
                <div class="mascaraOvalo"></div>
                <div id="barraCargaContainer" class="w3-hide barra-contenedor">
                    <span id="nombreUsuarioBarra" class="barra-etiqueta"></span>
                    <div class="barra-fondo">
                        <div id="barraCarga" class="w3-indigo barra-relleno"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script type="application/json" id="page-config">
    <?= json_encode([
        'csrfHash' => csrf_hash(),
        'currentUserId' => session()->get('id_usuario'),
        'BASE_URL' => base_url(),
        'MODELS_URL' => base_url('models'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/face-api.min.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script type="module" src="<?= base_url('js/verificacionSinLiveness.js') ?>"></script>

<?= $this->endSection() ?>