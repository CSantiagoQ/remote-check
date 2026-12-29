import assert from 'node:assert/strict';
import test from 'node:test';
import { crearEvaluadorOjos } from '../../public/js/aperturaOjos.js';

function rostro(ear) {
    const ancho = 100;
    const mitad = (ear * ancho) / 2;
    const ojo = [
        { x: 0, y: 0 },
        { x: 30, y: -mitad },
        { x: 70, y: -mitad },
        { x: ancho, y: 0 },
        { x: 70, y: mitad },
        { x: 30, y: mitad },
    ];
    return { getLeftEye: () => ojo, getRightEye: () => ojo };
}

function evaluarCuadros(evaluador, valores) {
    return valores.map((ear) => evaluador.evaluar(rostro(ear)));
}

const repetir = (cantidad, ear) => Array(cantidad).fill(ear);

test('no acepta valores por debajo del umbral', () => {
    const resultados = evaluarCuadros(crearEvaluadorOjos(), repetir(400, 0.22));
    assert.ok(resultados.every(({ abiertos, abiertosEnCuadro }) => !abiertos && !abiertosEnCuadro));
});

test('no acepta un cuadro aislado por encima del umbral', () => {
    const resultados = evaluarCuadros(crearEvaluadorOjos(), [...repetir(20, 0.22), 0.30, ...repetir(20, 0.22)]);
    assert.ok(resultados.every(({ abiertos }) => !abiertos));
    assert.equal(resultados.filter(({ abiertosEnCuadro }) => abiertosEnCuadro).length, 1);
});

test('cada cuadro aporta una sola muestra', () => {
    const resultados = evaluarCuadros(crearEvaluadorOjos(), repetir(12, 0.30));
    assert.equal(resultados.findIndex(({ abiertos }) => abiertos), 11);
});

test('acepta una variación de ±5 % entre cuadros', () => {
    const valores = Array.from({ length: 60 }, (_, i) => 0.30 * (i % 2 ? 1.05 : 0.95));
    const resultados = evaluarCuadros(crearEvaluadorOjos(), valores);
    assert.ok(resultados.slice(11).every(({ abiertos }) => abiertos));
});

test('tolera un parpadeo de hasta tres cuadros, pero lo distingue del cuadro actual', () => {
    const evaluador = crearEvaluadorOjos();
    evaluarCuadros(evaluador, repetir(15, 0.30));
    assert.deepEqual(evaluarCuadros(evaluador, repetir(3, 0.10)), Array(3).fill({ abiertos: true, abiertosEnCuadro: false }));
    assert.deepEqual(evaluador.evaluar(rostro(0.30)), { abiertos: true, abiertosEnCuadro: true });
});

test('deja de aceptar los ojos si permanecen cerrados', () => {
    const evaluador = crearEvaluadorOjos();
    evaluarCuadros(evaluador, repetir(15, 0.30));
    assert.equal(evaluarCuadros(evaluador, repetir(4, 0.10)).at(-1).abiertos, false);
});

test('reiniciar descarta los cuadros anteriores', () => {
    const evaluador = crearEvaluadorOjos();
    evaluarCuadros(evaluador, repetir(15, 0.30));
    evaluador.reiniciar();
    assert.equal(evaluador.evaluar(rostro(0.30)).abiertos, false);
});
