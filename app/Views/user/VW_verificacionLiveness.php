<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<style>
    /* ===== ESTILOS BASE (igual que antes) ===== */
    .liveness-wrapper {
        position: relative;
        width: 100%;
        max-width: 450px;
        margin: 0 auto;
        aspect-ratio: 3 / 4;
        background: #000;
        border-radius: 16px;
        overflow: hidden;
    }

    .liveness-wrapper iframe {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        border: none;
    }

    .btn-iniciar-liveness {
        font-size: 1.2rem;
        padding: 14px 28px;
        border-radius: 50px;
        font-weight: bold;
        background-color: var(--gris-boton) !important;
        color: white;
        border: none;
        transition: background-color 0.3s;
        width: fit-content;
        margin: 1rem auto;
        display: block;
    }

    .btn-iniciar-liveness:active {
        background-color: #004d40;
    }

    .liveness-page {
        padding: 1rem;
    }

    .liveness-title {
        color: #1a237e;
        margin-bottom: 0.5rem;
    }

    .liveness-text {
        margin-bottom: 1rem;
    }

    .liveness-hidden {
        display: none;
    }

    .liveness-status {
        margin-top: 0.8rem;
    }

    /* ===== TEMPORIZADOR ===== */
    .liveness-timer {
        position: absolute;
        top: 12px;
        left: 12px;
        background: rgba(0, 0, 0, 0.65);
        color: #fff;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 1rem;
        font-weight: bold;
        z-index: 10;
        pointer-events: none;
        /* No bloquea los toques al iframe */
        backdrop-filter: blur(4px);
    }

    /* ===== MODO PANTALLA COMPLETA (cuando el body tiene la clase .liveness-activo) ===== */
    body.liveness-activo {
        overflow: hidden;
    }

    body.liveness-activo .checador-header,
    body.liveness-activo .checador-footer {
        display: none !important;
    }

    body.liveness-activo .liveness-page {
        padding: 0 !important;
    }

    body.liveness-activo #liveness-container {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        padding-top: env(safe-area-inset-top);
        padding-bottom: env(safe-area-inset-bottom);
        padding-left: env(safe-area-inset-left);
        padding-right: env(safe-area-inset-right);
        max-width: none;
        aspect-ratio: auto;
        border-radius: 0;
        z-index: 1000;
        background: #000;
    }
</style>

<section class="liveness-page">
    <h2 class="w3-center liveness-title">
        Verificación de Vivacidad
    </h2>
    <p class="w3-center w3-text-grey liveness-text">
        Siga las instrucciones en pantalla para confirmar su identidad.
    </p>

    <!-- Contenedor del iframe (inicialmente vacío) -->
    <div id="liveness-container" class="liveness-wrapper liveness-hidden">
        <!-- Temporizador (oculto hasta que el detector esté listo) -->
        <div id="liveness-timer" class="liveness-timer" style="display: none;">30s</div>

        <iframe id="liveness-iframe"
            allow="camera; microphone"
            allowfullscreen>
        </iframe>
    </div>

    <!-- Botón para iniciar -->
    <button id="btnIniciarLiveness" class="btn-iniciar-liveness">
        Iniciar Verificación de Vivacidad
    </button>

    <!-- Mensaje de estado -->
    <p id="liveness-status" class="w3-center w3-text-grey liveness-status"></p>
</section>

<script type="application/json" id="page-config">
    <?= json_encode([
        'csrfTokenName' => csrf_token(),
        'csrfHash' => csrf_hash(),
        'currentUserId' => session()->get('id_usuario'),
        'BASE_URL' => base_url(),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/verificacionLiveness.js') ?>"></script>

<?= $this->endSection() ?>