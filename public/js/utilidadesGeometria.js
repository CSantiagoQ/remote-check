// Módulo compartido: utilidadesGeometria.js
// Funciones matemáticas puras para análisis facial.

export function calcularEAR(eye) {
    const v1 = distancia(eye[1], eye[5]);
    const v2 = distancia(eye[2], eye[4]);
    const h = distancia(eye[0], eye[3]);
    return (v1 + v2) / (2.0 * h);
}

export function distancia(a, b) {
    return Math.hypot(a.x - b.x, a.y - b.y);
}

export function evaluarPosicion(landmarks, width, height) {
    const punto = obtenerCentroRostro(landmarks);
    const valor = puntoDentroDelOvalo(punto, width, height);
    if (valor <= 0.01) return "verde";
    if (valor <= 0.10) return "amarillo";
    return "rojo";
}

export function obtenerCentroRostro(landmarks) {
    const nariz = landmarks.getNose();
    return nariz[1];
}

export function puntoDentroDelOvalo(punto, width, height) {
    const h = width / 2, k = height / 2;
    const a = width * 0.35, b = height * 0.45;
    return ((punto.x - h) ** 2) / (a ** 2) + ((punto.y - k) ** 2) / (b ** 2);
}

export function acercarse(landmarks) {
    const mandibula = landmarks.getJawOutline();
    return Math.abs(mandibula[16].x - mandibula[0].x);
}

export function calcularPitch(landmarks) {
    const nose = landmarks.getNose();
    const jaw = landmarks.getJawOutline();
    const leftEye = landmarks.getLeftEye();
    const rightEye = landmarks.getRightEye();
    const eyeCenter = { x: (leftEye[0].x + rightEye[3].x) / 2, y: (leftEye[0].y + rightEye[3].y) / 2 };
    const noseTip = nose[3];
    const chin = jaw[8];
    const distEyeToNose = noseTip.y - eyeCenter.y;
    const distNoseToChin = chin.y - noseTip.y;
    return distEyeToNose / distNoseToChin;
}

export function miradaDelante(landmarks) {
    return Math.abs(estimarYaw(landmarks)) < 0.05;
}

export function estimarYaw(landmarks) {
    const nariz = landmarks.getNose()[3];
    const ojoIzq = centro(landmarks.getLeftEye());
    const ojoDer = centro(landmarks.getRightEye());
    const centroOjos = { x: (ojoIzq.x + ojoDer.x) / 2, y: (ojoIzq.y + ojoDer.y) / 2 };
    return (nariz.x - centroOjos.x) / (ojoDer.x - ojoIzq.x);
}

export function centro(puntos) {
    const x = puntos.reduce((sum, p) => sum + p.x, 0) / puntos.length;
    const y = puntos.reduce((sum, p) => sum + p.y, 0) / puntos.length;
    return { x, y };
}