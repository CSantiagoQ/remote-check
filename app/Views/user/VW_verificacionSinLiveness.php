<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">

<section class="camera-page camera-self-service">
    <header>
        <h1 class="ui-title">Verificación facial sin prueba de vida</h1>
    </header>

    <div class="ui-panel camera-panel camara-card">
        <div id="estado" class="camera-status">
            <div id="linea1" class="linea-texto">Verificación</div>
            <div id="linea2" class="linea-texto">Facial de Usuario</div>
        </div>
        <div id="contenedorCamara">
            <div class="camara-wrapper">
                <video id="video" autoplay playsinline></video>
                <canvas id="overlay"></canvas>
                <div class="mascaraOvalo"></div>
                <div id="uiInicio">
                    <button id="btnAbrirCamara" class="ui-primary-button camera-start">
                        Encender Cámara
                    </button>
                </div>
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
        'csrfTokenName' => csrf_token(),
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