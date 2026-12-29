import assert from 'node:assert/strict';
import test from 'node:test';
import { crearIndicadorCondiciones } from '../../public/js/condicionesCaptura.js';

const crearGrupo = () => Array.from({ length: 5 }, () => ({ dataset: {} }));
const estados = (grupo) => grupo.map(({ dataset }) => dataset.estado);
const repetir = (veces, accion) => Array.from({ length: veces }).forEach(accion);

test('la lista y el óvalo muestran las condiciones cumplidas y la actual', () => {
    const [lista, ovalo] = [crearGrupo(), crearGrupo()];
    const indicador = crearIndicadorCondiciones(lista, ovalo);
    repetir(5, () => indicador.actualizar(2));
    assert.deepEqual(estados(lista), ['cumplida', 'cumplida', 'actual', 'pendiente', 'pendiente']);
    assert.deepEqual(estados(ovalo), estados(lista));
});

test('una condición que deja de cumplirse pierde la marca', () => {
    const lista = crearGrupo();
    const indicador = crearIndicadorCondiciones(lista);
    indicador.forzar(4);
    repetir(5, () => indicador.actualizar(0));
    assert.deepEqual(estados(lista), ['actual', 'pendiente', 'pendiente', 'pendiente', 'pendiente']);
});

test('los cuadros aislados no cambian lo que se muestra', () => {
    const lista = crearGrupo();
    const indicador = crearIndicadorCondiciones(lista);
    indicador.forzar(3);
    repetir(10, () => {
        repetir(4, () => indicador.actualizar(1));
        indicador.actualizar(3);
    });
    assert.deepEqual(estados(lista), ['cumplida', 'cumplida', 'cumplida', 'actual', 'pendiente']);
});

test('al reiniciar, todas las condiciones quedan pendientes', () => {
    const lista = crearGrupo();
    const indicador = crearIndicadorCondiciones(lista);
    indicador.forzar(5);
    assert.ok(estados(lista).every((estado) => estado === 'cumplida'));
    indicador.reiniciar();
    assert.ok(estados(lista).every((estado) => estado === 'pendiente'));
});
