const { expect } = require('@playwright/test');

async function comprobarColoresBarra(pagina) {
  const colores = await pagina.evaluate(async () => {
    const { crearControladorBarraProgreso } = await import('/js/controladorUI.js');
    const contenedor = document.getElementById('barraCargaContainer');
    const barra = document.getElementById('barraCarga');
    const color = () => getComputedStyle(barra).backgroundColor;
    const muestra = barra.parentElement.appendChild(document.createElement('div'));
    const variable = (nombre) => {
      muestra.style.backgroundColor = `var(${nombre})`;
      return getComputedStyle(muestra).backgroundColor;
    };
    const acento = variable('--ui-accent');
    const peligro = variable('--ui-danger');
    muestra.remove();

    const inicial = color();
    const control = crearControladorBarraProgreso(contenedor, barra, null);
    control.iniciar();
    const enCurso = color();
    control.completar(true);
    const correcto = color();
    control.reiniciar();
    control.iniciar();
    control.completar(false);
    const fallido = color();
    control.reiniciar();
    const reiniciada = color();
    return { acento, peligro, estados: { inicial, enCurso, correcto, fallido, reiniciada } };
  });

  const { acento, peligro, estados } = colores;
  expect(acento).not.toBe(peligro);
  expect(estados).toEqual({
    inicial: acento, enCurso: acento, correcto: acento, fallido: peligro, reiniciada: acento,
  });
}

module.exports = { comprobarColoresBarra };
