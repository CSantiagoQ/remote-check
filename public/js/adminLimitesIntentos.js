(() => {
    const guardar = document.getElementById('guardar-limites');
    const dialogo = document.getElementById('confirmar-limites');
    if (!guardar || !dialogo || typeof dialogo.showModal !== 'function') return;

    const formulario = guardar.form;
    const password = document.getElementById('confirmacion-password');
    const aplicar = document.getElementById('aplicar-limites');
    const cancelar = document.getElementById('cancelar-limites');
    const error = document.getElementById('confirmar-limites-error');
    const textoAplicar = aplicar.textContent;
    let enviando = false;

    function limpiarError() {
        error.textContent = '';
        password.removeAttribute('aria-invalid');
    }

    function abrirConfirmacion() {
        guardar.type = 'button';
        password.disabled = false;
        aplicar.disabled = false;
        dialogo.showModal();
        password.focus();
    }

    function actualizarEnvio(activo) {
        enviando = activo;
        aplicar.disabled = activo;
        cancelar.disabled = activo;
        password.readOnly = activo;
        aplicar.textContent = activo ? 'Confirmando…' : textoAplicar;
        dialogo.setAttribute('aria-busy', String(activo));
    }

    async function confirmarCambios() {
        if (enviando) return;

        limpiarError();
        const body = new FormData(formulario);
        actualizarEnvio(true);

        let mensaje = 'No se pudo confirmar el guardado. Intente de nuevo.';
        let codigo;
        try {
            const respuesta = await fetch(formulario.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body,
            });
            const resultado = await respuesta.json();
            if (respuesta.ok && resultado.success === true) {
                password.value = '';
                window.location.reload();
                return;
            }

            if (resultado.success === false && typeof resultado.message === 'string') {
                mensaje = resultado.message;
                codigo = resultado.code;
            }
        } catch {
            // Si la respuesta no llega, el servidor no ha confirmado el guardado.
        }

        password.value = '';
        actualizarEnvio(false);
        if (codigo === 'invalid_credentials') {
            password.setAttribute('aria-invalid', 'true');
        }
        error.textContent = mensaje;
        password.focus({ preventScroll: true });
    }

    formulario.addEventListener('submit', (evento) => {
        evento.preventDefault();
        if (!dialogo.open) {
            abrirConfirmacion();
        } else if (evento.submitter === aplicar) {
            void confirmarCambios();
        }
    });

    password.addEventListener('input', limpiarError);
    cancelar.addEventListener('click', () => dialogo.close());
    dialogo.addEventListener('cancel', (evento) => {
        if (enviando) evento.preventDefault();
    });
    dialogo.addEventListener('close', () => {
        limpiarError();
        actualizarEnvio(false);
        password.value = '';
        password.disabled = true;
        aplicar.disabled = true;
        guardar.type = 'submit';
        guardar.focus();
    });

    window.addEventListener('pagehide', () => {
        password.value = '';
        if (dialogo.open) dialogo.close();
    });

    guardar.disabled = false;
    if (error.textContent.trim() !== '') abrirConfirmacion();
})();
