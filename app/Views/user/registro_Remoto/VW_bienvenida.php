<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de foto | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/checador-ui.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
</head>

<body class="checador-remote">
    <main class="remote-shell">
        <div class="ui-brand">
            <span class="ui-brand-mark" aria-hidden="true">CR</span>
            Checador remoto
        </div>
        <section class="ui-panel remote-panel" aria-labelledby="remote-title">
            <h1 class="ui-title" id="remote-title">Registro de foto</h1>
            <p>Hola, <strong><?= esc($user->cbennombre . ' ' . $user->cbenprimerapellido) ?></strong></p>
            <p class="ui-description">Utilice el siguiente botón para capturar su fotografía. Siga las instrucciones en pantalla.</p>
            <button id="btnComenzar" class="ui-primary-button remote-action">Comenzar captura</button>
        </section>
    </main>

    <script type="application/json" id="page-config"><?= json_encode([
        'registroRemotoBienvenidaConfig' => [
            'capturaUrl' => base_url('registro-remoto/captura/' . $token),
        ],
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
    <script src="<?= base_url('js/pageConfig.js') ?>"></script>
    <script src="<?= base_url('js/registroRemotoBienvenida.js') ?>"></script>
</body>

</html>