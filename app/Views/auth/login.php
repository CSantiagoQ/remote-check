<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | Checador remoto</title>

    <!-- W3.CSS 5.01 -->
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <!-- Font Awesome (opcional, para el ícono de error) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">

    <style>
        :root {
            --login-rojo: #B71C1C;
            --login-rojo-oscuro: #8F1515;
        }

        .top-red-bar {
            height: 5px;
            background-color: var(--login-rojo);
        }

        #btnEntrar {
            background-color: var(--login-rojo);
            color: #FFFFFF;
        }

        #btnEntrar:hover,
        #btnEntrar:focus {
            background-color: var(--login-rojo-oscuro);
        }

        .logo-img {
            max-width: 100%;
            height: auto;
            display: block;
            margin: 0 auto;
        }

        .login-page {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 16px;
        }

        .login-card {
            max-width: 400px;
            width: 100%;
            overflow: hidden;
        }

        .login-col {
            width: 50%;
        }

        .login-footer {
            font-size: 12px;
        }
    </style>
</head>

<body class="w3-light-grey login-page">

    <div class="w3-card-4 w3-white w3-round login-card">
        <div class="top-red-bar"></div>

        <div class="w3-container w3-center w3-padding-24">
            <h1 class="w3-xlarge"><strong>Checador remoto</strong></h1>
        </div>

        <!-- Formulario -->
        <div class="w3-container w3-padding-16">
            <?php if (session()->getFlashdata('error')): ?>
                <div class="w3-panel w3-pale-red w3-leftbar w3-border-red w3-round">
                    <i class="fas fa-exclamation-circle"></i> <?= session()->getFlashdata('error') ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= base_url('login') ?>">
                <div class="w3-margin-bottom">
                    <label class="w3-text-dark-grey"><b>Usuario</b></label>
                    <input class="w3-input w3-border w3-round" type="email" name="correo" placeholder="Correo electronico" required>
                </div>

                <div class="w3-margin-bottom">
                    <label class="w3-text-dark-grey"><b>Contraseña</b></label>
                    <input class="w3-input w3-border w3-round" type="password" name="password" placeholder="Ingrese contraseña" required>
                </div>

                <button type="submit" class="w3-btn w3-block w3-round w3-margin-top w3-margin-bottom" id="btnEntrar">
                    <b>ENTRAR</b>
                </button>
            </form>
        </div>

        <!-- Footer -->
        <div class="w3-container w3-light-grey w3-center w3-padding-16 w3-text-grey login-footer">
            Checador remoto
        </div>
    </div>

</body>

</html>