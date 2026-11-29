<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/checador-ui.css') ?>">
</head>

<body class="checador-remote">
    <main class="remote-shell">
        <div class="ui-brand">
            <span class="ui-brand-mark" aria-hidden="true">CR</span>
            Checador remoto
        </div>
        <section class="ui-panel remote-panel" aria-labelledby="remote-title">
            <span class="remote-status-icon remote-status-error" aria-hidden="true">!</span>
            <h1 class="ui-title" id="remote-title">Aviso</h1>
            <p class="ui-description"><?= esc($mensaje) ?></p>
        </section>
    </main>
</body>

</html>