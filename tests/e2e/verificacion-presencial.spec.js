const { test, expect } = require('@playwright/test');

const { comprobarColoresBarra } = require('./support/barra-progreso');
const { fotoSintetica } = require('./support/fotos-sinteticas');
const imagen = fotoSintetica(86);

test.skip(process.env.PLAYWRIGHT_PRESENCIAL !== '1', 'Ejecute php tests/e2e/support/run-login.php --presencial.');

test('el operador verifica a la persona y ella consulta su comprobante presencial', async ({ browser, page: operador, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await operador.context().route('**/*', soloLocal);

  await iniciarSesion(operador, 'operador');
  await operador.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true }).click();
  await operador.getByRole('row').filter({ hasText: 'Prueba presencial' }).getByTitle('Verificar usuario').click();
  await expect(operador.getByRole('heading', { name: 'Verificación Presencial', exact: true })).toBeVisible();
  await comprobarColoresBarra(operador);

  const { csrfHash, currentUserId } = JSON.parse(await operador.locator('script#page-config').textContent());
  const enviar = (buffer) => operador.request.post(new URL('rekognition/verificar-1a1-presencial', origen).href, {
    maxRedirects: 0,
    headers: { 'X-CSRF-TOKEN': csrfHash, 'X-Requested-With': 'XMLHttpRequest' },
    multipart: {
      user_id: String(currentUserId),
      foto_test: { name: 'presencial.png', mimeType: 'image/png', buffer },
    },
  });
  const soloCoincideElFondo = await enviar(fotoSintetica(85));
  expect(await soloCoincideElFondo.json()).toMatchObject({ success: false, message: 'El rostro no coincide con la foto de referencia.' });

  const respuesta = await enviar(imagen);
  expect(respuesta.status()).toBe(200);
  expect(await respuesta.json()).toMatchObject({ success: true, resultado: 'MATCH_EXITOSO' });

  const titular = await browser.newContext({ baseURL });
  try {
    await titular.route('**/*', soloLocal);
    const persona = await titular.newPage();
    await iniciarSesion(persona, 'presencial');
    await persona.getByRole('navigation').getByRole('link', { name: 'Mi historial', exact: true }).click();
    const fila = persona.getByRole('row').filter({ has: persona.getByRole('cell', { name: 'Presencial', exact: true }) });
    await expect(fila.getByRole('cell', { name: '2040-01', exact: true })).toBeVisible();
    const comprobante = fila.getByRole('link', { name: 'Ver comprobante', exact: true });
    await expect(comprobante).toBeVisible();
    const url = new URL(await comprobante.getAttribute('href'), origen);
    expect(url.origin).toBe(origen.origin);
    const pdf = await persona.request.get(url.href, { maxRedirects: 0 });
    expect(pdf.status()).toBe(200);
    expect(pdf.headers()['content-type']).toContain('application/pdf');
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
  } finally {
    await titular.close();
  }
});

async function iniciarSesion(pagina, cuenta) {
  await pagina.goto('./login');
  await pagina.getByLabel('Correo electrónico', { exact: true }).fill(`${cuenta}@login.example.invalid`);
  await pagina.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await pagina.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
}
