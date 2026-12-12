<?php
$items = match (session()->get('rol')) {
  'USER' => [
    '' => 'Inicio',
    'verificacion-liveness' => 'Verificación con prueba de vida',
    'mis-verificaciones' => 'Mi historial',
    'verificacion-SinLiveness' => 'Verificación sin prueba de vida',
  ],
  'OPERADOR' => [
    'Panel' => 'Inicio',
    'listado-personal' => 'Personal',
    'registro' => 'Registro',
    'verificacion-local' => 'Verificación',
  ],
  'ADMIN' => [
    'Panel' => 'Inicio',
    'listado-personal' => 'Personal',
    'admin/aprobaciones' => 'Aprobaciones',
    'admin/periodos' => 'Periodos',
    'admin/limites-intentos' => 'Límites de intentos',
  ],
  default => [],
};
if ($items !== []) {
  $items['mi-cuenta'] = 'Mi cuenta';
}
$rutaActual = trim(uri_string(), '/');
?>
<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Checador remoto</title>
  <link rel="stylesheet" href="<?= base_url('css/w3.css') ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
  <link rel="stylesheet" href="<?= base_url('css/checador-ui.css') ?>">
</head>

<body class="checador-app">
  <header class="checador-header">
    <div class="ui-shell ui-header-bar">
      <span class="ui-brand">
        <?= $this->include('plantilla/VW_brand_mark') ?>
        Checador remoto
      </span>

      <?php if (session()->get('logged_in')): ?>
        <form method="post" action="<?= base_url('logout') ?>">
          <?= csrf_field() ?>
          <button type="submit" class="ui-logout">
            <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
            Cerrar sesión
          </button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($items !== []): ?>
      <nav class="ui-header-nav" aria-label="Navegación principal">
        <div class="ui-shell ui-nav-links">
          <?php foreach ($items as $ruta => $label): ?>
            <?php $activa = $rutaActual === $ruta || ($ruta !== '' && str_starts_with($rutaActual, $ruta . '/')); ?>
            <a href="<?= base_url($ruta) ?>"<?= $activa ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
          <?php endforeach; ?>
        </div>
      </nav>
    <?php endif; ?>
  </header>

  <main class="checador-main">
    <div class="ui-shell checador-content">
      <?= $this->renderSection('content') ?>
    </div>
  </main>

  <footer class="checador-footer">
    <div class="ui-shell">Checador remoto</div>
  </footer>
</body>

</html>
