<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<link rel="stylesheet" href="<?= base_url('css/verificacion-presencial.css') ?>">

<?php
$userId = $userId ?? null;
$tieneFoto = $userId && \App\Libraries\RutasArchivos::archivoLegible(\App\Libraries\RutasArchivos::rutaFotoPerfil((int) $userId)) !== null;
$fotoSrc = base_url('usuario/foto/' . $userId);
$nombreCompleto = trim((string) ($user->full_name ?? $userName ?? ''));
if ($nombreCompleto === '') {
    $nombreCompleto = $userId ? 'ID ' . $userId : 'Persona sin identificar';
}
$rfc = $user->rfc ?? 'N/A';
$curp = $user->curp ?? 'N/A';
$condiciones = [
    'Distancia' => 'Distancia correcta',
    'Centro' => 'Rostro centrado',
    'Mirada' => 'Mirada al frente',
    'Cabeza' => 'Cabeza derecha',
    'Ojos' => 'Ojos abiertos',
];
?>

<section class="camera-page presencial" data-presencial data-fase="lista" aria-labelledby="titulo-presencial">

    <section class="presencial__ficha" aria-labelledby="identidad-verificacion">
        <h1 id="titulo-presencial">Verificación presencial</h1>
        <div class="presencial__miniatura">
            <?php if ($tieneFoto): ?>
                <img src="<?= esc($fotoSrc) ?>" alt="" width="320" height="570">
            <?php else: ?>
                <span class="presencial__sin-foto" aria-hidden="true"><i class="fa-solid fa-user"></i></span>
            <?php endif; ?>
        </div>
        <h2 id="identidad-verificacion">Datos del trabajador</h2>
        <p class="presencial__nombre"><?= esc($nombreCompleto) ?></p>
        <p class="presencial__estado-foto"><?= $tieneFoto ? 'Fotografía de referencia' : 'Sin foto de referencia' ?></p>
        <dl>
            <div>
                <dt>RFC</dt>
                <dd><?= esc($rfc) ?></dd>
            </div>
            <div>
                <dt>CURP</dt>
                <dd><?= esc($curp) ?></dd>
            </div>
        </dl>
    </section>

    <div class="presencial__retrato" aria-hidden="true">
        <div class="presencial__mitad presencial__mitad--referencia">
            <?php if ($tieneFoto): ?>
                <div class="presencial__toma"><img src="<?= esc($fotoSrc) ?>" alt="" width="320" height="570"></div>
            <?php else: ?>
                <span class="presencial__sin-foto"><i class="fa-solid fa-user"></i></span>
            <?php endif; ?>
        </div>
        <div class="presencial__mitad presencial__mitad--captura">
            <div class="presencial__toma">
                <video id="video" autoplay muted playsinline></video>
                <canvas id="captura" width="320" height="570"></canvas>
                <svg class="presencial__guias" viewBox="0 0 320 570" focusable="false">
                    <path d="M44 165H20M44 405H20M276 165h24M276 405h24"/>
                </svg>
            </div>
            <div class="presencial__apagada"><i class="fa-solid fa-video"></i><span>Cámara apagada</span></div>
        </div>
        <span class="presencial__eje"></span>
        <span class="presencial__junta"></span>
        <?php if ($tieneFoto): ?>
            <span class="presencial__etiqueta presencial__etiqueta--referencia">Referencia</span>
        <?php endif; ?>
        <span class="presencial__etiqueta presencial__etiqueta--captura">Captura</span>
        <div class="presencial__sello presencial__sello--coincide"><i class="fa-solid fa-check"></i><span id="similitud"></span></div>
        <div class="presencial__sello presencial__sello--difiere"><i class="fa-solid fa-xmark"></i><span>No coincide</span></div>
    </div>

    <div class="presencial__estado">
        <div class="presencial__mensaje" role="status" aria-atomic="true">
            <p id="indicacion" class="presencial__indicacion" tabindex="-1"><span id="linea1">Lista para</span> <strong id="linea2">comparar</strong></p>
            <p id="detalle" class="presencial__detalle">Confirme que la persona frente a usted es la del expediente.</p>
        </div>
        <div class="presencial__pie">
            <ol id="condiciones" class="presencial__condiciones" aria-label="Condiciones de la captura">
                <?php foreach ($condiciones as $breve => $completa): ?>
                    <li data-estado="pendiente">
                        <span class="presencial__condicion-completa"><?= esc($completa) ?></span>
                        <span class="presencial__condicion-breve"><?= esc($breve) ?></span>
                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                    </li>
                <?php endforeach; ?>
            </ol>
            <dl id="datos-captura" class="presencial__datos" hidden>
                <div>
                    <dt>Iluminación</dt>
                    <dd data-dato="brillo"></dd>
                </div>
                <div>
                    <dt>Calidad de imagen</dt>
                    <dd data-dato="calidad"></dd>
                </div>
                <div>
                    <dt>Edad estimada</dt>
                    <dd data-dato="edad"></dd>
                </div>
                <div>
                    <dt>Género</dt>
                    <dd data-dato="genero"></dd>
                </div>
                <div>
                    <dt>Sonrisa</dt>
                    <dd data-dato="sonrisa"></dd>
                </div>
            </dl>
            <div id="acciones" class="presencial__acciones">
                <button type="button" id="btnAbrirCamara" class="ui-primary-button">Iniciar verificación</button>
                <a id="verComprobante" class="ui-primary-button" target="_blank" rel="noopener" hidden>Ver comprobante</a>
                <a id="registrarFoto" class="ui-primary-button" hidden>Registrar foto</a>
                <a id="volverVerificacion" class="presencial__secundario" href="<?= base_url('listado-personal') ?>">Volver al listado</a>
            </div>
            <section class="presencial__preparacion" aria-labelledby="preparacion-verificacion">
                <h2 id="preparacion-verificacion">Antes de iniciar</h2>
                <ul class="camera-verification__checklist">
                    <li>Fondo claro</li>
                    <li>Luz de frente</li>
                    <li>Rostro despejado</li>
                </ul>
                <details class="camera-verification__instructions">
                    <summary id="verInstrucciones">Ver instrucciones</summary>
                    <ol>
                        <li><strong>Prepare el espacio.</strong> Use un fondo blanco o, si no es posible, uno claro. Encienda el aro de luz para iluminar el rostro sin sombras. Evite que quede una ventana iluminada detrás de la persona.</li>
                        <li><strong>Despeje el rostro.</strong> Pida a la persona que se quite lentes, gorra, cubrebocas y cualquier objeto que cubra su cara, y que recoja el cabello para dejar el rostro visible de la frente a la barbilla.</li>
                        <li><strong>Active la cámara.</strong> Seleccione <strong>Iniciar verificación</strong> y permita el acceso si el navegador lo solicita.</li>
                        <li><strong>Centre el rostro.</strong> Pídale que mire a la cámara con los ojos abiertos y centre su cara entre las marcas hasta que se iluminen en verde. Debe ser la única persona en pantalla.</li>
                        <li><strong>Siga las indicaciones.</strong> Lea los mensajes junto a la cámara y pídale que se mueva despacio. La captura se comparará automáticamente con la fotografía de referencia.</li>
                        <li><strong>Revise el resultado.</strong> Si las dos mitades del rostro se separan, no se confirmó la identidad. Puede volver al listado o reintentar si quedan intentos.</li>
                    </ol>
                </details>
            </section>
            <p id="intentosVerificacion" class="presencial__intentos" role="status"></p>
        </div>
    </div>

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
<script type="module" src="<?= base_url('js/verificacionLocal.js') ?>"></script>

<?= $this->endSection() ?>
