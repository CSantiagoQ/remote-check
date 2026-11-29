<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<section class="welcome-page">
    <?php if (session()->get('logged_in') && session()->get('rol') === 'USER'): ?>
        <header>
            <h1 class="ui-title">Bienvenido, <span class="welcome-name"><?= esc(session()->get('nombre')) ?></span></h1>
            <p class="ui-description">Siga estas instrucciones para verificar su identidad en el <strong>Checador remoto</strong>.</p>
        </header>

        <section class="welcome-guide" aria-labelledby="welcome-guide-title">
            <h2 class="ui-section-title" id="welcome-guide-title">Instrucciones paso a paso</h2>
            <ol class="welcome-steps" role="list">
                <li class="ui-panel welcome-step">
                    <span class="welcome-step-number" aria-hidden="true">01</span>
                    <div>
                        <h3 class="ui-section-title">Prepárese</h3>
                        <ul class="welcome-instructions">
                            <li>Busque un lugar <strong>bien iluminado</strong>, preferiblemente con <strong>luz blanca</strong>. No use luces de colores ni se coloque frente a una ventana con luz directa detrás de usted.</li>
                            <li><strong>Retírese los lentes de sol, lentes de graduación, gorras, cubrebocas, bufandas o cualquier cosa que tape su cara</strong>. Debe verse completamente su rostro, desde la frente hasta la barbilla.</li>
                            <li>Si tiene el <strong>cabello suelto, recójalo hacia atrás</strong> para que no cubra los ojos ni las cejas.</li>
                            <li>Siéntese o párese donde detrás de usted, haya una pared de color claro, o blanca de ser posible, y mantenga el celular firme.</li>
                        </ul>
                    </div>
                </li>
                <li class="ui-panel welcome-step">
                    <span class="welcome-step-number" aria-hidden="true">02</span>
                    <div>
                        <h3 class="ui-section-title">Active la cámara</h3>
                        <ul class="welcome-instructions">
                            <li>Cuando esté listo, <strong>toque el botón verde grande</strong> que dice "INICIAR".</li>
                            <li>Su teléfono o computadora le preguntará: <em>"¿Permitir que esta página use su cámara?"</em>. Debe <strong>elegir "Permitir" o "Sí"</strong>. Si elige "Bloquear", no podrá continuar.</li>
                            <li>Aparecerá su imagen en la pantalla, deberá <strong>centrar su rostro</strong> dentro del <strong>óvalo</strong>.</li>
                            <li><strong>Su cara debe de ser la única que aparece en pantalla</strong>, no debe haber otras personas o caras además de la suya en pantalla.</li>
                        </ul>
                    </div>
                </li>
                <li class="ui-panel welcome-step">
                    <span class="welcome-step-number" aria-hidden="true">03</span>
                    <div>
                        <h3 class="ui-section-title">Siga las instrucciones</h3>
                        <ul class="welcome-instructions">
                            <li>En la parte Superior de la pantalla aparecerán <strong>mensajes grandes y claros</strong> que le dirán qué hacer: <em>"Acérquese", "Aléjese", "Mantente Quieto".</em></li>
                            <li>Haga los movimientos <strong>despacio y con calma</strong>. Mantenga los ojos abiertos y mire directamente a la cámara.</li>
                            <li>Cuando todas las indicaciones se cumplan, el <strong>sistema hará el proecso de verificación automáticamente, espere un momento.</strong></li>
                            <li>Por último, <strong>el sistema le mostrará un mensaje con la confirmación de éxito en la verificación.</strong> Caso contrario, si hay un error le mostrará un mensaje del porqué, y puede volver a intentarlo hasta agotar el límite de intentos.</li>
                        </ul>
                    </div>
                </li>
            </ol>
        </section>

        <aside class="ui-panel welcome-note" aria-label="Información importante">
            <p>
                <strong>Duración total:</strong> Menos de 1 minuto &nbsp;|&nbsp;
                <strong>Intentos permitidos:</strong> 5 intentos.<br>
                <strong>Si se equivoca o falla:</strong> No se preocupe, puede intentarlo de nuevo hasta completar los 5 intentos.<br>
                <strong>Privacidad:</strong> Los datos personales serán tratados conforme a lo dispuesto en la Ley Federal de Protección de Datos Personales en Posesión de los Particulares y la Ley de Protección de Datos Personales en Posesión de Sujetos Obligados del Estado de Sinaloa.
            </p>
        </aside>

        <div class="welcome-actions">
            <p class="ui-description">Si tiene dudas o no se siente seguro, pida ayuda al operador de servicio más cercano.</p>
            <a href="<?= base_url('verificacion-liveness') ?>" class="ui-primary-button welcome-action">Iniciar Verificación Facial</a>
        </div>
    <?php else: ?>
        <div class="welcome-actions">
            <a href="<?= base_url('login') ?>" class="ui-primary-button welcome-action">Iniciar sesión</a>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>