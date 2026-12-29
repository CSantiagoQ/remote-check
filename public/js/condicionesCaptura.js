const CUADROS_ESTABLES = 5;

export function crearIndicadorCondiciones(...grupos) {
    const elementos = grupos.map((grupo) => [...grupo]);
    let mostradas = -1;
    let candidata = -1;
    let repeticiones = 0;

    function pintar(cumplidas) {
        mostradas = cumplidas;
        candidata = cumplidas;
        repeticiones = 0;
        elementos.forEach((grupo) => grupo.forEach((elemento, indice) => {
            if (cumplidas > indice) elemento.dataset.estado = 'cumplida';
            else elemento.dataset.estado = cumplidas === indice ? 'actual' : 'pendiente';
        }));
    }

    function actualizar(cumplidas) {
        repeticiones = cumplidas === candidata ? repeticiones + 1 : 1;
        candidata = cumplidas;
        if (cumplidas !== mostradas && repeticiones >= CUADROS_ESTABLES) pintar(cumplidas);
    }

    return { actualizar, forzar: pintar, reiniciar: () => pintar(-1) };
}
