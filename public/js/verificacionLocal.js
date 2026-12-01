const BASE_URL = window.BASE_URL;
const usuarioIdEntrada = String(window.currentUserId ?? '').trim();
const usuarioId = /^[1-9]\d*$/.test(usuarioIdEntrada) ? usuarioIdEntrada : '';
const video = document.getElementById("video");
const boton = document.getElementById("btnAbrirCamara");
const uiInicio = document.getElementById("uiInicio");
const mascaraOvalo = document.querySelector(".mascaraOvalo");
const linea1 = document.getElementById("linea1");
const linea2 = document.getElementById("linea2");
const barraCargaContainer = document.getElementById('barraCargaContainer');
const barraCarga = document.getElementById('barraCarga');
const spanNombre = document.getElementById('nombreUsuarioBarra');
const intentos = document.getElementById('intentosVerificacion');
const enlaceVolver = document.getElementById('volverVerificacion');

import { iniciarDetector } from './detectorCara.js';
import { crearControladorInstrucciones, crearControladorBarraProgreso, actualizarUI, obtenerNombreUsuario } from './controladorUI.js';
import { prepararCamaraLocal, detenerCamara, configurarOverlay, capturarBlobEstandarizado } from './utilidadesCamara.js';
import { calcularEAR, evaluarPosicion, acercarse, calcularPitch, miradaDelante } from './utilidadesGeometria.js';

// Controladores e instancias
const controlador = crearControladorInstrucciones(linea1, linea2);
const barraProgreso = crearControladorBarraProgreso(barraCargaContainer, barraCarga, spanNombre);

const Frames_para_Verificacion = 15;
let framesVerificacion = 0;
let EAR_BASE = null;
let muestrasEAR = [];
let framesParpadeo = 0;
let verificacionEnCurso = false;
let pasoActual = 0;

boton.addEventListener("click", iniciar);

async function consultarEstadoLocal() {
    const respuesta = await fetch(`${BASE_URL}rekognition/estado-verificacion/${usuarioId}?tipo=local`, {
        cache: 'no-store'
    });
    // El manejador global ya muestra los avisos de acceso.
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
        : estado?.razon === 'limite_intentos_locales' ? 'Sin intentos disponibles' : '';
}

function volverAlListado() {
    detenerCamara(video);
    window.location.href = BASE_URL + 'listado-personal';
}

async function ofrecerRecuperacion(titulo, mensaje, accion = 'Reintentar') {
    const resultado = await Swal.fire({
        title: titulo,
        text: mensaje,
        icon: 'warning',
        confirmButtonText: accion,
        showCancelButton: true,
        cancelButtonText: 'Volver al listado',
        allowOutsideClick: false
    });

    if (resultado.dismiss === Swal.DismissReason.cancel) volverAlListado();
    return resultado.isConfirmed;
}

async function mostrarVerificacionBloqueada(estado, motivoPrevio) {
    const sinFoto = estado.razon === 'sin_registro';
    const puedeRegistrar = Boolean(sinFoto && estado.redirect);
    const mensaje = estado.mensaje || 'No se puede iniciar otra verificación.';
    const resultado = await Swal.fire({
        title: sinFoto ? 'Sin foto de referencia' : 'Verificación no disponible',
        text: motivoPrevio && motivoPrevio !== mensaje ? motivoPrevio + ' ' + mensaje : mensaje,
        icon: 'warning',
        confirmButtonText: puedeRegistrar ? 'Registrar foto' : 'Volver al listado',
        showCancelButton: puedeRegistrar,
        cancelButtonText: 'Volver al listado',
        allowOutsideClick: false
    });

    if (resultado.isConfirmed && puedeRegistrar) {
        window.location.href = estado.redirect;
    } else if (resultado.isConfirmed || resultado.dismiss === Swal.DismissReason.cancel) {
        volverAlListado();
    }
}

async function iniciar() {
    if (boton.disabled) return;
    if (!usuarioId) {
        Swal.fire({
            title: 'Falta seleccionar a una persona',
            text: 'Seleccione a una persona desde el listado de personal.',
            icon: 'error'
        });
        return;
    }

    boton.disabled = true;
    controlador.forzar('Consultando disponibilidad', 'Preparando la verificación facial');
    let preparandoCamara = false;
    let reintentar = false;

    try {
        const estado = await consultarEstadoLocal();
        actualizarIntentos(estado);
        if (!estado) return;
        if (!estado.permitido) {
            await mostrarVerificacionBloqueada(estado);
            return;
        }

        preparandoCamara = true;
        controlador.forzar('Activando cámara…', 'Permita el acceso si el navegador lo solicita.');
        await prepararCamaraLocal(video);
        uiInicio.classList.add('oculto');
        mascaraOvalo.style.visibility = 'visible';
        barraProgreso.reiniciar();
        obtenerNombreUsuario(BASE_URL, usuarioId).then(barraProgreso.establecerNombre);
        iniciarEvaluacion();
    } catch (error) {
        detenerCamara(video);
        mascaraOvalo.style.visibility = 'hidden';
        uiInicio.classList.remove('oculto');
        controlador.forzar('No se pudo iniciar la verificación', 'Revise el aviso para continuar.');
        reintentar = await ofrecerRecuperacion(
            preparandoCamara ? 'No se pudo activar la cámara' : 'No se pudo iniciar la verificación',
            preparandoCamara ? error.message : 'No se pudo consultar si la verificación está disponible. Verifique la conexión y reintente.'
        );
    } finally {
        if (!video.srcObject) {
            boton.disabled = false;
            controlador.forzar('Validación de identidad', 'Lista para comparar');
        }
    }

    if (reintentar) void iniciar();
}

function iniciarEvaluacion() {
    const canvas = document.getElementById('overlay');
    const overlay = configurarOverlay(video, canvas);
    const ctx = canvas.getContext('2d');

    controlador.forzar('Encuadre el rostro', 'Coloque el rostro dentro del óvalo.');

    iniciarDetector(video, {
        onDetect: async (deteccion) => {
            ctx.clearRect(0, 0, canvas.width, canvas.height);

            if (verificacionEnCurso) return;

            if (deteccion.landmarks) {
                overlay.drawDetection(deteccion, ctx);

                const distanciaActual = acercarse(deteccion.landmarks);
                const pitch = calcularPitch(deteccion.landmarks);
                const centrado = actualizarUI(evaluarPosicion(deteccion.landmarks, video.videoWidth, video.videoHeight), mascaraOvalo) === "verde";

                if (centrado && !barraProgreso.estaIniciada()) {
                    barraProgreso.iniciar();
                }

                // 1. Distancia a la cámara
                if (distanciaActual <= 240) {
                    falloValidacion("Acérquese", "a la cámara");
                    return;
                }
                if (distanciaActual >= 280) {
                    falloValidacion("Aléjese", "de la cámara");
                    return;
                }
                if (pasoActual < 1) {
                    pasoActual = 1;
                    barraProgreso.setProgresoObjetivo(20);
                }

                // 2. Centrado en el óvalo
                if (!centrado) {
                    falloValidacion("Coloque su cabeza", "en el centro del óvalo");
                    return;
                }
                if (pasoActual < 2) {
                    pasoActual = 2;
                    barraProgreso.setProgresoObjetivo(40);
                }

                // 3. Mirada al frente
                if (!miradaDelante(deteccion.landmarks)) {
                    falloValidacion("Gire la cabeza", "hacia el frente");
                    return;
                }
                if (pasoActual < 3) {
                    pasoActual = 3;
                    barraProgreso.setProgresoObjetivo(60);
                }

                // 4. Inclinación vertical
                if (pitch <= 0.5) {
                    falloValidacion("Incline la cabeza", "hacia abajo");
                    return;
                }
                if (pitch >= 0.8) {
                    falloValidacion("Incline la cabeza", "hacia arriba");
                    return;
                }
                if (pasoActual < 4) {
                    pasoActual = 4;
                    barraProgreso.setProgresoObjetivo(80);
                }

                // 5. Ojos abiertos
                if (!EAR_BASE) {
                    falloValidacion("Abra los ojos", "y mire a la cámara");
                    evaluarOjoAbierto(deteccion.landmarks);
                    return;
                }
                if (pasoActual < 5) {
                    pasoActual = 5;
                    barraProgreso.setProgresoObjetivo(90);
                }

                framesVerificacion++;

                // 6. Verificar cuando se alcancen los cuadros estables
                if (!verificacionEnCurso && framesVerificacion >= Frames_para_Verificacion) {
                    verificacionEnCurso = true;
                    framesVerificacion = 0;
                    controlador.forzar("Comparando", "identidad...");
                    await verificarIdentidad();
                }
            }
        },
        onNoDetect: () => {
            if (verificacionEnCurso) return;
            controlador.actualizar("Buscando", "rostro...");
        }
    });
}

function evaluarOjoAbierto(landmarks) {
    const leftEye = landmarks.getLeftEye();
    const rightEye = landmarks.getRightEye();
    const EAR = (calcularEAR(leftEye) + calcularEAR(rightEye)) / 2.0;
    calibrarEAR(EAR);

    if (!EAR_BASE) {
        evaluarOjoAbierto(landmarks);
        return;
    }

    const caida = (EAR_BASE - EAR) / EAR_BASE;
    if (caida > 0.05) {
        framesParpadeo++;
    } else {
        framesParpadeo = 0;
    }
    return framesParpadeo >= 3;
}

function calibrarEAR(valor) {
    if (EAR_BASE !== null) return;
    muestrasEAR.push(valor);
    if (muestrasEAR.length > 25) muestrasEAR.shift();
    if (muestrasEAR.length < 15) return;

    const recientes = muestrasEAR.slice(-15);
    const promedio = recientes.reduce((a, b) => a + b, 0) / 15;
    const max = Math.max(...recientes);
    const min = Math.min(...recientes);
    const variacion = (max - min) / promedio;

    if (promedio > 0.25 && variacion < 0.05) {
        EAR_BASE = promedio;
        muestrasEAR = [];
    }
}

async function verificarIdentidad() {
    let data;
    try {
        const blob = await capturarBlobEstandarizado(video);
        const formData = new FormData();
        formData.append('foto_test', blob, 'verificacion.png');
        formData.append('target_id', usuarioId);

        const url = `${BASE_URL}rekognition/verificar-1a1-presencial`;
        const respuesta = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': window.csrfHash,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        if (respuesta.status === 401 || respuesta.status === 403) {
            actualizarIntentos(null);
            cerrarVerificacion('Verificación no disponible', 'Vuelva al listado.');
            return;
        }
        if (!respuesta.ok) throw new Error('Respuesta de verificación no disponible');

        data = await respuesta.json();
        if (typeof data?.success !== 'boolean') throw new Error('Respuesta de verificación no válida');
        if (data.csrf_token) window.csrfHash = data.csrf_token;
    } catch (error) {
        console.error('No se pudo confirmar el resultado de la verificación:', error);
        // El servidor pudo haber procesado la captura, aunque no llegara la respuesta.
        await recuperarVerificacion(
            'No se pudo confirmar el resultado',
            'No recibimos un resultado válido.'
        );
        return;
    }

    if (!data.success) {
        await recuperarVerificacion(
            data.razon === 'aws' ? 'Servicio no disponible' : 'No se completó la verificación',
            data.message || 'No se pudo completar la verificación.'
        );
        return;
    }

    barraProgreso.completar(true);
    mascaraOvalo.style.visibility = 'hidden';
    controlador.forzar('Verificación completada', 'Identidad confirmada');
    actualizarIntentos(null);
    detenerCamara(video);

    let detallesHtml = '';
    if (data.detalles_rostro) {
        detallesHtml = `
            <p><strong>Similitud:</strong> ${data.similitud}</p>
            <p><strong>Empleado:</strong> ${data.empleado}</p>
            <hr>
            <small>
                Edad estimada: ${data.detalles_rostro.edad_estimada}<br>
                Género: ${data.detalles_rostro.genero}<br>
                Sonrisa: ${data.detalles_rostro.sonrisa}<br>
                Iluminacion: ${Number(data.detalles_rostro.brillo).toFixed(2)} %<br>
                Calidad de Imagen: ${Number(data.detalles_rostro.calidad_imagen).toFixed(2)} %<br>
            </small>
        `;
    }
    Swal.fire({
        title: '¡Verificación exitosa!',
        icon: 'success',
        html: detallesHtml,
        confirmButtonText: 'Ver Comprobante',
        showCancelButton: true,
        cancelButtonText: 'Volver al Listado',
        cancelButtonColor: 'var(--tinto-medio)',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed && data.pdf_url) {
            window.open(data.pdf_url, '_blank');
        } else if (result.dismiss === Swal.DismissReason.cancel) {
            volverAlListado();
        }
    });
}

async function recuperarVerificacion(titulo, mensaje) {
    barraProgreso.reiniciar();
    actualizarIntentos(null);

    while (true) {
        controlador.forzar('Consultando intentos', 'No se enviará otra captura sin su confirmación.');
        let estado;
        try {
            estado = await consultarEstadoLocal();
        } catch (error) {
            controlador.forzar('No se pudieron consultar los intentos', 'La captura está en pausa.');
            const consultarDeNuevo = await ofrecerRecuperacion(
                titulo,
                mensaje + ' No se pudieron consultar los intentos disponibles. Verifique la conexión.',
                'Consultar intentos de nuevo'
            );
            if (consultarDeNuevo) continue;
            cerrarVerificacion('Verificación interrumpida', 'Vuelva al listado.');
            return;
        }

        actualizarIntentos(estado);
        if (!estado) {
            cerrarVerificacion('Verificación no disponible', 'Vuelva al listado.');
            return;
        }
        if (!estado.permitido) {
            cerrarVerificacion('No se puede continuar', estado.mensaje || 'Vuelva al listado.');
            await mostrarVerificacionBloqueada(estado, mensaje);
            return;
        }

        controlador.forzar('Captura en pausa', 'Revise el resultado antes de continuar.');
        const continuar = await ofrecerRecuperacion(titulo, `${mensaje} Intentos disponibles: ${estado.intentosRestantes} de ${estado.maxIntentos}.`);
        if (!continuar) {
            cerrarVerificacion('Verificación interrumpida', 'Vuelva al listado.');
            return;
        }

        pasoActual = 0;
        framesVerificacion = 0;
        controlador.forzar('Encuadre el rostro', 'Coloque el rostro dentro del óvalo.');
        verificacionEnCurso = false;
        return;
    }
}

function cerrarVerificacion(titulo, mensaje) {
    mascaraOvalo.style.visibility = 'hidden';
    controlador.forzar(titulo, mensaje);
    detenerCamara(video);
    enlaceVolver.hidden = false;
}

function falloValidacion(mensaje1, mensaje2) {
    controlador.actualizar(mensaje1, mensaje2);
    framesVerificacion = 0;
}