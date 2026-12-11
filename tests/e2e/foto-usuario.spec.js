const { test, expect } = require('@playwright/test');

// PNG sintético de 2 × 2, distinto de la referencia de 1 × 1 precargada para el cambio.
const fotoNueva = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWPUbNjJwMDAxMDAwMDAAAAQMgFmusnMvgAAAABJRU5ErkJggg==', 'base64');

test.skip(process.env.PLAYWRIGHT_FOTO_USUARIO !== '1', 'Ejecute php tests/e2e/support/run-login.php --foto-usuario.');

test('el operador registra y cambia fotos de referencia y los dos resultados quedan en el historial', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await iniciarSesion(page, 'operador');

  for (const { nombre, estado, tipo, resultado } of [
    { nombre: 'Prueba foto-registro', estado: 'Sin fotografía registrada', tipo: 'R', resultado: 'Registro' },
    { nombre: 'Prueba foto-cambio', estado: 'Fotografía actual', tipo: 'C', resultado: 'Cambio de foto' },
  ]) {
    await test.step(resultado, async () => {
      const persona = await buscarEnPersonal(page, nombre);
      await persona.getByTitle('Registrar imagen', { exact: true }).click();
      // El módulo enlaza «Confirmar y continuar» después de cargar el documento.
      await page.waitForLoadState('domcontentloaded');
      await expect(page.getByRole('heading', { name: 'Registro facial', exact: true })).toBeVisible();
      await expect(page.getByText(estado, { exact: true })).toBeVisible();
      const { csrfHash, currentUserId } = JSON.parse(await page.locator('script#page-config').textContent());
      const referencia = new URL(`usuario/foto/${currentUserId}`, origen);
      if (tipo === 'C') {
        const anterior = await page.request.get(referencia.href, { maxRedirects: 0 });
        expect(anterior.status()).toBe(200);
        expect(await anterior.body()).not.toEqual(fotoNueva);
      }
      await page.getByRole('button', { name: 'Confirmar y continuar', exact: true }).click();
      await expect(page.getByRole('heading', { name: 'Capturar foto', exact: true })).toBeVisible();

      const datos = { user_id: currentUserId, imagen: `data:image/png;base64,${fotoNueva.toString('base64')}` };
      const validacion = await enviarFoto(page, origen, 'validar-calidad', csrfHash, datos);
      expect(validacion.status()).toBe(200);
      const validada = await validacion.json();
      expect(validada).toMatchObject({ success: true, token_validacion: expect.any(String) });
      const guardado = await enviarFoto(page, origen, 'procesar-imagen', validada.csrf_token, {
        ...datos, token_validacion: validada.token_validacion,
      });
      expect(guardado.status()).toBe(200);
      expect(await guardado.json()).toMatchObject({ success: true, tipo });

      const actual = await page.request.get(referencia.href, { maxRedirects: 0 });
      expect(actual.status()).toBe(200);
      expect(actual.headers()['content-type']).toContain('image/png');
      expect(await actual.body()).toEqual(fotoNueva);
      const filaPersonal = await buscarEnPersonal(page, nombre);
      await filaPersonal.getByTitle('Ver historial', { exact: true }).click();
      const fila = page.getByRole('row').filter({ has: page.getByRole('cell', { name: resultado, exact: true }) });
      await expect(fila.getByRole('cell', { name: '2040-01', exact: true })).toBeVisible();
    });
  }
});

test('se bloquea el cambio de foto si la persona se verifica antes del guardado', async ({ browser, page: operador, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await operador.context().route('**/*', soloLocal);
  const titular = await browser.newContext({ baseURL });
  try {
    await titular.route('**/*', soloLocal);
    const persona = await titular.newPage();
    await iniciarSesion(operador, 'operador');
    const fila = await buscarEnPersonal(operador, 'Prueba foto-verificada');
    await fila.getByTitle('Registrar imagen', { exact: true }).click();
    await expect(operador.getByText('Fotografía actual', { exact: true })).toBeVisible();
    const { csrfHash, currentUserId } = JSON.parse(await operador.locator('script#page-config').textContent());
    const referencia = new URL(`usuario/foto/${currentUserId}`, origen);
    const antes = await operador.request.get(referencia.href, { maxRedirects: 0 });
    expect(antes.status()).toBe(200);
    const fotoOriginal = await antes.body();
    expect(fotoOriginal).not.toEqual(fotoNueva);

    const datos = { user_id: currentUserId, imagen: `data:image/png;base64,${fotoNueva.toString('base64')}` };
    const validada = await test.step('El operador valida la foto nueva antes de que la persona se verifique', async () => {
      const respuesta = await enviarFoto(operador, origen, 'validar-calidad', csrfHash, datos);
      expect(respuesta.status()).toBe(200);
      const validacion = await respuesta.json();
      expect(validacion).toMatchObject({ success: true, token_validacion: expect.any(String) });
      return validacion;
    });

    await test.step('La persona completa su verificación en otra sesión', async () => {
      await iniciarSesion(persona, 'foto-verificada');
      await persona.getByRole('navigation').getByRole('link', { name: 'Verificación sin prueba de vida', exact: true }).click();
      const captura = JSON.parse(await persona.locator('script#page-config').textContent());
      expect(String(captura.currentUserId)).toBe(String(currentUserId));
      const respuesta = await persona.request.post(new URL('rekognition/verificar-1a1', origen).href, {
        maxRedirects: 0,
        headers: { 'X-CSRF-TOKEN': captura.csrfHash, 'X-Requested-With': 'XMLHttpRequest' },
        multipart: {
          user_id: String(captura.currentUserId),
          foto_test: { name: 'verificacion.png', mimeType: 'image/png', buffer: fotoOriginal },
        },
      });
      expect(respuesta.status()).toBe(200);
      expect(await respuesta.json()).toMatchObject({ success: true, resultado: 'MATCH_EXITOSO' });
    });

    await test.step('El guardado se rechaza sin modificar la referencia ni el historial', async () => {
      const guardado = await enviarFoto(operador, origen, 'procesar-imagen', validada.csrf_token, {
        ...datos, token_validacion: validada.token_validacion,
      });
      expect(guardado.status()).toBe(200);
      expect(await guardado.json()).toMatchObject({ success: false, razon: 'ya_verifico_periodo' });
      const despues = await operador.request.get(referencia.href, { maxRedirects: 0 });
      expect(despues.status()).toBe(200);
      expect(await despues.body()).toEqual(fotoOriginal);

      await persona.getByRole('navigation').getByRole('link', { name: 'Mi historial', exact: true }).click();
      await expect(persona.getByRole('cell', { name: 'Autoservicio', exact: true })).toBeVisible();
      await expect(persona.getByRole('cell', { name: 'Cambio de foto', exact: true })).toHaveCount(0);
    });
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

async function buscarEnPersonal(pagina, nombre) {
  await pagina.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true }).click();
  await pagina.getByRole('searchbox', { name: 'Buscar:', exact: true }).fill(nombre);
  return pagina.getByRole('row').filter({ has: pagina.getByRole('cell', { name: nombre, exact: true }) });
}

function enviarFoto(pagina, origen, accion, csrf, data) {
  return pagina.request.post(new URL(`foto-usuario/${accion}`, origen).href, {
    maxRedirects: 0,
    headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    data,
  });
}
