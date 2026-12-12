const { test, expect } = require('@playwright/test');
const { fotoSintetica } = require('./support/fotos-sinteticas');

test.skip(!process.env.PLAYWRIGHT_BASE_URL, 'Se requiere el servidor local de pruebas.');

test.beforeEach(async ({ page, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  await page.route('**/*', ruta => new URL(ruta.request().url()).origin === origen.origin
    ? ruta.continue() : ruta.abort());

  // Registrar sólo la directiva y el modo, nunca URLs, tokens o fragmentos de código.
  await page.addInitScript(() => {
    window.infraccionesCsp = new Set();
    document.addEventListener('securitypolicyviolation', evento => {
      window.infraccionesCsp.add(evento.disposition + ':' + evento.effectiveDirective);
    });
  });
});

function cabeceras(respuesta) {
  const headers = respuesta.headers();
  expect(headers['content-security-policy']).toBeUndefined();
  expect(headers['content-security-policy-report-only']).toContain("script-src 'self'");
  expect(headers['content-security-policy-report-only']).not.toMatch(/unsafe-inline|unsafe-eval|report-uri|report-to/);
  expect(headers['x-content-type-options']).toBe('nosniff');
  expect(headers['x-frame-options']).toBe('SAMEORIGIN');
  expect(headers['referrer-policy']).toBe('same-origin');
}

async function pantalla(page, destino, camara = false, microfono = false) {
  const respuesta = await page.goto(destino);
  expect(respuesta.status()).toBe(200);
  expect(respuesta.request().redirectedFrom()).toBeNull();
  cabeceras(respuesta);
  const permisos = await page.evaluate(() =>
    ['camera', 'microphone', 'geolocation', 'payment', 'usb', 'display-capture']
      .map(nombre => document.featurePolicy.allowsFeature(nombre)));
  expect(permisos).toEqual([camara, microfono, false, false, false, false]);

  await sinAvisosCsp(page);
  return respuesta;
}

async function sinAvisosCsp(page) {
  const avisos = await page.evaluate(async () => {
    // Dar tiempo al navegador para entregar los eventos del último render.
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    return [...window.infraccionesCsp];
  });
  expect(avisos).toEqual([]);
}

async function pantallaConSweetAlert(page, destino, camara = false, microfono = false) {
  const respuesta = await pantalla(page, destino, camara, microfono);
  await expect(page.locator('script[src$="/js/sweetalert2.min.js"]')).toHaveCount(1);
  await expect(page.locator('script[src$="/js/sweetalert2.all.min.js"]')).toHaveCount(0);
  expect(await page.evaluate(() => window.Swal?.version)).toBe('11.26.26');
  const css = page.locator('link[rel="stylesheet"][href$="/css/sweetalert2.min.css"]');
  expect(await css.evaluate(enlace => enlace.sheet?.cssRules.length ?? 0)).toBeGreaterThan(0);

  const politica = respuesta.headers()['content-security-policy-report-only'].split('; ');
  for (const directiva of ['style-src', 'style-src-elem']) {
    const valor = politica.find(fuente => fuente.startsWith(directiva + ' '));
    expect(valor).toContain("'self'");
    expect(valor).not.toMatch(/'sha(256|384|512)-/);
  }
  expect(politica).toContain("style-src-attr 'none'");
}

test('el navegador reporta scripts y estilos de prueba sin bloquearlos', async ({ page }) => {
  await pantalla(page, './login');
  const resultado = await page.evaluate(() => {
    const estilo = document.createElement('style');
    estilo.textContent = ':root { --prueba-csp: activo; }';
    document.head.append(estilo);
    const script = document.createElement('script');
    script.textContent = 'window.scriptCspActivo = true;';
    document.body.append(script);
    const boton = document.createElement('button');
    boton.setAttribute('style', 'text-align: center;');
    boton.setAttribute('onclick', 'window.eventoCspActivo = true;');
    document.body.append(boton);
    boton.click();
    return [
      getComputedStyle(document.documentElement).getPropertyValue('--prueba-csp').trim(),
      getComputedStyle(boton).textAlign,
      window.scriptCspActivo,
      window.eventoCspActivo,
    ];
  });
  expect(resultado).toEqual(['activo', 'center', true, true]);
  await expect.poll(() => page.evaluate(() => [...window.infraccionesCsp].sort())).toEqual([
    'report:script-src-attr', 'report:script-src-elem', 'report:style-src-attr', 'report:style-src-elem',
  ]);
});

test('las respuestas tempranas y el enlace inválido no permiten captura', async ({ page }) => {
  const opciones = { maxRedirects: 0, headers: { 'X-Requested-With': 'XMLHttpRequest' } };
  const respuestas = [
    [await page.request.get('./verificacion-liveness', { maxRedirects: 0 }), 302],
    [await page.request.get('./verificacion-liveness', opciones), 401],
    [await page.request.post('./registro-remoto/procesar-foto', opciones), 403],
  ];
  for (const [respuesta, estado] of respuestas) {
    expect(respuesta.status()).toBe(estado);
    cabeceras(respuesta);
    expect(respuesta.headers()['permissions-policy']).toContain('camera=(), microphone=()');
  }
  await pantalla(page, './registro-remoto/captura/invalido');
});

const cabecerasDeError = [
  'content-security-policy-report-only', 'permissions-policy', 'x-content-type-options',
  'x-frame-options', 'referrer-policy', 'x-download-options', 'x-permitted-cross-domain-policies',
];

async function comprobarError(respuesta, estado) {
  expect(respuesta.status()).toBe(estado);
  cabeceras(respuesta);
  expect(respuesta.headers()['permissions-policy']).toBe(
    'camera=(), microphone=(), geolocation=(), payment=(), usb=(), display-capture=()',
  );
  expect(respuesta.headers()['x-download-options']).toBe('noopen');
  expect(respuesta.headers()['x-permitted-cross-domain-policies']).toBe('none');

  const lineas = await respuesta.headersArray();
  for (const nombre of cabecerasDeError) {
    expect(lineas.filter(({ name }) => name.toLowerCase() === nombre)).toHaveLength(1);
  }
  // Detecta también dos políticas unidas en una sola línea.
  expect(respuesta.headers()['content-security-policy-report-only']).not.toContain(',');
}

for (const [estado, ruta] of [
  [400, './__e2e/error-400'],
  [404, './ruta-inexistente-cabeceras'],
  [500, './__e2e/error-500'],
]) {
  test(`la página HTML ${estado} conserva el contenido y deniega cámara y micrófono`, async ({ page }) => {
    const respuesta = await page.goto(ruta);
    await comprobarError(respuesta, estado);
    expect(respuesta.headers()['content-type']).toMatch(/^text\/html\b/);
    const titulo = page.getByRole('heading', { level: 1 });
    await expect(titulo).toBeVisible();
    if (estado !== 500) {
      await expect(titulo).toHaveText(String(estado));
    } else {
      await expect(titulo).toHaveClass('headline');
    }
    await expect(page.locator('body')).not.toContainText('detalle interno de prueba');
    const css = page.locator('link[rel="stylesheet"][href$="/css/errores.css"]');
    expect(await css.evaluate(enlace => enlace.sheet?.cssRules.length ?? 0)).toBeGreaterThan(0);
    expect(await page.evaluate(() =>
      ['camera', 'microphone'].map(nombre => document.featurePolicy.allowsFeature(nombre))
    )).toEqual([false, false]);
    await sinAvisosCsp(page);
  });

  test(`el error ${estado} conserva el formato JSON con las mismas cabeceras`, async ({ request }) => {
    const respuesta = await request.get(ruta, {
      headers: { Accept: 'application/json' },
      maxRedirects: 0,
    });
    await comprobarError(respuesta, estado);
    expect(respuesta.headers()['content-type']).toMatch(/^application\/json\b/);
    expect(await respuesta.json()).toBe('');
  });
}

test.describe('pantallas con datos sintéticos', () => {
  test.skip(process.env.PLAYWRIGHT_REGISTRO_REMOTO !== '1', 'Ejecute php tests/e2e/support/run-login.php --registro-remoto.');

  async function entrar(page, cuenta, inicio) {
    await page.goto('./login');
    await page.getByLabel('Correo electrónico', { exact: true }).fill(cuenta + '@login.example.invalid');
    await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
    await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
    await expect(page).toHaveURL(inicio);
  }

  test('los inicios y Mi cuenta no reportan infracciones ni permiten captura', async ({ page }) => {
    for (const [cuenta, inicio] of [['user', './'], ['operador', './Panel'], ['admin', './Panel']]) {
      await page.context().clearCookies();
      await entrar(page, cuenta, inicio);
      await pantalla(page, inicio);
      await pantalla(page, './mi-cuenta');
    }
  });

  test('sólo la verificación con detector admite el micrófono', async ({ page }) => {
    await entrar(page, 'user', './');
    for (const [ruta, camara, microfono] of [
      ['./mis-verificaciones', false, false],
      ['./verificacion-SinLiveness', true, false],
      ['./verificacion-liveness', true, true],
    ]) {
      await pantallaConSweetAlert(page, ruta, camara, microfono);
    }
    await expect(page.locator('#liveness-iframe')).toHaveAttribute('allow', /camera/);
    const denegada = await page.request.get('./registro/1', { headers: { Accept: 'application/json' } });
    expect(denegada.status()).toBe(403);
    cabeceras(denegada);
    expect(denegada.headers()['permissions-policy']).toContain('camera=(), microphone=()');
  });

  for (const [dispositivo, viewport] of [
    ['escritorio', { width: 1280, height: 720 }],
    ['móvil', { width: 390, height: 844 }],
  ]) {
    test(`el temporizador y la recuperación de Liveness conservan su diseño en ${dispositivo}`, async ({ page }) => {
      await page.setViewportSize(viewport);
      await entrar(page, 'user', './');
      await page.route('**/rekognition/estado-verificacion/*', ruta => ruta.fulfill({
        json: { permitido: true, maxIntentos: 5, intentosRestantes: 5 },
      }));
      await page.route('**/verificacion-liveness/crear-sesion', ruta => ruta.fulfill({
        json: { success: true, sessionId: 'fixture', accessKeyId: 'fixture', secretAccessKey: 'fixture', sessionToken: 'fixture' },
      }));
      await page.route('**/liveness-app/index.html', ruta => ruta.fulfill({
        contentType: 'text/html; charset=utf-8',
        body: `<!doctype html><button type="button">Cerrar detector simulado</button>
          <script>
            function avisar(type, payload) { parent.postMessage({ type, payload }, location.origin); }
            window.addEventListener('message', evento => {
              if (evento.origin === location.origin && evento.source === parent && evento.data?.type === 'LIVENESS_INIT') {
                avisar('LIVENESS_READY');
              }
            });
            document.querySelector('button').onclick = () => avisar('LIVENESS_ERROR', 'Error simulado');
            avisar('LIVENESS_INIT_REQUEST');
          </script>`,
      }));

      await pantalla(page, './verificacion-liveness', true, true);
      const contenedor = page.locator('#liveness-container');
      const temporizador = page.locator('#liveness-timer');
      const activar = page.getByRole('button', { name: 'Activar cámara', exact: true });
      await expect(contenedor).toBeHidden();
      await expect(temporizador).toBeHidden();
      await activar.click();

      await expect(contenedor).toBeVisible();
      await expect(contenedor).toHaveCSS('position', 'fixed');
      await expect(contenedor).toHaveCSS('width', viewport.width + 'px');
      await expect(contenedor).toHaveCSS('height', viewport.height + 'px');
      await expect(page.locator('.checador-header')).toBeHidden();
      await expect(temporizador).toBeVisible();
      await expect(temporizador).toHaveCSS('pointer-events', 'none');
      await expect(temporizador).toHaveText('29s');
      await sinAvisosCsp(page);

      await page.frameLocator('#liveness-iframe').getByRole('button', { name: 'Cerrar detector simulado' }).click();
      await expect(page.locator('#liveness-status')).toHaveText('Error simulado');
      await expect(contenedor).toBeHidden();
      await expect(temporizador).toBeHidden();
      await expect(page.locator('.checador-header')).toBeVisible();
      await expect(activar).toBeFocused();
      await sinAvisosCsp(page);
    });
  }

  test('los diálogos de reintento y límite usan estilos externos', async ({ page }) => {
    await entrar(page, 'user', './');
    // Ejercitar los diálogos reales sin iniciar la cámara ni el detector de rostro.
    await page.route('**/js/verificacionSinLiveness.js', async ruta => {
      const respuesta = await ruta.fetch();
      await ruta.fulfill({ response: respuesta, contentType: 'text/javascript',
        body: (await respuesta.text()) + '\nexport { verificarIdentidad };\n' });
    });
    await page.route('**/js/utilidadesCamara.js', ruta => ruta.fulfill({
      contentType: 'text/javascript',
      body: `export const prepararCamaraLocal = () => { throw new Error('Cámara no habilitada'); };
        export const detenerCamara = () => {};
        export const configurarOverlay = () => {};
        export const capturarBlobEstandarizado = () => new Blob(['captura de prueba'], { type: 'image/png' });`,
    }));
    await page.route('**/rekognition/verificar-1a1', ruta => ruta.fulfill({
      json: { success: false, message: 'Sin coincidencia de prueba' },
    }));

    await pantalla(page, './verificacion-SinLiveness', true);
    const dialogo = page.getByRole('dialog');
    for (let intento = 1; intento <= 5; intento++) {
      await page.evaluate(async () => {
        const modulo = await import(new URL('./js/verificacionSinLiveness.js', document.baseURI).href);
        await modulo.verificarIdentidad();
      });
      if (intento === 5) break;
      await expect(dialogo.getByRole('heading', { name: 'Verificación Fallida' })).toBeVisible();
      await dialogo.getByRole('button', { name: 'Reintentar Verificación' }).click();
      await expect(dialogo.getByRole('heading', { name: 'ATENCIÓN' })).toBeVisible();
      const indicaciones = dialogo.locator('.verificacion-dialogo-indicaciones');
      await expect(indicaciones).toHaveCSS('text-align', 'left');
      await expect(indicaciones.locator('li').first()).toHaveCSS('margin-bottom', '8px');
      await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
    }
    await expect(dialogo.getByRole('heading', { name: 'Límite de Intentos Alcanzado' })).toBeVisible();
    await expect(dialogo.locator('.verificacion-dialogo-limite')).toHaveCSS('text-align', 'center');
    await sinAvisosCsp(page);
  });

  test('las pantallas y los diálogos de Personal, registro remoto y Aprobaciones no reportan estilos', async ({ page, baseURL }) => {
    await entrar(page, 'admin', './Panel');
    await pantalla(page, './Panel');
    for (const ruta of ['./admin/periodos', './admin/aprobaciones', './listado-personal']) {
      await pantallaConSweetAlert(page, ruta);
    }
    await page.getByRole('searchbox', { name: 'Buscar:', exact: true }).fill('Prueba cabeceras');
    const generar = page.getByRole('row').filter({ hasText: 'Prueba cabeceras' })
      .getByTitle('Generar enlace remoto', { exact: true });
    const id = await generar.getAttribute('data-id');
    expect(id).toMatch(/^[0-9]+$/);
    await generar.click();
    const dialogo = page.getByRole('dialog');
    const campoEnlace = dialogo.getByRole('textbox');
    const enlace = new URL(await campoEnlace.inputValue());
    expect(enlace.origin).toBe(new URL(baseURL).origin);
    await expect(campoEnlace).toHaveCSS('padding', '8px');
    await expect(campoEnlace).toHaveCSS('margin-top', '10px');
    await sinAvisosCsp(page);
    await pantallaConSweetAlert(page, './registro/' + id, true);
    await pantallaConSweetAlert(page, './verificacion-local/' + id, true);
    await pantallaConSweetAlert(page, './actualizarDatos/' + id);

    await page.context().clearCookies();
    await page.setViewportSize({ width: 390, height: 844 });
    await pantalla(page, enlace.href);
    const [captura] = await Promise.all([
      page.waitForResponse(r => r.request().isNavigationRequest()),
      page.getByRole('button', { name: 'Comenzar captura' }).click(),
    ]);
    cabeceras(captura);
    await expect(page.getByRole('heading', { name: 'Captura de foto' })).toBeVisible();
    await pantallaConSweetAlert(page, page.url(), true);
    await page.getByRole('button', { name: 'Encender Cámara' }).click();
    await expect(dialogo.getByRole('heading', { name: '¡ATENCIÓN!' })).toBeVisible();
    const indicaciones = dialogo.locator('.verificacion-dialogo-indicaciones');
    await expect(indicaciones).toHaveCSS('text-align', 'left');
    await expect(indicaciones.getByRole('listitem').first()).toHaveCSS('margin-bottom', '8px');
    await expect(indicaciones.getByRole('listitem').last()).toHaveCSS('margin-bottom', '0px');
    await sinAvisosCsp(page);
    await dialogo.getByRole('button', { name: 'Cancelar' }).click();
    await expect(dialogo).toBeHidden();

    // Crear una solicitud de prueba sin encender la cámara.
    const config = JSON.parse(await page.locator('script#page-config').textContent());
    const envio = await page.request.post('./registro-remoto/procesar-foto', {
      maxRedirects: 0,
      headers: { [config.CSRF_HEADER]: config.CSRF_HASH, 'X-Requested-With': 'XMLHttpRequest' },
      multipart: {
        token: config.TOKEN,
        foto: { name: 'registro.png', mimeType: 'image/png', buffer: fotoSintetica() },
      },
    });
    expect(envio.status()).toBe(200);
    expect(await envio.json()).toMatchObject({ success: true });

    await page.setViewportSize({ width: 1280, height: 720 });
    await entrar(page, 'admin', './Panel');
    await pantallaConSweetAlert(page, './admin/aprobaciones');
    const solicitud = page.getByRole('row').filter({ hasText: 'Prueba cabeceras' });
    await solicitud.getByTitle('Visualizar foto', { exact: true }).click();
    await expect(dialogo.getByRole('heading', { name: 'Foto para revisión' })).toBeVisible();
    const foto = dialogo.getByRole('img');
    await expect(foto).toHaveJSProperty('naturalWidth', 80);
    await expect(foto).toHaveCSS('border-radius', '12px');
    await expect(foto).toHaveCSS('max-height', '504px');
    const aprobar = dialogo.getByRole('button', { name: 'Aprobar', exact: true });
    const rechazar = dialogo.getByRole('button', { name: 'Rechazar', exact: true });
    await expect(aprobar).toHaveCSS('background-color', 'rgb(83, 151, 56)');
    await expect(rechazar).toHaveCSS('background-color', 'rgb(164, 48, 60)');
    await sinAvisosCsp(page);

    await aprobar.click();
    await expect(dialogo.getByRole('heading', { name: '¿Aprobar foto?' })).toBeVisible();
    await sinAvisosCsp(page);
    await dialogo.getByRole('button', { name: 'Cancelar' }).click();
    await solicitud.getByTitle('Visualizar foto', { exact: true }).click();
    await rechazar.click();
    await expect(dialogo.getByRole('heading', { name: 'Rechazar foto' })).toBeVisible();
    await sinAvisosCsp(page);
  });
});
