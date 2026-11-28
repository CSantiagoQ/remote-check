<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de foto | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <style>
        body {
            background: #f7f7f5;
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 2rem;
        }

        .bienvenida {
            max-width: 500px;
            margin: 3rem auto;
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
            padding: 2rem;
            text-align: center;
        }

        .btn-captura {
            background: var(--gris-boton, #333);
            color: white;
            padding: 14px 28px;
            border-radius: 50px;
            font-weight: bold;
            border: none;
            font-size: 1.1rem;
            margin-top: 1.5rem;
            cursor: pointer;
        }
    </style>
</head>

<body>
    <div class="bienvenida">
        <h2>Registro de foto</h2>
        <p>Hola, <strong><?= esc($user->cbennombre . ' ' . $user->cbenprimerapellido) ?></strong></p>
        <p>Utilice el siguiente botón para capturar su fotografía. Siga las instrucciones en pantalla.</p>
        <button id="btnComenzar" class="btn-captura">Comenzar captura</button>
    </div>

    <script type="application/json" id="page-config"><?= json_encode([
        'registroRemotoBienvenidaConfig' => [
            'capturaUrl' => base_url('registro-remoto/captura/' . $token),
        ],
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
    <script src="<?= base_url('js/pageConfig.js') ?>"></script>
    <script src="<?= base_url('js/registroRemotoBienvenida.js') ?>"></script>
</body>

</html>