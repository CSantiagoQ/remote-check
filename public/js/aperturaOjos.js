import { calcularEAR } from './utilidadesGeometria.js';

const UMBRAL_EAR = 0.25;
const CUADROS_RECIENTES = 15;
const CUADROS_ABIERTOS_MINIMOS = 12;

export function crearEvaluadorOjos() {
    let recientes = [];

    function evaluar(landmarks) {
        const ear = (calcularEAR(landmarks.getLeftEye()) + calcularEAR(landmarks.getRightEye())) / 2;
        const abiertosEnCuadro = ear > UMBRAL_EAR;
        recientes = [...recientes, abiertosEnCuadro].slice(-CUADROS_RECIENTES);

        return {
            abiertos: recientes.filter(Boolean).length >= CUADROS_ABIERTOS_MINIMOS,
            abiertosEnCuadro
        };
    }

    function reiniciar() {
        recientes = [];
    }

    return { evaluar, reiniciar };
}
