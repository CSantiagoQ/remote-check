<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Captura de foto | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <!-- CSS reutilizados -->
    <link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">
    <style>
        body {
            margin: 0;
            background: #f7f7f5;
        }
    </style>
</head>

<body>
    <div class="w3-container w3-padding">
        <div class="w3-content verificacion-shell">
            <div class="w3-card-4 w3-padding w3-round-large w3-center">
                <div id="estado" class="w3-padding w3-round-large w3-margin-bottom w3-xxlarge">
                    <div id="linea1" class="linea-texto">Registro de Fotografía</div>
                    <div id="linea2" class="linea-texto">Remoto</div>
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

    <script type="application/json" id="page-config"><?= json_encode([
        'BASE_URL' => base_url(),
        'TOKEN' => $token,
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