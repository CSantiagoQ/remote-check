<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error | Checador remoto</title>
    <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
    <style>
        body {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            background: #f7f7f5;
            font-family: 'Segoe UI', sans-serif;
        }

        .mensaje {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>

<body>
    <div class="mensaje">
        <h2 class="w3-text-red">Aviso</h2>
        <p><?= esc($mensaje) ?></p>
    </div>
</body>

</html>