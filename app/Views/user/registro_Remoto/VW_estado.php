<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($titulo) ?> | Checador remoto</title>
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
        <?php
        $icono = 'fa-circle-info';
        $claseIcono = 'remote-status-info';
        if ($tipo === 'exito') {
            $icono = 'fa-circle-check';
            $claseIcono = 'remote-status-success';
        } elseif ($tipo === 'error') {
            $icono = 'fa-circle-xmark';
            $claseIcono = 'remote-status-error';
        }
        ?>
        <section class="ui-panel remote-panel" aria-labelledby="remote-title">
            <span class="remote-status-icon <?= $claseIcono ?>" aria-hidden="true">
                <i class="fa-solid <?= $icono ?>"></i>
            </span>
            <h1 class="ui-title" id="remote-title"><?= esc($titulo) ?></h1>
            <p class="ui-description"><?= esc($mensaje) ?></p>
            <?php if (isset($user)): ?>
                <p><strong>Nombre:</strong> <?= esc($user->cbennombre . ' ' . $user->cbenprimerapellido) ?></p>
            <?php endif; ?>
        </section>
    </main>
</body>

</html>