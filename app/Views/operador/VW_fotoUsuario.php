<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- CSS EXTERNO DE CARD DE LA CAMARA -->
<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<!-- CSS EXTERNO DE LA BARRA DE PROGRESO UNIFICADA -->
<link rel="stylesheet" href="<?= base_url('css/barra-progreso.css') ?>">
<link rel="stylesheet" href="<?= base_url('css/registro-facial.css') ?>">

<?php
$user = $user ?? null;
$userId = $userId ?? null;
$tieneFoto = $userId && \App\Libraries\RutasArchivos::archivoLegible(\App\Libraries\RutasArchivos::rutaFotoPerfil((int) $userId)) !== null;
$fotoSrc = base_url('usuario/foto/' . $userId);
$nombreCompleto = trim((string) ($user->full_name ?? $userName ?? ''));
if ($nombreCompleto === '') {
    $nombreCompleto = $userId ? 'ID ' . $userId : 'Persona sin identificar';
}
$rfc = $user->rfc ?? 'N/A';
$curp = $user->curp ?? 'N/A';
$estadoFoto = $tieneFoto ? 'Fotografía actual' : 'Sin fotografía registrada';
?>

<section class="camera-page camera-operator registro-facial" data-registro-facial aria-labelledby="titulo-registro">
    <header class="proceso-encabezado">
        <div class="proceso-icono" aria-hidden="true"><i class="fa-solid fa-user-plus"></i></div>
        <div>
            <h1 id="titulo-registro" class="ui-title">Registro facial</h1>
            <p class="registro-facial__hint">Confirme los datos antes de tomar la fotografía de referencia.</p>
        </div>
    </header>

    <div class="ui-panel registro-facial__station">
        <ol class="registro-facial__steps" aria-label="Pasos del registro facial">
            <li aria-current="step"><span class="registro-facial__step-number" aria-hidden="true"><span>1</span><i class="fa-solid fa-check"></i></span> Confirmar trabajador</li>
            <li><span class="registro-facial__step-number" aria-hidden="true"><span>2</span><i class="fa-solid fa-check"></i></span> Capturar foto</li>
            <li><span class="registro-facial__step-number" aria-hidden="true"><span>3</span><i class="fa-solid fa-check"></i></span> Revisar y guardar</li>
        </ol>

        <section class="registro-facial__panel" data-registro-paso="1" aria-labelledby="registro-datos">
            <h2 id="registro-datos" class="ui-section-title" tabindex="-1">Datos del trabajador</h2>
            <?php if ($user): ?>
                <p class="registro-facial__hint">Compruebe que el expediente pertenece a la persona frente a usted.</p>
                <div class="registro-facial__identity">
                    <div class="registro-facial__record">
                        <p class="registro-facial__person"><?= esc($nombreCompleto) ?></p>
                        <p class="registro-facial__hint">ID de trabajador <?= esc($userId) ?></p>
                        <dl>
                            <div><dt>RFC</dt><dd><?= esc($rfc) ?></dd></div>
                            <div><dt>CURP</dt><dd><?= esc($curp) ?></dd></div>
                        </dl>
                    </div>
                    <figure class="registro-facial__reference">
                        <?php if ($tieneFoto): ?>
                            <img src="<?= esc($fotoSrc) ?>" alt="" width="144" height="162">
                        <?php else: ?>
                            <div class="registro-facial__placeholder" aria-hidden="true"><i class="fa-solid fa-image"></i></div>
                        <?php endif; ?>
                        <figcaption><?= esc($estadoFoto) ?></figcaption>
                    </figure>
                </div>
                <div class="registro-facial__actions">
                    <a class="registro-facial__secondary" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
                    <button type="button" class="ui-primary-button" id="registro-confirmar">Confirmar y continuar</button>
                </div>
            <?php else: ?>
                <p class="registro-facial__hint">No se encontró el expediente. Seleccione una persona del listado de personal.</p>
                <div class="registro-facial__actions">
                    <a class="registro-facial__secondary" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
                </div>
            <?php endif; ?>
        </section>

        <section class="registro-facial__panel" data-registro-paso="2" aria-labelledby="registro-captura" hidden>
            <h2 id="registro-captura" class="ui-section-title" tabindex="-1">Capturar foto</h2>
            <p class="registro-facial__worker"><strong><?= esc($nombreCompleto) ?></strong><span>ID <?= esc($userId) ?></span></p>
            <div class="registro-facial__capture">
                <div class="registro-facial__camera">
                    <div id="contenedorCamara">
                        <div class="camara-wrapper">
                            <video id="video" autoplay muted playsinline></video>
                            <canvas id="overlay"></canvas>
                            <div class="mascaraOvalo"></div>
                            <div id="uiInicio">
                                <button id="btnAbrirCamara" type="button" class="ui-primary-button camera-start">Activar cámara</button>
                            </div>
                            <div id="barraCargaContainer" class="w3-hide barra-contenedor">
                                <span id="nombreUsuarioBarra" class="barra-etiqueta"></span>
                                <div class="barra-fondo">
                                    <div id="barraCarga" class="w3-indigo barra-relleno"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="registro-facial__guidance">
                    <div id="estado" class="camera-status" role="status" aria-atomic="true">
                        <div id="linea1" class="linea-texto">Nueva fotografía</div>
                        <div id="linea2" class="linea-texto">Active la cámara para continuar.</div>
                    </div>
                    <p class="registro-facial__hint">Fondo claro, luz de frente y rostro despejado.</p>
                    <details class="camera-verification__instructions">
                        <summary>Ver instrucciones</summary>
                        <ol>
                            <li>Use un fondo claro e ilumine el rostro de frente, sin una ventana iluminada detrás.</li>
                            <li>Pida a la persona que se quite lentes, gorra, cubrebocas y cualquier objeto que cubra el rostro.</li>
                            <li>Pídale que mire a la cámara con los ojos abiertos y se centre en el óvalo. Debe ser la única persona en pantalla.</li>
                            <li>Siga las indicaciones de encuadre. El sistema tomará la fotografía automáticamente.</li>
                        </ol>
                    </details>
                </div>
            </div>
            <div class="registro-facial__actions">
                <button type="button" class="registro-facial__secondary" id="registro-volver">Volver a datos</button>
            </div>
        </section>

        <section class="registro-facial__panel" data-registro-paso="3" aria-labelledby="registro-revision" hidden>
            <div id="registro-revision-contenido">
                <h2 id="registro-revision" class="ui-section-title" tabindex="-1">Revisar y guardar</h2>
                <p class="registro-facial__worker"><strong><?= esc($nombreCompleto) ?></strong><span>ID <?= esc($userId) ?></span></p>
                <div class="registro-facial__review">
                    <figure>
                        <img id="registro-foto-capturada" alt="Nueva fotografía capturada" width="160" height="285">
                        <figcaption>Nueva fotografía</figcaption>
                    </figure>
                    <div>
                        <p class="registro-facial__person">Fotografía validada</p>
                        <p class="registro-facial__hint"><?= $tieneFoto
                            ? 'Al guardarla, reemplazará la fotografía de referencia actual.'
                            : 'Al guardarla, será la primera fotografía de referencia.' ?></p>
                    </div>
                </div>
                <p class="registro-facial__hint registro-facial__feedback" id="registro-guardando" role="status"></p>
                <div class="registro-facial__actions">
                    <button type="button" class="registro-facial__secondary" id="registro-repetir">Volver a tomar</button>
                    <button type="button" class="ui-primary-button" id="registro-guardar">Guardar foto</button>
                </div>
            </div>
            <div class="registro-facial__success" id="registro-exito-contenido" hidden>
                <span class="registro-facial__success-icon" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                <h2 id="registro-exito" class="ui-section-title" tabindex="-1">Fotografía guardada</h2>
                <p class="registro-facial__hint"><?= esc($nombreCompleto) ?> · ID <?= esc($userId) ?></p>
                <a class="ui-primary-button" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
            </div>
        </section>
    </div>
    <noscript><p>Active JavaScript para continuar con el registro facial.</p></noscript>
</section>
<script type="application/json" id="page-config">
    <?= json_encode([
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