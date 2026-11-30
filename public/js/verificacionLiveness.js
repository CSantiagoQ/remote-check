const BASE_URL = window.BASE_URL;
const usuarioIdEntrada = String(window.currentUserId ?? '').trim();
const usuarioId = /^[1-9]\d*$/.test(usuarioIdEntrada) ? usuarioIdEntrada : '';
let livenessSessionId = null;
let imagenReferenciaBase64 = null;

const btnIniciar = document.getElementById('btnIniciarLiveness');
const livenessContainer = document.getElementById('liveness-container');
const livenessIframe = document.getElementById('liveness-iframe');
const statusText = document.getElementById('liveness-status');
const livenessTimer = document.getElementById('liveness-timer');

// Guardamos la referencia al padre original para restaurar después
const contenedorOriginal = livenessContainer.parentNode;
// Guardamos también el siguiente hermano para poder insertar en la posición exacta
let nodoSiguienteOriginal = livenessContainer.nextSibling;

// Temporizador
let timerInterval = null;
let tiempoRestante = 30; // segundos, puede parametrizarse

// Función para iniciar el contador regresivo
function iniciarTemporizador() {
    tiempoRestante = 30;
    livenessTimer.textContent = tiempoRestante + 's';
    livenessTimer.style.display = 'block';

    timerInterval = setInterval(() => {
        tiempoRestante--;
        livenessTimer.textContent = tiempoRestante + 's';
        if (tiempoRestante <= 0) {
            clearInterval(timerInterval);
            timerInterval = null;
            livenessTimer.style.display = 'none';
            // El propio detector emitirá un error de timeout, no forzamos nada.
        }
    }, 1000);
}

// Función para detener y ocultar el temporizador
function detenerTemporizador() {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
    livenessTimer.style.display = 'none';
}

// Escucha mensajes del iframe
window.addEventListener('message', async (event) => {
    const data = event.data;

    if (data.type === 'LIVENESS_READY') {
        // El detector se ha montado y la cámara está lista
        iniciarTemporizador();
        return;
    }

    if (data.type === 'LIVENESS_ANALYSIS_COMPLETE') {
        detenerTemporizador();
        statusText.textContent = 'Obteniendo resultados...';

        try {
            const urlResultados = `${BASE_URL}verificacion-liveness/resultados/${livenessSessionId}`;
            const res = await fetch(urlResultados);
            const resultado = await res.json();

            if (resultado.success) {
                if (resultado.confidence >= 80) {
                    imagenReferenciaBase64 = resultado.imagenReferencia || null;

                    Swal.fire({
                        title: '¡Verificación de vivacidad exitosa!',
                        text: `Confianza: ${resultado.confidence}%`,
                        icon: 'success',
                        confirmButtonText: 'Continuar'
                    }).then(() => {

                        if (imagenReferenciaBase64) {
                            verificarFacialConLiveness(imagenReferenciaBase64);
                        } else {
                            Swal.fire('Error', 'No se pudo obtener la imagen de referencia', 'error');
                        }

                        resetLivenessUI();
                    });
                } else {
                    Swal.fire({
                        title: 'Verificación de vivacidad fallida',
                        text: `La confianza fue del ${resultado.confidence}%. Intente nuevamente.`,
                        icon: 'error',
                        confirmButtonText: 'Reintentar'
                    }).then(() => {
                        resetLivenessUI();
                    });
                }
            } else {
                Swal.fire({ title: 'Error', text: resultado.error || 'Error al obtener resultados', icon: 'error' });
                resetLivenessUI();
            }
        } catch (e) {
            Swal.fire({ title: 'Error de conexión', text: 'No se pudo contactar al servidor', icon: 'error' });
            resetLivenessUI();
        }
    } else if (data.type === 'LIVENESS_ERROR') {
        detenerTemporizador();
        // El detector incrustado entrega texto, no el código de estado del SDK.
        const falloServicio = data.payload === 'Problema del servidor. Inténtalo de nuevo más tarde.'
            || data.payload === 'Invalid region in FaceLivenessDetector or credentials are scoped to the wrong region.'
            || (typeof data.payload === 'string' && /^The security token included in the request is (invalid|expired)/i.test(data.payload));
        Swal.fire({
            title: falloServicio ? 'Servicio no disponible' : 'Error',
            text: (falloServicio ? window.mensajeServicioFacialNoDisponible : data.payload) || 'Error en el detector',
            icon: 'error'
        });
        resetLivenessUI();
    }
});

// Iniciar el flujo de vivacidad
async function iniciarLiveness() {
    btnIniciar.disabled = true;
    statusText.textContent = 'Validando disponibilidad...';

    if (!usuarioId) {
        Swal.fire({
            title: 'Usuario no identificado',
            text: 'No se pudo identificar su cuenta. Inicie sesión nuevamente.',
            icon: 'error'
        });
        restaurarBotonInicio();
        return;
    }

    let estado;
    try {
        const urlEstado = `${BASE_URL}rekognition/estado-verificacion/${usuarioId}`;
        const respuestaEstado = await fetch(urlEstado, {
            headers: { 'Accept': 'application/json' }
        });
        estado = await respuestaEstado.json();
    } catch (error) {
        Swal.fire({
            title: 'Error de conexión',
            text: 'No se pudo validar la disponibilidad de la verificación.',
            icon: 'error'
        });
        restaurarBotonInicio();
        return;
    }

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
                text: estado.mensaje || 'La verificación no está disponible actualmente.',
                icon: 'warning'
            });
        }
        restaurarBotonInicio();
        return;
    }

    const maxIntentos = estado.maxIntentos || 5;
    const intentosRestantes = estado.intentosRestantes ?? maxIntentos;
    const intentoActual = maxIntentos - intentosRestantes + 1;

    const confirmacion = await Swal.fire({
        title: 'Antes de iniciar',
        html: `
            <div style="text-align: left; font-size: 1.1rem; line-height: 1.5;">
                <p><strong>Intento ${intentoActual} de ${maxIntentos}</strong></p>
                <ul style="padding-left: 20px; margin-bottom: 0;">
                    <li>Ubíquese en un lugar con buena iluminación.</li>
                    <li>Retírese lentes, gorra y objetos que cubran su rostro.</li>
                    <li>Mantenga el rostro visible y siga las instrucciones en pantalla.</li>
                </ul>
            </div>
        `,
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: 'Iniciar verificación',
        cancelButtonText: 'Cancelar',
        reverseButtons: true
    });

    if (!confirmacion.isConfirmed) {
        restaurarBotonInicio();
        return;
    }

    statusText.textContent = 'Creando sesión...';
    const apiUrl = `${BASE_URL}verificacion-liveness/crear-sesion`;

    try {
        const response = await fetch(apiUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': window.csrfHash,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        let data;
        try {
            data = await response.json();
            if (data.csrf_token) {
                window.csrfHash = data.csrf_token;
            }
        } catch (jsonError) {
            Swal.fire({
                title: 'Error del servidor',
                text: 'La respuesta del servidor no es válida.',
                icon: 'error',
            });
            btnIniciar.disabled = false;
            statusText.textContent = '';
            return;
        }

        if (!data.success) {
            Swal.fire({ title: 'Error', text: data.error || 'No se pudo crear la sesión' });
            btnIniciar.disabled = false;
            statusText.textContent = '';
            return;
        }

        livenessSessionId = data.sessionId;

        // Construcción de la URL del iframe
        const iframeUrl = `${BASE_URL}liveness-app/index.html?sessionId=${data.sessionId}&accessKeyId=${encodeURIComponent(data.accessKeyId)}&secretAccessKey=${encodeURIComponent(data.secretAccessKey)}&sessionToken=${encodeURIComponent(data.sessionToken)}`;
        livenessIframe.src = iframeUrl;

        // Mostrar contenedor (aún en modo normal)
        livenessContainer.style.display = 'block';
        btnIniciar.style.display = 'none';
        statusText.textContent = 'Realice la verificación en la pantalla...';

        // *** NUEVO: Mover el contenedor al body para que el overlay funcione ***
        // Guardar el siguiente hermano antes de mover (por si cambia)
        nodoSiguienteOriginal = livenessContainer.nextSibling;
        document.body.appendChild(livenessContainer);

        // Activar modo pantalla completa
        document.body.classList.add('liveness-activo');

    } catch (error) {
        console.error(error);
        Swal.fire({ title: 'Error', text: 'No se pudo crear la sesión', icon: 'error' });
        btnIniciar.disabled = false;
        statusText.textContent = '';
    }
}

function restaurarBotonInicio() {
    btnIniciar.disabled = false;
    statusText.textContent = '';
}

/**
 * Envía la imagen de referencia obtenida del liveness al endpoint de verificación 1:1
 */
async function verificarFacialConLiveness(imagenBase64) {
    // 1. Convertir base64 JPEG a PNG
    const img = new Image();
    img.src = `data:image/jpeg;base64,${imagenBase64}`;
    await new Promise((resolve, reject) => {
        img.onload = resolve;
        img.onerror = reject;
    });

    const canvas = document.createElement('canvas');
    canvas.width = img.width;
    canvas.height = img.height;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0);

    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));

    // 2. Enviar directamente a verificación 1:1
    const formData = new FormData();
    formData.append('foto_test', blob, 'liveness_referencia.png');
    formData.append('target_id', usuarioId);

    try {
        const resp = await fetch(`${BASE_URL}rekognition/verificar-1a1`, {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': window.csrfHash,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        const data = await resp.json();
        if (data.success) {
            Swal.fire({ title: 'Verificación facial completada', html: `Similitud: ${data.similitud}`, icon: 'success' });
        } else {
            Swal.fire({ title: 'Verificación fallida', text: data.message, icon: 'error' });
        }
    } catch (err) {
        Swal.fire({ title: 'Error de conexión', text: 'No se pudo conectar al servidor', icon: 'error' });
    }
}

function resetLivenessUI() {
    // Desactivar modo pantalla completa
    document.body.classList.remove('liveness-activo');

    // Detener temporizador y ocultar
    detenerTemporizador();

    // *** NUEVO: Devolver el contenedor a su ubicación original ***
    if (contenedorOriginal) {
        if (nodoSiguienteOriginal) {
            contenedorOriginal.insertBefore(livenessContainer, nodoSiguienteOriginal);
        } else {
            contenedorOriginal.appendChild(livenessContainer);
        }
    }

    livenessIframe.src = '';
    livenessContainer.style.display = 'none';
    btnIniciar.style.display = 'block';
    btnIniciar.disabled = false;
    statusText.textContent = '';
    livenessSessionId = null;
}

// Evento del botón
btnIniciar.addEventListener('click', iniciarLiveness);