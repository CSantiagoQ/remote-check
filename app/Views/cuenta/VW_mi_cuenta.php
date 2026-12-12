<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="cuenta-page">
    <h1 class="ui-title">Mi cuenta</h1>

    <section class="ui-panel cuenta-session" aria-labelledby="cuenta-sesion-titulo">
        <h2 class="ui-section-title" id="cuenta-sesion-titulo">Sesión</h2>
        <p class="ui-description" id="cuenta-sesion-descripcion">
            Esta acción cerrará las sesiones de tu cuenta en todos los dispositivos, incluida esta sesión.
        </p>
        <form method="post" action="<?= base_url('logout-all') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="cuenta-session__logout" aria-describedby="cuenta-sesion-descripcion">
                Cerrar sesión en todos los dispositivos
            </button>
        </form>
    </section>
</div>

<?= $this->endSection() ?>
