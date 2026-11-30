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

import { iniciarDetector } from './detectorCara.js';
import { crearControladorInstrucciones, crearControladorBarraProgreso, actualizarUI, crearControladorToast, obtenerNombreUsuario } from './controladorUI.js';
import { cargarModelos, iniciarCamara, esperarVideoListo, configurarOverlay, capturarDataURL } from './utilidadesCamara.js';
import { calcularEAR, distancia, evaluarPosicion, obtenerCentroRostro, puntoDentroDelOvalo, acercarse, calcularPitch, miradaDelante, estimarYaw, centro } from './utilidadesGeometria.js';

const controlador = crearControladorInstrucciones(linea1, linea2);
const barraProgreso = crearControladorBarraProgreso(barraCargaContainer, barraCarga, spanNombre);
const toast = crearControladorToast();

const Frames_para_Registro = 15;
let framesRegistro = 0;
let EAR_BASE = null;
let muestrasEAR = [];
let framesParpadeo = 0;
let registroEnCurso = false;
let nombreUsuarioActual = '';
let pasoActual = 0;

boton.addEventListener("click", iniciar);

async function iniciar() {
    if (!usuarioId) {
        Swal.fire({
            title: 'Falta seleccionar a una persona',
            text: 'Seleccione a una persona desde el listado de personal.',
            icon: 'warning'
        });
        return;
    }

    // Verificar si puede cambiar/registrar foto
    const urlPermiso = `${BASE_URL}puede-cambiar-foto/${usuarioId}`;
    const respPermiso = await fetch(urlPermiso);
    const permiso = await respPermiso.json();

    if (!permiso.permitido) {
        Swal.fire({
            title: 'Registro facial no disponible',
            text: permiso.mensaje,
            icon: 'error'
        });
        return;
    }

    Swal.fire({
        title: '¡ATENCIÓN!',
        html: `
            <div style="text-align: left; font-size: 1.25rem; line-height: 1.5;">
                <b style="display: block; margin-bottom: 8px;">ANTES DE INICIAR:</b>
                <ul style="padding-left: 15px; margin: 0;">
                    <li style="margin-bottom: 8px;"><strong>Entorno:</strong> Ubique a la persona trabajadora en un lugar bien iluminado, sin sombras en el rostro y con un fondo uniforme de color blanco o claro.</li>
                    <li style="margin-bottom: 8px;"><strong>Preparación:</strong> Pídale que se retire lentes, sombreros, gorras y cualquier objeto que obstruya su rostro. Además, como requisito que se recoja el cabello hacia atrás para dejar la cara totalmente despejada.</li>
                    <li style="margin-bottom: 8px;"><strong>Posicionamiento:</strong> Centre el rostro de la persona trabajadora dentro del óvalo en pantalla hasta que este se ilumine en color verde.</li>
                    <li><strong>Captura:</strong> Pídale que realice los movimientos indicados de forma pausada y lenta.</li>
                </ul>
            </div>
        `,
        icon: 'info',
        showCancelButton: true,
        cancelButtonText: 'Cancelar',
        reverseButtons: true
    }).then(async (result) => {
        if (result.isConfirmed) {
            uiInicio.classList.add("oculto");

            controlador.reiniciar();
            barraProgreso.reiniciar();

            nombreUsuarioActual = await obtenerNombreUsuario(BASE_URL, usuarioId);
            barraProgreso.establecerNombre(nombreUsuarioActual);

            cargarModelos();
            iniciarCamara(video);

            Swal.fire({
                title: "Puede comenzar el registro facial",
                text: "Pídale que siga las instrucciones en pantalla",
                icon: "success"
            }).then((result) => {
                if (result.isConfirmed) {
                    mascaraOvalo.style.visibility = "visible";
                    iniciarEvaluacion();
                }
            });
        }
    });
}

async function iniciarEvaluacion() {
    await esperarVideoListo(video);
    const canvas = document.getElementById('overlay');
    const overlay = configurarOverlay(video, canvas);
    const ctx = canvas.getContext('2d');

    controlador.actualizar("Buscando Rostro", "...");

    iniciarDetector(video, {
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
                    framesRegistro = 0;
                    controlador.forzar("Capturando", "fotografía...");
                    barraProgreso.setProgresoObjetivo(100);

                    try {
                        const dataURL = await capturarDataURL(video);
                        controlador.forzar("Validando", "calidad de imagen...");

                        const validacion = await validarCalidadImagen(dataURL, usuarioId);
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

                        controlador.forzar("Fotografía validada", "Confirme el guardado");
                        await mostrarFotoCapturada(dataURL, validacion.token_validacion);
                    } catch (error) {
                        console.error('Error al validar la imagen:', error);
                        await Swal.fire({
                            title: 'No se pudo validar la fotografía',
                            text: 'No fue posible completar la validación de calidad. Intente nuevamente.',
                            icon: 'error',
                            confirmButtonText: 'Reintentar'
                        });
                        reiniciarProceso();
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
            usuario_id: usuarioId
        })
    });
    return leerRespuestaRegistro(respuesta, 'No fue posible validar la fotografía. Intente más tarde o contacte al administrador.');
}

async function mostrarFotoCapturada(imagenDataURL, tokenValidacion) {
    const result = await Swal.fire({
        title: 'Fotografía validada',
        text: 'La fotografía cumple los requisitos de calidad. Confirme para guardarla como referencia facial.',
        imageUrl: imagenDataURL,
        imageWidth: 320,
        imageHeight: 570,
        imageAlt: 'Foto capturada para el registro',
        showCancelButton: true,
        confirmButtonText: 'Sí, guardar',
        confirmButtonColor: 'var(--badge-exito)',
        cancelButtonText: 'No, volver a tomar',
        reverseButtons: true,
    });

    if (result.isConfirmed) {
        try {
            controlador.forzar("Guardando", "registro facial...");
            const data = await enviarImagenParaProcesar(imagenDataURL, usuarioId, tokenValidacion);
            if (data.success) {
                barraProgreso.completar(true);
                finalizarVerificacion();
            } else {
                await Swal.fire({
                    title: 'No se pudo completar el registro',
                    text: data.message || 'No se pudo guardar la imagen.',
                    icon: 'error',
                    confirmButtonText: 'Reintentar'
                });
                reiniciarProceso();
            }
        } catch (err) {
            await Swal.fire({
                title: 'Error de conexión',
                text: 'No se pudo contactar con el servidor.',
                icon: 'error',
                confirmButtonText: 'Reintentar'
            });
            reiniciarProceso();
        }
    } else {
        reiniciarProceso();
    }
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
            usuario_id: usuarioId,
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
        return { success: false, message: mensajesAcceso[respuesta.status] || mensajeError };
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

function finalizarVerificacion() {
    mascaraOvalo.style.visibility = "hidden";
    controlador.forzar("Registro completado", "Fotografía guardada");

    if (video && video.srcObject) {
        video.srcObject.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }
    video.pause();

    Swal.fire({
        title: "Registro facial completado",
        text: "",
        icon: "success",
        confirmButtonText: 'Volver al Listado'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = BASE_URL + 'listado-personal';
        }
    });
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