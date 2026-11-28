<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<link rel="stylesheet" href="<?= base_url('css/tarjetas-Camara-Instrucciones-Datos.css') ?>">

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">


<div class="w3-container w3-padding">

    <div class="w3-content verificacion-shell proceso-registro">

        <section class="proceso-encabezado" aria-labelledby="titulo-proceso">
            <div class="proceso-icono" aria-hidden="true"><i class="fa-solid fa-user-plus"></i></div>
            <div class="proceso-resumen">
                <span class="proceso-etiqueta">Registro o cambio de foto</span>
                <h1 id="titulo-proceso">Registro facial</h1>
                <p>Capture y guarde una nueva fotografía de referencia.</p>
            </div>
        </section>

        <ol class="proceso-etapas" aria-label="Etapas del registro facial">
            <li><span>1</span> Preparación</li>
            <li><span>2</span> Captura</li>
            <li><span>3</span> Confirmación</li>
            <li><span>4</span> Guardado</li>
        </ol>

        <div class="w3-row-padding">

            <!-- Columna izquierda: Cámara y controles -->
            <div class="w3-col s12 m6 l4">
                <div class="w3-white w3-border w3-round-large w3-card-4 w3-padding w3-center proceso-card camara-card">
                    <div id="estado" class="w3-padding w3-round-large w3-margin-bottom w3-xxlarge">
                        <div id="linea1" class="linea-texto">Nueva fotografía</div>
                        <div id="linea2" class="linea-texto">Lista para capturar</div>
                    </div>
                    <div id="contenedorCamara">
                        <div class="camara-wrapper">
                            <video id="video" autoplay playsinline></video>
                            <canvas id="overlay"></canvas>
                            <div class="mascaraOvalo"></div>
                            <div id="uiInicio">
                                <button id="btnAbrirCamara" class="w3-button w3-round-large w3-xlarge boton-proceso">
                                    <i class="fa-solid fa-camera" aria-hidden="true"></i>
                                    Iniciar registro facial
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

            <div class="w3-col s12 m6 l4">
                <div class="w3-white w3-border w3-round-large w3-card-4 w3-padding w3-center proceso-card">
                    <h3 class="card-titulo"><i class="fa-solid fa-address-card" aria-hidden="true"></i> Ⅰ. Datos de la persona trabajadora</h3>
                    <?php
                    $userId = $userId ?? null;
                    $fotoPath = FCPATH . 'uploads/fotos/' . $userId . '.png';
                    $fotoUrl = base_url('uploads/fotos/' . $userId . '.png');
                    $nombreCompleto = '';
                    $rfc = 'N/A';
                    $curp = 'N/A';
                    if (isset($user) && $user) {
                        $nombreCompleto = $user->benenombre ?? '';
                        $rfc = $user->benerfc ?? 'N/A';
                        $curp = $user->benecurp ?? 'N/A';
                    } elseif ($userId) {
                        $nombreCompleto = $userName ?? 'ID ' . $userId;
                    }
                    ?>
                    <div class="foto-contexto">
                        <?= $userId && file_exists($fotoPath) ? 'Fotografía actual' : 'Sin fotografía registrada' ?>
                    </div>
                    <div class="contenedor-foto">
                        <?php if ($userId && file_exists($fotoPath)): ?>
                            <img src="<?= esc($fotoUrl) ?>" alt="Foto de referencia" class="foto-referencia w3-image w3-round w3-border">
                        <?php else: ?>
                            <img src="<?= base_url('assets/imagenes/user-icon-holder.webp') ?>" alt="Sin foto de referencia" class="foto-referencia w3-image w3-round w3-border">
                        <?php endif; ?>
                    </div>
                    <p class="foto-ayuda">La fotografía confirmada se guardará como nueva referencia facial.</p>
                    <ul class="w3-ul w3-large lista-simple">
                        <li><strong>Nombre:</strong> <?= esc($nombreCompleto) ?></li>
                        <li><strong>RFC:</strong> <?= esc($rfc) ?></li>
                        <li><strong>CURP:</strong> <?= esc($curp) ?></li>
                    </ul>
                </div>
            </div>

            <!-- Columna derecha: Instrucciones de Uso -->
            <div class="w3-col s12 m6 l4">
                <div class="w3-white w3-border w3-round-large w3-card-4 w3-padding card-instrucciones proceso-card">
                    <h3 class="card-titulo"><i class="fa-solid fa-camera-retro" aria-hidden="true"></i> Ⅱ. Requisitos de la fotografía</h3>
                    <ul class="w3-ul w3-large lista-simple">
                        <li><span class="paso-numero">1.</span> <strong>Prepare a la persona trabajadora:</strong> Detrás de ella debe haber una <strong>superficie de color blanco,</strong> ya sea, un panel, biombo, mampara, telón, lona, cortina, sábana, o pared. De no ser posible colocar alguno de estos objetos de color blanco, es <strong>requisito mínimanente un fondo de color claro.</strong><br>Asegúrese de que se quite lentes de sol, lentes de graduación, gorra, cubrebocas y cualquier objeto que cubra su rostro. El cabello debe estar recogido, con todo el rostro visible, de frente a barbilla.</li>
                        <li><span class="paso-numero">2.</span> <strong>Iluminación:</strong> Recuerde <strong>encender el aro de luz</strong> para una iluminación uniforme, sin sombras en la cara. Evite que la luz directa de una ventana quede detrás de la persona.</li>
                        <li><span class="paso-numero">3.</span> <strong>Active la cámara:</strong> Presione el botón <strong><em>"INICIAR"</em></strong> y conceda los permisos de cámara cuando el navegador lo solicite.</li>
                        <li><span class="paso-numero">4.</span> <strong>Centrado del rostro:</strong> Pídale que mire directamente a la cámara y <strong>centre su cara dentro del óvalo hasta que este se ilumine de color verde.</strong> Debe ser la única persona en pantalla, no deben verse otros rostros.</li>
                        <li><span class="paso-numero">5.</span> <strong>Capture la referencia:</strong> En la parte superior aparecerán mensajes grandes. <strong>Pídale que se mueva despacio y con calma</strong>, manteniendo los ojos abiertos. El sistema tomará la fotografía automáticamente al completar las instrucciones.</li>
                        <li><span class="paso-numero">6.</span> <strong>Confirme antes de guardar:</strong> Revise la fotografía capturada. Si es correcta, confírmela para guardarla como referencia facial; en caso contrario, seleccione la opción para tomarla nuevamente.</li>
                    </ul>
                </div>
            </div>

        </div>

    </div>
</div>

<script type="application/json" id="page-config">
    <?= json_encode([
        'csrfTokenName' => csrf_token(),
        'csrfHash' => csrf_hash(),
        'currentUserId' => $userId ?? '',
        'BASE_URL' => base_url(),
        'MODELS_URL' => base_url('models'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/face-api.min.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script type="module" src="<?= base_url('js/fotoUsuario.js') ?>"></script>

<?= $this->endSection() ?>