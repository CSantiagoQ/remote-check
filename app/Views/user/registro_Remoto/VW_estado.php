<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($titulo) ?> | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <style>
        body {
            background: #f7f7f5;
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 2rem;
        }

        .card {
            max-width: 500px;
            margin: 3rem auto;
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
            padding: 2rem;
            text-align: center;
        }

        .icono {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .exito {
            color: #539738;
        }

        .error {
            color: #a4303c;
        }

        .info {
            color: #1a237e;
        }
    </style>
</head>

<body>
    <div class="card">
        <?php
        $icono = 'fa-circle-info';
        $claseIcono = 'info';
        if ($tipo === 'exito') {
            $icono = 'fa-circle-check';
            $claseIcono = 'exito';
        } elseif ($tipo === 'error') {
            $icono = 'fa-circle-xmark';
            $claseIcono = 'error';
        }
        ?>
        <div class="icono <?= $claseIcono ?>"><i class="fa-solid <?= $icono ?>"></i></div>
        <h2><?= esc($titulo) ?></h2>
        <p><?= esc($mensaje) ?></p>
        <?php if (isset($user)): ?>
            <p><strong>Nombre:</strong> <?= esc($user->cbennombre . ' ' . $user->cbenprimerapellido) ?></p>
        <?php endif; ?>
    </div>
</body>

</html>