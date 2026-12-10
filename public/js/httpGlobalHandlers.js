(function () {
    let alertaActiva = false;
    let avisoCsrf = null;

    function baseUrl() {
        const url = window.BASE_URL || '/';
        return url.endsWith('/') ? url : url + '/';
    }

    function loginUrl() {
        return new URL('login', baseUrl()).toString();
    }

    function esUrlInterna(input) {
        try {
            const url = input instanceof Request ? input.url : input;
            const destino = new URL(url, window.location.href);
            return destino.origin === window.location.origin;
        } catch (error) {
            return true;
        }
    }

    function mostrarAlerta(titulo, texto, icono, callback) {
        if (alertaActiva) return;
        alertaActiva = true;

        if (window.Swal) {
            Swal.fire({
                title: titulo,
                text: texto,
                icon: icono,
                confirmButtonText: titulo === 'Sesión expirada' ? 'Iniciar sesión' : 'Aceptar',
                allowOutsideClick: false,
            }).then(function () {
                alertaActiva = false;
                if (typeof callback === 'function') callback();
            });
            return;
        }

        alert(titulo + '\n' + texto);
        alertaActiva = false;
        if (typeof callback === 'function') callback();
    }

    function pedirRecargaCsrf() {
        const texto = 'Recargue la página antes de volver a intentar la operación.';
        if (!window.Swal) {
            if (window.confirm(texto)) window.location.reload();
            return;
        }

        if (!avisoCsrf) {
            avisoCsrf = Swal.fire({
                title: 'Recargue la página',
                text: texto,
                icon: 'warning',
                confirmButtonText: 'Recargar',
                allowOutsideClick: false,
                allowEscapeKey: false
            }).then(function (result) {
                avisoCsrf = null;
                if (result.isConfirmed) window.location.reload();
            });
        }
        return avisoCsrf;
    }

    function manejarEstadoHttp(status) {
        if (status === 401) {
            mostrarAlerta(
                'Sesión expirada',
                'Por favor, inicie sesión nuevamente.',
                'warning',
                function () {
                    window.location.href = loginUrl();
                }
            );
            return true;
        }

        if (status === 403) {
            mostrarAlerta(
                'No tiene permiso',
                'No tiene permiso para realizar esta acción.',
                'error'
            );
            return true;
        }

        return false;
    }

    window.manejarEstadoHttpGlobal = manejarEstadoHttp;

    if (window.fetch) {
        const fetchOriginal = window.fetch.bind(window);

        window.fetch = function (input, init) {
            const opciones = Object.assign({}, init || {});

            if (esUrlInterna(input)) {
                const headers = new Headers(
                    opciones.headers || (input instanceof Request ? input.headers : undefined)
                );

                if (!headers.has('X-Requested-With')) {
                    headers.set('X-Requested-With', 'XMLHttpRequest');
                }

                if (!headers.has('Accept')) {
                    headers.set('Accept', 'application/json');
                }

                opciones.headers = headers;
            }

            return fetchOriginal(input, opciones).then(async function (response) {
                if (response.status === 403 && esUrlInterna(input)
                    && response.headers.get('content-type')?.includes('application/json')) {
                    const data = await response.clone().json().catch(() => null);
                    if (data?.code === 'csrf_invalid') {
                        await pedirRecargaCsrf();
                        return response;
                    }
                }
                manejarEstadoHttp(response.status);
                return response;
            });
        };
    }

    if (window.jQuery) {
        jQuery(document).ajaxError(function (event, xhr) {
            if (xhr?.status === 403 && xhr.responseJSON?.code === 'csrf_invalid') {
                pedirRecargaCsrf();
                event.stopImmediatePropagation();
                return;
            }
            if (xhr && manejarEstadoHttp(xhr.status)) {
                event.stopImmediatePropagation();
            }
        });
    }

    if (window.jQuery && jQuery.fn && jQuery.fn.dataTable) {
        jQuery.fn.dataTable.ext.errMode = 'none';

        // DataTables 3 uses native XHR, so jQuery's ajaxError won't see these responses.
        jQuery(document).on('xhr.dt', function (event, settings, json, xhr) {
            if (xhr && manejarEstadoHttp(xhr.status)) {
                event.preventDefault();
            }
        });
    }
})();
