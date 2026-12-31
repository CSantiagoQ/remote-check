const { test, expect } = require('@playwright/test');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const { fotoSintetica, fotoSinteticaConExif } = require('./support/fotos-sinteticas');

const fotoNueva = fotoSinteticaConExif(81);

test.skip(process.env.PLAYWRIGHT_FOTO_USUARIO !== '1', 'Ejecute php tests/e2e/support/run-login.php --foto-usuario.');

test('el operador registra y cambia fotos de referencia y los dos resultados quedan en el historial', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await iniciarSesion(page, 'operador');

  await test.step('El aviso de foto faltante usa los colores de la interfaz', async () => {
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true })).toBeVisible();
    await page.goto('./actualizarDatos');
    await page.getByLabel('Trabajador', { exact: true }).selectOption({ label: 'Prueba foto-registro' });
    const aviso = page.getByRole('dialog');
    await expect(aviso.getByRole('heading', { name: 'Aún no hay una foto registrada', exact: true })).toBeVisible();
    const color = (valor) => aviso.evaluate((dialogo, fondo) => {
      const muestra = dialogo.appendChild(document.createElement('div'));
      muestra.style.backgroundColor = fondo;
      const calculado = getComputedStyle(muestra).backgroundColor;
      muestra.remove();
      return calculado;
    }, valor);

    for (const { boton, fondo, texto } of [
      { boton: 'Ir a registro', fondo: '--ui-accent', texto: '--ui-on-accent' },
      { boton: 'Cancelar', fondo: '--ui-border', texto: '--ui-ink' },
    ]) {
      const control = aviso.getByRole('button', { name: boton, exact: true });
      await expect(control).toHaveCSS('background-color', await color(`var(${fondo})`));
      await expect(control).toHaveCSS('color', await color(`var(${texto})`));
      await control.hover();
      await expect(control).toHaveCSS('background-color', await color(`color-mix(in srgb, var(${fondo}), black 10%)`));
      await page.mouse.move(0, 0);
      await page.keyboard.press('Tab');
      await control.focus();
      await expect(control).toHaveCSS('background-color', await color(`var(${fondo})`));
      await expect(control).toHaveCSS('outline-color', await color('var(--ui-accent)'));
    }
    await aviso.getByRole('button', { name: 'Cancelar', exact: true }).click();
    await expect(aviso).toBeHidden();
  });

  for (const { nombre, estado, tipo, resultado } of [
    { nombre: 'Prueba foto-registro', estado: 'Sin fotografía registrada', tipo: 'R', resultado: 'Registro' },
    { nombre: 'Prueba foto-cambio', estado: 'Fotografía actual', tipo: 'C', resultado: 'Cambio de foto' },
    { nombre: 'Prueba foto-borrado', estado: 'Fotografía actual', tipo: 'C', resultado: 'Cambio de foto' },
  ]) {
    await test.step(`${resultado}: ${nombre}`, async () => {
      const persona = await buscarEnPersonal(page, nombre);
      await persona.getByTitle('Registrar imagen', { exact: true }).click();
      await page.waitForLoadState('domcontentloaded');
      await expect(page.getByRole('heading', { name: 'Registro facial', exact: true })).toBeVisible();
      await expect(page.getByText(estado, { exact: true })).toBeVisible();
      const { csrfHash, currentUserId } = JSON.parse(await page.locator('script#page-config').textContent());
      const referencia = new URL(`usuario/foto/${currentUserId}`, origen);
      if (tipo === 'C') {
        const anterior = await page.request.get(referencia.href, { maxRedirects: 0 });
        expect(anterior.status()).toBe(200);
        const fotoAnterior = await anterior.body();
        expect(fotoAnterior.readUInt32BE(16)).not.toBe(81);
      }
      await page.getByRole('button', { name: 'Confirmar y continuar', exact: true }).click();
      await expect(page.getByRole('heading', { name: 'Capturar foto', exact: true })).toBeVisible();

      const datos = { user_id: currentUserId, imagen: `data:image/png;base64,${fotoNueva.toString('base64')}` };
      const prevalidar = async (csrf) => {
        const respuesta = await enviarFoto(page, origen, 'validar-calidad', csrf, datos);
        expect(respuesta.status()).toBe(200);
        const validada = await respuesta.json();
        expect(validada).toMatchObject({ success: true, token_validacion: expect.any(String) });
        return validada;
      };
      const primeraValidacion = await prevalidar(csrfHash);
      const fotoAlterna = fotoSinteticaConExif(81, 1);
      const rechazada = await enviarFoto(page, origen, 'procesar-imagen', primeraValidacion.csrf_token, {
        ...datos,
        imagen: `data:image/png;base64,${fotoAlterna.toString('base64')}`,
        token_validacion: primeraValidacion.token_validacion,
      });
      expect(rechazada.status()).toBe(200);
      const rechazo = await rechazada.json();
      expect(rechazo).toMatchObject({ success: false, message: expect.stringContaining('no corresponde') });

      const validada = await prevalidar(rechazo.csrf_token);
      const guardado = await enviarFoto(page, origen, 'procesar-imagen', validada.csrf_token, {
        ...datos, token_validacion: validada.token_validacion,
      });
      expect(guardado.status()).toBe(200);
      expect(await guardado.json()).toMatchObject({ success: true, tipo });

      const actual = await page.request.get(referencia.href, { maxRedirects: 0 });
      expect(actual.status()).toBe(200);
      expect(actual.headers()['content-type']).toContain('image/png');
      const fotoGuardada = await actual.body();
      expect(fotoGuardada.includes('eXIf')).toBe(false);
      expect(fotoGuardada.readUInt32BE(16)).toBe(81);
      expect(fotoGuardada.readUInt32BE(20)).toBe(81);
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
    expect(fotoOriginal.readUInt32BE(16)).not.toBe(81);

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
          foto_test: { name: 'verificacion.png', mimeType: 'image/png', buffer: fotoSintetica() },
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

test('los fallos del registro especial presencial se guardan sin bloquear ni alterar la verificación 1:1', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await iniciarSesion(page, 'operador');
  const persona = await buscarEnPersonal(page, 'Prueba foto-intentos');
  await persona.getByTitle('Registrar imagen', { exact: true }).click();
  const { csrfHash, currentUserId } = JSON.parse(await page.locator('script#page-config').textContent());
  const estado = async (tipo) => {
    const respuesta = await page.request.get(new URL(`rekognition/estado-verificacion/${currentUserId}?tipo=${tipo}`, origen).href);
    expect(respuesta.status()).toBe(200);
    return respuesta.json();
  };
  const subir = async (accion, data) => {
    const respuesta = await enviarFoto(page, origen, accion, csrfHash, { user_id: currentUserId, ...data });
    expect(respuesta.status()).toBe(200);
    return respuesta.json();
  };
  const datos = (lado) => ({ imagen: `data:image/png;base64,${fotoSintetica(lado).toString('base64')}` });

  await expect(estado('local')).resolves.toMatchObject({ intentosRestantes: 3 });
  const comparacion = await page.request.post(new URL('rekognition/verificar-1a1-presencial', origen).href, {
    headers: { 'X-CSRF-TOKEN': csrfHash, 'X-Requested-With': 'XMLHttpRequest' },
    multipart: {
      user_id: String(currentUserId),
      foto_test: { name: 'captura.png', mimeType: 'image/png', buffer: fotoSintetica(83) },
    },
  });
  expect(await comparacion.json()).toMatchObject({ success: false, razon: 'aws' });
  await expect(estado('local')).resolves.toMatchObject({ intentosRestantes: 2 });

  for (const accion of ['validar-calidad', 'procesar-imagen']) {
    const rechazada = await subir(accion, { imagen: 'data:image/png;base64,!!!!' });
    expect(rechazada).toMatchObject({ success: false, message: expect.stringContaining('Base64') });
  }

  for (let i = 0; i < 3; i++) {
    expect(await subir('validar-calidad', datos(82))).toMatchObject({ success: false, razon: 'aws' });
  }
  expect(await subir('validar-calidad', datos(86))).toMatchObject({
    success: false, razon: 'validation', message: expect.stringContaining('más de un rostro'),
  });
  const validada = await subir('validar-calidad', datos(84));
  expect(validada).toMatchObject({ success: true, token_validacion: expect.any(String) });
  expect(await subir('procesar-imagen', { ...datos(84), token_validacion: validada.token_validacion }))
    .toMatchObject({ success: false, razon: 'aws' });
  expect(await subir('procesar-imagen', { ...datos(84), token_validacion: validada.token_validacion }))
    .toMatchObject({ success: false, message: expect.stringContaining('expiró o no corresponde') });
  await expect(estado('local')).resolves.toMatchObject({ intentosRestantes: 2 });
  await expect(estado('autoservicio')).resolves.toMatchObject({ intentosRestantes: 5 });

  const fila = await buscarEnPersonal(page, 'Prueba foto-intentos');
  await fila.getByTitle('Ver historial', { exact: true }).click();
  await expect(page.getByRole('cell', { name: 'Fallido de Especial', exact: true })).toHaveCount(5);
  await expect(page.getByRole('cell', { name: 'Fallo Interno', exact: true })).toHaveCount(1);

  const trafico = readFileSync(process.env.PLAYWRIGHT_E2E_REKOGNITION_TRAFFIC, 'utf8').split(/\r?\n/);
  expect(trafico.filter((operacion) => operacion === 'RekognitionService.IndexFaces.error')).toHaveLength(1);
});

test('la captura guía a la persona con las cinco condiciones y termina con la foto guardada', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await page.route('**/models/*', (route) => route.fulfill({
    path: path.join(__dirname, '../../public/models', path.basename(new URL(route.request().url()).pathname)),
  }));
  await page.route('**/js/detectorCara.js', (route) => route.fulfill({
    contentType: 'text/javascript',
    body: `export function iniciarDetector(video, { onDetect, onNoDetect }) {
      const temporizador = setInterval(() => {
        if (window.rostroPrueba) onDetect({ landmarks: window.rostroPrueba });
        else onNoDetect();
      }, 20);
      return () => clearInterval(temporizador);
    }`,
  }));
  const responder = (ruta, cuerpo) => page.route(ruta, (route) => route.fulfill({ json: cuerpo }));
  await responder('**/puede-cambiar-foto/*', { permitido: true });
  await responder('**/foto-usuario/validar-calidad', { success: true, token_validacion: 'prueba' });
  await responder('**/foto-usuario/procesar-imagen', { success: true, tipo: 'R' });
  await page.addInitScript(() => {
    if (!navigator.mediaDevices) return;
    navigator.mediaDevices.getUserMedia = async () => {
      const lienzo = Object.assign(document.createElement('canvas'), { width: 640, height: 480 });
      const ctx = lienzo.getContext('2d');
      setInterval(() => {
        ctx.fillStyle = '#ccd4cd';
        ctx.fillRect(0, 0, 640, 480);
      }, 30);
      return lienzo.captureStream(30);
    };
    window.mostrarRostro = ({ ancho = 260, x = 320, giro = 0, menton = 354, ojos = 0.3 } = {}) => {
      const ojo = (centro) => [[-20, 0], [-8, -1], [8, -1], [20, 0], [8, 1], [-8, 1]]
        .map(([dx, lado]) => ({ x: centro + dx, y: 210 + lado * 20 * ojos }));
      const contorno = Array.from({ length: 17 }, (_, i) => ({ x: x - ancho / 2 + (ancho * i) / 16, y: i === 8 ? menton : 260 }));
      const nariz = [220, 240, 250, 264].map((y) => ({ x, y }));
      nariz[3].x += giro;
      window.rostroPrueba = {
        getJawOutline: () => contorno, getNose: () => nariz,
        getLeftEye: () => ojo(x - 60), getRightEye: () => ojo(x + 60),
      };
    };
  });
  await iniciarSesion(page, 'operador');
  const persona = await buscarEnPersonal(page, 'Prueba foto-intentos');
  await persona.getByTitle('Registrar imagen', { exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Registro facial', exact: true })).toBeVisible();
  await page.waitForLoadState('domcontentloaded');
  await page.getByRole('button', { name: 'Confirmar y continuar', exact: true }).click();

  const indicacion = page.locator('#linea1');
  const condiciones = page.getByRole('list', { name: 'Condiciones de la fotografía' });
  const activar = page.getByRole('button', { name: 'Activar cámara', exact: true });
  await expect(condiciones).toBeHidden();
  await activar.click();
  await expect(indicacion).toHaveText('Buscando rostro…');
  await expect(activar).toBeHidden();

  const comprobar = async (rostro, texto, cumplidas) => {
    await page.evaluate((datos) => window.mostrarRostro(datos), rostro);
    await expect(indicacion).toHaveText(texto);
    for (const grupo of [condiciones.getByRole('listitem'), page.locator('.registro-facial__oval path')]) {
      await expect.poll(() => grupo.evaluateAll((elementos) => elementos.filter((e) => e.dataset.estado === 'cumplida').length)).toBe(cumplidas);
    }
  };
  await comprobar({ ancho: 200 }, 'Acérquese a la cámara', 0);
  await comprobar({ ancho: 300 }, 'Aléjese de la cámara', 0);
  await comprobar({ x: 400 }, 'Centre la cara dentro del óvalo', 1);
  await comprobar({ giro: 30 }, 'Gire la cabeza hacia el frente', 2);
  await comprobar({ menton: 400 }, 'Incline la cabeza hacia abajo', 3);
  await comprobar({ menton: 320 }, 'Incline la cabeza hacia arriba', 3);
  await comprobar({ ojos: 0.1 }, 'Abra los ojos y mire a la cámara', 4);
  await comprobar({ ancho: 200 }, 'Acérquese a la cámara', 0);

  await page.getByRole('button', { name: 'Volver a datos', exact: true }).click();
  await page.getByRole('button', { name: 'Confirmar y continuar', exact: true }).click();
  await expect(indicacion).toHaveText('Active la cámara');
  await expect(condiciones).toBeHidden();
  await activar.click();
  await comprobar({ giro: 30 }, 'Gire la cabeza hacia el frente', 2);

  await page.evaluate(() => window.mostrarRostro());
  await expect(page.getByRole('heading', { name: 'Revise la fotografía', exact: true })).toBeVisible();
  const foto = page.getByAltText('Nueva fotografía capturada', { exact: true });
  await expect(foto).toHaveJSProperty('naturalWidth', 320);
  expect(await page.locator('#video').evaluate((video) => video.srcObject)).toBeNull();
  await page.getByRole('button', { name: 'Guardar foto', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Fotografía guardada', exact: true })).toBeVisible();
  await expect(foto).toHaveJSProperty('naturalWidth', 320);
  await page.getByRole('link', { name: 'Volver al listado', exact: true }).click();
  await expect(page).toHaveURL(new URL('listado-personal', origen).href);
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
