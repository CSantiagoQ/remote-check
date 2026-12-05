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

    .liveness-hidden {
        display: none;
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

<section class="camera-page camera-self-service liveness-page">
    <header>
        <h1 class="ui-title">Verificación con prueba de vida</h1>
        <p class="ui-description">Siga las instrucciones en pantalla para confirmar su identidad.</p>
    </header>

    <div class="ui-panel camera-panel">
        <!-- Contenedor del iframe (inicialmente vacío) -->
        <div id="liveness-container" class="liveness-wrapper liveness-hidden">
            <div id="liveness-timer" class="liveness-timer" style="display: none;">30s</div>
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
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/verificacionLiveness.js') ?>"></script>

<?= $this->endSection() ?>