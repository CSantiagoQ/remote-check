// Módulo compartido: utilidadesCamara.js
// Funciones de carga de modelos, activación de cámara, espera de video, overlay y captura.

export async function cargarModelos() {
    const modelsUrl = window.MODELS_URL;
    await faceapi.nets.tinyFaceDetector.loadFromUri(modelsUrl);
    await faceapi.nets.faceLandmark68Net.loadFromUri(modelsUrl);
}

export async function iniciarCamara(video) {
    const stream = await navigator.mediaDevices.getUserMedia({
        video: {
            facingMode: "user",
            width: { ideal: 1280 },
            height: { ideal: 720 }
        },
        audio: false
    });
    video.srcObject = stream;
}

export async function esperarVideoListo(video) {
    if (video.videoWidth > 0 && video.videoHeight > 0 && video.readyState >= 2) return;
    if (video.readyState === 0) {
        await new Promise(resolve => video.addEventListener('loadedmetadata', resolve, { once: true }));
    }
    await video.play();
    while (video.videoWidth === 0 || video.videoHeight === 0) {
        await new Promise(resolve => requestAnimationFrame(resolve));
    }
}

function esperarConLimite(tarea, milisegundos) {
    let temporizador;
    const limite = new Promise((_, reject) => {
        temporizador = setTimeout(() => reject(new Error('Tiempo de espera agotado')), milisegundos);
    });
    return Promise.race([tarea, limite]).finally(() => clearTimeout(temporizador));
}

export async function prepararCamaraLocal(video) {
    if (!navigator.mediaDevices?.getUserMedia) {
        throw new Error('La cámara no está disponible en este navegador o conexión. Abra el sistema en un navegador compatible y mediante una conexión segura.');
    }

    // Cargar los modelos antes de solicitar la cámara evita abrirla si la carga falla.
    try {
        await esperarConLimite(cargarModelos(), 15000);
    } catch (error) {
        throw new Error('No se pudieron cargar los recursos de la cámara. Verifique la conexión y reintente.', { cause: error });
    }

    try {
        await iniciarCamara(video);
    } catch (error) {
        const mensajes = {
            NotAllowedError: 'Permita el acceso a la cámara en la configuración del sitio y reintente.',
            SecurityError: 'Permita el acceso a la cámara en la configuración del sitio y reintente.',
            NotFoundError: 'No se encontró una cámara. Conecte una y reintente.',
            NotReadableError: 'La cámara no está disponible. Cierre otras aplicaciones que puedan estar usándola y reintente.'
        };
        throw new Error(mensajes[error.name] || 'No se pudo abrir la cámara. Revise que esté conectada y reintente.', { cause: error });
    }

    try {
        await esperarConLimite(video.play(), 10000);
        if (!video.videoWidth || !video.videoHeight) throw new Error('Video sin imagen');
    } catch (error) {
        detenerCamara(video);
        throw new Error('La cámara se abrió, pero no mostró imagen. Revise la conexión de la cámara y reintente.', { cause: error });
    }
}

export function detenerCamara(video) {
    const stream = video.srcObject;
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }
    video.pause();
}

export function configurarOverlay(video, canvas) {
    const containerWidth = video.clientWidth;
    const containerHeight = video.clientHeight;
    let originalWidth = video.videoWidth;
    let originalHeight = video.videoHeight;

    if (originalWidth === 0 || originalHeight === 0) {
        console.warn('videoWidth/videoHeight aún son 0');
    }

    const scale = Math.max(containerWidth / originalWidth, containerHeight / originalHeight);
    const offsetX = (containerWidth - originalWidth * scale) / 2;
    const offsetY = (containerHeight - originalHeight * scale) / 2;
    canvas.width = containerWidth;
    canvas.height = containerHeight;

    const transformPoint = (x, y) => {
        const mirroredX = originalWidth - x;
        return { x: mirroredX * scale + offsetX, y: y * scale + offsetY };
    };

    const transformBox = (box) => {
        const mirroredX = originalWidth - (box.x + box.width);
        return {
            x: mirroredX * scale + offsetX,
            y: box.y * scale + offsetY,
            width: box.width * scale,
            height: box.height * scale
        };
    };

    const drawDetection = (detection, ctx) => {
        if (!detection || !detection.detection) return false;
        const box = detection.detection.box;
        const tBox = transformBox(box);
        if (tBox.x < 0 || tBox.y < 0 || tBox.x + tBox.width > canvas.width || tBox.y + tBox.height > canvas.height) return false;
        if (isNaN(tBox.x) || isNaN(tBox.y) || isNaN(tBox.width) || isNaN(tBox.height)) return false;

        ctx.strokeStyle = '#ff0000';
        ctx.lineWidth = 2;
        ctx.strokeRect(tBox.x, tBox.y, tBox.width, tBox.height);
        const score = detection.detection.score;
        ctx.font = 'bold 12px Arial';
        ctx.fillStyle = 'rgba(0,0,0,0.6)';
        ctx.fillRect(tBox.x - 2, tBox.y - 18, 40, 16);
        ctx.fillStyle = '#00ff00';
        ctx.fillText(`${Math.round(score * 100)}%`, tBox.x, tBox.y - 5);

        if (detection.landmarks && detection.landmarks.positions) {
            ctx.fillStyle = '#00ff00';
            for (const point of detection.landmarks.positions) {
                const p = transformPoint(point.x, point.y);
                if (!isNaN(p.x) && !isNaN(p.y)) {
                    ctx.beginPath();
                    ctx.arc(p.x, p.y, 2, 0, 2 * Math.PI);
                    ctx.fill();
                }
            }
        }
        return true;
    };

    return { transformPoint, transformBox, drawDetection };
}

export function capturarBlobEstandarizado(video) {
    return new Promise((resolve, reject) => {
        const anchoFinal = 320;
        const altoFinal = 570;
        const anchoReal = video.videoWidth;
        const altoReal = video.videoHeight;

        let sx, sy, sWidth, sHeight;
        const relacionReal = anchoReal / altoReal;
        const relacionFinal = anchoFinal / altoFinal;

        if (relacionReal > relacionFinal) {
            sHeight = altoReal;
            sWidth = altoReal * relacionFinal;
            sx = (anchoReal - sWidth) / 2;
            sy = 0;
        } else {
            sWidth = anchoReal;
            sHeight = anchoReal / relacionFinal;
            sx = 0;
            sy = (altoReal - sHeight) / 2;
        }

        const canvas = document.createElement('canvas');
        canvas.width = anchoFinal;
        canvas.height = altoFinal;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, sx, sy, sWidth, sHeight, 0, 0, anchoFinal, altoFinal);

        canvas.toBlob(blob => {
            if (blob) resolve(blob);
            else reject(new Error('No se pudo generar la imagen'));
        }, 'image/png');
    });
}

export function capturarDataURL(video) {
    return new Promise((resolve, reject) => {
        const anchoFinal = 320;
        const altoFinal = 570;
        const anchoReal = video.videoWidth;
        const altoReal = video.videoHeight;

        let sx, sy, sWidth, sHeight;
        const relacionReal = anchoReal / altoReal;
        const relacionFinal = anchoFinal / altoFinal;

        if (relacionReal > relacionFinal) {
            sHeight = altoReal;
            sWidth = altoReal * relacionFinal;
            sx = (anchoReal - sWidth) / 2;
            sy = 0;
        } else {
            sWidth = anchoReal;
            sHeight = anchoReal / relacionFinal;
            sx = 0;
            sy = (altoReal - sHeight) / 2;
        }

        const canvas = document.createElement('canvas');
        canvas.width = anchoFinal;
        canvas.height = altoFinal;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, sx, sy, sWidth, sHeight, 0, 0, anchoFinal, altoFinal);

        resolve(canvas.toDataURL('image/png'));
    });
}