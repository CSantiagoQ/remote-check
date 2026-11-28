<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- STYLES -->
<style {csp-style-nonce}>
    * {
        transition: background-color 300ms ease, color 300ms ease;
    }

    *:focus {
        background-color: rgba(139, 125, 107, 0.2);
        outline: none;
    }

    html,
    body {
        color: #000;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif, "Apple Color Emoji", "Segoe UI Emoji";
        font-size: 16px;
        margin: 0;
        padding: 0;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
        text-rendering: optimizeLegibility;
    }

    header {
        background-color: #A23437CC;
        padding: 0 0 0;
    }

    .menu {
        padding: .4rem 2rem;
    }

    header ul {
        border-bottom: 1px solid rgba(255, 255, 255, 0.3);
        list-style-type: none;
        margin: 0;
        overflow: hidden;
        padding: 0;
        text-align: right;
    }

    header li {
        display: inline-block;
    }

    header li a {
        border-radius: 5px;
        color: rgba(255, 255, 255, 0.7);
        display: block;
        height: 44px;
        text-decoration: none;
    }

    header li.menu-item a {
        border-radius: 5px;
        margin: 5px 0;
        height: 38px;
        line-height: 36px;
        padding: .4rem .65rem;
        text-align: center;
        color: rgba(255, 255, 255, 0.7);
    }

    header li.menu-item a:hover,
    header li.menu-item a:focus {
        background-color: var(--tinto-medio);
        color: var(--blanco);
    }

    header .logo {
        float: left;
        height: 44px;
        padding: .4rem .5rem;
    }

    header .menu-toggle {
        display: none;
        float: right;
        font-size: 2rem;
        font-weight: bold;
    }

    header .menu-toggle button {
        background-color: var(--tinto-medio);
        border: none;
        border-radius: 3px;
        color: var(--blanco);
        cursor: pointer;
        font: inherit;
        font-size: 1.3rem;
        height: 36px;
        padding: 0;
        margin: 11px 0;
        overflow: visible;
        width: 40px;
    }

    header .menu-toggle button:hover,
    header .menu-toggle button:focus {
        background-color: var(--tinto-oscuro);
        color: var(--blanco);
    }

    header .heroe {
        margin: 0 auto;
        max-width: 1100px;
        padding: 1rem 1.75rem 1.75rem 1.75rem;
    }

    header .heroe h1 {
        font-size: 2.5rem;
        font-weight: 500;
        color: var(--blanco);
    }

    header .heroe h2 {
        font-size: 1.5rem;
        font-weight: 300;
        color: var(--tinto-claro);
    }

    section {
        margin: 0 auto;
        max-width: 1100px;
        padding: 2.5rem 1.75rem 3.5rem 1.75rem;
    }

    section h1 {
        text-align: center;
        margin-bottom: 2.5rem;
        margin-top: 2.5rem;
    }

    section h2 {
        font-size: 120%;
        line-height: 2.5rem;
        padding-top: 1.5rem;
    }

    section pre {
        background-color: var(--gris-claro);
        border: 1px solid var(--borde);
        display: block;
        font-size: .9rem;
        margin: 2rem 0;
        padding: 1rem 1.5rem;
        white-space: pre-wrap;
        word-break: break-all;
    }

    section code {
        display: block;
    }

    section a {
        color: #000;
    }

    section svg {
        margin-bottom: -5px;
        margin-right: 5px;
        width: 25px;
    }

    .further {
        background-color: var(--gris-claro);
        border-bottom: 1px solid var(--borde);
        border-top: 1px solid var(--borde);
    }

    .further h2:first-of-type {
        padding-top: 0;
    }

    .svg-stroke {
        fill: none;
        stroke: #000;
        stroke-width: 32px;
    }

    footer {
        background-color: var(--gris-oscuro);
        text-align: center;
    }

    footer .environment {
        color: var(--blanco);
        padding: 2rem 1.75rem;
    }

    footer .copyrights {
        background-color: #2b2b2b;
        color: var(--gris-claro);
        padding: .25rem 1.75rem;
    }

    @media (max-width: 629px) {
        header ul {
            padding: 0;
        }

        header .menu-toggle {
            padding: 0 1rem;
        }

        header .menu-item {
            background-color: var(--gris-claro);
            border-top: 1px solid var(--borde);
            margin: 0 15px;
            width: calc(100% - 30px);
        }

        header .menu-toggle {
            display: block;
        }

        header .hidden {
            display: none;
        }

        header li.menu-item a {
            background-color: rgba(139, 125, 107, 0.15);
            color: var(--gris-oscuro);
        }

        header li.menu-item a:hover,
        header li.menu-item a:focus {
            background-color: var(--tinto-medio);
            color: var(--blanco);
        }
    }

    /* ========== NUEVOS ESTILOS PARA ACCESIBILIDAD ========== */
    .seccion-bienvenida {
        font-size: 1.125rem;
        line-height: 1.7;
    }

    .tarjeta-paso {
        background-color: var(--blanco);
        border: 1px solid var(--borde);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        border-radius: 16px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
        min-height: 300px;
    }

    .tarjeta-paso h3 {
        color: var(--gris-oscuro);
        font-weight: 700;
        font-size: 1.6rem;
        margin-top: 0.5rem;
        margin-bottom: 0.8rem;
    }

    .tarjeta-paso p {
        color: #212121;
        font-size: 1.05rem;
    }

    .tarjeta-paso .emoji-paso {
        font-size: 3.2rem;
        margin-bottom: 0.3rem;
    }

    .nota-accesible {
        background-color: var(--tinto-claro);
        color: var(--gris-oscuro);
        border-left: 6px solid var(--tinto-medio);
        font-weight: 500;
    }

    .btn-verificacion {
        font-weight: bold;
        padding: 15px 35px;
        white-space: normal;
        transition: all 0.3s ease;
        border-radius: 50px;
        font-size: 1.3rem;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
    }

    .btn-verificacion:hover {
        box-shadow: 0 6px 14px rgba(0, 0, 0, 0.25);
        transform: translateY(-1px);
    }

    .btn-iniciar {
        background-color: var(--tinto-medio) !important;
        color: var(--blanco) !important;
    }

    .btn-iniciar:hover {
        background-color: var(--tinto-oscuro) !important;
        color: var(--tinto-claro) !important;
    }

    .btn-operador {
        background-color: var(--gris-boton) !important;
        color: var(--blanco) !important;
    }

    .btn-operador:hover {
        background-color: var(--gris-oscuro-hover) !important;
    }

    .btn-iniciarSesion {
        background-color: var(--tinto-medio) !important;
    }


    .welcome-card {
        background: var(--blanco);
        border: 1px solid var(--borde);
        max-width: 1100px;
        margin-left: auto;
        margin-right: auto;
    }

    .welcome-title {
        font-size: 2rem;
        margin-top: 0.5rem;
        font-weight: 700;
        color: var(--gris-oscuro);
    }

    .welcome-name {
        color: var(--tinto-oscuro);
    }

    .welcome-lead {
        margin-top: 0.2rem;
        margin-bottom: 1.8rem;
        color: var(--gris-oscuro);
    }

    .welcome-note {
        font-size: 1.15rem;
    }

    .welcome-note p {
        margin-top: 0;
    }

    .welcome-help {
        font-size: 1rem;
        color: var(--gris-medio);
    }

    @media (max-width: 629px) {
        .btn-verificacion {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 16px 20px;
            font-size: 1.3rem;
        }

        .tarjeta-paso {
            min-height: auto;
        }
    }
</style>

<section class="seccion-bienvenida">

    <?php if (session()->get('logged_in') && session()->get('rol') === 'USER'): ?>

        <div class="w3-card-4 w3-round-xlarge w3-padding w3-margin-bottom welcome-card">

            <div class="w3-container w3-center">
                <h2 class="w3-text-dark-grey welcome-title">
                    Bienvenido, <span class="welcome-name"><?= esc(session()->get('nombre')) ?></span>
                </h2>

                <p class="w3-xlarge welcome-lead">
                    Siga estas instrucciones para verificar su identidad en el <strong>Checador remoto</strong>.
                </p>

            </div>

            <!-- Bloques de instrucciones paso a paso -->
            <div class="w3-row-padding w3-margin-top">

                <!-- Preparación del Ambiente -->
                <div class="w3-col s12 m4 l4">
                    <div class="tarjeta-paso w3-center">
                        <div class="emoji-paso">💡</div>
                        <h3>Paso 1: Prepárese</h3>
                        <p>
                            • Busque un lugar <strong>bien iluminado</strong>, preferiblemente con <strong>luz blanca</strong>. No use luces de colores ni se coloque frente a una ventana con luz directa detrás de usted.<br><br>
                            • <strong>Retírese los lentes de sol, lentes de graduación, gorras, cubrebocas, bufandas o cualquier cosa que tape su cara</strong>. Debe verse completamente su rostro, desde la frente hasta la barbilla.<br><br>
                            • Si tiene el <strong>cabello suelto, recójalo hacia atrás</strong> para que no cubra los ojos ni las cejas.<br><br>
                            • Siéntese o párese donde detrás de usted, haya una pared de color claro, o blanca de ser posible, y mantenga el celular firme.
                        </p>
                    </div>
                </div>

                <!-- Configuración del dispositivo -->
                <div class="w3-col s12 m4 l4">
                    <div class="tarjeta-paso w3-center">
                        <div class="emoji-paso">📷</div>
                        <h3>Paso 2: Active la cámara</h3>
                        <p>
                            • Cuando esté listo, <strong>toque el botón verde grande</strong> que dice "INICIAR".<br><br>
                            • Su teléfono o computadora le preguntará: <em>"¿Permitir que esta página use su cámara?"</em>. Debe <strong>elegir "Permitir" o "Sí"</strong>. Si elige "Bloquear", no podrá continuar.<br><br>
                            • Aparecerá su imagen en la pantalla, deberá <strong>centrar su rostro</strong> dentro del <strong>óvalo</strong>.<br><br>
                            • <strong>Su cara debe de ser la única que aparece en pantalla</strong>, no debe haber otras personas o caras además de la suya en pantalla.
                        </p>
                    </div>
                </div>

                <!-- Instrucciones de Uso -->
                <div class="w3-col s12 m4 l4">
                    <div class="tarjeta-paso w3-center">
                        <div class="emoji-paso">✅</div>
                        <h3>Paso 3: Siga las instrucciones</h3>
                        <p>
                            • En la parte Superior de la pantalla aparecerán <strong>mensajes grandes y claros</strong> que le dirán qué hacer: <em>"Acérquese", "Aléjese", "Mantente Quieto".</em><br><br>
                            • Haga los movimientos <strong>despacio y con calma</strong>. Mantenga los ojos abiertos y mire directamente a la cámara.<br><br>
                            • Cuando todas las indicaciones se cumplan, el <strong>sistema hará el proecso de verificación automáticamente, espere un momento.</strong><br><br>
                            • Por último, <strong>el sistema le mostrará un mensaje con la confirmación de éxito en la verificación.</strong> Caso contrario, si hay un error le mostrará un mensaje del porqué, y puede volver a intentarlo hasta agotar el límite de intentos.</strong>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Información sobre intentos y bloqueos -->
            <div class="w3-panel nota-accesible w3-leftbar w3-round-large w3-margin-top welcome-note">
                <p class="w3-large">
                    <strong>⏱️ Duración total:</strong> Menos de 1 minuto &nbsp;|&nbsp;
                    <strong>🔄 Intentos permitidos:</strong> 5 intentos.<br>
                    <strong>⚠️ Si se equivoca o falla:</strong> No se preocupe, puede intentarlo de nuevo hasta completar los 5 intentos.<br>
                    <strong>🔒 Privacidad:</strong> Los datos personales serán tratados conforme a lo dispuesto en la Ley Federal de Protección de Datos Personales en Posesión de los Particulares y la Ley de Protección de Datos Personales en Posesión de Sujetos Obligados del Estado de Sinaloa.
                </p>
            </div>

            <div class="w3-center w3-margin-top">
                <p class="welcome-help">
                    Si tiene dudas o no se siente seguro, pida ayuda al operador de servicio más cercano.
                </p>
            </div>

            <!-- Botón de acción principal con colores accesibles -->
            <div class="w3-center w3-margin-top w3-margin-bottom">

                <a href="<?= base_url('verificacion-liveness') ?>"
                    class="w3-button w3-round-xxlarge w3-hover-shadow btn-verificacion btn-iniciar">
                    Iniciar Verificación Facial
                </a>

            </div>
        </div>

    <?php else: ?>
        <div class="w3-center">
            <a href="<?= base_url('login') ?>" class="w3-button btn-iniciarSesion w3-teal w3-round-xlarge w3-xlarge">Iniciar sesión</a>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>