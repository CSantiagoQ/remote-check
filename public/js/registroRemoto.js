const BASE_URL = window.BASE_URL;
const TOKEN = window.TOKEN;
const NOMBRE = window.NOMBRE_PERSONA;
const MAX_INTENTOS = window.MAX_INTENTOS;
let intentoActual = window.INTENTO_ACTUAL;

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
import { crearControladorInstrucciones, crearControladorBarraProgreso, actualizarUI, crearControladorToast } from './controladorUI.js';
import { prepararCamaraLocal, detenerCamara, configurarOverlay, capturarBlobEstandarizado } from './utilidadesCamara.js';
import { calcularEAR, evaluarPosicion, miradaDelante, calcularPitch } from './utilidadesGeometria.js';
import { acercarse } from './utilidadesGeometria.js';

const controlador = crearControladorInstrucciones(linea1, linea2);
const barraProgreso = crearControladorBarraProgreso(barraCargaContainer, barraCarga, spanNombre);
const toast = crearControladorToast();

const Frames_para_Verificacion = 15;
let framesVerificacion = 0;
let EAR_BASE = null;
let muestrasEAR = [];
let framesParpadeo = 0;
let verificacionEnCurso = false;
let pasoActual = 0;

boton.addEventListener("click", iniciar);

async function iniciar() {
    if (boton.disabled) return;

    const resultado = await Swal.fire({
        title: '¡ATENCIÓN!',
        html: `
            <div class="verificacion-dialogo-indicaciones">
                <b>ANTES DE INICIAR:</b>
                <ul>
                    <li><strong>Entorno:</strong> Ubiquese en un lugar con buena iluminación, sin sombras en su rostro; detrás de usted debe haber un fondo con superficie uniforme de color blanca, o mínimamente de color clara.</li>
                    <li><strong>Preparación:</strong> Retirese lentes, sombreros, gorras y cualquier objeto que obstruya su rostro. Además, como requisito que se recójase el cabello hacia atrás para dejar la cara totalmente despejada.</li>
                    <li><strong>Posicionamiento:</strong> Centre el rostro dentro del óvalo en pantalla hasta que este se ilumine en color verde.</li>
                    <li><strong>Captura:</strong> Realice los movimientos indicados de forma pausada y lenta.</li>
                </ul>
            </div>
        `,
        icon: 'info',
        showCancelButton: true,
        cancelButtonText: 'Cancelar',
        reverseButtons: true
    });

    if (resultado.isConfirmed) await activarCamara();
}

async function activarCamara() {
    boton.disabled = true;
    barraProgreso.reiniciar();
    barraProgreso.establecerNombre(NOMBRE);
    controlador.forzar('Activando cámara…', 'Permita el acceso si el navegador lo solicita.');

    try {
        await prepararCamaraLocal(video);
    } catch (error) {
        await ofrecerReintento(error);
        return;
    }

    uiInicio.classList.add("oculto");
    controlador.forzar('Cámara lista', 'Confirme el aviso para comenzar.');
    await Swal.fire({
        title: "Puede Comenzar con su proceso de Registro",
        text: "Siga las instrucciones en pantalla",
        icon: "success",
        allowOutsideClick: false,
        allowEscapeKey: false
    });

    mascaraOvalo.style.visibility = "visible";
    toast.mostrar(`${intentoActual} de ${MAX_INTENTOS}`);
    iniciarEvaluacion();
}

async function ofrecerReintento(error) {
    console.error('Error al activar la cámara:', error);
    detenerCamara(video);
    controlador.forzar('No se pudo activar la cámara', 'Revise el aviso para continuar.');

    const resultado = await Swal.fire({
        title: 'No se pudo activar la cámara',
        text: error.message,
        icon: 'error',
        confirmButtonText: 'Reintentar',
        showCancelButton: true,
        cancelButtonText: 'Cancelar',
        allowOutsideClick: false
    });

    boton.disabled = false;
    if (resultado.isConfirmed) {
        await activarCamara();
    } else {
        controlador.forzar('Registro de Fotografía', 'Remoto');
    }
}

function iniciarEvaluacion() {
    const canvas = document.getElementById('overlay');
    const overlay = configurarOverlay(video, canvas);
    const ctx = canvas.getContext('2d');

    controlador.forzar("Buscando Rostro", "...");

    iniciarDetector(video, {
        onDetect: async (deteccion) => {
            if (verificacionEnCurso) {
                controlador.actualizar("Procesando", "...");
                return;
            }

            ctx.clearRect(0, 0, canvas.width, canvas.height);

            if (deteccion.landmarks) {
                overlay.drawDetection(deteccion, ctx);

                const distanciaActual = acercarse(deteccion.landmarks);
                const pitch = calcularPitch(deteccion.landmarks);
                const centrado = actualizarUI(evaluarPosicion(deteccion.landmarks, video.videoWidth, video.videoHeight), mascaraOvalo) === "verde";

                if (centrado && !barraProgreso.estaIniciada()) {
                    barraProgreso.iniciar();
                }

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

                if (!centrado) {
                    falloValidacion("Coloque su cabeza", "en el centro del óvalo");
                    return;
                }
                if (pasoActual < 2) {
                    pasoActual = 2;
                    barraProgreso.setProgresoObjetivo(40);
                }

                if (!miradaDelante(deteccion.landmarks)) {
                    falloValidacion("Gire la cabeza", "hacia el frente");
                    return;
                }
                if (pasoActual < 3) {
                    pasoActual = 3;
                    barraProgreso.setProgresoObjetivo(60);
                }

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

                if (!verificacionEnCurso && framesVerificacion >= Frames_para_Verificacion) {
                    verificacionEnCurso = true;
                    framesVerificacion = 0;
                    controlador.forzar("Procesando", "información...");
                    await enviarFoto();
                }
            }
        },
        onNoDetect: () => {
            if (verificacionEnCurso) {
                controlador.actualizar("Procesando", "...");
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

function falloValidacion(mensaje1, mensaje2) {
    controlador.actualizar(mensaje1, mensaje2);
    framesVerificacion = 0;
}

async function enviarFoto() {
    try {
        const blob = await capturarBlobEstandarizado(video);
        const formData = new FormData();
        formData.append('foto', blob, 'registro_remoto.png');
        formData.append('token', TOKEN);

        const url = `${BASE_URL}registro-remoto/procesar-foto`;
        const respuesta = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
                [window.CSRF_HEADER]: window.CSRF_HASH,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        let data;
        try {
            data = await respuesta.json();
        } catch (jsonError) {
            console.error('Respuesta no JSON:', jsonError);
            barraProgreso.reiniciar();
            Swal.fire({
                title: 'Error del servidor',
                text: 'La respuesta del servidor no es válida.',
                icon: 'error'
            });
            verificacionEnCurso = false;
            return;
        }

        if (respuesta.status === 403 && data.code === 'csrf_invalid') {
            barraProgreso.reiniciar();
            toast.ocultar();
            finalizarCaptura('Foto no enviada', 'Recargue la página');
            const resultado = await Swal.fire({
                title: 'Recargue la página',
                text: data.message,
                icon: 'warning',
                confirmButtonText: 'Recargar',
                allowOutsideClick: false,
                allowEscapeKey: false
            });
            if (resultado.isConfirmed) window.location.reload();
            return;
        }

        barraProgreso.completar(data.success);
        toast.ocultar();

        if (data.success) {
            finalizarCaptura();
            Swal.fire({
                title: '¡Foto enviada!',
                text: 'Su foto ha sido enviada para revisión.',
                icon: 'success',
                confirmButtonText: 'Aceptar'
            }).then(() => {
                window.location.href = BASE_URL + 'registro-remoto/' + TOKEN;
            });
        } else {
            const falloServicio = data.razon === 'aws';
            intentoActual++;
            if (intentoActual > MAX_INTENTOS) {
                bloquearRegistro(falloServicio ? data.message : undefined);
            } else {
                Swal.fire({
                    title: falloServicio ? 'Servicio no disponible' : 'Registro Fallido',
                    text: data.message || 'La imagen no cumple los requisitos.',
                    icon: 'error',
                    confirmButtonText: "Reintentar"
                }).then((result) => {
                    if (result.isConfirmed) {
                        verificacionEnCurso = false;
                        pasoActual = 0;
                        EAR_BASE = null;
                        muestrasEAR = [];
                        framesParpadeo = 0;
                        framesVerificacion = 0;
                        barraProgreso.reiniciar();
                        controlador.reiniciar();
                        toast.mostrar(`${intentoActual} de ${MAX_INTENTOS}`);
                    }
                });
            }
        }
    } catch (error) {
        barraProgreso.reiniciar();
        console.error('Error en envío:', error);
        Swal.fire({
            title: 'Error de conexión',
            text: 'No se pudo contactar con el servidor. Intente más tarde.',
            icon: 'error'
        });
        verificacionEnCurso = false;
    }
}

function finalizarCaptura(titulo = 'Foto enviada', mensaje = 'a revisión') {
    mascaraOvalo.style.visibility = "hidden";
    controlador.forzar(titulo, mensaje);
    if (video && video.srcObject) {
        video.srcObject.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }
    video.pause();
}

function bloquearRegistro(mensajeServicio) {
    toast.ocultar();
    verificacionEnCurso = true;
    barraProgreso.reiniciar();
    mascaraOvalo.style.visibility = "hidden";
    controlador.forzar("Número Máximo de", "Intentos Agotados");

    if (video && video.srcObject) {
        video.srcObject.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }
    video.pause();

    Swal.fire({
        title: 'Límite de Intentos Alcanzado',
        text: mensajeServicio || 'Ha agotado los intentos disponibles para este registro.',
        icon: 'error'
    });
}