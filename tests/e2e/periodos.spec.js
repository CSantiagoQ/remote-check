const { test, expect } = require('@playwright/test');

test.skip(process.env.PLAYWRIGHT_PERIODOS !== '1', 'Use --periodos, --periodo-bloqueado o --periodo-reinicio con el runner E2E.');

test('el administrador abre el siguiente periodo y el enlace del anterior caduca', { tag: '@abrir-periodo' }, async ({ browser, page: admin, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await admin.context().route('**/*', soloLocal);
  const publico = await browser.newContext({ baseURL });
  try {
    await publico.route('**/*', soloLocal);
    const persona = await publico.newPage();
    await iniciarSesion(admin);
    const enlace = await crearEnlace(admin, origen, 'Prueba USER');
    await persona.goto(enlace.href);
    const comenzar = persona.getByRole('button', { name: 'Comenzar captura', exact: true });
    await expect(comenzar).toBeVisible();

    await abrirSiguientePeriodo(admin);

    await persona.reload();
    await expect(persona.getByText('El enlace ha expirado.', { exact: true })).toBeVisible();
    await expect(comenzar).toHaveCount(0);
  } finally {
    await publico.close();
  }
});

test('una aprobación pendiente bloquea el siguiente periodo sin invalidar otro enlace', { tag: '@periodo-bloqueado' }, async ({ browser, page: admin, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await admin.context().route('**/*', soloLocal);
  const publico = await browser.newContext({ baseURL });
  try {
    await publico.route('**/*', soloLocal);
    const persona = await publico.newPage();
    await iniciarSesion(admin);
    const enlacePendiente = await crearEnlace(admin, origen, 'Prueba USER');
    const enlaceVigente = await crearEnlace(admin, origen, 'Prueba enlace-vigente');

    await persona.goto(enlaceVigente.href);
    const comenzar = persona.getByRole('button', { name: 'Comenzar captura', exact: true });
    await expect(comenzar).toBeVisible();

    await persona.goto(enlacePendiente.href);
    await comenzar.click();
    await expect(persona.getByRole('heading', { name: 'Captura de foto', exact: true })).toBeVisible();
    const captura = JSON.parse(await persona.locator('script#page-config').textContent());
    const foto = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64');
    const envio = await persona.request.post(new URL('registro-remoto/procesar-foto', origen).href, {
      maxRedirects: 0,
      headers: { [captura.CSRF_HEADER]: captura.CSRF_HASH, 'X-Requested-With': 'XMLHttpRequest' },
      multipart: { token: captura.TOKEN, foto: { name: 'pendiente.png', mimeType: 'image/png', buffer: foto } },
    });
    expect(envio.status()).toBe(200);
    expect(await envio.json()).toMatchObject({ success: true });
    const pendiente = persona.getByRole('heading', { name: 'Foto pendiente de revisión', exact: true });
    await persona.goto(enlacePendiente.href);
    await expect(pendiente).toBeVisible();

    const bloqueo = 'No se puede abrir un nuevo periodo porque existen solicitudes de aprobación pendientes.';
    await admin.getByRole('navigation').getByRole('link', { name: 'Periodos', exact: true }).click();
    await expect(periodoActivo(admin)).toHaveText('2020-01');
    await expect(admin.getByText(bloqueo, { exact: true })).toBeVisible();
    await expect(admin.getByRole('button', { name: 'Abrir periodo', exact: true })).toBeDisabled();

    const { periodosConfig: config } = JSON.parse(await admin.locator('script#page-config').textContent());
    const destino = new URL(config.abrirUrl);
    expect(destino.origin).toBe(origen.origin);
    const intento = await admin.request.post(destino.href, {
      maxRedirects: 0,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      form: {
        [config.csrfTokenName]: config.csrfHash,
        fecha_inicio: '2020-02-01',
        fecha_fin: '2020-02-29',
        confirmacion: 'ABRIR 2020-02',
      },
    });
    expect(intento.status()).toBe(200);
    expect(await intento.json()).toMatchObject({ success: false, message: bloqueo });
    await admin.reload();
    await expect(periodoActivo(admin)).toHaveText('2020-01');
    await persona.reload();
    await expect(pendiente).toBeVisible();
    await persona.goto(enlaceVigente.href);
    await expect(comenzar).toBeVisible();
  } finally {
    await publico.close();
  }
});

test('una persona vuelve a verificar su identidad en el nuevo periodo y conserva ambos comprobantes', { tag: '@periodo-reinicio' }, async ({ browser, page: admin, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await admin.context().route('**/*', soloLocal);
  const titular = await browser.newContext({ baseURL });
  try {
    await titular.route('**/*', soloLocal);
    const persona = await titular.newPage();
    const menu = persona.getByRole('navigation');
    const estado = persona.locator('[data-employee-verification]').getByRole('status');
    const historial = menu.getByRole('link', { name: 'Mi historial', exact: true });
    const inicio = menu.getByRole('link', { name: 'Inicio', exact: true });
    const anterior = await test.step('Verificar en el primer periodo y consultar el comprobante', async () => {
      await iniciarSesion(persona, 'periodo-reinicio');
      await verificarSinCaptura(persona, origen);
      await inicio.click();
      await expect(estado).toHaveText('Ya verificó su identidad en este periodo.');
      await historial.click();
      return consultarComprobante(persona, origen, '2020-01');
    });

    await test.step('Abrir el siguiente periodo y confirmar que la misma persona está pendiente', async () => {
      await iniciarSesion(admin);
      await abrirSiguientePeriodo(admin);
      await inicio.click();
      await expect(estado).toContainText('Verificación pendiente');
      await expect(persona.getByRole('link', { name: 'Iniciar verificación facial', exact: true })).toBeVisible();
    });

    await test.step('Verificar de nuevo y comprobar que se conservan ambos PDF', async () => {
      await verificarSinCaptura(persona, origen);
      await historial.click();
      const conservado = await consultarComprobante(persona, origen, '2020-01');
      const nuevo = await consultarComprobante(persona, origen, '2020-02');
      expect(conservado).toEqual(anterior);
      expect(nuevo.url).not.toBe(anterior.url);
    });
  } finally {
    await titular.close();
  }
});

async function iniciarSesion(pagina, cuenta = 'admin') {
  await pagina.goto('./login');
  await pagina.getByLabel('Correo electrónico', { exact: true }).fill(`${cuenta}@login.example.invalid`);
  await pagina.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await pagina.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
}

async function abrirSiguientePeriodo(admin) {
  await admin.getByRole('navigation').getByRole('link', { name: 'Periodos', exact: true }).click();
  const activo = periodoActivo(admin);
  const dialogo = admin.getByRole('dialog');
  await expect(activo).toHaveText('2020-01');
  await admin.getByLabel('Fecha de inicio', { exact: true }).fill('2020-02-01');
  await admin.getByLabel('Fecha de fin', { exact: true }).fill('2020-02-29');
  await admin.getByLabel('Confirmación', { exact: true }).fill('ABRIR 2020-02');
  await admin.getByRole('button', { name: 'Abrir periodo', exact: true }).click();
  await dialogo.getByRole('button', { name: 'Sí, abrir periodo', exact: true }).click();
  await expect(dialogo.getByRole('heading', { name: 'Periodo abierto', exact: true })).toBeVisible();
  await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
  await expect(activo).toHaveText('2020-02');
}

async function verificarSinCaptura(pagina, origen) {
  await pagina.getByRole('navigation').getByRole('link', { name: 'Verificación sin prueba de vida', exact: true }).click();
  const { csrfHash, currentUserId } = JSON.parse(await pagina.locator('script#page-config').textContent());
  const foto = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64');
  const respuesta = await pagina.request.post(new URL('rekognition/verificar-1a1', origen).href, {
    maxRedirects: 0,
    headers: { 'X-CSRF-TOKEN': csrfHash, 'X-Requested-With': 'XMLHttpRequest' },
    multipart: {
      user_id: String(currentUserId),
      foto_test: { name: 'periodo.png', mimeType: 'image/png', buffer: foto },
    },
  });
  expect(respuesta.status()).toBe(200);
  expect(await respuesta.json()).toMatchObject({ success: true, resultado: 'MATCH_EXITOSO' });
}

async function consultarComprobante(pagina, origen, periodo) {
  const fila = pagina.getByRole('row')
    .filter({ has: pagina.getByRole('cell', { name: periodo, exact: true }) })
    .filter({ has: pagina.getByRole('cell', { name: 'Autoservicio', exact: true }) });
  const enlace = fila.getByRole('link', { name: 'Ver comprobante', exact: true });
  await expect(enlace).toBeVisible();
  const url = new URL(await enlace.getAttribute('href'), origen);
  expect(url.origin).toBe(origen.origin);
  const pdf = await pagina.request.get(url.href, { maxRedirects: 0 });
  expect(pdf.status()).toBe(200);
  expect(pdf.headers()['content-type']).toContain('application/pdf');
  const contenido = await pdf.body();
  expect(contenido.subarray(0, 5).toString()).toBe('%PDF-');
  return { url: url.href, contenido };
}

async function crearEnlace(admin, origen, nombre) {
  await admin.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true }).click();
  await admin.getByRole('row').filter({ hasText: nombre }).getByTitle('Generar enlace remoto', { exact: true }).click();
  const dialogo = admin.getByRole('dialog');
  await expect(dialogo.getByRole('heading', { name: 'Enlace generado', exact: true })).toBeVisible();
  const enlace = new URL(await dialogo.getByRole('textbox').inputValue());
  expect(enlace.origin).toBe(origen.origin);
  await admin.keyboard.press('Escape');
  await expect(dialogo).toBeHidden();
  return enlace;
}

function periodoActivo(admin) {
  return admin.getByText('Periodo activo', { exact: true }).locator('..').locator('dd');
}
