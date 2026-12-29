const { test, expect } = require('@playwright/test');
const { fotoSintetica } = require('./support/fotos-sinteticas');

test.skip(process.env.PLAYWRIGHT_LIVENESS !== '1', 'Ejecute php tests/e2e/support/run-login.php --liveness.');

test('la persona completa la verificación de autoservicio y consulta su comprobante', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  await abrirVerificacion(page, origen, 'liveness');
  await completarDetector(page);
  const dialogo = page.getByRole('dialog');
  await expect(dialogo.getByRole('heading', { name: 'Verificación facial completada', exact: true })).toBeVisible();
  await dialogo.getByRole('button', { name: 'Cerrar', exact: true }).click();

  await page.getByRole('navigation').getByRole('link', { name: 'Mi historial', exact: true }).click();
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

test('la confianza insuficiente y la falta de coincidencia no verifican ni emiten comprobante', async ({ page, baseURL, request }) => {
  const origen = new URL(baseURL);
  await abrirVerificacion(page, origen, 'liveness-fallo');
  const estado = page.getByRole('status');
  await prepararLiveness(request, 'confianza-baja');
  await completarDetector(page);
  await expect(estado).toHaveText('No se pudo completar la prueba de vida. Vuelva a intentarlo en un lugar con buena iluminación.');

  await prepararLiveness(request, 'sin-coincidencia');
  await completarDetector(page);
  await expect(estado).toHaveText('El rostro no coincide con la foto de referencia.');
  await expect(page.getByRole('button', { name: 'Activar cámara', exact: true })).toBeEnabled();

  const { currentUserId } = JSON.parse(await page.locator('script#page-config').textContent());
  const disponible = await page.request.get(new URL(`rekognition/estado-verificacion/${currentUserId}`, origen).href, { maxRedirects: 0 });
  expect(disponible.status()).toBe(200);
  expect(await disponible.json()).toMatchObject({ permitido: true, intentosRestantes: 4 });

  await page.getByRole('navigation').getByRole('link', { name: 'Mi historial', exact: true }).click();
  const fallido = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'Fallido', exact: true }) });
  await expect(fallido).toHaveCount(1);
  await expect(fallido.getByRole('cell', { name: 'El rostro no coincide con la foto de referencia.', exact: true })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Autoservicio', exact: true })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Ver comprobante', exact: true })).toHaveCount(0);
});

test('el sexto intento se bloquea después de cinco comparaciones sin coincidencia', async ({ page, baseURL, request }) => {
  const origen = new URL(baseURL);
  await abrirVerificacion(page, origen, 'liveness-limite');
  const { csrfHash, currentUserId } = JSON.parse(await page.locator('script#page-config').textContent());
  const estado = page.getByRole('status');
  const consultarDisponibilidad = async () => {
    const url = new URL(`rekognition/estado-verificacion/${currentUserId}`, origen);
    const respuesta = await page.request.get(url.href, { maxRedirects: 0 });
    expect(respuesta.status()).toBe(200);
    return respuesta.json();
  };
  expect(await consultarDisponibilidad()).toMatchObject({ permitido: true, intentosRestantes: 5 });

  for (let intento = 1; intento <= 5; intento++) {
    await test.step(`Registrar la comparación fallida ${intento} de 5`, async () => {
      await prepararLiveness(request, 'sin-coincidencia');
      await completarDetector(page);
      await expect(estado).toHaveText('El rostro no coincide con la foto de referencia.');
      expect(await consultarDisponibilidad()).toMatchObject(intento < 5
        ? { permitido: true, intentosRestantes: 5 - intento }
        : { permitido: false, razon: 'limite_intentos' });
    });
  }

  await page.getByRole('button', { name: 'Activar cámara', exact: true }).click();
  await expect(estado).toHaveText('Ha superado el límite de 5 intentos fallidos.');
  await expect(page.locator('iframe[title="Verificación con prueba de vida"]')).toBeHidden();

  const fotoValida = fotoSintetica();
  const respuesta = await page.request.post(new URL('rekognition/verificar-1a1', origen).href, {
    maxRedirects: 0,
    headers: { 'X-CSRF-TOKEN': csrfHash, 'X-Requested-With': 'XMLHttpRequest' },
    multipart: {
      user_id: String(currentUserId),
      foto_test: { name: 'coincidencia.png', mimeType: 'image/png', buffer: fotoValida },
    },
  });
  expect(respuesta.status()).toBe(200);
  expect(await respuesta.json()).toMatchObject({ success: false, razon: 'limite_intentos' });

  await page.getByRole('navigation').getByRole('link', { name: 'Mi historial', exact: true }).click();
  const fallos = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'Fallido', exact: true }) });
  await expect(fallos).toHaveCount(5);
  await expect(page.getByRole('cell', { name: 'Autoservicio', exact: true })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Ver comprobante', exact: true })).toHaveCount(0);
});

test('los errores del detector se explican por su código y nunca por su texto', async ({ page, baseURL }) => {
  await abrirVerificacion(page, new URL(baseURL), 'liveness-fallo');
  const { mensajeServicioFacialNoDisponible } = JSON.parse(await page.locator('script#page-config').textContent());
  const general = 'No se pudo completar la prueba de vida. Vuelva a intentarlo.';
  const textoDelSdk = 'The security token included in the request is expired';

  for (const [caso, error, mensaje] of [
    ['fallo del servicio', { code: 'SERVER_ERROR', payload: 'Rate exceeded' }, mensajeServicioFacialNoDisponible],
    ['cámara sin permiso', { code: 'CAMERA_ACCESS_ERROR', payload: textoDelSdk }, 'No se pudo usar la cámara. Permita el acceso en su navegador y vuelva a intentarlo.'],
    ['código desconocido', { code: 'NEW_SDK_ERROR', payload: textoDelSdk }, general],
    ['sin código', { payload: textoDelSdk }, general],
  ]) {
    await test.step(caso, async () => {
      await page.getByRole('button', { name: 'Activar cámara', exact: true }).click();
      const detector = page.frameLocator('iframe[title="Verificación con prueba de vida"]');
      const finalizar = detector.getByRole('button', { name: 'Finalizar detector simulado', exact: true });
      await expect(finalizar).toBeEnabled();
      await finalizar.evaluate((_, datos) => {
        parent.postMessage({ type: 'LIVENESS_ERROR', ...datos }, location.origin);
      }, error);
      await expect(page.getByRole('status')).toHaveText(mensaje);
      await expect(page.getByRole('button', { name: 'Activar cámara', exact: true })).toBeEnabled();
    });
  }
});

async function prepararLiveness(request, modo) {
  const simulador = new URL(process.env.PLAYWRIGHT_E2E_REKOGNITION);
  expect(simulador.hostname).toBe('127.0.0.1');
  const respuesta = await request.put(new URL(`fixture/liveness/${modo}`, simulador).href, { maxRedirects: 0 });
  expect(respuesta.status()).toBe(204);
}

async function abrirVerificacion(page, origen, cuenta) {
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());

  await page.route((url) => url.origin === origen.origin && url.pathname === '/liveness-app/index.html', async (route) => {
    expect(new URL(route.request().url()).search).toBe('');
    await route.fulfill({ contentType: 'text/html', body: `<!doctype html>
      <button type="button" disabled>Finalizar detector simulado</button>
      <script>
        const finalizar = document.querySelector('button');
        window.addEventListener('message', (event) => {
          if (event.source !== parent || event.origin !== location.origin || event.data?.type !== 'LIVENESS_INIT') return;
          if (!event.data.sessionId || event.data.accessKeyId !== 'FIXTUREACCESSKEY0000'
            || event.data.secretAccessKey !== 'fixture-secret-not-an-aws-credential'
            || event.data.sessionToken !== 'fixture-session-token') return;
          finalizar.disabled = false;
          parent.postMessage({ type: 'LIVENESS_READY' }, location.origin);
        });
        parent.postMessage({ type: 'LIVENESS_INIT_REQUEST' }, location.origin);
        finalizar.addEventListener('click', () => {
          parent.postMessage({ type: 'LIVENESS_ANALYSIS_COMPLETE' }, location.origin);
        });
      </script>` });
  });

  await page.goto('./login');
  await page.getByLabel('Correo electrónico', { exact: true }).fill(`${cuenta}@login.example.invalid`);
  await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
  await page.getByRole('navigation').getByRole('link', { name: 'Verificación con prueba de vida', exact: true }).click();
  await page.waitForLoadState('domcontentloaded');
}

async function completarDetector(page) {
  await page.getByRole('button', { name: 'Activar cámara', exact: true }).click();
  const detector = page.frameLocator('iframe[title="Verificación con prueba de vida"]');
  const finalizar = detector.getByRole('button', { name: 'Finalizar detector simulado', exact: true });
  await expect(finalizar).toBeEnabled();
  await finalizar.click();
}
