<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<link rel="stylesheet" href="<?= base_url('css/verificacion-liveness.css') ?>">

<section class="camera-page camera-self-service liveness-page">
    <header>
        <h1 class="ui-title">Verificación con prueba de vida</h1>
        <p class="ui-description">Siga las instrucciones en pantalla para confirmar su identidad.</p>
    </header>

    <div class="ui-panel camera-panel">
        <!-- Contenedor del iframe (inicialmente vacío) -->
        <div id="liveness-container" class="liveness-wrapper" hidden>
            <div id="liveness-timer" class="liveness-timer" hidden>30s</div>
            <iframe id="liveness-iframe"
                title="Verificación con prueba de vida"
                allow="camera; microphone"
                allowfullscreen>
            </iframe>
        </div>

        <div id="liveness-preparacion">
            <div class="camera-guide">
                <h2 class="ui-section-title">Antes de activar la cámara</h2>
                <ul class="camera-list" role="list">
                    <li>Busque un lugar con buena iluminación, sin una ventana detrás.</li>
                    <li>Retire lentes, gorra y cualquier objeto que cubra su rostro.</li>
                    <li>Si el navegador le pide acceso a la cámara, seleccione «Permitir».</li>
                </ul>
                <div>
                    <button id="btnIniciarLiveness" type="button" class="ui-primary-button camera-start">
                        Activar cámara
                    </button>
                </div>
            </div>
        </div>

        <p id="liveness-status" class="ui-description" role="status" tabindex="-1"></p>
    </div>
</section>

<script type="application/json" id="page-config">
    <?= json_encode([
        'csrfHash' => csrf_hash(),
        'currentUserId' => session()->get('id_usuario'),
        'BASE_URL' => base_url(),
        'mensajeServicioFacialNoDisponible' => \App\Libraries\RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<?= $this->include('plantilla/VW_sweetalert') ?>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/verificacionLiveness.js') ?>"></script>

<?= $this->endSection() ?>