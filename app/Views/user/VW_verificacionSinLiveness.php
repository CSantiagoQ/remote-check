<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">

<div class="w3-container">

    <div class="w3-content verificacion-shell">

        <div class="w3-card-4 w3-padding w3-round-large w3-center">

            <div id="estado" class="w3-padding w3-round-large w3-margin-bottom w3-xxlarge">
                <div id="linea1" class="linea-texto">Verificacion</div>
                <div id="linea2" class="linea-texto">Facial de Usuario</div>
            </div>
            <div id="contenedorCamara">
                <div class="camara-wrapper">
                    <video id="video" autoplay playsinline></video>
                    <canvas id="overlay"></canvas>
                    <div class="mascaraOvalo"></div>
                    <div id="uiInicio">
                        <button id="btnAbrirCamara" class="w3-button w3-green w3-round-large w3-xlarge">
                            Encender Cámara
                        </button>
                    </div>
                    <!-- BARRA DE PROGRESO UNIFICADA -->
                    <div id="barraCargaContainer" class="w3-hide barra-contenedor">
                        <div class="w3-light-blue w3-round barra-fondo">
                            <div id="barraCarga" class="w3-indigo barra-relleno"></div>
                            <span id="nombreUsuarioBarra" class="w3-large barra-etiqueta"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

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