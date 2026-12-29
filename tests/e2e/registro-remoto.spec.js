const path = require('node:path');
const { test, expect } = require('@playwright/test');

const { comprobarColoresBarra } = require('./support/barra-progreso');
const { fotoSintetica, fotoSinteticaConExif, fotoJpegConExifDanado } = require('./support/fotos-sinteticas');
const imagen = fotoSinteticaConExif();
const jpegOriginal = fotoJpegConExifDanado();

test.skip(process.env.PLAYWRIGHT_REGISTRO_REMOTO !== '1', 'Ejecute php tests/e2e/support/run-login.php --registro-remoto.');

test('el administrador aprueba la foto enviada por enlace y la persona consulta su comprobante', async ({ browser, page: admin, baseURL }) => {
  await conFotoPendiente({ browser, admin, baseURL }, 'Prueba USER', async ({ persona, origen }) => {

    await test.step('Aprobar la solicitud desde el panel', async () => {
      await admin.goto('./Panel');
      await admin.getByRole('navigation').getByRole('link', { name: 'Aprobaciones' }).click();
      const solicitud = admin.getByRole('row').filter({ hasText: 'Prueba USER' });
      await expect(solicitud.getByRole('cell', { name: 'pendiente', exact: true })).toBeVisible();
      const fotos = new URL('admin/aprobaciones/ver-foto/', origen);
      const [fotoPendiente] = await Promise.all([
        admin.waitForResponse((respuesta) => respuesta.url().startsWith(fotos.href)),
        solicitud.getByTitle('Visualizar foto', { exact: true }).click(),
      ]);
      expect(fotoPendiente.status()).toBe(200);
      expect((await fotoPendiente.body()).includes('eXIf')).toBe(false);
      await expect(admin.getByRole('dialog').getByRole('img')).toHaveJSProperty('naturalWidth', 80);
      await admin.getByRole('button', { name: 'Aprobar', exact: true }).click();
      await admin.getByRole('button', { name: 'Sí, aprobar', exact: true }).click();
      await expect(admin.getByRole('heading', { name: 'Aprobada', exact: true })).toBeVisible();
    });

    await test.step('Comprobar el resultado y el PDF como titular', async () => {
      await persona.reload();
      await expect(persona.getByRole('heading', { name: '¡Verificación exitosa!' })).toBeVisible();
      await sinAvisosCsp(persona);
      await iniciarSesion(persona, 'user');
      await persona.getByRole('navigation').getByRole('link', { name: 'Mi historial' }).click();
      const registro = persona.getByRole('row').filter({ hasText: 'Especial' });
      const comprobante = registro.getByRole('link', { name: 'Ver comprobante' });
      await expect(comprobante).toBeVisible();
      const url = new URL(await comprobante.getAttribute('href'), origen);
      expect(url.origin).toBe(origen.origin);
      const pdf = await persona.request.get(url.href, { maxRedirects: 0 });
      expect(pdf.status()).toBe(200);
      expect(pdf.headers()['content-type']).toContain('application/pdf');
      expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    });
  });
});

test('el administrador rechaza la foto enviada por enlace y la persona ve que no fue verificada', async ({ browser, page: admin, baseURL }) => {
  const nombre = 'Prueba rechazo';
  await conFotoPendiente({ browser, admin, baseURL }, nombre, async ({ persona }) => {
    await test.step('Rechazar la solicitud desde el panel', async () => {
      await admin.goto('./Panel');
      await admin.getByRole('navigation').getByRole('link', { name: 'Aprobaciones' }).click();
      const solicitud = admin.getByRole('row').filter({ hasText: nombre });
      await expect(solicitud.getByRole('cell', { name: 'pendiente', exact: true })).toBeVisible();
      await solicitud.getByTitle('Visualizar foto', { exact: true }).click();
      const dialogo = admin.getByRole('dialog');
      await dialogo.getByRole('button', { name: 'Rechazar', exact: true }).click();
      await expect(dialogo.getByRole('heading', { name: 'Rechazar foto' })).toBeVisible();
      await dialogo.getByRole('textbox', { name: 'Motivo del rechazo (opcional)' }).fill('Imagen de prueba no apta');
      await dialogo.getByRole('button', { name: 'Rechazar', exact: true }).click();
      await expect(dialogo.getByRole('heading', { name: 'Rechazada', exact: true })).toBeVisible();
      await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
      await admin.getByRole('combobox', { name: 'Estado', exact: true }).selectOption({ label: 'Rechazadas' });
      await expect(solicitud.getByRole('cell', { name: 'rechazada', exact: true })).toBeVisible();
    });

    await test.step('Consultar el rechazo desde el enlace sin sesión', async () => {
      await persona.reload();
      await expect(persona.getByRole('heading', { name: 'Verificación no completada', exact: true })).toBeVisible();
      await sinAvisosCsp(persona);
    });
  });
});

test('un segundo administrador no puede aprobar una solicitud que no generó', async ({ browser, page: admin, baseURL }) => {
  const nombre = 'Prueba propiedad';
  await conFotoPendiente({ browser, admin, baseURL }, nombre, async ({ persona, origen, soloLocal }) => {
    const contextoSecundario = await browser.newContext({ baseURL });
    try {
      await contextoSecundario.route('**/*', soloLocal);
      const secundario = await contextoSecundario.newPage();

      const solicitud = admin.getByRole('row').filter({ hasText: nombre });
      const id = await test.step('Identificar la solicitud pendiente en el panel del administrador que la generó', async () => {
        await admin.goto('./Panel');
        await admin.getByRole('navigation').getByRole('link', { name: 'Aprobaciones' }).click();
        await expect(solicitud.getByRole('cell', { name: 'pendiente', exact: true })).toBeVisible();
        const idSolicitud = await solicitud.getByTitle('Visualizar foto', { exact: true }).getAttribute('data-id');
        expect(idSolicitud).toMatch(/^\d+$/);
        return idSolicitud;
      });

      await test.step('Comprobar que la solicitud no aparece para el segundo administrador', async () => {
        await iniciarSesion(secundario, 'admin-secundario');
        const listado = new URL('admin/aprobaciones/obtener-datos', origen);
        const [respuesta] = await Promise.all([
          secundario.waitForResponse((response) => response.url().split('?')[0] === listado.href),
          secundario.getByRole('navigation').getByRole('link', { name: 'Aprobaciones' }).click(),
        ]);
        expect(respuesta.status()).toBe(200);
        await expect(secundario.getByRole('cell', { name: 'No hay datos disponibles en la tabla' })).toBeVisible();
        await expect(secundario.getByRole('row').filter({ hasText: nombre })).toHaveCount(0);
      });

      await test.step('Comprobar que el servidor rechaza la aprobación y la solicitud sigue pendiente', async () => {
        const config = JSON.parse(await secundario.locator('script#page-config').textContent()).aprobacionesConfig;
        const destino = new URL(`${config.aprobarUrl}/${id}`);
        expect(destino.origin).toBe(origen.origin);
        const respuesta = await secundario.request.post(destino.href, {
          maxRedirects: 0,
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          form: { [config.csrfTokenName]: config.csrfHash },
        });
        expect(respuesta.status()).toBe(200);
        expect(await respuesta.json()).toMatchObject({ success: false, message: 'Solicitud no válida' });

        await admin.reload();
        await expect(solicitud.getByRole('cell', { name: 'pendiente', exact: true })).toBeVisible();
        await persona.reload();
        await expect(persona.getByRole('heading', { name: 'Foto pendiente de revisión', exact: true })).toBeVisible();
      });
    } finally {
      await contextoSecundario.close();
    }
  });
});

test('si no se puede limpiar la foto se guarda el original y otro envío no lo reemplaza', async ({ browser, page: admin, baseURL }) => {
  const nombre = 'Prueba reenvio';
  await conFotoPendiente({ browser, admin, baseURL }, nombre, async ({ persona, origen, enviarFoto }) => {
    const otraFoto = fotoSintetica(81);
    const reenvio = await enviarFoto('reenvio.png', otraFoto);
    expect(reenvio.status()).toBe(200);
    expect(await reenvio.json()).toMatchObject({
      success: false,
      message: 'La foto ya fue enviada y está pendiente de revisión',
    });
    await persona.reload();
    await expect(persona.getByRole('heading', { name: 'Foto pendiente de revisión', exact: true })).toBeVisible();

    await admin.goto('./Panel');
    await admin.getByRole('navigation').getByRole('link', { name: 'Aprobaciones', exact: true }).click();
    const solicitud = admin.getByRole('row').filter({ has: admin.getByRole('cell', { name: nombre, exact: true }) });
    await expect(solicitud).toHaveCount(1);
    await expect(solicitud.getByRole('cell', { name: 'pendiente', exact: true })).toBeVisible();
    const fotos = new URL('admin/aprobaciones/ver-foto/', origen);
    const [primeraFoto] = await Promise.all([
      admin.waitForResponse((respuesta) => respuesta.url().startsWith(fotos.href)),
      solicitud.getByTitle('Visualizar foto', { exact: true }).click(),
    ]);
    expect(primeraFoto.status()).toBe(200);
    expect(await primeraFoto.body()).toEqual(jpegOriginal);
  });
});

test('el registro remoto espera los modelos, avisa los fallos de la cámara y permite reintentar', async ({ browser, page: admin, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const publico = await browser.newContext({ baseURL });
  const persona = await publico.newPage();
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  const modelos = (url) => url.origin === origen.origin && url.pathname.includes('/models/');
  const carpetaModelos = path.join(__dirname, '../../public/models');
  let modelosDisponibles = false;

  try {
    await admin.context().route('**/*', soloLocal);
    await publico.route('**/*', soloLocal);
    await publico.route(modelos, (route) => modelosDisponibles
      ? route.fulfill({ path: path.join(carpetaModelos, path.basename(new URL(route.request().url()).pathname)) })
      : route.abort());
    await publico.addInitScript(() => {
      window.solicitudesCamara = 0;
      window.errorCamara = null;
      navigator.mediaDevices.getUserMedia = async () => {
        window.solicitudesCamara++;
        if (window.errorCamara) throw new DOMException('Fallo simulado', window.errorCamara);
        const lienzo = document.createElement('canvas');
        lienzo.width = 640;
        lienzo.height = 480;
        const contexto = lienzo.getContext('2d');
        setInterval(() => contexto.fillRect(0, 0, 640, 480), 50);
        return lienzo.captureStream(20);
      };
    });

    await iniciarSesion(admin, 'admin');
    const enlace = await generarEnlace(admin, 'Prueba camara', origen);
    await persona.goto(enlace);
    await persona.getByRole('button', { name: 'Comenzar captura' }).click();
    await expect(persona.getByRole('heading', { name: 'Captura de foto' })).toBeVisible();

    await comprobarColoresBarra(persona);

    const encender = persona.getByRole('button', { name: 'Encender Cámara' });
    const dialogo = persona.getByRole('dialog');
    const fallo = dialogo.getByRole('heading', { name: 'No se pudo activar la cámara' });
    const listo = dialogo.getByRole('heading', { name: 'Puede Comenzar con su proceso de Registro' });
    const reintentar = dialogo.getByRole('button', { name: 'Reintentar', exact: true });
    const solicitudes = () => persona.evaluate(() => window.solicitudesCamara);

    await test.step('Si los modelos no cargan, la cámara no se solicita', async () => {
      await encender.click();
      await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
      await expect(fallo).toBeVisible();
      await expect(dialogo).toContainText('No se pudieron cargar los recursos de la cámara.');
      expect(await solicitudes()).toBe(0);
    });

    await test.step('Al cancelar se puede volver a encender la cámara', async () => {
      await dialogo.getByRole('button', { name: 'Cancelar', exact: true }).click();
      await expect(dialogo).toBeHidden();
      await expect(encender).toBeEnabled();
      await encender.click();
      await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
      await expect(fallo).toBeVisible();
    });

    await test.step('Si se niega el permiso, se explica cómo continuar', async () => {
      modelosDisponibles = true;
      await persona.evaluate(() => { window.errorCamara = 'NotAllowedError'; });
      await reintentar.click();
      await expect(dialogo).toContainText('Permita el acceso a la cámara en la configuración del sitio y reintente.');
      expect(await solicitudes()).toBe(1);
      await expect(listo).toHaveCount(0);
    });

    await test.step('Reintentar sin recargar inicia la búsqueda del rostro', async () => {
      await persona.evaluate(() => { window.errorCamara = null; });
      await reintentar.click();
      await expect(listo).toBeVisible();
      expect(await solicitudes()).toBe(2);
      await persona.keyboard.press('Escape');
      await expect(listo).toBeVisible();
      await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
      await expect(persona.locator('.mascaraOvalo')).toHaveCSS('visibility', 'visible');
      await expect(persona.locator('#linea1')).toContainText('Buscando');
      await expect(encender).toBeHidden();
    });
  } finally {
    await publico.close();
  }
});

async function generarEnlace(admin, nombre, origen) {
  await admin.getByRole('navigation').getByRole('link', { name: 'Personal', exact: true }).click();
  await admin.getByRole('row').filter({ hasText: nombre })
    .getByTitle('Generar enlace remoto', { exact: true }).click();
  await expect(admin.getByRole('heading', { name: 'Enlace generado' })).toBeVisible();
  const generado = new URL(await admin.getByRole('dialog').getByRole('textbox').inputValue());
  expect(generado.origin).toBe(origen.origin);
  return generado.href;
}

async function conFotoPendiente({ browser, admin, baseURL }, nombre, comprobar) {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const publico = await browser.newContext({ baseURL });
  const persona = await publico.newPage();
  const soloLocal = (route) => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();

  try {
    await admin.context().route('**/*', soloLocal);
    await publico.route('**/*', soloLocal);
    await publico.addInitScript(() => {
      window.infraccionesCsp = new Set();
      document.addEventListener('securitypolicyviolation', evento => {
        window.infraccionesCsp.add(evento.disposition + ':' + evento.effectiveDirective);
      });
    });

    const enlace = await test.step('Generar el enlace en Personal', async () => {
      await iniciarSesion(admin, 'admin');
      return generarEnlace(admin, nombre, origen);
    });

    const enviarFoto = await test.step('Enviar la foto sin sesión y consultar el estado pendiente', async () => {
      await persona.goto(enlace);
      const comenzar = persona.getByRole('button', { name: 'Comenzar captura' });
      await expect(comenzar).toBeVisible();
      await sinAvisosCsp(persona);
      await comenzar.click();
      await expect(persona.getByRole('heading', { name: 'Captura de foto' })).toBeVisible();
      await sinAvisosCsp(persona);
      const config = JSON.parse(await persona.locator('script#page-config').textContent());
      const destino = new URL('registro-remoto/procesar-foto', config.BASE_URL);
      expect(destino.origin).toBe(origen.origin);
      const headers = { [config.CSRF_HEADER]: config.CSRF_HASH, 'X-Requested-With': 'XMLHttpRequest' };
      const enviar = (nombreFoto, foto, mimeType = 'image/png') => persona.request.post(destino.href, {
        maxRedirects: 0,
        headers,
        multipart: { token: config.TOKEN, foto: { name: nombreFoto, mimeType, buffer: foto } },
      });
      if (nombre === 'Prueba reenvio') {
        const enviarBase64 = (imagen) => persona.request.post(destino.href, {
          maxRedirects: 0, headers, form: { token: config.TOKEN, imagen },
        });
        const invalida = await enviarBase64('!!!!');
        expect(await invalida.json()).toMatchObject({ success: false, message: expect.stringContaining('Base64') });
        const errorAWS = await enviarBase64(fotoSintetica(82).toString('base64'));
        expect(await errorAWS.json()).toMatchObject({ success: false, razon: 'aws', intentosRestantes: 4 });
        const variasPersonas = await enviarBase64(fotoSintetica(86).toString('base64'));
        expect(await variasPersonas.json()).toMatchObject({
          success: false, razon: 'validation', message: expect.stringContaining('más de un rostro'), intentosRestantes: 3,
        });
      }
      const envio = nombre === 'Prueba reenvio'
        ? await enviar('registro_remoto.jpg', jpegOriginal, 'image/jpeg')
        : await enviar('registro_remoto.png', imagen);
      expect(envio.status()).toBe(200);
      expect(await envio.json()).toMatchObject({ success: true });
      await persona.goto(enlace);
      await expect(persona.getByRole('heading', { name: 'Foto pendiente de revisión' })).toBeVisible();
      await sinAvisosCsp(persona);
      return enviar;
    });

    await comprobar({ persona, origen, soloLocal, enviarFoto });
  } finally {
    await publico.close();
  }
}

async function sinAvisosCsp(page) {
  const avisos = await page.evaluate(async () => {
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    return [...window.infraccionesCsp];
  });
  expect(avisos).toEqual([]);
}

async function iniciarSesion(pagina, cuenta) {
  await pagina.goto('./login');
  await pagina.getByLabel('Correo electrónico', { exact: true }).fill(`${cuenta}@login.example.invalid`);
  await pagina.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await pagina.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
}
