const { test, expect } = require('@playwright/test');

const origenSonda = 'https://csp-sonda.example.invalid';
const reporteCsp = 'content-security-policy-report-only';
const aplicadaCsp = 'content-security-policy';
const modo = process.env.PLAYWRIGHT_CSP_MODE;

// Las dos modalidades deben entregar exactamente estas directivas, sólo cambia el nombre de la cabecera.
const directivasEsperadas = [
  "default-src 'self'", "base-uri 'self'", "child-src 'self'", "connect-src 'self'",
  "form-action 'self'", "frame-src 'self'", "frame-ancestors 'self'", "media-src 'self'",
  "object-src 'none'", "worker-src 'self'", "img-src 'self' data:",
  "script-src 'self'", "script-src-elem 'self'", "script-src-attr 'none'",
  "style-src 'self' https://cdnjs.cloudflare.com", "style-src-elem 'self' https://cdnjs.cloudflare.com",
  "style-src-attr 'none'", "font-src 'self' https://cdnjs.cloudflare.com",
].sort();

test.skip(!['enforce', 'report'].includes(modo), 'Use --csp-enforcement o --csp-report-only.');

async function comprobarCsp(respuesta, esperado = modo) {
  const nombre = esperado === 'enforce' ? aplicadaCsp : reporteCsp;
  const lineas = (await respuesta.headersArray())
    .filter(({ name }) => [aplicadaCsp, reporteCsp].includes(name.toLowerCase()));
  expect(lineas).toHaveLength(1);
  expect(lineas[0].name.toLowerCase()).toBe(nombre);
  expect(lineas[0].value.split('; ').sort()).toEqual(directivasEsperadas);
  expect(respuesta.headers()['reporting-endpoints']).toBeUndefined();
}

async function prepararEnsayo(page, baseURL) {
  const origen = new URL(baseURL);
  expect(origen.protocol).toBe('http:');
  expect(origen.hostname).toBe('127.0.0.1');
  expect(origen.port).not.toBe('');
  expect(origen.pathname).toBe('/');
  const avisos = new Set();
  let sondasEnRed = 0;

  await page.exposeBinding('registrarAvisoCsp', ({ frame }, tipo) => {
    if (frame === page.mainFrame()) avisos.add(tipo);
  });
  await page.addInitScript(origenSonda => {
    document.addEventListener('securitypolicyviolation', evento => {
      // Sólo conservar la directiva, el modo y si el recurso era nuestra sonda conocida.
      const bloqueado = evento.blockedURI;
      const esSonda = bloqueado === origenSonda || bloqueado.startsWith(origenSonda + '/');
      window.registrarAvisoCsp(`${evento.disposition}:${evento.effectiveDirective}${esSonda ? ':sonda' : ''}`);
    });
  }, origenSonda);

  await page.routeWebSocket('**/*', socket => socket.close());
  // Aislar la red sin modificar ninguna respuesta del servidor.
  await page.route('**/*', ruta => {
    const url = new URL(ruta.request().url());
    if (url.origin === origen.origin) return ruta.continue();
    if (url.origin === origenSonda) sondasEnRed++;
    return ruta.abort();
  });

  async function comprobarRespuesta(respuesta) {
    expect(respuesta.status()).toBe(200);
    await comprobarCsp(respuesta);
    expect(respuesta.headers()['permissions-policy']).toContain('camera=(), microphone=()');
    await page.waitForLoadState('load');
  }

  return {
    avisos,
    sondasEnRed: () => sondasEnRed,
    async abrir(ruta) {
      await comprobarRespuesta(await page.goto(ruta));
    },
    async navegar(ruta, accion) {
      const destino = new URL(ruta, origen).href;
      const respuesta = page.waitForResponse(r => r.url() === destino && r.request().isNavigationRequest());
      await accion();
      await comprobarRespuesta(await respuesta);
      await expect(page).toHaveURL(destino);
    },
    async sinAvisos() {
      // Dejar tiempo para entregar los eventos CSP del último render al proceso de prueba.
      await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
      expect([...avisos]).toEqual([]);
    },
  };
}

function entrar(page, cuenta) {
  return completarLogin(page, `${cuenta}@login.example.invalid`, process.env.PLAYWRIGHT_LOGIN_PASSWORD);
}

async function completarLogin(page, correo, clave) {
  await page.getByLabel('Correo electrónico', { exact: true }).fill(correo);
  await page.getByLabel('Contraseña', { exact: true }).fill(clave);
  await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
}

test('la política HTTP real bloquea o sólo reporta scripts y estilos no autorizados según la bandera', async ({ page, baseURL }) => {
  const ensayo = await prepararEnsayo(page, baseURL);
  await ensayo.abrir('./login');
  await expect(page.getByRole('heading', { name: 'Iniciar sesión', exact: true })).toBeVisible();
  const hojaPermitida = page.locator('link[rel="stylesheet"][href$="/css/checador-ui.css"]');
  expect(await hojaPermitida.evaluate(hoja => hoja.sheet?.cssRules.length ?? 0)).toBeGreaterThan(0);
  await ensayo.sinAvisos();

  const resultado = await page.evaluate(async urlSonda => {
    const estilo = document.createElement('style');
    estilo.textContent = ':root { --csp-estilo-prueba: activo; }';
    document.head.append(estilo);

    const script = document.createElement('script');
    script.textContent = 'window.cspScriptPrueba = true;';
    document.body.append(script);

    const boton = document.createElement('button');
    boton.type = 'button';
    boton.setAttribute('style', '--csp-atributo-prueba: activo;');
    boton.setAttribute('onclick', 'window.cspEventoPrueba = true;');
    document.body.append(boton);
    boton.click();

    const externo = document.createElement('script');
    externo.src = urlSonda;
    const carga = new Promise(resolve => {
      externo.onload = () => resolve('cargado');
      externo.onerror = () => resolve('bloqueado');
    });
    document.body.append(externo);
    return {
      estilo: getComputedStyle(document.documentElement).getPropertyValue('--csp-estilo-prueba').trim(),
      atributo: getComputedStyle(boton).getPropertyValue('--csp-atributo-prueba').trim(),
      script: window.cspScriptPrueba === true,
      evento: window.cspEventoPrueba === true,
      externo: await carga,
    };
  }, `${origenSonda}/prueba.js`);
  const bloquea = modo === 'enforce';
  // En modo reporte la ruta de aislamiento aborta la sonda externa, no la CSP.
  expect(resultado).toEqual({
    estilo: bloquea ? '' : 'activo', atributo: bloquea ? '' : 'activo',
    script: !bloquea, evento: !bloquea, externo: 'bloqueado',
  });
  expect(ensayo.sondasEnRed()).toBe(bloquea ? 0 : 1);
  await expect.poll(() => [...ensayo.avisos].sort()).toEqual([
    'script-src-attr', 'script-src-elem', 'script-src-elem:sonda', 'style-src-attr', 'style-src-elem',
  ].map(directiva => modo + ':' + directiva));
});

for (const [dispositivo, viewport] of [
  ['escritorio', { width: 1280, height: 720 }],
  ['móvil', { width: 390, height: 844 }],
]) {
  test(`inicio de sesión, cuenta e historial funcionan con CSP en modo ${modo} en ${dispositivo}`, async ({ page, baseURL }) => {
    await page.setViewportSize(viewport);
    const ensayo = await prepararEnsayo(page, baseURL);
    await ensayo.abrir('./login');
    await completarLogin(page, 'no-existe@login.example.invalid', 'clave-incorrecta');
    await expect(page.getByRole('alert')).toHaveText('Credenciales inválidas');

    await ensayo.navegar('./', () => entrar(page, 'user'));
    await expect(page.getByRole('heading', { name: 'Verifique su identidad', exact: true })).toBeVisible();
    const menu = page.getByRole('navigation', { name: 'Navegación principal' });
    await ensayo.navegar('./mis-verificaciones', () => menu.getByRole('link', { name: 'Mi historial' }).click());
    const historial = page.locator('#tablaHistorial');
    const anterior = historial.getByRole('row').filter({ hasText: '2019-12' });
    const actual = historial.getByRole('row').filter({ hasText: '2020-01' });
    await expect(anterior).toBeVisible();
    await expect(actual).toBeVisible();
    await page.getByLabel('Filtrar por periodo:').selectOption('2020-01');
    await expect(anterior).toHaveCount(0);
    await expect(actual).toBeVisible();
    await page.getByRole('button', { name: 'Eliminar filtros' }).click();
    await expect(anterior).toBeVisible();

    await ensayo.navegar('./mi-cuenta', () => menu.getByRole('link', { name: 'Mi cuenta' }).click());
    await expect(page.getByRole('heading', { name: 'Mi cuenta', exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Sesión', exact: true })).toBeVisible();
    await ensayo.navegar('./login', () => page.getByRole('button', { name: 'Cerrar sesión', exact: true }).click());
    const cuentaSinSesion = await page.request.get('./mi-cuenta', { maxRedirects: 0 });
    expect(cuentaSinSesion.status()).toBe(302);
    await comprobarCsp(cuentaSinSesion, 'report');
    await expect(page.getByRole('heading', { name: 'Iniciar sesión', exact: true })).toBeVisible();
    await ensayo.sinAvisos();
  });
}

test('Personal y Aprobaciones funcionan desde el panel de ADMIN', async ({ page, baseURL }) => {
  const ensayo = await prepararEnsayo(page, baseURL);
  await ensayo.abrir('./login');
  await ensayo.navegar('./Panel', () => entrar(page, 'admin'));
  await expect(page.getByRole('heading', { name: 'Registro y verificación', exact: true })).toBeVisible();
  const menu = page.getByRole('navigation', { name: 'Navegación principal' });
  await expect(menu.getByRole('link', { name: 'Verificación con prueba de vida', exact: true })).toHaveCount(0);
  await ensayo.navegar('./listado-personal', () => menu.getByRole('link', { name: 'Personal', exact: true }).click());
  const otroResultado = page.getByRole('row').filter({ hasText: 'Prueba csp-revision' });
  await expect(otroResultado).toBeVisible();
  await page.getByRole('searchbox', { name: 'Buscar:', exact: true }).fill('Prueba USER');
  const persona = page.getByRole('row').filter({ hasText: 'Prueba USER' });
  await expect(otroResultado).toHaveCount(0);
  const generar = persona.getByTitle('Generar enlace remoto', { exact: true });
  const id = await generar.getAttribute('data-id');
  expect(id).toMatch(/^\d+$/);
  await generar.click();
  const dialogo = page.getByRole('dialog');
  await expect(dialogo.getByRole('heading', { name: 'Enlace generado' })).toBeVisible();
  const campo = dialogo.getByRole('textbox');
  const enlace = new URL(await campo.inputValue());
  expect(enlace.origin).toBe(new URL(baseURL).origin);
  expect(enlace.pathname.startsWith('/registro-remoto/')).toBe(true);
  await expect(campo).toHaveCSS('padding', '8px');
  await page.keyboard.press('Escape');
  await expect(dialogo).toBeHidden();

  const captura = new URL(enlace.pathname.replace('/registro-remoto/', '/registro-remoto/captura/'), baseURL);
  for (const ruta of ['./mis-verificaciones/' + id, './registro/' + id, './verificacion-local/' + id, captura.href]) {
    const respuesta = await page.request.get(ruta, { headers: { Accept: 'text/html' }, maxRedirects: 0 });
    expect(respuesta.status()).toBe(200);
    expect(respuesta.headers()['content-type']).toMatch(/^text\/html\b/);
    await comprobarCsp(respuesta, 'report');
  }

  await ensayo.navegar('./admin/aprobaciones', () => menu.getByRole('link', { name: 'Aprobaciones' }).click());
  await page.getByRole('combobox', { name: 'Estado', exact: true }).selectOption('aprobada');
  const solicitud = page.getByRole('row').filter({ hasText: 'Prueba csp-revision' });
  await expect(solicitud.getByRole('cell', { name: 'aprobada', exact: true })).toBeVisible();
  const [archivo] = await Promise.all([
    page.waitForResponse(respuesta => new URL(respuesta.url()).pathname.startsWith('/admin/aprobaciones/ver-foto/')),
    solicitud.getByTitle('Visualizar foto', { exact: true }).click(),
  ]);
  await comprobarCsp(archivo, 'report');
  expect(archivo.headers()['content-type']).toMatch(/^image\/png\b/);
  await expect(dialogo.getByRole('heading', { name: 'Foto para revisión' })).toBeVisible();
  const foto = dialogo.getByRole('img');
  await expect(foto).toHaveJSProperty('naturalWidth', 1);
  await expect(foto).toHaveCSS('border-radius', '12px');
  await page.keyboard.press('Escape');
  await expect(dialogo).toBeHidden();
  await ensayo.sinAvisos();
});

test('Periodos y Límites de intentos conservan validaciones y diálogos', async ({ page, baseURL }) => {
  const ensayo = await prepararEnsayo(page, baseURL);
  await ensayo.abrir('./login');
  await ensayo.navegar('./Panel', () => entrar(page, 'admin'));
  await ensayo.abrir('./admin/periodos');
  const dialogo = page.getByRole('dialog');
  const periodo = page.getByLabel('Nuevo periodo asignado automáticamente');
  const confirmacion = page.getByLabel('Confirmación', { exact: true });
  const abrirPeriodo = page.getByRole('button', { name: 'Abrir periodo', exact: true });
  await page.getByLabel('Fecha de inicio').fill('2020-02-01');
  await page.getByLabel('Fecha de fin').fill('2020-02-29');
  await confirmacion.fill('incorrecta');
  await abrirPeriodo.click();
  await expect(dialogo.getByRole('heading', { name: 'Confirmación inválida', exact: true })).toBeVisible();
  await dialogo.getByRole('button', { name: 'OK', exact: true }).click();
  await confirmacion.fill('ABRIR ' + await periodo.inputValue());
  await abrirPeriodo.click();
  await expect(dialogo.getByRole('heading', { name: '¿Abrir nuevo periodo?', exact: true })).toBeVisible();
  await dialogo.getByRole('button', { name: 'Cancelar', exact: true }).click();
  await expect(dialogo).toBeHidden();

  await ensayo.abrir('./admin/limites-intentos');
  const limite = page.getByLabel('Verificación remota', { exact: true });
  await expect(limite).toHaveValue('5');
  await limite.fill('7');
  await page.getByRole('button', { name: 'Guardar cambios', exact: true }).click();
  await expect(dialogo.getByRole('heading', { name: '¿Confirmar cambios?', exact: true })).toBeVisible();
  await dialogo.getByLabel('Contraseña actual').fill('clave-incorrecta');
  await dialogo.getByRole('button', { name: 'Confirmar cambios', exact: true }).click();
  await expect(dialogo.getByRole('alert')).toHaveText('La contraseña no es correcta. Vuelva a intentarlo.');
  await dialogo.getByRole('button', { name: 'Cancelar', exact: true }).click();
  await expect(dialogo).toBeHidden();
  await expect(limite).toHaveValue('7');
  await ensayo.sinAvisos();
});

test('verificación remota, JSON y errores de framework conservan sólo reporte', async ({ page, baseURL }) => {
  const ensayo = await prepararEnsayo(page, baseURL);
  await ensayo.abrir('./login');
  await ensayo.navegar('./', () => entrar(page, 'user'));
  for (const ruta of ['./verificacion-liveness', './verificacion-SinLiveness']) {
    const respuesta = await page.goto(ruta);
    expect(respuesta.status()).toBe(200);
    await comprobarCsp(respuesta, 'report');
  }

  const datos = await page.request.get('./mis-verificaciones/obtener-datos', {
    headers: { Accept: 'application/json' }, maxRedirects: 0,
  });
  expect(datos.status()).toBe(200);
  expect(datos.headers()['content-type']).toMatch(/^application\/json\b/);
  await comprobarCsp(datos, 'report');
  for (const [estado, ruta] of [[400, './__e2e/error-400'], [404, './ruta-inexistente-csp'], [500, './__e2e/error-500']]) {
    const error = await page.request.get(ruta, { headers: { Accept: 'text/html' }, maxRedirects: 0 });
    expect(error.status()).toBe(estado);
    await comprobarCsp(error, 'report');
  }
  await ensayo.sinAvisos();
});
