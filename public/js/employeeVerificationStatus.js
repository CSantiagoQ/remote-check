(() => {
    const section = document.querySelector('[data-employee-verification]');
    if (!section) return;

    const status = section.querySelector('[data-verification-status]');
    const linkGroup = section.querySelector('[data-verification-link]');
    const link = linkGroup.querySelector('a');
    const duration = section.querySelector('[data-verification-duration]');
    const retryGroup = section.querySelector('[data-verification-retry]');
    const retry = retryGroup.querySelector('button');
    const startUrl = link.getAttribute('href');
    const { statusUrl, historyUrl, loginUrl } = section.dataset;

    const unavailable = {
        message: 'No pudimos consultar el estado de su verificación. Vuelva a intentarlo.',
        retry: true,
    };
    const signIn = {
        message: 'Su sesión terminó. Inicie sesión nuevamente para consultar su estado.',
        action: { href: loginUrl, label: 'Iniciar sesión' },
    };
    const denied = { message: 'No tiene permiso para consultar el estado de esta verificación.' };
    const blockedStates = new Map([
        ['ya_verifico_periodo', {
            message: 'Ya verificó su identidad en este periodo.',
            action: { href: historyUrl, label: 'Ver mi historial' },
        }],
        ['sin_registro', {
            message: 'Aún no tiene una foto de referencia. Pida ayuda al operador de servicio para registrarla.',
        }],
        ['sin_periodo', {
            message: 'No hay un periodo de verificación activo. Consulte esta página cuando se abra el siguiente periodo.',
        }],
        ['limite_intentos', {
            message: 'Ya no tiene intentos disponibles para la verificación remota. Pida ayuda al operador de servicio.',
        }],
        ['acceso_denegado', denied],
    ]);

    function describeState(state) {
        if (state?.permitido === false) return blockedStates.get(state.razon) ?? unavailable;
        const remaining = state?.intentosRestantes;
        if (state?.permitido !== true || !Number.isInteger(remaining) || remaining < 1) return unavailable;

        const attempts = remaining === 1 ? '1 intento disponible' : `${remaining} intentos disponibles`;
        return {
            message: `Verificación pendiente · ${attempts}`,
            action: { href: startUrl, label: 'Iniciar verificación facial' },
            showDuration: true,
        };
    }

    function render(result) {
        const returnFocus = document.activeElement === retry && !result.retry;
        status.textContent = result.message;
        if (result.action) {
            link.setAttribute('href', result.action.href);
            link.textContent = result.action.label;
        }
        linkGroup.hidden = !result.action;
        duration.hidden = !result.showDuration;
        retryGroup.hidden = !result.retry;
        if (returnFocus) (result.action ? link : status).focus();
    }

    let loading = false;

    async function checkStatus({ passive = true } = {}) {
        if (loading) return;
        loading = true;
        linkGroup.hidden = true;
        status.textContent = 'Consultando el estado de su verificación…';
        retry.setAttribute('aria-disabled', 'true');

        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(statusUrl, {
                headers: passive
                    ? { Accept: 'application/json', 'X-Session-Activity': 'passive' }
                    : { Accept: 'application/json' },
                cache: 'no-store',
                signal: controller.signal,
            });
            if (response.status === 401) {
                render(signIn);
            } else if (response.status === 403) {
                render(denied);
            } else {
                render(response.ok ? describeState(await response.json()) : unavailable);
            }
        } catch {
            render(unavailable);
        } finally {
            window.clearTimeout(timeout);
            retry.removeAttribute('aria-disabled');
            loading = false;
        }
    }

    retry.addEventListener('click', () => void checkStatus({ passive: false }));
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) void checkStatus();
    });
    void checkStatus();
})();
