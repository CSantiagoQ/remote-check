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
const registro = document.querySelector('[data-registro-facial]');
const paneles = [...registro.querySelectorAll('[data-registro-paso]')];
const pasos = [...registro.querySelectorAll('.registro-facial__steps li')];
const botonVolver = document.getElementById('registro-volver');
const botonRepetir = document.getElementById('registro-repetir');
const botonGuardar = document.getElementById('registro-guardar');
const fotoCapturada = document.getElementById('registro-foto-capturada');
const estadoGuardado = document.getElementById('registro-guardando');
const revision = document.getElementById('registro-revision-contenido');
const exito = document.getElementById('registro-exito-contenido');

import { iniciarDetector } from './detectorCara.js';
import { crearControladorInstrucciones, crearControladorBarraProgreso, actualizarUI, obtenerNombreUsuario } from './controladorUI.js';
import { prepararCamaraLocal, detenerCamara, configurarOverlay, capturarDataURL } from './utilidadesCamara.js';
import { calcularEAR, evaluarPosicion, acercarse, calcularPitch, miradaDelante } from './utilidadesGeometria.js';

const controlador = crearControladorInstrucciones(linea1, linea2);
const barraProgreso = crearControladorBarraProgreso(barraCargaContainer, barraCarga, spanNombre);

const Frames_para_Registro = 15;
let framesRegistro = 0;
let EAR_BASE = null;
let muestrasEAR = [];
let framesParpadeo = 0;
let registroEnCurso = false;
let pasoActual = 0;
let pasoPantalla = 1;
let detenerDetector = null;
let capturaPendiente = null;

document.getElementById('registro-confirmar')?.addEventListener('click', () => mostrarPaso(2));
boton.addEventListener('click', iniciar);
botonVolver.addEventListener('click', () => {
    cerrarCaptura();
    mostrarPaso(1);
});
botonRepetir.addEventListener('click', () => {
    volverACapturar();
    void iniciar();
});
botonGuardar.addEventListener('click', guardarFoto);

function mostrarPaso(numPaso) {
    pasoPantalla = numPaso;
    paneles.forEach((panel, index) => { panel.hidden = index + 1 !== numPaso; });
    pasos.forEach((paso, index) => {
        const actual = index + 1 === numPaso;
        paso.classList.toggle('registro-facial__step--done', index + 1 < numPaso);
        if (actual) paso.setAttribute('aria-current', 'step');
        else paso.removeAttribute('aria-current');
    });
    paneles[numPaso - 1].querySelector('h2').focus();
}

async function iniciar() {
    if (pasoPantalla !== 2 || boton.disabled) return;
    if (!usuarioId) {
        Swal.fire({
            title: 'Falta seleccionar a una persona',
            text: 'Seleccione a una persona desde el listado de personal.',
            icon: 'warning'
        });
        return;
    }

    boton.disabled = true;
    botonVolver.disabled = true;
    controlador.forzar('Consultando disponibilidad', 'Preparando el registro facial');
    let preparandoCamara = false;
    let reintentar = false;

    try {
        const respuesta = await fetch(`${BASE_URL}puede-cambiar-foto/${usuarioId}`);
        // El manejador global ya muestra los avisos de acceso.
        if (respuesta.status === 401 || respuesta.status === 403) return;
        if (!respuesta.ok) throw new Error('No se pudo consultar la disponibilidad del registro');

        const permiso = await respuesta.json();
        if (typeof permiso?.permitido !== 'boolean') throw new Error('Respuesta de disponibilidad no válida');
        if (!permiso.permitido) {
            await Swal.fire({
                title: 'Registro facial no disponible',
                text: permiso.mensaje,
                icon: 'warning'
            });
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
        cerrarCaptura();
        controlador.forzar('No se pudo iniciar el registro', 'Revise el aviso para continuar.');
        const resultado = await Swal.fire({
            title: preparandoCamara ? 'No se pudo activar la cámara' : 'No se pudo iniciar el registro',
            text: preparandoCamara ? error.message : 'No se pudo consultar si el registro está disponible. Verifique la conexión y reintente.',
            icon: 'error',
            confirmButtonText: 'Reintentar',
            showCancelButton: true,
            cancelButtonText: 'Volver al listado',
            allowOutsideClick: false
        });

        reintentar = resultado.isConfirmed;
        if (resultado.dismiss === Swal.DismissReason.cancel) window.location.href = BASE_URL + 'listado-personal';
    } finally {
        botonVolver.disabled = false;
        if (!video.srcObject) {
            boton.disabled = false;
            controlador.forzar('Nueva fotografía', 'Active la cámara para continuar.');
        }
    }

    if (reintentar) void iniciar();
}

function iniciarEvaluacion() {
    const canvas = document.getElementById('overlay');
    const overlay = configurarOverlay(video, canvas);
    const ctx = canvas.getContext('2d');

    controlador.forzar('Encuadre el rostro', 'Coloque el rostro dentro del óvalo.');

    detenerDetector = iniciarDetector(video, {
        onDetect: async (deteccion) => {
            ctx.clearRect(0, 0, canvas.width, canvas.height);

            if (registroEnCurso) {
                return;
            }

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
                    falloValidacion("Centre la Cara", "dentro del óvalo");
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

                framesRegistro++;

                // 6. Captura automática tras suficientes cuadros estables
                if (!registroEnCurso && framesRegistro >= Frames_para_Registro) {
                    registroEnCurso = true;
                    botonVolver.disabled = true;
                    framesRegistro = 0;
                    controlador.forzar("Capturando", "fotografía...");
                    barraProgreso.setProgresoObjetivo(100);

                    try {
                        const dataURL = await capturarDataURL(video);
                        controlador.forzar("Validando", "calidad de imagen...");

                        const validacion = await validarCalidadImagen(dataURL, usuarioId);
                        if (validacion.accesoDenegado) {
                            cerrarCaptura();
                            return;
                        }
                        if (!validacion.success) {
                            const fotoNoApta = ['no_face', 'validation'].includes(validacion.razon);
                            await Swal.fire({
                                title: fotoNoApta ? 'Fotografía no apta' : 'No se pudo validar la fotografía',
                                text: validacion.message || (fotoNoApta
                                    ? 'La fotografía no cumple los requisitos de calidad.'
                                    : 'No fue posible completar la validación de calidad. Intente nuevamente.'),
                                icon: 'error',
                                confirmButtonText: 'Reintentar'
                            });
                            reiniciarProceso();
                            return;
                        }

                        if (!validacion.token_validacion) {
                            throw new Error('El servidor no devolvió el comprobante de validación.');
                        }

                        mostrarFotoCapturada(dataURL, validacion.token_validacion);
                    } catch (error) {
                        console.error('Error al validar la imagen:', error);
                        await Swal.fire({
                            title: 'No se pudo validar la fotografía',
                            text: 'No fue posible completar la validación de calidad. Intente nuevamente.',
                            icon: 'error',
                            confirmButtonText: 'Reintentar'
                        });
                        reiniciarProceso();
                    } finally {
                        botonVolver.disabled = false;
                    }
                }
            }
        },
        onNoDetect: () => {
            if (registroEnCurso) {
                return;
            }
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

async function validarCalidadImagen(imagenDataURL, usuarioId) {
    const url = `${BASE_URL}foto-usuario/validar-calidad`;
    const respuesta = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': window.csrfHash,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            imagen: imagenDataURL,
            user_id: usuarioId
        })
    });
    return leerRespuestaRegistro(respuesta, 'No fue posible validar la fotografía. Intente más tarde o contacte al administrador.');
}

function mostrarFotoCapturada(imagenDataURL, tokenValidacion) {
    cerrarCaptura();
    capturaPendiente = { imagenDataURL, tokenValidacion };
    fotoCapturada.src = imagenDataURL;
    mostrarPaso(3);
}

async function guardarFoto() {
    if (!capturaPendiente || botonGuardar.disabled) return;
    const { imagenDataURL, tokenValidacion } = capturaPendiente;
    botonGuardar.disabled = true;
    botonRepetir.disabled = true;
    estadoGuardado.textContent = 'Guardando fotografía…';

    try {
        const data = await enviarImagenParaProcesar(imagenDataURL, usuarioId, tokenValidacion);
        if (data.success) {
            limpiarFotoCapturada();
            revision.hidden = true;
            exito.hidden = false;
            paneles[2].setAttribute('aria-labelledby', 'registro-exito');
            document.getElementById('registro-exito').focus();
            return;
        }
        if (!data.accesoDenegado) {
            await Swal.fire({
                title: 'No se pudo completar el registro',
                text: data.message || 'No se pudo guardar la imagen.',
                icon: 'error',
                confirmButtonText: 'Volver a capturar'
            });
        }
    } catch (error) {
        await Swal.fire({
            title: 'Error de conexión',
            text: 'No se pudo confirmar el guardado. Vuelva a la captura para consultar si el registro sigue disponible.',
            icon: 'error',
            confirmButtonText: 'Volver a capturar'
        });
    } finally {
        botonGuardar.disabled = false;
        botonRepetir.disabled = false;
        estadoGuardado.textContent = '';
    }

    // No reenvíe el comprobante: el servidor puede haberlo consumido.
    volverACapturar();
}

function limpiarFotoCapturada() {
    capturaPendiente = null;
    fotoCapturada.removeAttribute('src');
}

function volverACapturar() {
    limpiarFotoCapturada();
    mostrarPaso(2);
}

async function enviarImagenParaProcesar(imagenDataURL, usuarioId, tokenValidacion) {
    const url = `${BASE_URL}foto-usuario/procesar-imagen`;
    const respuesta = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': window.csrfHash,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            imagen: imagenDataURL,
            user_id: usuarioId,
            token_validacion: tokenValidacion
        })
    });
    return leerRespuestaRegistro(respuesta, 'No fue posible guardar la fotografía. Intente más tarde o contacte al administrador.');
}

async function leerRespuestaRegistro(respuesta, mensajeError) {
    if (!respuesta.ok) {
        const mensajesAcceso = {
            401: 'Debe iniciar sesión nuevamente.',
            403: 'No tiene permiso para realizar esta acción.'
        };
        return {
            success: false,
            message: mensajesAcceso[respuesta.status] || mensajeError,
            accesoDenegado: respuesta.status === 401 || respuesta.status === 403
        };
    }

    const data = await respuesta.json().catch(() => null);
    if (typeof data?.success !== 'boolean') {
        return { success: false, message: mensajeError };
    }

    if (typeof data.csrf_token === 'string' && data.csrf_token) {
        window.csrfHash = data.csrf_token;
    }
    if (!data.success && typeof data.message !== 'string') {
        return { ...data, message: mensajeError };
    }
    return data;
}

function cerrarCaptura() {
    detenerDetector?.();
    detenerDetector = null;
    detenerCamara(video);
    mascaraOvalo.style.visibility = 'hidden';
    uiInicio.classList.remove('oculto');
    boton.disabled = false;
    controlador.forzar('Nueva fotografía', 'Active la cámara para continuar.');
    const canvas = document.getElementById('overlay');
    canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
    reiniciarProceso();
}

function reiniciarProceso() {
    registroEnCurso = false;
    barraProgreso.reiniciar();
    pasoActual = 0;
    EAR_BASE = null;
    muestrasEAR = [];
    framesParpadeo = 0;
    framesRegistro = 0;
}

function falloValidacion(mensaje1, mensaje2) {
    controlador.actualizar(mensaje1, mensaje2);
    framesRegistro = 0;
}