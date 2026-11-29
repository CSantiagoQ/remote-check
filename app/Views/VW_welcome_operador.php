<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<section class="welcome-page">
    <?php if (session()->get('logged_in') && in_array(session()->get('rol'), ['OPERADOR', 'ADMIN'])): ?>
        <header>
            <h1 class="ui-title">Bienvenido, <span class="welcome-name"><?= esc(session()->get('nombre')) ?></span></h1>
            <p class="ui-description">Siga estas instrucciones para usar la cámara en los procesos de <strong>registro de foto y verificación facial</strong> del personal.</p>
        </header>

        <section class="welcome-guide" aria-labelledby="welcome-guide-title">
            <h2 class="ui-section-title" id="welcome-guide-title">Instrucciones paso a paso</h2>
            <ol class="welcome-steps" role="list">
                <li class="ui-panel welcome-step">
                    <span class="welcome-step-number" aria-hidden="true">01</span>
                    <div>
                        <h3 class="ui-section-title">Preparación</h3>
                        <ul class="welcome-instructions">
                            <li><strong>Pida a la persona trabajadora que se siente.</strong> Detrás debe haber una <strong>superficie de color blanco, ya sea, un panel, biombo, mampara, telón, lona, cortina, sábana, o pared.</strong> De no ser posible colocar alguno de estos objetos de color blanco, es requisito mínimanente un fondo de color claro.</li>
                            <li><strong>Pídale que se retire lentes de sol, lentes de graduación, gorras, cubrebocas, bufandas o cualquier cosa que tape su cara</strong>. Debe verse completamente su rostro, desde la frente hasta la barbilla.</li>
                            <li>Si tiene el <strong>cabello suelto, indíquele que se lo recoja hacia atrás</strong> para que no cubra los ojos ni las cejas.</li>
                        </ul>
                    </div>
                </li>
                <li class="ui-panel welcome-step">
                    <span class="welcome-step-number" aria-hidden="true">02</span>
                    <div>
                        <h3 class="ui-section-title">Active la cámara</h3>
                        <ul class="welcome-instructions">
                            <li>Cuando todo lo anterior esté listo, <strong>haga click en el botón verde</strong> que dice "INICIAR".</li>
                            <li>La computadora le preguntará: <em>"¿Permitir que esta página use su cámara?"</em>. Debe <strong>elegir "Permitir" o "Sí"</strong>. Si elige "Bloquear", no podrá continuar.</li>
                            <li>En este punto se prenderá la cámara, deberá <strong>centrar el rostro de la persona trabajadora</strong> dentro del <strong>óvalo hasta que este se ilumine de color verde</strong>.</li>
                            <li><strong>Solo debe verse en pantalla el rostro de la persona trabajadora.</strong></li>
                        </ul>
                    </div>
                </li>
                <li class="ui-panel welcome-step">
                    <span class="welcome-step-number" aria-hidden="true">03</span>
                    <div>
                        <h3 class="ui-section-title">Guíe a la persona trabajadora</h3>
                        <ul class="welcome-instructions">
                            <li>Usted puede mover la cámara lentamente y con calma para <strong>mantener el rostro de la persona dentro del óvalo hasta que este se ilumine de color verde.</strong></li>
                            <li>En la parte superior de la cámara aparecerán <strong>indicaciones en letra grande.</strong> Pídale que las siga. Por ejemplo: <em>"Acérquese", "Aléjese", "Mantente Quieto".</em></li>
                            <li>Indíquele que realice los movimientos <strong>despacio y con calma</strong>. Además, que mantenga los ojos abiertos y mire directamente a la cámara.</li>
                            <li>Cuando todas las indicaciones se cumplan, el <strong>sistema lo verificará o registrará automáticamente.</strong> En caso de Registro, usted tendrá que confirmar que la foto fue tomada correctamente, si no fue así, puede volver a intentarlo.</li>
                        </ul>
                    </div>
                </li>
            </ol>
        </section>

        <aside class="ui-panel welcome-note" aria-label="Información importante">
            <p>
                <strong>Duración total de procesos de verificación y registro:</strong> Menos de 1 minuto por persona.<br>
                <strong>Si se equivoca o falla:</strong> Usted posee hasta 3 intentos para verificar a una persona. Para registros o cambios de foto no existen límites de intento.<br>
            </p>
        </aside>

        <div class="welcome-actions">
            <p class="ui-description">Si tiene dudas o preguntas, pida ayuda al área de sistemas.</p>
            <a href="<?= base_url('listado-personal') ?>" class="ui-primary-button welcome-action">Gestionar personal</a>
        </div>
    <?php else: ?>
        <div class="welcome-actions">
            <a href="<?= base_url('login') ?>" class="ui-primary-button welcome-action">Iniciar sesión</a>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>