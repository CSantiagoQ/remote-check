// Módulo compartido: controladorUI.js
// Componentes de interfaz de usuario reutilizables.

// ----------------------------------------------------------
// Controlador de instrucciones (estabilidad + animación)
// ----------------------------------------------------------
export function crearControladorInstrucciones(linea1, linea2, claseAnimacion = 'cambiando') {
    const ESTABILIDAD = 5;
    let colaObservada = [];
    let bloqueoHasta = 0;
    let instruccionActual = '';
    let temporizadorAnimacion = null;
    let clavePendiente = null;

    function actualizar(l1, l2) {
        const clave = l1 + '|' + l2;
        if (Date.now() < bloqueoHasta) return;
        if (clave === clavePendiente) return;
        if (clave === instruccionActual) {
            colaObservada = [];
            return;
        }

        colaObservada.push(clave);
        if (colaObservada.length > ESTABILIDAD) colaObservada.shift();
        if (colaObservada.length < ESTABILIDAD) return;
        const estable = colaObservada.every(k => k === clave);
        if (!estable) return;

        if (temporizadorAnimacion) {
            clearTimeout(temporizadorAnimacion);
            linea1.classList.remove(claseAnimacion);
            linea2.classList.remove(claseAnimacion);
            clavePendiente = null;
        }

        clavePendiente = clave;
        linea1.classList.add(claseAnimacion);
        linea2.classList.add(claseAnimacion);

        temporizadorAnimacion = setTimeout(() => {
            instruccionActual = clave;
            linea1.innerText = l1;
            linea2.innerText = l2;
            linea1.classList.remove(claseAnimacion);
            linea2.classList.remove(claseAnimacion);
            temporizadorAnimacion = null;
            clavePendiente = null;
            colaObservada = [];
        }, 180);
    }

    function forzar(l1, l2) {
        if (temporizadorAnimacion) {
            clearTimeout(temporizadorAnimacion);
            temporizadorAnimacion = null;
        }
        clavePendiente = null;
        linea1.classList.remove(claseAnimacion);
        linea2.classList.remove(claseAnimacion);
        linea1.innerText = l1;
        linea2.innerText = l2;

        instruccionActual = l1 + '|' + l2;
        colaObservada = [];
        bloqueoHasta = Date.now() + 300;
    }

    function reiniciar() {
        colaObservada = [];
        bloqueoHasta = 0;
        instruccionActual = '';
        clavePendiente = null;
        if (temporizadorAnimacion) {
            clearTimeout(temporizadorAnimacion);
            temporizadorAnimacion = null;
        }
    }

    return { actualizar, forzar, reiniciar };
}

// ----------------------------------------------------------
// Controlador de la barra de progreso
// ----------------------------------------------------------
export function crearControladorBarraProgreso(barraCargaContainer, barraCarga, spanNombre) {
    let intervaloBarra = null;
    let barraIniciada = false;
    let progresoReal = 0;
    let nombreActual = '';

    function establecerNombre(nombre) {
        nombreActual = nombre;
        if (spanNombre) spanNombre.textContent = nombre || 'Usuario';
    }

    function iniciar() {
        if (barraIniciada || !barraCargaContainer || !barraCarga) return;
        barraIniciada = true;
        barraCargaContainer.classList.remove('w3-hide');
        barraCarga.classList.remove('w3-green', 'w3-red');
        barraCarga.classList.add('w3-indigo', 'barra-relleno');
        barraCarga.style.width = '0%';
        progresoReal = 0;
        if (spanNombre) spanNombre.textContent = nombreActual || 'Usuario';
    }

    function reiniciar() {
        clearInterval(intervaloBarra);
        intervaloBarra = null;
        if (barraCargaContainer) barraCargaContainer.classList.add('w3-hide');
        if (barraCarga) {
            barraCarga.style.width = '0%';
            barraCarga.classList.remove('w3-indigo', 'w3-green', 'w3-red');
            barraCarga.classList.add('w3-indigo', 'barra-relleno');
        }
        barraIniciada = false;
        progresoReal = 0;
    }

    function setProgresoObjetivo(porcentaje) {
        if (!barraIniciada) iniciar();
        clearInterval(intervaloBarra);
        if (porcentaje > progresoReal) {
            const incremento = (porcentaje - progresoReal) / 20;
            let temp = progresoReal;
            intervaloBarra = setInterval(() => {
                temp += incremento;
                if (temp >= porcentaje) {
                    temp = porcentaje;
                    clearInterval(intervaloBarra);
                    intervaloBarra = null;
                }
                barraCarga.style.width = temp + '%';
                progresoReal = temp;
            }, 50);
        }
    }

    function completar(exito) {
        clearInterval(intervaloBarra);
        intervaloBarra = null;
        if (!barraCarga) return;
        barraCarga.style.width = '100%';
        barraCarga.classList.remove('w3-indigo');
        barraCarga.classList.add(exito ? 'w3-green' : 'w3-red');
    }

    function estaIniciada() {
        return barraIniciada;
    }

    return { establecerNombre, iniciar, reiniciar, setProgresoObjetivo, completar, estaIniciada };
}

// ----------------------------------------------------------
// Actualizar el óvalo y el fondo exterior según el encuadre
// ----------------------------------------------------------
export function actualizarUI(estado, mascaraOvalo) {
    if (mascaraOvalo.dataset.estadoEncuadre !== estado) {
        mascaraOvalo.dataset.estadoEncuadre = estado;
    }

    if (estado === 'verde') {
        mascaraOvalo.style.setProperty('--color', '#5fc992');
    } else if (estado === 'amarillo') {
        mascaraOvalo.style.setProperty('--color', 'yellow');
    } else {
        mascaraOvalo.style.setProperty('--color', '#ff6363');
    }
    return estado;
}

// ----------------------------------------------------------
// Toast de intentos
// ----------------------------------------------------------
export function crearControladorToast() {
    let toastIntentos = null;

    function mostrar(intentoActual) {
        const texto = `Intento: ${intentoActual}`;
        if (toastIntentos) {
            Swal.update({ title: texto });
            return;
        }
        toastIntentos = Swal.fire({
            position: 'top-end',
            icon: 'info',
            title: texto,
            showConfirmButton: false,
            showCloseButton: true,
            timer: undefined,
            backdrop: false,
            width: 'auto',
            customClass: { popup: 'toast-intentos' }
        });
        toastIntentos.then((result) => {
            if (result.isDismissed) toastIntentos = null;
        });
    }

    function ocultar() {
        if (toastIntentos) {
            toastIntentos.close();
            toastIntentos = null;
        }
    }

    return { mostrar, ocultar };
}

export async function obtenerNombreUsuario(BASE_URL, usuarioId) {
    try {
        const url = `${BASE_URL}usuario/nombre/${usuarioId}`;
        const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
        if (!response.ok) return '';
        const data = await response.json();
        return data.success && data.user_names ? data.user_names : '';
    } catch (error) {
        return '';
    }
}