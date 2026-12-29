const { test, expect } = require('@playwright/test');

test.skip(process.env.PLAYWRIGHT_HISTORIAL !== '1', 'Use --historial con el runner E2E.');

const busquedas = [
  ['Autoservicio', ['Autoservicio']],
  ['Presencial', ['Presencial']],
  ['Registro', ['Registro']],
  ['registro', ['Registro']],
  ['Cambio de foto', ['Cambio de foto']],
  ['Especial', ['Especial', 'Fallido de Especial']],
  ['Fallido', ['Fallido', 'Fallido de Especial']],
  ['Fallo Interno', ['Fallo Interno']],
  ['Fall', ['Fallido', 'Fallido de Especial', 'Fallo Interno']],
  ['2019-12', ['Autoservicio', 'Fallido de Especial']],
  ['31/12/2019', ['Autoservicio']],
  ['37', ['Fallido']],
  ['Luz insuficiente', ['Fallido']],
  ['X', []],
  ['Inexistente', []],
];

test('la búsqueda del historial usa el estado que muestra la tabla', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.route('**/*', route => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await page.goto('./login');
  await page.getByLabel('Correo electrónico', { exact: true }).fill('user@login.example.invalid');
  await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
  await expect(page).toHaveURL(origen.href);

  for (const [texto, esperados] of busquedas) {
    await test.step(`buscar «${texto}»`, async () => {
      const resultado = await buscar(page, { 'search[value]': texto });
      expect(resultado.estados).toEqual(esperados);
      expect(resultado.filtrados).toBe(esperados.length);
      expect(resultado.total).toBe(8);
    });
  }

  await test.step('el total filtrado no depende de la página y respeta el periodo', async () => {
    const pagina = await buscar(page, { 'search[value]': 'Fall', length: '1' });
    expect(pagina.estados).toHaveLength(1);
    expect(pagina.filtrados).toBe(3);
    const periodo = await buscar(page, { 'search[value]': 'Fall', periodo_filtro: '2020-01' });
    expect(periodo.estados).toEqual(['Fallido', 'Fallo Interno']);
    expect(periodo.filtrados).toBe(2);
  });

  await test.step('el buscador de la página muestra sólo las filas encontradas', async () => {
    await page.goto('./mis-verificaciones');
    const estados = page.locator('#tablaHistorial tbody').locator('.badge-exito, .badge-fallo');
    await expect(estados).toHaveCount(8);
    await page.locator('.dt-search input').fill('Registro');
    await expect(estados).toHaveText(['Registro']);
  });
});

async function buscar(page, parametros) {
  const respuesta = await page.request.get('./mis-verificaciones/obtener-datos', {
    params: { draw: '1', start: '0', length: '100', ...parametros },
  });
  expect(respuesta.status()).toBe(200);
  const datos = await respuesta.json();
  return {
    estados: datos.data.map(fila => fila[2].replace(/<[^>]*>/g, '')).sort(),
    filtrados: datos.recordsFiltered,
    total: datos.recordsTotal,
  };
}
