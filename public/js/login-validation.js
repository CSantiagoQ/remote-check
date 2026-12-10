(() => {
    const form = document.getElementById('login-form');
    const correo = form.elements.namedItem('email');
    const password = form.elements.namedItem('password');
    const submit = document.getElementById('btnEntrar');
    const error = document.getElementById('login-error');

    function correoError() {
        if (correo.validity.valueMissing) return 'Escribe tu correo electrónico.';
        if (!correo.validity.typeMismatch) return '';

        const partes = correo.value.split('@');
        if (partes.length === 1) return 'Incluye un signo «@» en la dirección de correo electrónico.';
        if (partes.length > 2) return 'La dirección de correo electrónico solo puede contener un signo «@».';
        if (!partes[0]) return 'Escribe la parte de la dirección que va antes del signo «@».';
        if (!partes[1]) return 'Escribe el dominio después del signo «@».';
        if (/\s/.test(correo.value)) return 'La dirección de correo electrónico no puede contener espacios.';
        if (!/^[a-z0-9.!#$%&'*+/=?^_`{|}~-]+$/i.test(partes[0])) {
            return 'Revisa los caracteres antes del signo «@».';
        }
        return 'Revisa el dominio después del signo «@».';
    }

    function clearFeedback() {
        error.textContent = '';
        password.removeAttribute('aria-invalid');
    }

    for (const campo of [correo, password]) {
        campo.addEventListener('input', () => {
            campo.setCustomValidity('');
            clearFeedback();
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submit.disabled) return;

        correo.setCustomValidity(correoError());
        password.setCustomValidity(password.validity.valueMissing ? 'Escribe tu contraseña.' : '');
        if (!form.reportValidity()) return;

        clearFeedback();
        const body = new FormData(form);
        submit.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            if (response.status === 403 && (await response.json()).code === 'csrf_invalid') {
                error.textContent = 'Recarga la página antes de volver a iniciar sesión.';
                return;
            }
            if (!response.ok) throw new Error('Login request failed');

            const result = await response.json();
            if (result.success === true && typeof result.redirect === 'string') {
                window.location.assign(result.redirect);
                return;
            }
            if (result.success !== false || typeof result.message !== 'string') {
                throw new Error('Unexpected login response');
            }

            if (result.code === 'invalid_credentials') {
                // A late response should not clear a new attempt the user is typing.
                if (correo.value !== body.get('email') || password.value !== body.get('password')) return;
                password.value = '';
                password.setAttribute('aria-invalid', 'true');
                password.focus({ preventScroll: true });
            }
            error.textContent = result.message;
        } catch {
            error.textContent = 'No se pudo iniciar sesión. Inténtalo de nuevo.';
        } finally {
            submit.disabled = false;
        }
    });

    // Let the submit handler set Spanish messages before reporting native validity.
    form.noValidate = true;
})();
