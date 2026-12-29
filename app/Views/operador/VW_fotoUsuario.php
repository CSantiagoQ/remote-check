<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<link rel="stylesheet" href="<?= base_url('css/procesos-con-Camara.css') ?>">

<link rel="stylesheet" href="<?= base_url('css/registro-facial.css') ?>">

<?php
$user = $user ?? null;
$userId = $userId ?? null;
$tieneFoto = $userId && \App\Libraries\RutasArchivos::archivoLegible(\App\Libraries\RutasArchivos::rutaFotoPerfil((int) $userId)) !== null;
$fotoSrc = base_url('usuario/foto/' . $userId);
$nombreCompleto = trim((string) ($user->full_name ?? $userName ?? ''));
if ($nombreCompleto === '') {
    $nombreCompleto = 'Persona sin identificar';
}
$rfc = $user->rfc ?? 'N/A';
$curp = $user->curp ?? 'N/A';
$estadoFoto = $tieneFoto ? 'Fotografía actual' : 'Sin fotografía registrada';
$condiciones = ['Distancia correcta', 'Rostro centrado', 'Mirada al frente', 'Cabeza derecha', 'Ojos abiertos'];
?>

<section class="camera-page camera-operator registro-facial" data-registro-facial aria-labelledby="titulo-registro">
    <header class="registro-facial__header">
        <h1 id="titulo-registro" class="ui-title">Registro facial</h1>
        <ol class="registro-facial__steps" aria-label="Pasos del registro facial">
            <li aria-current="step"><span class="registro-facial__step-number" aria-hidden="true"><span>1</span><i class="fa-solid fa-check"></i></span><span class="registro-facial__step-label">Confirmar trabajador</span></li>
            <li><span class="registro-facial__step-number" aria-hidden="true"><span>2</span><i class="fa-solid fa-check"></i></span><span class="registro-facial__step-label">Capturar foto</span></li>
            <li><span class="registro-facial__step-number" aria-hidden="true"><span>3</span><i class="fa-solid fa-check"></i></span><span class="registro-facial__step-label">Revisar y guardar</span></li>
        </ol>
    </header>

    <section class="registro-facial__panel" data-registro-paso="1" aria-labelledby="registro-datos">
        <div class="registro-facial__copy">
            <?php if ($user): ?>
                <h2 id="registro-datos" class="registro-facial__headline" tabindex="-1">Confirme a la persona</h2>
                <div class="registro-facial__detail">
                    <p>Compruebe que el expediente pertenece a la persona frente a usted.</p>
                    <dl>
                        <dt>RFC</dt>
                        <dd><?= esc($rfc) ?></dd>
                        <dt>CURP</dt>
                        <dd><?= esc($curp) ?></dd>
                        <dt>Referencia</dt>
                        <dd><?= esc($estadoFoto) ?></dd>
                    </dl>
                </div>
                <div class="registro-facial__foot">
                    <p class="registro-facial__worker"><strong><?= esc($nombreCompleto) ?></strong> <span>ID <?= esc($userId) ?></span></p>
                    <div class="registro-facial__actions">
                        <a class="registro-facial__secondary" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
                        <button type="button" class="ui-primary-button" id="registro-confirmar">Confirmar y continuar</button>
                    </div>
                </div>
            <?php else: ?>
                <h2 id="registro-datos" class="registro-facial__headline" tabindex="-1">Expediente no encontrado</h2>
                <div class="registro-facial__detail">
                    <p>Seleccione una persona del listado de personal.</p>
                </div>
                <div class="registro-facial__foot">
                    <div class="registro-facial__actions">
                        <a class="registro-facial__secondary" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <div class="registro-facial__frame">
            <div class="registro-facial__media">
                <?php if ($tieneFoto): ?>
                    <img src="<?= esc($fotoSrc) ?>" alt="" width="320" height="570">
                <?php else: ?>
                    <div class="registro-facial__placeholder" aria-hidden="true"><i class="fa-solid fa-image"></i></div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="registro-facial__panel" data-registro-paso="2" aria-labelledby="registro-captura" hidden>
        <div class="registro-facial__copy">
            <h2 id="registro-captura" class="registro-facial__sr-only" tabindex="-1">Capturar foto</h2>
            <div id="estado" role="status" aria-atomic="true">
                <p id="linea1" class="registro-facial__headline linea-texto">Active la cámara</p>
                <p id="linea2" class="linea-texto"></p>
            </div>
            <div class="registro-facial__detail">
                <div id="registro-preparacion">
                    <p>El sistema toma la fotografía cuando se cumplen las cinco condiciones del óvalo.</p>
                    <ul class="camera-verification__checklist">
                        <li>Fondo claro</li>
                        <li>Luz de frente</li>
                        <li>Rostro despejado</li>
                    </ul>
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
                <ol id="registro-condiciones" class="registro-facial__conditions" aria-label="Condiciones de la fotografía" hidden>
                    <?php foreach ($condiciones as $condicion): ?>
                        <li data-estado="pendiente"><span class="registro-facial__condition-mark" aria-hidden="true"><i class="fa-solid fa-check"></i></span><?= esc($condicion) ?></li>
                    <?php endforeach; ?>
                </ol>
            </div>
            <div class="registro-facial__foot">
                <p class="registro-facial__worker"><strong><?= esc($nombreCompleto) ?></strong> <span>ID <?= esc($userId) ?></span></p>
                <div class="registro-facial__actions">
                    <button type="button" class="registro-facial__secondary" id="registro-volver">Volver a datos</button>
                    <button type="button" class="ui-primary-button" id="btnAbrirCamara">Activar cámara</button>
                </div>
            </div>
        </div>
        <div class="registro-facial__frame">
            <div class="registro-facial__media">
                <video id="video" autoplay muted playsinline></video>
                <div class="mascaraOvalo"></div>
                <div id="uiInicio"><span>Cámara apagada</span></div>
                <svg class="registro-facial__oval" viewBox="0 0 320 570" aria-hidden="true" focusable="false">
                    <?php foreach (array_keys($condiciones) as $indice): ?>
                        <path data-estado="pendiente" d="M160 114a112 171 0 0 1 0 342a112 171 0 0 1 0-342" pathLength="100" stroke-dasharray="15.5 84.5" stroke-dashoffset="<?= -($indice * 20 + 2.25) ?>"/>
                    <?php endforeach; ?>
                </svg>
                <div id="registro-destello" class="registro-facial__flash" aria-hidden="true"></div>
            </div>
        </div>
    </section>

    <section class="registro-facial__panel" data-registro-paso="3" aria-labelledby="registro-revision" hidden>
        <div class="registro-facial__copy" id="registro-revision-contenido">
            <h2 id="registro-revision" class="registro-facial__headline" tabindex="-1">Revise la fotografía</h2>
            <div class="registro-facial__detail">
                <p><?= $tieneFoto
                    ? 'Al guardarla, reemplazará la fotografía de referencia actual.'
                    : 'Al guardarla, será la primera fotografía de referencia.' ?></p>
                <p class="registro-facial__feedback" id="registro-guardando" role="status"></p>
            </div>
            <div class="registro-facial__foot">
                <p class="registro-facial__worker"><strong><?= esc($nombreCompleto) ?></strong> <span>ID <?= esc($userId) ?></span></p>
                <div class="registro-facial__actions">
                    <button type="button" class="registro-facial__secondary" id="registro-repetir">Volver a tomar</button>
                    <button type="button" class="ui-primary-button" id="registro-guardar">Guardar foto</button>
                </div>
            </div>
        </div>
        <div class="registro-facial__copy" id="registro-exito-contenido" hidden>
            <h2 id="registro-exito" class="registro-facial__headline" tabindex="-1">Fotografía guardada</h2>
            <div class="registro-facial__detail">
                <p>Ya es la fotografía de referencia de esta persona.</p>
            </div>
            <div class="registro-facial__foot">
                <p class="registro-facial__worker"><strong><?= esc($nombreCompleto) ?></strong> <span>ID <?= esc($userId) ?></span></p>
                <div class="registro-facial__actions">
                    <a class="ui-primary-button" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
                </div>
            </div>
        </div>
        <div class="registro-facial__frame">
            <div class="registro-facial__media">
                <img id="registro-foto-capturada" alt="Nueva fotografía capturada" width="320" height="570">
            </div>
        </div>
    </section>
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
<?= $this->include('plantilla/VW_sweetalert') ?>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script type="module" src="<?= base_url('js/fotoUsuario.js') ?>"></script>

<?= $this->endSection() ?>