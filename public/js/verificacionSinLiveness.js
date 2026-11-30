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
import { cargarModelos, iniciarCamara, esperarVideoListo, configurarOverlay, capturarBlobEstandarizado } from './utilidadesCamara.js';
import { calcularEAR, distancia, evaluarPosicion, obtenerCentroRostro, puntoDentroDelOvalo, acercarse, calcularPitch, miradaDelante, estimarYaw, centro } from './utilidadesGeometria.js';

const controlador = crearControladorInstrucciones(linea1, linea2);
const barraProgreso = crearControladorBarraProgreso(barraCargaContainer, barraCarga, spanNombre);
const toast = crearControladorToast();

const Frames_para_Verificacion = 15;
let framesVerificacion = 0;
let EAR_BASE = null;
let muestrasEAR = [];
let framesParpadeo = 0;
let verificacionEnCurso = false;
let nombreUsuarioActual = '';
let pasoActual = 0;
let maxIntentos = 5;
let intentoActual = 1;

boton.addEventListener("click", iniciar);

async function iniciar() {
    if (!usuarioId) {
        Swal.fire({
            title: 'Parámetro faltante',
            text: 'No se pudo identificar su cuenta.',
            icon: 'error'
        });
        return;
    }

    const url = `${BASE_URL}rekognition/estado-verificacion/${usuarioId}`;
    const respuesta = await fetch(url);
    const estado = await respuesta.json();

    if (!estado.permitido) {
        if (estado.razon === 'sin_registro') {
            Swal.fire({
                title: 'Sin registro fotográfico',
                text: 'Necesita una foto de referencia registrada para usar este servicio.',
                icon: 'warning'
            });
        } else {
            Swal.fire({
                title: 'Verificación no disponible',
                text: estado.mensaje,
                icon: 'warning'
            });
        }
        return;
    }

    maxIntentos = estado.maxIntentos || 5;
    const fallosPrevios = maxIntentos - (estado.intentosRestantes ?? 0);
    intentoActual = fallosPrevios + 1;

    Swal.fire({
        title: '¡ATENCIÓN!',
        html: `
            <div style="text-align: left; font-size: 1.25rem; line-height: 1.5;">
                <b style="display: block; margin-bottom: 8px;">ANTES DE INICIAR:</b>
                <ul style="padding-left: 15px; margin: 0;">
                    <li style="margin-bottom: 8px;"><strong>Entorno:</strong> Ubíquese en un lugar con buena iluminación, sin sombras en su rostro. Detrás de usted, un fondo con superficie blanca o clara.</li>
                    <li style="margin-bottom: 8px;"><strong>Preparación:</strong> Retírese lentes, sombreros, gorras y cualquier objeto que obstruya el rostro. Además, como requisito recójase el cabello hacia atrás para dejar la cara totalmente despejada.</li>
                    <li style="margin-bottom: 8px;"><strong>Posicionamiento:</strong> Centre su rostro dentro del óvalo en pantalla hasta que este se ilumine en color verde.</li>
                    <li><strong>Proceso:</strong> Realice los movimientos indicados de forma pausada y constante.</li>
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
                title: "Puede Comenzar con el proceso de Verificación",
                text: "Siga las instrucciones en pantalla",
                icon: "success"
            }).then((result) => {
                if (result.isConfirmed) {
                    mascaraOvalo.style.visibility = "visible";
                    toast.mostrar(`${intentoActual} de ${maxIntentos}`);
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

                // 1. Distancia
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

                // 4. Inclinación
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
                    controlador.forzar("Procesando", "información...");
                    await verificarIdentidad();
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

async function verificarIdentidad() {
    if (!usuarioId) {
        Swal.fire({
            title: 'Error',
            text: 'No se encontró el ID de usuario. Recarga la página.',
            icon: 'error'
        });
        verificacionEnCurso = false;
        return;
    }

    try {
        const blob = await capturarBlobEstandarizado(video);
        const formData = new FormData();
        formData.append('foto_test', blob, 'verificacion.png');
        formData.append('target_id', usuarioId);

        const url = `${BASE_URL}rekognition/verificar-1a1`;
        const respuesta = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': window.csrfHash,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        let data;
        try {
            data = await respuesta.json();
            if (data.csrf_token) window.csrfHash = data.csrf_token;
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

        barraProgreso.completar(data.success);
        toast.ocultar();

        if (data.success) {
            finalizarVerificacionRemota();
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
                cancelButtonText: 'Cerrar',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed && data.pdf_url) {
                    window.open(data.pdf_url, '_blank');
                }
            });
        } else if (data.razon === 'aws') {
            await Swal.fire({
                title: 'Servicio no disponible',
                text: data.message,
                icon: 'error',
                confirmButtonText: 'Reintentar'
            });
            verificacionEnCurso = false;
            barraProgreso.reiniciar();
            toast.mostrar(`${intentoActual} de ${maxIntentos}`);
        } else {
            intentoActual++;
            if (intentoActual > maxIntentos) {
                bloquearVerificacion();
            } else {
                Swal.fire({
                    title: 'Verificación Fallida',
                    html: data.message || 'No se pudo verificar la identidad.',
                    icon: 'error',
                    confirmButtonText: "Reintentar Verificación"
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: "ATENCIÓN",
                            html: `
                                <div style="text-align: left; font-size: 1.25rem; line-height: 1.5;">
                                    <b style="display: block; margin-bottom: 8px;">ASEGÚRESE ANTES DE REINTENTAR:</b>
                                    <ul style="padding-left: 15px; margin: 0;">
                                        <li style="margin-bottom: 8px;"><b>Entorno:</b> Buena iluminación, sin sombras en su rostro; superficie blanca o clara detrás.</li>
                                        <li style="margin-bottom: 8px;"><b>Preparación:</b> Sin lentes, gorras, cubrebocas y cabello recogido.</li>
                                        <li style="margin-bottom: 8px;"><b>Posicionamiento:</b> Rostro centrado en el óvalo; único individuo en cámara.</li>
                                        <li><b>Captura:</b> Movimientos lentos y pausados.</li>
                                    </ul>
                                </div>
                            `,
                            icon: "info",
                            confirmButtonText: "OK"
                        }).then((result) => {
                            if (result.isConfirmed) {
                                verificacionEnCurso = false;
                                barraProgreso.reiniciar();
                                toast.mostrar(`${intentoActual} de ${maxIntentos}`);
                            }
                        });
                    }
                });
            }
        }
    } catch (error) {
        barraProgreso.reiniciar();
        console.error('Error en verificación:', error);
        Swal.fire({
            title: 'Error de conexión',
            text: 'No se pudo contactar con el servidor. Intente más tarde.',
            icon: 'error'
        });
        verificacionEnCurso = false;
    }
}

function finalizarVerificacionRemota() {
    mascaraOvalo.style.visibility = "hidden";
    controlador.forzar("Verificación", "completada");
    if (video && video.srcObject) {
        video.srcObject.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }
    video.pause();
}

function bloquearVerificacion() {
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
        html: `
            <div style="text-align: center; font-size: 1.25rem; line-height: 1.5;">
                <p>Alcanzó el máximo de intentos de verificación permitidos.</p>
            </div>`,
        icon: 'error'
    });
}

function falloValidacion(mensaje1, mensaje2) {
    controlador.actualizar(mensaje1, mensaje2);
    framesVerificacion = 0;
}