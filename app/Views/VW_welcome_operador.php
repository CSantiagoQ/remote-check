<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<section class="welcome-page worker-welcome">
    <?php if (session()->get('logged_in') && in_array(session()->get('rol'), ['OPERADOR', 'ADMIN'])): ?>
        <?php $intentosLocales = $maxIntentosLocales === 1 ? 'intento' : 'intentos'; ?>
        <?php if (session()->get('rol') === 'ADMIN' && $otrasSesiones > 0): ?>
            <p class="ui-panel ui-session-notice" role="status">
                <?= $otrasSesiones === 1
                    ? 'Hay 1 sesión activa además de esta.'
                    : 'Hay ' . esc($otrasSesiones) . ' sesiones activas además de esta.' ?>
                Si no las reconoce, puede cerrar todas las sesiones desde <a href="<?= base_url('mi-cuenta') ?>">Mi cuenta</a>.
            </p>
        <?php endif; ?>
        <div class="worker-welcome__hero">
            <header class="worker-welcome__intro">
                <h1 class="worker-welcome__title">Registro y verificación</h1>
                <p class="worker-welcome__greeting">Bienvenido, <span class="welcome-name"><?= esc(session()->get('nombre')) ?></span></p>
                <p class="worker-welcome__description">Prepare la cámara para registrar o cambiar la foto del personal, o para realizar una verificación facial.</p>
                <a href="<?= base_url('listado-personal') ?>" class="welcome-action worker-welcome__start">Gestionar personal</a>
                <ul class="worker-welcome__facts" role="list">
                    <li>Menos de 1 minuto por persona</li>
                    <?php if ($maxIntentosLocales !== null): ?>
                        <li>Hasta <?= esc($maxIntentosLocales) ?> <?= esc($intentosLocales) ?> de verificación</li>
                    <?php endif; ?>
                </ul>
            </header>

            <?= $this->include('plantilla/VW_framing_demo') ?>
        </div>

        <section class="worker-welcome__guide" aria-labelledby="operator-welcome-guide-title">
            <h2 id="operator-welcome-guide-title">Instrucciones paso a paso</h2>
            <ol>
                <li>
                    <h3>Preparación</h3>
                    <ul>
                        <li>Pida al trabajador que se siente con un fondo blanco detrás, como una pared o una mampara. Si no hay un fondo blanco, use uno claro.</li>
                        <li>Pídale que se retire lentes, gorras, cubrebocas y cualquier otro objeto que cubra su cara. El rostro debe verse de la frente a la barbilla.</li>
                        <li>Si el cabello le cubre los ojos o las cejas, pídale que se lo recoja.</li>
                    </ul>
                </li>
                <li>
                    <h3>Active la cámara</h3>
                    <ul>
                        <li>En la pantalla de captura, haga clic en el botón verde «INICIAR». Cuando el navegador solicite acceso a la cámara, seleccione «Permitir» o «Sí» para continuar.</li>
                        <li>Centre el rostro del trabajador dentro del óvalo hasta que se ilumine en verde. No debe verse ningún otro rostro en la imagen.</li>
                    </ul>
                </li>
                <li>
                    <h3>Guíe al trabajador</h3>
                    <ul>
                        <li>Si necesita ajustar la cámara, muévala despacio para mantener el rostro dentro del óvalo.</li>
                        <li>Pídale que mire a la cámara con los ojos abiertos y siga con calma las indicaciones en pantalla, como acercarse, alejarse o quedarse quieta.</li>
                        <li>La verificación o el registro comienza automáticamente al cumplirse las indicaciones. Si está registrando una foto, confirme que se tomó correctamente o vuelva a intentarlo.</li>
                    </ul>
                </li>
            </ol>
        </section>

        <details class="worker-welcome__help">
            <summary><?= $maxIntentosLocales !== null ? 'Ayuda y límites de intentos' : 'Ayuda' ?></summary>
            <?php if ($maxIntentosLocales !== null): ?>
                <p>Tiene hasta <?= esc($maxIntentosLocales) ?> <?= esc($intentosLocales) ?> para verificar a cada persona. No hay límite de intentos para registrar o cambiar la foto.</p>
            <?php endif; ?>
            <p>Si tiene dudas, pida ayuda al área de sistemas.</p>
        </details>
        <script src="<?= base_url('js/workerWelcome.js') ?>" defer></script>
    <?php else: ?>
        <div class="welcome-actions">
            <a href="<?= base_url('login') ?>" class="ui-primary-button welcome-action">Iniciar sesión</a>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>