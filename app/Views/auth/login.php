<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="<?= base_url('css/checador-ui.css') ?>">
    <script src="<?= base_url('js/login-validation.js') ?>" defer></script>
</head>

<body class="checador-login">
    <main class="ui-login">
        <div class="ui-brand">
            <span class="ui-brand-mark" aria-hidden="true">CR</span>
            Checador remoto
        </div>

        <div class="ui-panel ui-login-panel">
            <div class="ui-login-intro">
                <h1 class="ui-title">Iniciar sesión</h1>
                <p class="ui-description">Ingresa tus credenciales para acceder al sistema.</p>
            </div>

            <?php if ($error = session()->getFlashdata('error')): ?>
                <p class="ui-login-error" role="alert">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <?= esc($error) ?>
                </p>
            <?php endif; ?>

            <form id="login-form" class="ui-login-form" method="post" action="<?= base_url('login') ?>">
                <div class="ui-field">
                    <label for="correo">Correo electrónico</label>
                    <input class="ui-input" id="correo" type="email" name="correo" autocomplete="username" required>
                </div>

                <div class="ui-field">
                    <label for="password">Contraseña</label>
                    <input class="ui-input" id="password" type="password" name="password" autocomplete="current-password" required>
                </div>

                <button class="ui-primary-button" type="submit" id="btnEntrar">Iniciar sesión</button>
            </form>
        </div>
    </main>
</body>

</html>
