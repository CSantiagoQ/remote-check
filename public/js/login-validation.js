(() => {
    const form = document.getElementById('login-form');
    const correo = form.elements.namedItem('correo');
    const password = form.elements.namedItem('password');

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

    for (const campo of [correo, password]) {
        campo.addEventListener('input', () => campo.setCustomValidity(''));
    }

    form.addEventListener('submit', (event) => {
        correo.setCustomValidity(correoError());
        password.setCustomValidity(password.validity.valueMissing ? 'Escribe tu contraseña.' : '');
        if (!form.reportValidity()) event.preventDefault();
    });

    // Let the submit handler set Spanish messages before reporting native validity.
    form.noValidate = true;
})();
