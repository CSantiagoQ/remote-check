<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Captura de foto | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/checador-ui.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <!-- CSS reutilizados -->
    <link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">
</head>

<body class="checador-remote">
    <main class="remote-shell camera-page">
        <div class="ui-brand">
            <?= $this->include('plantilla/VW_brand_mark') ?>
            Checador remoto
        </div>
        <header>
            <h1 class="ui-title">Captura de foto</h1>
            <p class="ui-description">Registro remoto</p>
        </header>

        <div class="ui-panel camera-panel camara-card">
            <div id="estado" class="camera-status">
                <div id="linea1" class="linea-texto">Registro de Fotografía</div>
                <div id="linea2" class="linea-texto">Remoto</div>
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
    </main>

    <script type="application/json" id="page-config"><?= json_encode([
        'BASE_URL' => base_url(),
        'TOKEN' => $token,
        'CSRF_HEADER' => csrf_header(),
        'CSRF_HASH' => csrf_hash(),
        'NOMBRE_PERSONA' => $nombre,
        'MAX_INTENTOS' => $maxIntentos,
        'INTENTO_ACTUAL' => $intentoActual,
        'MODELS_URL' => base_url('models'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
    <script src="<?= base_url('js/pageConfig.js') ?>"></script>
    <script src="<?= base_url('js/face-api.min.js') ?>"></script>
    <script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
    <script type="module" src="<?= base_url('js/registroRemoto.js') ?>"></script>
</body>

</html>