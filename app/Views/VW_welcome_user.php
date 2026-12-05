<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<section class="welcome-page worker-welcome">
    <?php if (session()->get('logged_in') && session()->get('rol') === 'USER'): ?>
        <div class="worker-welcome__hero">
            <header class="worker-welcome__intro">
                <h1 class="worker-welcome__title">Verifique su identidad</h1>
                <p class="worker-welcome__greeting">Bienvenido, <span class="welcome-name"><?= esc(session()->get('nombre')) ?></span></p>
                <p class="worker-welcome__description">Use la cámara de su teléfono o computadora. Antes de empezar, puede practicar cómo colocar su rostro.</p>
                <div data-employee-verification
                    data-status-url="<?= esc(base_url('rekognition/estado-verificacion/' . (int) session()->get('id_usuario')), 'attr') ?>"
                    data-history-url="<?= esc(base_url('mis-verificaciones'), 'attr') ?>"
                    data-login-url="<?= esc(base_url('login'), 'attr') ?>">
                    <p class="worker-welcome__status" role="status" tabindex="-1" data-verification-status>Su estado se comprueba al iniciar la verificación.</p>
                    <div data-verification-link>
                        <a href="<?= base_url('verificacion-liveness') ?>" class="welcome-action worker-welcome__start">Iniciar verificación facial</a>
                        <div data-verification-duration>
                            <p class="worker-welcome__facts">Menos de 1 minuto</p>
                        </div>
                    </div>
                    <div data-verification-retry hidden>
                        <button type="button" class="welcome-action worker-welcome__start">Volver a consultar</button>
                    </div>
                </div>
            </header>

            <?= $this->include('plantilla/VW_framing_demo') ?>
        </div>

        <section class="worker-welcome__guide" aria-labelledby="worker-welcome-guide-title">
            <h2 id="worker-welcome-guide-title">Qué esperar</h2>
            <ol>
                <li>
                    <h3>Prepárese</h3>
                    <ul>
                        <li>Busque buena luz, de preferencia blanca. Evite tener una ventana detrás.</li>
                        <li>Retire lentes, gorras y cubrebocas. Recoja su cabello si le cubre los ojos o las cejas.</li>
                        <li>Busque una pared clara de fondo y mantenga el celular firme.</li>
                    </ul>
                </li>
                <li>
                    <h3>Active la cámara</h3>
                    <ul>
                        <li>Al iniciar la verificación, su navegador le pedirá acceso a la cámara. Seleccione «Permitir» para continuar.</li>
                        <li>Centre su rostro dentro del óvalo. Debe ser la única persona visible en la imagen.</li>
                    </ul>
                </li>
                <li>
                    <h3>Siga las indicaciones</h3>
                    <ul>
                        <li>Mire a la cámara con los ojos abiertos. Si se le pide acercarse, alejarse o quedarse quieto, hágalo con calma.</li>
                        <li>La verificación comienza automáticamente cuando se cumplen las indicaciones. Espere la confirmación.</li>
                        <li>Si no se completa, verá el motivo y podrá volver a intentarlo si aún tiene intentos disponibles.</li>
                    </ul>
                </li>
            </ol>
        </section>

        <details class="worker-welcome__help">
            <summary>Privacidad y ayuda</summary>
            <p>Los datos personales se tratan conforme a la Ley Federal de Protección de Datos Personales en Posesión de los Particulares y la Ley de Protección de Datos Personales en Posesión de Sujetos Obligados del Estado de Sinaloa.</p>
            <p>Si tiene dudas, pida ayuda al operador de servicio más cercano.</p>
        </details>
        <script src="<?= base_url('js/workerWelcome.js') ?>" defer></script>
        <script src="<?= base_url('js/employeeVerificationStatus.js') ?>" defer></script>
    <?php else: ?>
        <div class="welcome-actions">
            <a href="<?= base_url('login') ?>" class="ui-primary-button welcome-action">Iniciar sesión</a>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>
