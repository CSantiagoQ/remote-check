<?= $this->extend('plantilla/VW_menu') ?>
<?= $this->section('content') ?>

<div class="limites-intentos-page">
    <header>
        <h1 class="ui-title">Límites de intentos</h1>
        <p class="ui-description">Configure cuántos intentos fallidos puede acumular una persona en el periodo activo.</p>
    </header>

    <section class="ui-panel limites-intentos-panel" aria-labelledby="limites-titulo">
        <h2 class="ui-section-title" id="limites-titulo">Verificación facial</h2>

        <?php if ($errorCarga !== null): ?>
            <p class="limites-intentos-notice" role="alert"><?= esc($errorCarga) ?></p>
        <?php else: ?>
            <?php if (!empty($resultado['guardado'])): ?>
                <p class="limites-intentos-notice" role="status">Se guardaron los límites de intentos.</p>
            <?php elseif (!empty($resultado['errores'])): ?>
                <p class="limites-intentos-notice" role="alert">No se guardaron los cambios. Revise los campos indicados.</p>
            <?php endif; ?>

            <p class="ui-description" id="limites-rango">Ingrese un número entero entre <?= esc((string) $minIntentos) ?> y <?= esc((string) $maxIntentos) ?> en cada campo.</p>
            <form class="limites-intentos-form" method="post" action="<?= esc(base_url('admin/limites-intentos'), 'attr') ?>" aria-describedby="limites-rango">
                <?= csrf_field() ?>
                <?php
                $campos = [
                    'max_intentos_remotos' => [
                        'etiqueta' => 'Verificación remota',
                        'ayuda' => 'Incluye la verificación de autoservicio y el registro por enlace. Cada flujo cuenta sus fallos por separado.',
                    ],
                    'max_intentos_locales' => [
                        'etiqueta' => 'Verificación presencial',
                        'ayuda' => 'Aplica a la verificación que realiza el personal operador.',
                    ],
                ];
                ?>
                <div class="limites-intentos-fields">
                    <?php foreach ($campos as $campo => $detalle): ?>
                        <?php
                        $error = $resultado['errores'][$campo] ?? null;
                        $valor = $error !== null ? '' : ($resultado['valores'][$campo] ?? $configuracion->$campo);
                        $campoId = str_replace('_', '-', $campo);
                        $descripcion = $campoId . '-ayuda' . ($error !== null ? ' ' . $campoId . '-error' : '');
                        ?>
                        <div class="ui-field">
                            <label for="<?= esc($campoId, 'attr') ?>"><?= esc($detalle['etiqueta']) ?></label>
                            <input class="ui-input"
                                id="<?= esc($campoId, 'attr') ?>" name="<?= esc($campo, 'attr') ?>"
                                type="number" inputmode="numeric" step="1"
                                min="<?= esc((string) $minIntentos, 'attr') ?>" max="<?= esc((string) $maxIntentos, 'attr') ?>"
                                value="<?= esc((string) $valor, 'attr') ?>" aria-describedby="<?= esc($descripcion, 'attr') ?>"
                                <?= $error !== null ? 'aria-invalid="true" ' : '' ?>required>
                            <small id="<?= esc($campoId . '-ayuda', 'attr') ?>"><?= esc($detalle['ayuda']) ?></small>
                            <?php if ($error !== null): ?>
                                <small class="limites-intentos-error" id="<?= esc($campoId . '-error', 'attr') ?>"><?= esc($error) ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="ui-description" id="limites-efecto">Los nuevos límites se aplican a las siguientes verificaciones sin reiniciar los intentos ya registrados.</p>
                <button class="ui-primary-button" type="submit" id="guardar-limites" aria-describedby="limites-efecto" aria-haspopup="dialog" disabled>Guardar cambios</button>
                <noscript><p class="ui-description">Active JavaScript para confirmar y guardar los cambios.</p></noscript>

                <dialog class="ui-panel limites-intentos-dialog" id="confirmar-limites"
                    aria-labelledby="confirmar-limites-titulo" aria-describedby="confirmar-limites-ayuda">
                    <div class="limites-intentos-dialog-content">
                        <header>
                            <h2 class="ui-section-title" id="confirmar-limites-titulo">¿Confirmar cambios?</h2>
                            <p class="ui-description" id="confirmar-limites-ayuda">Ingrese su contraseña actual para aplicar los nuevos límites.</p>
                        </header>
                        <div>
                            <div class="ui-field">
                                <label for="confirmacion-password">Contraseña actual</label>
                                <input class="ui-input" type="password" id="confirmacion-password" name="confirmacion_password"
                                    autocomplete="current-password" aria-describedby="confirmar-limites-error"
                                    <?= ($resultado['codigoConfirmacion'] ?? '') === 'invalid_credentials' ? 'aria-invalid="true" ' : '' ?>required disabled>
                            </div>
                            <p class="limites-intentos-dialog-error" id="confirmar-limites-error" role="alert"><?= esc($resultado['errorConfirmacion'] ?? '') ?></p>
                        </div>
                        <div class="limites-intentos-dialog-actions">
                            <button class="limites-intentos-cancel" type="button" id="cancelar-limites">Cancelar</button>
                            <button class="ui-primary-button" type="submit" id="aplicar-limites" disabled>Confirmar cambios</button>
                        </div>
                    </div>
                </dialog>
            </form>
            <script src="<?= esc(base_url('js/adminLimitesIntentos.js'), 'attr') ?>" defer></script>
        <?php endif; ?>
    </section>
</div>

<?= $this->endSection() ?>
