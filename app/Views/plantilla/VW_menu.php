<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Checador remoto</title>

  <!-- CSS principal -->
  <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">

  <style>
    :root {
      --tinto-oscuro: #4A1F25;
      --tinto-medio: #6C2F36;
      --tinto-claro: #F6F4F2;
      --gris-oscuro: #2F343A;
      --gris-medio: #5E666D;
      --gris-claro: #F7F7F5;
      --blanco: #FFFFFF;
      --borde: #D9D3CC;
      --badge-exito: #539738;
      --badge-fallo: #a4303c;
      --gris-boton: #333333;
      --gris-oscuro-hover: #1A1A1A;
    }

    .contenido-margen {
      margin-top: 1rem;
    }

    body {
      margin: 0;
      font-family: 'Segoe UI', Tahoma, sans-serif;
      background: linear-gradient(180deg, var(--gris-claro), var(--tinto-claro));
      color: var(--gris-oscuro);
    }

    body.w3-container {
      padding-inline: 0;
    }

    .checador-header {
      background: linear-gradient(90deg, var(--gris-oscuro), var(--tinto-oscuro));
      color: #fff;
    }

    .checador-header .w3-button {
      color: #fff !important;
    }

    .checador-header .w3-button:hover,
    .checador-header .w3-button:focus {
      background: var(--tinto-medio) !important;
      color: #fff !important;
    }

    .checador-main {
      background: linear-gradient(180deg, #faf9f7, var(--tinto-claro));
      min-height: calc(100vh - 112px);
    }

    .checador-footer {
      background: var(--gris-oscuro);
      color: #fff;
    }

    .logout-btn {
      background: var(--tinto-medio) !important;
      color: #fff !important;
      border-left: 1px solid rgba(255, 255, 255, 0.08);
    }

    .logout-btn:hover,
    .logout-btn:focus {
      background: var(--tinto-oscuro) !important;
      color: #fff !important;
    }
  </style>

</head>

<body class="w3-container">
  <header>
    <!-- Menú principal w3-top  -->
    <div class="w3-bar w3-large checador-header">

      <?php if (session()->get('rol') === 'USER'): ?>
        <a href="<?= base_url('') ?>" class="w3-bar-item w3-button"><i class="fa-solid fa-house"></i></a>
        <a href="<?= base_url('verificacion-liveness') ?>" class="w3-bar-item w3-button">Verificación Con Liveness</a>
        <a href="<?= base_url('mis-verificaciones') ?>" class="w3-bar-item w3-button">Mi Historial de Verificaciones</a>
        <a href="<?= base_url('verificacion-SinLiveness') ?>" class="w3-bar-item w3-button">Verificación Sin Liveness</a>
      <?php endif; ?>

      <?php if (session()->get('rol') === 'OPERADOR'): ?>
        <a href="<?= base_url('Panel') ?>" class="w3-bar-item w3-button"><i class="fa-solid fa-house"></i></a>
        <a href="<?= base_url('listado-personal') ?>" class="w3-bar-item w3-button">Personal</a>
        <a href="<?= base_url('registro') ?>" class="w3-bar-item w3-button">Registro</a>
        <a href="<?= base_url('verificacion-local') ?>" class="w3-bar-item w3-button">Verificación</a>
      <?php endif; ?>

      <?php if (session()->get('rol') === 'ADMIN'): ?>
        <a href="<?= base_url('Panel') ?>" class="w3-bar-item w3-button"><i class="fa-solid fa-house"></i></a>
        <a href="<?= base_url('listado-personal') ?>" class="w3-bar-item w3-button">Personal</a>
        <a href="<?= base_url('admin/aprobaciones') ?>" class="w3-bar-item w3-button">Aprobaciones</a>
        <a href="<?= base_url('admin/periodos') ?>" class="w3-bar-item w3-button">Periodos</a>
      <?php endif; ?>

      <?php if (session()->get('logged_in')): ?>
        <a href="<?= base_url('logout') ?>" class="w3-bar-item w3-button w3-right logout-btn"><i class="fa-solid fa-arrow-right-from-bracket"></i></a>
      <?php endif; ?>
    </div>
  </header>

  <main class="checador-main">
    <div class="w3-container w3-padding-32">
      <!-- Contenido dinámico -->
      <?= $this->renderSection('content') ?>
    </div>
  </main>
  <br>
  <footer class="w3-padding checador-footer">
    <div class="w3-center w3-small">
      Checador remoto
    </div>
  </footer>
</body>

</html>