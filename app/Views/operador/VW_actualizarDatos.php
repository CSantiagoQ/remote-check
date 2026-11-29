<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="actualizar-page">
    <header>
        <h1 class="ui-title">Actualizar datos</h1>
        <p class="ui-description">Seleccione a una persona trabajadora para consultar su fotografía y sus datos.</p>
    </header>

    <div class="ui-panel actualizar-panel">
        <div class="ui-field actualizar-selector">
            <label for="selectPersona">Persona trabajadora</label>
            <select class="ui-input" name="persona_id" id="selectPersona">
                <option value="">Seleccione a una persona trabajadora</option>
                <?php if (!empty($personas)): ?>
                    <?php foreach ($personas as $persona): ?>
                        <option value="<?= $persona->id_usuario ?>">
                            <?= esc((string) $persona->cbennombre) ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="">No hay personal disponible</option>
                <?php endif; ?>
            </select>
        </div>
    </div>

    <div class="actualizar-grid">
        <section class="ui-panel actualizar-panel" aria-labelledby="actualizar-foto-titulo">
            <h2 class="ui-section-title" id="actualizar-foto-titulo">Fotografía de referencia</h2>
            <div class="actualizar-preview-frame">
                <img id="previewImagen"
                    src="<?= base_url('assets/imagenes/user-icon-holder.webp') ?>"
                    alt="Vista previa de la fotografía"
                    class="actualizar-preview">
            </div>
        </section>

        <section class="ui-panel actualizar-panel" aria-labelledby="actualizar-datos-titulo">
            <h2 class="ui-section-title" id="actualizar-datos-titulo">Datos de la persona</h2>
            <div class="actualizar-fields">
                <div class="ui-field">
                    <label for="nombre">Nombre completo</label>
                    <input type="text" id="nombre" class="ui-input" readonly>
                </div>
                <div class="ui-field">
                    <label for="telefono">Teléfono</label>
                    <input type="text" id="telefono" class="ui-input" readonly>
                </div>
                <div class="ui-field">
                    <label for="correo">Correo electrónico</label>
                    <input type="email" id="correo" class="ui-input" readonly>
                </div>
                <div class="ui-field">
                    <label for="rfc">RFC</label>
                    <input type="text" id="rfc" class="ui-input" readonly>
                </div>
                <div class="ui-field actualizar-observaciones">
                    <label for="observaciones">Observaciones (editable)</label>
                    <input type="text" id="observaciones" class="ui-input" placeholder="Escribe algo...">
                </div>
            </div>
        </section>
    </div>
</div>

<script type="application/json" id="page-config">
    <?= json_encode([
        'currentUserId' => $userId ?? '',
        'BASE_URL' => base_url(),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
</script>
<script src="<?= base_url('js/pageConfig.js') ?>"></script>
<script src="<?= base_url('js/sweetalert2.all.min.js') ?>"></script>
<script src="<?= base_url('js/httpGlobalHandlers.js') ?>"></script>
<script src="<?= base_url('js/actualizarDatos.js') ?>"></script>

<?= $this->endSection() ?>