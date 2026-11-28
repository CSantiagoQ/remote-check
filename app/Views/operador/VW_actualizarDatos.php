<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<!-- STYLES -->
<style>
    .actualizar-shell {
        max-width: 1000px;
    }

    .actualizar-image-col {
        margin-bottom: 16px;
    }

    .actualizar-preview {
        max-width: 100%;
        max-height: 570px;
        width: auto;
        height: auto;
        object-fit: cover;
    }

    .actualizar-row {
        display: flex;
        flex-wrap: wrap;
        gap: 4%;
    }

    .actualizar-half {
        flex: 1 1 48%;
        max-width: 48%;
    }
</style>

<div class="w3-container w3-padding">
    <div class="w3-content actualizar-shell">
        <div class="w3-card-4 w3-padding w3-round-large">

            <!-- Select de personas (arriba del todo) -->
            <select class="w3-select w3-border w3-margin-bottom" name="persona_id" id="selectPersona">
                <option value="">Seleccione a una persona trabajadora</option>
                <?php if (!empty($personas)): ?>
                    <?php foreach ($personas as $persona): ?>
                        <option value="<?= $persona->id_usuario ?>">
                            <?= esc((string)$persona->cbennombre) ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="">No hay personal disponible</option>
                <?php endif; ?>
            </select>

            <!-- Fila que contiene imagen (izquierda) y datos (derecha) -->
            <div class="w3-row-padding">

                <!-- Columna izquierda: imagen -->
                <div class="w3-col s12 m5 l4 actualizar-image-col">
                    <img id="previewImagen"
                        src="<?= base_url('assets/imagenes/user-icon-holder.webp') ?>"
                        alt="Vista previa"
                        class="w3-border w3-padding actualizar-preview">
                </div>

                <!-- Columna derecha: todos los campos de datos -->
                <div class="w3-col s12 m7 l8">
                    <!-- Fila 1: Nombre completo + Teléfono -->
                    <div class="w3-row w3-margin-top actualizar-row">
                        <div class="w3-col actualizar-half">
                            <label class="w3-text-dark-grey"><b>Nombre completo</b></label>
                            <input type="text" id="nombre" class="w3-input w3-border" readonly>
                        </div>
                        <div class="w3-col actualizar-half">
                            <label class="w3-text-dark-grey"><b>Teléfono</b></label>
                            <input type="text" id="telefono" class="w3-input w3-border" readonly>
                        </div>
                    </div>

                    <!-- Fila 2: Correo electrónico + RFC -->
                    <div class="w3-row w3-margin-top actualizar-row">
                        <div class="w3-col actualizar-half">
                            <label class="w3-text-dark-grey"><b>Correo electrónico</b></label>
                            <input type="email" id="correo" class="w3-input w3-border" readonly>
                        </div>
                        <div class="w3-col actualizar-half">
                            <label class="w3-text-dark-grey"><b>RFC</b></label>
                            <input id="rfc" class="w3-input w3-border" readonly>
                        </div>
                    </div>

                    <!-- Fila 3: Observaciones (editable) + espacio libre -->
                    <div class="w3-row w3-margin-top w3-margin-bottom actualizar-row">
                        <div class="w3-col actualizar-half">
                            <label class="w3-text-dark-grey"><b>Observaciones (editable)</b></label>
                            <input type="text" id="observaciones" class="w3-input w3-border" placeholder="Escribe algo...">
                        </div>
                        <div class="w3-col actualizar-half">
                            <!-- Reservado para futuros campos -->
                        </div>
                    </div>
                </div>
            </div>

        </div>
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