const BASE_URL = window.BASE_URL;
const usuarioIdEntrada = String(window.currentUserId ?? '').trim();
const usuarioId = /^[1-9]\d*$/.test(usuarioIdEntrada) ? usuarioIdEntrada : '';
const MENSAJE_ERROR_GENERAL = 'No se pudo completar la prueba de vida. Vuelva a intentarlo.';
const MENSAJES_ERROR_DETECTOR = new Map([
    ['SERVER_ERROR', window.mensajeServicioFacialNoDisponible],
    ['CONNECTION_TIMEOUT', 'No se pudo conectar con el servicio de verificación. Revise su conexión y vuelva a intentarlo.'],
    ['TIMEOUT', 'Su rostro no encajó en el óvalo a tiempo. Vuelva a intentarlo.'],
    ['CAMERA_ACCESS_ERROR', 'No se pudo usar la cámara. Permita el acceso en su navegador y vuelva a intentarlo.'],
    ['DEFAULT_CAMERA_NOT_FOUND_ERROR', 'No se encontró ninguna cámara. Conecte una y vuelva a intentarlo.'],
    ['CAMERA_FRAMERATE_ERROR', 'Su cámara no cumple los requisitos mínimos. Intente con otra cámara u otro dispositivo.'],
    ['FACE_DISTANCE_ERROR', 'Se acercó a la cámara antes de tiempo. Mantenga la distancia hasta que se le indique y vuelva a intentarlo.'],
    ['MULTIPLE_FACES_ERROR', 'Se detectó más de un rostro. Asegúrese de estar solo frente a la cámara y vuelva a intentarlo.'],
    ['MOBILE_LANDSCAPE_ERROR', 'Coloque su dispositivo en posición vertical y vuelva a intentarlo.'],
]);
let livenessSessionId = null;
let inicioLivenessPendiente = null;
let detectorLivenessListo = false;
let esperaDetector = null;

const btnIniciar = document.getElementById('btnIniciarLiveness');
const preparacion = document.getElementById('liveness-preparacion');
const livenessContainer = document.getElementById('liveness-container');
const livenessIframe = document.getElementById('liveness-iframe');
const statusText = document.getElementById('liveness-status');
const livenessTimer = document.getElementById('liveness-timer');
const contenedorOriginal = livenessContainer.parentNode;

let timerInterval = null;

function iniciarTemporizador() {
    if (timerInterval !== null) return;
    let tiempoRestante = 30;
    livenessTimer.textContent = tiempoRestante + 's';
    livenessTimer.hidden = false;

    timerInterval = setInterval(() => {
        tiempoRestante--;
        livenessTimer.textContent = tiempoRestante + 's';
        if (tiempoRestante <= 0) detenerTemporizador();
    }, 1000);
}

function detenerTemporizador() {
    if (timerInterval !== null) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
    livenessTimer.hidden = true;
}

function cancelarEsperaDetector() {
    clearTimeout(esperaDetector);
    esperaDetector = null;
}

function cerrarCaptura() {
    livenessSessionId = null;
    inicioLivenessPendiente = null;
    detectorLivenessListo = false;
    cancelarEsperaDetector();
    detenerTemporizador();
    livenessIframe.removeAttribute('src');
    livenessContainer.hidden = true;
    contenedorOriginal.insertBefore(livenessContainer, preparacion);
    document.body.classList.remove('liveness-activo');
}

function volverAPreparacion(mensaje) {
    preparacion.hidden = false;
    btnIniciar.disabled = false;
    statusText.textContent = mensaje;
    btnIniciar.focus();
}

window.addEventListener('message', async (event) => {
    if (!livenessSessionId || event.source !== livenessIframe.contentWindow || event.origin !== window.location.origin) return;

    const data = event.data;
    if (data?.type === 'LIVENESS_INIT_REQUEST') {
        if (!inicioLivenessPendiente) return;

        const inicio = inicioLivenessPendiente;
        inicioLivenessPendiente = null;
        event.source.postMessage(inicio, window.location.origin);
        return;
    }

    if (inicioLivenessPendiente) return;

    if (data?.type === 'LIVENESS_READY') {
        if (detectorLivenessListo) return;
        detectorLivenessListo = true;
        cancelarEsperaDetector();
        iniciarTemporizador();
        return;
    }

    if (data?.type === 'LIVENESS_ERROR') {
        cerrarCaptura();
        volverAPreparacion(MENSAJES_ERROR_DETECTOR.get(data.code) || MENSAJE_ERROR_GENERAL);
        return;
    }

    if (data?.type !== 'LIVENESS_ANALYSIS_COMPLETE' || !detectorLivenessListo) return;

    const sessionId = livenessSessionId;
    cerrarCaptura();
    statusText.textContent = 'Consultando el resultado de la prueba de vida…';
    statusText.focus();

    try {
        const res = await fetch(`${BASE_URL}verificacion-liveness/resultados/${sessionId}`);
        if (!res.ok) throw new Error('No se pudo consultar la prueba de vida');
        const resultado = await res.json();

        if (!resultado.success) {
            volverAPreparacion(resultado.error || 'No se pudo consultar el resultado de la prueba de vida. Vuelva a intentarlo.');
            return;
        }

        if (!(resultado.confidence >= 80) || !resultado.imagenReferencia) {
            volverAPreparacion('No se pudo completar la prueba de vida. Vuelva a intentarlo en un lugar con buena iluminación.');
            return;
        }

        statusText.textContent = 'Estamos comparando su rostro con la foto de referencia…';
        const comparacion = await verificarFacialConLiveness(resultado.imagenReferencia);
        if (!comparacion.success) {
            volverAPreparacion(comparacion.message || 'No se pudo confirmar su identidad. Vuelva a intentarlo.');
            return;
        }

        statusText.textContent = 'Verificación facial completada. Su identidad fue confirmada.';
        await Swal.fire({
            title: 'Verificación facial completada',
            text: `Similitud: ${comparacion.similitud}`,
            icon: 'success',
            confirmButtonText: 'Cerrar'
        });
    } catch {
        volverAPreparacion('No se pudo terminar la verificación. Revise su conexión y vuelva a intentarlo.');
    }
});

async function iniciarLiveness() {
    if (btnIniciar.disabled) return;
    if (!usuarioId) {
        statusText.textContent = 'No se pudo identificar su cuenta. Inicie sesión nuevamente.';
        return;
    }

    btnIniciar.disabled = true;
    statusText.textContent = 'Consultando si puede verificar su identidad…';

    try {
        const urlEstado = `${BASE_URL}rekognition/estado-verificacion/${usuarioId}`;
        const respuestaEstado = await fetch(urlEstado, { headers: { 'Accept': 'application/json' } });
        if (!respuestaEstado.ok) throw new Error('No se pudo consultar la disponibilidad');
        const estado = await respuestaEstado.json();

        if (!estado.permitido) {
            volverAPreparacion(estado.razon === 'sin_registro'
                ? 'Necesita una foto de referencia para continuar. Pida ayuda a un operador de servicio.'
                : estado.mensaje || 'La verificación no está disponible en este momento.');
            return;
        }

        const maxIntentos = estado.maxIntentos || 5;
        const intentoActual = maxIntentos - (estado.intentosRestantes ?? maxIntentos) + 1;
        statusText.textContent = `Preparando la cámara… Intento ${intentoActual} de ${maxIntentos}.`;

        const response = await fetch(`${BASE_URL}verificacion-liveness/crear-sesion`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': window.csrfHash,
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        if (!response.ok) throw new Error('No se pudo preparar la prueba de vida');
        const data = await response.json();
        if (data.csrf_token) window.csrfHash = data.csrf_token;

        if (!data.success) {
            volverAPreparacion(data.error || 'No se pudo preparar la prueba de vida. Vuelva a intentarlo.');
            return;
        }

        const { sessionId, accessKeyId, secretAccessKey, sessionToken } = data;
        const iframeUrl = new URL(`${BASE_URL}liveness-app/index.html`, window.location.href);
        if (iframeUrl.origin !== window.location.origin || iframeUrl.search || iframeUrl.hash
            || ![sessionId, accessKeyId, secretAccessKey, sessionToken].every((campo) => typeof campo === 'string' && campo.trim() !== '')) {
            volverAPreparacion('No se pudo preparar la prueba de vida. Vuelva a intentarlo.');
            return;
        }

        livenessSessionId = sessionId;
        inicioLivenessPendiente = { type: 'LIVENESS_INIT', sessionId, accessKeyId, secretAccessKey, sessionToken };
        preparacion.hidden = true;
        livenessContainer.hidden = false;
        document.body.appendChild(livenessContainer);
        document.body.classList.add('liveness-activo');
        esperaDetector = setTimeout(() => {
            cerrarCaptura();
            volverAPreparacion('El detector no respondió. Vuelva a intentarlo.');
        }, 30000);
        livenessIframe.src = iframeUrl.href;
        livenessIframe.focus();
    } catch {
        if (livenessSessionId) cerrarCaptura();
        volverAPreparacion('No se pudo preparar la prueba de vida. Revise su conexión y vuelva a intentarlo.');
    }
}

async function verificarFacialConLiveness(imagenBase64) {
    const img = new Image();
    await new Promise((resolve, reject) => {
        img.onload = resolve;
        img.onerror = reject;
        img.src = `data:image/jpeg;base64,${imagenBase64}`;
    });

    const canvas = document.createElement('canvas');
    canvas.width = img.width;
    canvas.height = img.height;
    canvas.getContext('2d').drawImage(img, 0, 0);
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    if (!blob) return { success: false, message: 'No se pudo preparar la captura. Vuelva a intentarlo.' };

    const formData = new FormData();
    formData.append('foto_test', blob, 'liveness_referencia.png');
    formData.append('user_id', usuarioId);

    const resp = await fetch(`${BASE_URL}rekognition/verificar-1a1`, {
        method: 'POST',
        body: formData,
        headers: {
            'X-CSRF-TOKEN': window.csrfHash,
            'X-Requested-With': 'XMLHttpRequest'
        }
    });
    if (!resp.ok) throw new Error('No se pudo obtener el resultado de la verificación');
    const data = await resp.json();
    if (data.csrf_token) window.csrfHash = data.csrf_token;
    return data;
}

btnIniciar.addEventListener('click', iniciarLiveness);
