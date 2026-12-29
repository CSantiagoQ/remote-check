const { test, expect } = require('@playwright/test');

const { comprobarColoresBarra } = require('./support/barra-progreso');
const { fotoSintetica } = require('./support/fotos-sinteticas');

test.skip(process.env.PLAYWRIGHT_SIN_LIVENESS !== '1', 'Ejecute php tests/e2e/support/run-login.php --sin-liveness.');

test('la persona se verifica sin prueba de vida y consulta su comprobante', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await page.goto('./login');
  await page.getByLabel('Correo electrónico', { exact: true }).fill('sin-liveness@login.example.invalid');
  await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
  const menu = page.getByRole('navigation');
  await menu.getByRole('link', { name: 'Verificación sin prueba de vida', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Verificación sin prueba de vida', exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Activar cámara', exact: true })).toBeVisible();
  await comprobarColoresBarra(page);

  const { csrfHash, currentUserId } = JSON.parse(await page.locator('script#page-config').textContent());
  const enviar = (foto) => page.request.post(new URL('rekognition/verificar-1a1', origen).href, {
    maxRedirects: 0,
    headers: { 'X-CSRF-TOKEN': csrfHash, 'X-Requested-With': 'XMLHttpRequest' },
    multipart: {
      user_id: String(currentUserId),
      foto_test: { name: 'sin_liveness.png', mimeType: 'image/png', buffer: foto },
    },
  });
  const intentos = async () => {
    const respuesta = await page.request.get(new URL(`rekognition/estado-verificacion/${currentUserId}`, origen).href);
    return (await respuesta.json()).intentosRestantes;
  };
  const invalida = await enviar(Buffer.from('no es una imagen'));
  expect(await invalida.json()).toMatchObject({ success: false, message: expect.stringContaining('Formato') });
  await expect(intentos()).resolves.toBe(5);
  const falloAWS = await enviar(fotoSintetica(82));
  expect(await falloAWS.json()).toMatchObject({ success: false, razon: 'aws' });
  await expect(intentos()).resolves.toBe(4);

  const respuesta = await enviar(fotoSintetica());
  expect(respuesta.status()).toBe(200);
  expect(await respuesta.json()).toMatchObject({ success: true, resultado: 'MATCH_EXITOSO' });

  await menu.getByRole('link', { name: 'Mi historial', exact: true }).click();
  const fila = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'Autoservicio', exact: true }) });
  await expect(fila.getByRole('cell', { name: '2040-01', exact: true })).toBeVisible();
  const comprobante = fila.getByRole('link', { name: 'Ver comprobante', exact: true });
  await expect(comprobante).toBeVisible();
  const url = new URL(await comprobante.getAttribute('href'), origen);
  expect(url.origin).toBe(origen.origin);
  const pdf = await page.request.get(url.href, { maxRedirects: 0 });
  expect(pdf.status()).toBe(200);
  expect(pdf.headers()['content-type']).toContain('application/pdf');
  expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
});
