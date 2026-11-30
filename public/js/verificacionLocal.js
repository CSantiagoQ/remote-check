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

// Controladores e instancias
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
let maxIntentos = 3;
let intentoActual = 1;

boton.addEventListener("click", iniciar);

async function iniciar() {
    // Validación temprana: si no hay ID, bloquear la Verificación
    if (!usuarioId) {
        Swal.fire({
            title: 'Parámetro faltante',
            text: 'Seleccione a una persona desde el listado de personal.',
            icon: 'error'
        });
        return;
    }

    // Llamada con tipo=local para obtener el estado con el límite de 3 intentos
    const url = `${BASE_URL}rekognition/estado-verificacion/${usuarioId}?tipo=local`;
    const respuesta = await fetch(url);
    const estado = await respuesta.json();

    if (!estado.permitido) {
        // Si hay una sugerencia de redirección (caso sin registro)
        if (estado.razon === 'sin_registro' && estado.redirect) {
            Swal.fire({
                title: 'Sin registro fotográfico',
                text: estado.mensaje,
                icon: 'warning',
                showCancelButton: true,
                cancelButtonText: 'Cancelar',
                confirmButtonText: 'Registrar foto',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = estado.redirect;
                }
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

    // Actualizar límites según la respuesta del servidor
    maxIntentos = estado.maxIntentos || 3;
    const intentosRestantes = estado.intentosRestantes ?? 0;
    intentoActual = maxIntentos - intentosRestantes + 1;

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
                title: "Puede comenzar la verificación de identidad",
                text: "Pídale que siga las instrucciones en pantalla",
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
            ctx.clearRect(0, 0, canvas.width, canvas.height);

            if (verificacionEnCurso) {
                controlador.actualizar("Comparando", "identidad...");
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
            if (verificacionEnCurso) {
                controlador.actualizar("Comparando", "identidad...");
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
            text: 'No se pudo identificar a la persona seleccionada. Vuelva al listado de personal.',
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

        const url = `${BASE_URL}rekognition/verificar-1a1-presencial`;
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
                text: 'La respuesta del servidor no es válida. Revisa los logs.',
                icon: 'error'
            });
            verificacionEnCurso = false;
            return;
        }

        barraProgreso.completar(data.success);
        toast.ocultar();

        if (data.success) {
            finalizarVerificacionLocal();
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
                    window.location.href = BASE_URL + 'listado-personal';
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
            const quedanIntentos = intentoActual < maxIntentos;
            const mensajeCompleto = `Se recomienda <strong>actualizar la foto de referencia</strong>, ya que la imagen actual podría tener defectos.<br><br>${data.message || 'No se pudo verificar la identidad.'}`;

            const opcionesAlerta = {
                title: 'Verificación Fallida',
                html: mensajeCompleto,
                icon: 'error',
                showCancelButton: quedanIntentos,
                confirmButtonText: quedanIntentos ? 'Reintentar Verificación' : 'Cambiar Foto',
                cancelButtonText: 'Cambiar Foto',
                cancelButtonColor: '#28a745',
                reverseButtons: false
            };

            if (!quedanIntentos) {
                // Sin intentos: solo un botón verde "Cambiar Foto", sin cierre externo
                opcionesAlerta.allowOutsideClick = false;
                opcionesAlerta.confirmButtonColor = '#28a745';
            }

            Swal.fire(opcionesAlerta).then((result) => {
                if (result.isConfirmed) {
                    if (quedanIntentos) {
                        // Reintentar: mostrar instructivo y luego reiniciar
                        Swal.fire({
                            title: "ATENCIÓN",
                            html: `
                                <div style="text-align: left; font-size: 1.25rem; line-height: 1.5;">
                                    <b style="display: block; margin-bottom: 8px;">ASEGÚRESE ANTES DE REINTENTAR:</b>
                                    <ul style="padding-left: 15px; margin: 0;">
                                        <li style="margin-bottom: 8px;"><b>Entorno:</b> Buena iluminación, sin sombras en su rostro; detrás de él, una superficie uniforme de color blanca o claro.</li>
                                        <li style="margin-bottom: 8px;"><b>Preparación:</b> Sin lentes, gorras, cubrebocas y cabello recogido.</li>
                                        <li style="margin-bottom: 8px;"><b>Posicionamiento:</b> Rostro centrado en el óvalo; asegúrese de que sea el único individuo que aparezca en cámara.</li>
                                        <li><b>Captura:</b> Indique que las instrucciones se realicen de manera lenta.</li>
                                    </ul>
                                </div>
                            `,
                            icon: "info",
                            confirmButtonText: "OK"
                        }).then((result) => {
                            if (result.isConfirmed) {
                                intentoActual++;
                                verificacionEnCurso = false;
                                barraProgreso.reiniciar();
                                toast.mostrar(`${intentoActual} de ${maxIntentos}`);
                            }
                        });
                    } else {
                        // Sin intentos: el botón "Cambiar Foto" redirige
                        window.location.href = BASE_URL + 'registro/' + usuarioId;
                    }
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    // Pulsó "Cambiar Foto" (cuando hay reintentos)
                    window.location.href = BASE_URL + 'registro/' + usuarioId;
                }
            });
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

function finalizarVerificacionLocal() {
    mascaraOvalo.style.visibility = "hidden";
    controlador.forzar("Verificación completada", "Identidad confirmada");
    if (video && video.srcObject) {
        video.srcObject.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }
    video.pause();
}

function falloValidacion(mensaje1, mensaje2) {
    controlador.actualizar(mensaje1, mensaje2);
    framesVerificacion = 0;
}