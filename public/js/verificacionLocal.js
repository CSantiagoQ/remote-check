const BASE_URL = window.BASE_URL;
const usuarioIdEntrada = String(window.currentUserId ?? '').trim();
const usuarioId = /^[1-9]\d*$/.test(usuarioIdEntrada) ? usuarioIdEntrada : '';
const pantalla = document.querySelector('[data-presencial]');
const video = document.getElementById('video');
const captura = document.getElementById('captura');
const indicacion = document.getElementById('indicacion');
const detalle = document.getElementById('detalle');
const similitud = document.getElementById('similitud');
const listaCondiciones = document.getElementById('condiciones');
const datosCaptura = document.getElementById('datos-captura');
const intentos = document.getElementById('intentosVerificacion');
const acciones = document.getElementById('acciones');
const boton = document.getElementById('btnAbrirCamara');
const enlaceComprobante = document.getElementById('verComprobante');
const enlaceRegistro = document.getElementById('registrarFoto');
const enlaceVolver = document.getElementById('volverVerificacion');

import { iniciarDetector } from './detectorCara.js';
import { crearControladorInstrucciones } from './controladorUI.js';
import { crearIndicadorCondiciones } from './condicionesCaptura.js';
import { prepararCamaraLocal, detenerCamara, capturarBlobEstandarizado } from './utilidadesCamara.js';
import { evaluarPosicion, acercarse, calcularPitch, miradaDelante } from './utilidadesGeometria.js';
import { crearEvaluadorOjos } from './aperturaOjos.js';

const controlador = crearControladorInstrucciones(document.getElementById('linea1'), document.getElementById('linea2'), 'presencial__linea--cambiando');
const condiciones = crearIndicadorCondiciones(listaCondiciones.children);
const evaluadorOjos = crearEvaluadorOjos();

const Frames_para_Verificacion = 15;
const GENEROS = { Male: 'Masculino', Female: 'Femenino' };
let framesVerificacion = 0;
let verificacionEnCurso = false;
let iniciando = false;
let detenerDetector = null;
let alPulsarBoton = iniciar;

boton.addEventListener('click', () => alPulsarBoton());
document.getElementById('verInstrucciones').addEventListener('click', conservarPosicionAcciones);

function mostrarEstado(fase, linea1, linea2, mensaje = '', opciones = {}) {
    const teniaFoco = acciones.contains(document.activeElement);
    pantalla.dataset.fase = fase;
    controlador.forzar(linea1, linea2);
    detalle.textContent = mensaje;

    boton.hidden = !opciones.boton;
    if (opciones.boton) boton.textContent = opciones.boton;
    alPulsarBoton = opciones.alPulsar ?? iniciar;
    mostrarEnlace(enlaceComprobante, opciones.comprobante);
    mostrarEnlace(enlaceRegistro, opciones.registro);
    enlaceVolver.hidden = !opciones.volver;

    if (teniaFoco) indicacion.focus({ preventScroll: true });
}

function mostrarEnlace(enlace, url) {
    enlace.hidden = !url;
    if (url) enlace.href = url;
    else enlace.removeAttribute('href');
}

async function consultarEstadoLocal() {
    const respuesta = await fetch(`${BASE_URL}rekognition/estado-verificacion/${usuarioId}?tipo=local`, {
        cache: 'no-store'
    });
    if (respuesta.status === 401 || respuesta.status === 403) return null;
    if (!respuesta.ok) throw new Error('Estado de verificación no disponible');

    const estado = await respuesta.json();
    if (typeof estado?.permitido !== 'boolean') throw new Error('Estado de verificación no válido');
    if (estado.permitido && (
        !Number.isInteger(estado.intentosRestantes) || !Number.isInteger(estado.maxIntentos) ||
        estado.intentosRestantes <= 0 || estado.intentosRestantes > estado.maxIntentos
    )) {
        throw new Error('Número de intentos no válido');
    }
    return estado;
}

function actualizarIntentos(estado) {
    intentos.textContent = estado?.permitido
        ? `Intentos disponibles: ${estado.intentosRestantes} de ${estado.maxIntentos}`
        : '';
}

function mostrarNoDisponible() {
    actualizarIntentos(null);
    mostrarEstado('bloqueo', 'Verificación', 'no disponible', 'Vuelva al listado.', { volver: true });
}

function mostrarVerificacionBloqueada(estado, motivoPrevio = '') {
    const titulos = {
        sin_registro: ['Sin foto', 'de referencia'],
        limite_intentos_locales: ['Sin intentos', 'disponibles']
    };
    const [linea1, linea2] = titulos[estado.razon] ?? ['Verificación', 'no disponible'];
    const mensaje = estado.mensaje || 'No se puede iniciar otra verificación.';

    actualizarIntentos(null);
    mostrarEstado('bloqueo', linea1, linea2, motivoPrevio && motivoPrevio !== mensaje ? `${motivoPrevio} ${mensaje}` : mensaje, {
        registro: estado.razon === 'sin_registro' ? estado.redirect : null,
        volver: true
    });
}

async function iniciar() {
    if (iniciando) return;
    if (!usuarioId) {
        mostrarEstado('bloqueo', 'Falta seleccionar', 'a una persona', 'Seleccione a una persona desde el listado de personal.', { volver: true });
        return;
    }

    iniciando = true;
    pantalla.toggleAttribute('data-con-captura', false);
    let preparandoCamara = false;
    mostrarEstado('consultando', 'Consultando', 'disponibilidad', 'Preparando la verificación facial.');

    try {
        const estado = await consultarEstadoLocal();
        if (!estado) {
            mostrarNoDisponible();
            return;
        }
        if (!estado.permitido) {
            mostrarVerificacionBloqueada(estado);
            return;
        }

        actualizarIntentos(estado);
        preparandoCamara = true;
        mostrarEstado('activando', 'Activando', 'cámara…', 'Permita el acceso si el navegador lo solicita.');
        await prepararCamaraLocal(video);
        iniciarEvaluacion();
    } catch (error) {
        cerrarCaptura();
        mostrarEstado(
            'error', 'No se pudo', preparandoCamara ? 'activar la cámara' : 'iniciar la verificación',
            preparandoCamara ? error.message : 'No se pudo consultar si la verificación está disponible. Verifique la conexión y reintente.',
            { boton: 'Reintentar', volver: true }
        );
    } finally {
        iniciando = false;
    }
}

function iniciarEvaluacion() {
    verificacionEnCurso = false;
    framesVerificacion = 0;
    evaluadorOjos.reiniciar();
    condiciones.forzar(0);
    mostrarEstado('guiando', 'Coloque el rostro', 'entre las marcas');
    pantalla.querySelector('.presencial__retrato').scrollIntoView({ block: 'nearest' });

    detenerDetector = iniciarDetector(video, {
        onDetect: (deteccion) => {
            if (verificacionEnCurso || !deteccion.landmarks) return;

            const distanciaActual = acercarse(deteccion.landmarks);
            if (distanciaActual <= 240) {
                falloValidacion(0, 'Acérquese', 'a la cámara');
                return;
            }
            if (distanciaActual >= 280) {
                falloValidacion(0, 'Aléjese', 'de la cámara');
                return;
            }

            if (evaluarPosicion(deteccion.landmarks, video.videoWidth, video.videoHeight) !== 'verde') {
                falloValidacion(1, 'Coloque su cabeza', 'en el centro');
                return;
            }

            if (!miradaDelante(deteccion.landmarks)) {
                falloValidacion(2, 'Gire la cabeza', 'hacia el frente');
                return;
            }

            const pitch = calcularPitch(deteccion.landmarks);
            if (pitch <= 0.5) {
                falloValidacion(3, 'Incline la cabeza', 'hacia abajo');
                return;
            }
            if (pitch >= 0.8) {
                falloValidacion(3, 'Incline la cabeza', 'hacia arriba');
                return;
            }

            const ojos = evaluadorOjos.evaluar(deteccion.landmarks);
            if (!ojos.abiertos) {
                falloValidacion(4, 'Abra los ojos', 'y mire a la cámara');
                return;
            }

            condiciones.actualizar(5);
            controlador.actualizar('Mantenga', 'la posición');
            framesVerificacion++;

            if (framesVerificacion >= Frames_para_Verificacion && ojos.abiertosEnCuadro) {
                verificacionEnCurso = true;
                condiciones.forzar(5);
                void verificarIdentidad();
            }
        },
        onNoDetect: () => {
            if (verificacionEnCurso) return;
            condiciones.actualizar(0);
            controlador.actualizar('Buscando', 'rostro…');
        }
    });
}

function falloValidacion(cumplidas, linea1, linea2) {
    condiciones.actualizar(cumplidas);
    controlador.actualizar(linea1, linea2);
    framesVerificacion = 0;
}

function cerrarCaptura() {
    detenerDetector?.();
    detenerDetector = null;
    detenerCamara(video);
}

async function mostrarCaptura(blob) {
    const imagen = await createImageBitmap(blob);
    captura.getContext('2d').drawImage(imagen, 0, 0, captura.width, captura.height);
    imagen.close();
    pantalla.toggleAttribute('data-con-captura', true);
}

async function verificarIdentidad() {
    let data;
    try {
        const blob = await capturarBlobEstandarizado(video);
        await mostrarCaptura(blob);
        mostrarEstado('comparando', 'Comparando', 'identidad…', 'La captura se compara con la fotografía de referencia.');
        cerrarCaptura();

        const formData = new FormData();
        formData.append('foto_test', blob, 'verificacion.png');
        formData.append('user_id', usuarioId);

        const respuesta = await fetch(`${BASE_URL}rekognition/verificar-1a1-presencial`, {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': window.csrfHash,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        if (respuesta.status === 401 || respuesta.status === 403) {
            mostrarNoDisponible();
            return;
        }
        if (!respuesta.ok) throw new Error('Respuesta de verificación no disponible');

        data = await respuesta.json();
        if (typeof data?.success !== 'boolean') throw new Error('Respuesta de verificación no válida');
        if (data.csrf_token) window.csrfHash = data.csrf_token;
    } catch (error) {
        console.error('No se pudo confirmar el resultado de la verificación:', error);
        cerrarCaptura();
        await recuperarVerificacion('error', 'No se pudo confirmar', 'el resultado', 'No recibimos un resultado válido.');
        return;
    }

    if (data.success) {
        mostrarIdentidadConfirmada(data);
    } else if (data.razon === 'no_coincide') {
        await recuperarVerificacion('fallo', 'El rostro', 'no coincide', 'Compruebe que la persona frente a usted es la del expediente.');
    } else if (data.razon === 'aws') {
        await recuperarVerificacion('error', 'Servicio', 'no disponible', data.message);
    } else {
        await recuperarVerificacion('error', 'No se completó', 'la verificación', data.message || 'No se pudo completar la verificación.');
    }
}

function mostrarIdentidadConfirmada(data) {
    const porcentaje = (valor) => Number.isFinite(Number(valor)) ? `${Number(valor).toFixed(2)} %` : 'N/A';
    const rostro = data.detalles_rostro;
    if (rostro) {
        const valores = {
            brillo: porcentaje(rostro.brillo),
            calidad: porcentaje(rostro.calidad_imagen),
            edad: rostro.edad_estimada,
            genero: GENEROS[rostro.genero] ?? rostro.genero,
            sonrisa: rostro.sonrisa
        };
        datosCaptura.querySelectorAll('[data-dato]').forEach((dato) => { dato.textContent = valores[dato.dataset.dato]; });
    }
    datosCaptura.hidden = !rostro;
    similitud.textContent = data.similitud ? `${data.similitud} de similitud` : 'Coincide';
    actualizarIntentos(null);
    mostrarEstado(
        'exito', 'Identidad', 'confirmada',
        'La captura coincide con la fotografía de referencia.' + (data.pdf_url ? '' : ' No se pudo generar el comprobante.'),
        { comprobante: data.pdf_url, volver: true }
    );
}

async function recuperarVerificacion(fase, linea1, linea2, mensaje) {
    mostrarEstado(fase, linea1, linea2, mensaje);
    intentos.textContent = 'Consultando intentos…';

    let estado;
    try {
        estado = await consultarEstadoLocal();
    } catch (error) {
        actualizarIntentos(null);
        mostrarEstado(fase, linea1, linea2, `${mensaje} No se pudieron consultar los intentos disponibles. Verifique la conexión.`, {
            boton: 'Consultar intentos de nuevo',
            alPulsar: () => recuperarVerificacion(fase, linea1, linea2, mensaje),
            volver: true
        });
        return;
    }

    if (!estado) {
        mostrarNoDisponible();
        return;
    }
    if (estado.permitido) {
        actualizarIntentos(estado);
        mostrarEstado(fase, linea1, linea2, mensaje, { boton: 'Reintentar', volver: true });
        return;
    }
    if (estado.razon === 'limite_intentos_locales') {
        intentos.textContent = 'Sin intentos disponibles';
        mostrarEstado(fase, linea1, linea2, `${mensaje} ${estado.mensaje}`, { volver: true });
        return;
    }
    mostrarVerificacionBloqueada(estado, mensaje);
}

function conservarPosicionAcciones(evento) {
    const estado = pantalla.querySelector('.presencial__estado');
    if (getComputedStyle(estado).display === 'contents') return;

    const abiertas = evento.currentTarget.parentElement.open;
    const separacion = pantalla.querySelector('.presencial__pie').getBoundingClientRect().top
        - pantalla.querySelector('.presencial__mensaje').getBoundingClientRect().bottom;
    estado.style.justifyContent = abiertas ? '' : 'flex-start';
    estado.style.gap = abiertas ? '' : `${separacion}px`;
}
