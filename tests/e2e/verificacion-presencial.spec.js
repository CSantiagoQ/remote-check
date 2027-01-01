const { test, expect } = require('@playwright/test');
const path = require('node:path');

const { fotoSintetica } = require('./support/fotos-sinteticas');
const imagen = fotoSintetica(86);

test.skip(process.env.PLAYWRIGHT_PRESENCIAL !== '1', 'Ejecute php tests/e2e/support/run-login.php --presencial.');

test('la pantalla guía la captura y muestra el resultado sin diálogos', async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.context().route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
  await simularCaptura(page);

  const permitido = (intentosRestantes) => ({ permitido: true, intentosRestantes, maxIntentos: 3 });
  let estado = { permitido: false, razon: 'sin_registro', mensaje: 'Aún no hay una foto de referencia registrada.', redirect: new URL('registro/1', origen).href };
  let resultado = { success: false, razon: 'no_coincide', message: 'El rostro no coincide con la foto de referencia.' };
  let estadoDisponible = true;
  await page.route('**/rekognition/estado-verificacion/*', (route) => estadoDisponible
    ? route.fulfill({ json: estado }) : route.fulfill({ status: 500, body: '' }));
  await page.route('**/rekognition/verificar-1a1-presencial', (route) => route.fulfill({ json: resultado }));

  await iniciarSesion(page, 'operador');
  await page.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true }).click();
  await page.getByRole('row').filter({ hasText: 'Prueba presencial' }).getByTitle('Verificar usuario').click();
  await expect(page.getByRole('heading', { name: 'Verificación presencial', exact: true })).toBeVisible();
  await page.waitForLoadState('domcontentloaded');

  const pantalla = page.locator('[data-presencial]');
  const indicacion = page.locator('#indicacion');
  const condiciones = page.getByRole('list', { name: 'Condiciones de la captura' });
  const volver = page.getByRole('link', { name: 'Volver al listado', exact: true });
  const reintentar = page.getByRole('button', { name: 'Reintentar', exact: true });
  const captura = page.locator('#captura');
  const camaraApagada = page.getByText('Cámara apagada', { exact: true });
  const camaraActiva = () => page.locator('#video').evaluate((video) => video.srcObject !== null);
  const rostro = (datos) => page.evaluate((valores) => window.mostrarRostro(valores), datos);

  await test.step('Sin foto de referencia se ofrece registrarla', async () => {
    await expect(indicacion).toHaveText('Lista para comparar');
    await expect(condiciones).toBeHidden();
    await page.getByRole('button', { name: 'Iniciar verificación', exact: true }).click();
    await expect(indicacion).toHaveText('Sin foto de referencia');
    await expect(indicacion).toBeFocused();
    await expect(page.getByRole('link', { name: 'Registrar foto', exact: true })).toHaveAttribute('href', estado.redirect);
    await expect(volver).toBeVisible();
  });

  await test.step('Un fallo de la cámara permite reintentar', async () => {
    await page.reload();
    estado = permitido(3);
    await page.evaluate(() => { window.camaraBloqueada = true; });
    await page.getByRole('button', { name: 'Iniciar verificación', exact: true }).click();
    await expect(indicacion).toHaveText('No se pudo activar la cámara');
    await expect(page.locator('#detalle')).toContainText('Permita el acceso a la cámara');
    await page.evaluate(() => { window.camaraBloqueada = false; });
  });

  await test.step('La captura marca las cinco condiciones en orden', async () => {
    await reintentar.click();
    await expect(indicacion).toHaveText('Buscando rostro…');
    await expect(page.getByText('Intentos disponibles: 3 de 3', { exact: true })).toBeVisible();
    for (const [datos, texto, cumplidas] of [
      [{ ancho: 200 }, 'Acérquese a la cámara', 0],
      [{ ancho: 300 }, 'Aléjese de la cámara', 0],
      [{ x: 400 }, 'Coloque su cabeza en el centro', 1],
      [{ giro: 30 }, 'Gire la cabeza hacia el frente', 2],
      [{ menton: 400 }, 'Incline la cabeza hacia abajo', 3],
      [{ menton: 320 }, 'Incline la cabeza hacia arriba', 3],
      [{ ojos: 0.1 }, 'Abra los ojos y mire a la cámara', 4],
    ]) {
      await rostro(datos);
      await expect(indicacion).toHaveText(texto);
      await expect(condiciones.locator('[data-estado="cumplida"]')).toHaveCount(cumplidas);
    }
  });

  await test.step('Un rostro distinto separa las mitades, apaga la cámara y conserva los intentos', async () => {
    estado = permitido(2);
    await rostro({});
    await expect(pantalla).toHaveAttribute('data-fase', 'fallo');
    await expect(indicacion).toHaveText('El rostro no coincide');
    await expect(page.getByText('Intentos disponibles: 2 de 3', { exact: true })).toBeVisible();
    expect(await camaraActiva()).toBe(false);
  });

  await test.step('Si no se pueden consultar los intentos, se consultan de nuevo con la misma captura a la vista', async () => {
    resultado = { success: false, razon: 'aws', message: 'El servicio no está disponible.' };
    await reintentar.click();
    await expect(pantalla).toHaveAttribute('data-fase', 'guiando');
    estadoDisponible = false;
    await expect(indicacion).toHaveText('Servicio no disponible');
    const consultar = page.getByRole('button', { name: 'Consultar intentos de nuevo', exact: true });
    await expect(consultar).toBeVisible();
    await expect(captura).toBeVisible();
    await expect(camaraApagada).toBeHidden();
    estadoDisponible = true;
    estado = permitido(1);
    await consultar.click();
    await expect(page.getByText('Intentos disponibles: 1 de 3', { exact: true })).toBeVisible();
    await expect(captura).toBeVisible();
  });

  await test.step('Al reintentar se retira la captura anterior', async () => {
    await page.evaluate(() => { window.rostroPrueba = null; });
    await reintentar.click();
    await expect(pantalla).toHaveAttribute('data-fase', 'guiando');
    await expect(captura).toBeHidden();
  });

  await test.step('Una coincidencia muestra la similitud y el comprobante', async () => {
    resultado = {
      success: true, similitud: '99.24%', pdf_url: new URL('verificacion/comprobante/1', origen).href,
      detalles_rostro: { edad_estimada: '32-40', genero: 'Female', sonrisa: 'No', brillo: 86.1, calidad_imagen: 94.38 },
    };
    await rostro({});
    await expect(indicacion).toHaveText('Identidad confirmada');
    await expect(captura).toBeVisible();
    await expect(page.getByText('99.24% de similitud', { exact: true })).toBeVisible();
    await expect(page.locator('#datos-captura')).toContainText('Femenino');
    await expect(page.getByRole('link', { name: 'Ver comprobante', exact: true })).toHaveAttribute('href', resultado.pdf_url);
    expect(await camaraActiva()).toBe(false);
  });

  await test.step('Al agotar los intentos solo se puede volver al listado', async () => {
    resultado = { success: false, razon: 'no_coincide', message: 'El rostro no coincide con la foto de referencia.' };
    await page.reload();
    await page.getByRole('button', { name: 'Iniciar verificación', exact: true }).click();
    await expect(pantalla).toHaveAttribute('data-fase', 'guiando');
    estado = { permitido: false, razon: 'limite_intentos_locales', mensaje: 'Ha superado el límite de 3 intentos fallidos.' };
    await rostro({});
    await expect(page.getByText('Sin intentos disponibles', { exact: true })).toBeVisible();
    await expect(indicacion).toHaveText('El rostro no coincide');
    await expect(reintentar).toBeHidden();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await volver.click();
    await expect(page).toHaveURL(new URL('listado-personal', origen).href);
  });
});

test('el operador verifica a la persona y ella consulta su comprobante presencial', async ({ browser, page: operador, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await operador.context().route('**/*', soloLocal);

  await iniciarSesion(operador, 'operador');
  await operador.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true }).click();
  await operador.getByRole('row').filter({ hasText: 'Prueba presencial' }).getByTitle('Verificar usuario').click();
  await expect(operador.getByRole('heading', { name: 'Verificación presencial', exact: true })).toBeVisible();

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
  expect(await soloCoincideElFondo.json()).toMatchObject({ success: false, razon: 'no_coincide', message: 'El rostro no coincide con la foto de referencia.' });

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

async function simularCaptura(pagina) {
  await pagina.route('**/models/*', (route) => route.fulfill({
    path: path.join(__dirname, '../../public/models', path.basename(new URL(route.request().url()).pathname)),
  }));
  await pagina.route('**/js/detectorCara.js', (route) => route.fulfill({
    contentType: 'text/javascript',
    body: `export function iniciarDetector(video, { onDetect, onNoDetect }) {
      const temporizador = setInterval(() => {
        if (window.rostroPrueba) onDetect({ landmarks: window.rostroPrueba });
        else onNoDetect();
      }, 20);
      return () => clearInterval(temporizador);
    }`,
  }));
  await pagina.addInitScript(() => {
    if (!navigator.mediaDevices) return;
    navigator.mediaDevices.getUserMedia = async () => {
      if (window.camaraBloqueada) throw new DOMException('Permiso denegado', 'NotAllowedError');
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
}

async function iniciarSesion(pagina, cuenta) {
  await pagina.goto('./login');
  await pagina.getByLabel('Correo electrónico', { exact: true }).fill(`${cuenta}@login.example.invalid`);
  await pagina.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await pagina.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
}
