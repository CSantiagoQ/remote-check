const { test, expect } = require('@playwright/test');

test.skip(process.env.PLAYWRIGHT_LIMITES_INTENTOS !== '1', 'Use --limites-intentos con el runner E2E.');

test('solo ADMIN puede guardar los límites globales y ambos deben ser válidos', async ({ page, browser, baseURL }) => {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  const destino = new URL('admin/limites-intentos', origen).href;
  const login = new URL('login', origen).href;
  const titulo = { name: 'Límites de intentos', exact: true };
  const remoto = page.getByLabel('Verificación remota', { exact: true });
  const presencial = page.getByLabel('Verificación presencial', { exact: true });
  const formulario = page.locator(`form[action="${destino}"]`);
  const guardar = page.getByRole('button', { name: 'Guardar cambios' });
  const dialogo = page.getByRole('dialog', { name: '¿Confirmar cambios?' });
  const password = dialogo.getByLabel('Contraseña actual');
  const confirmar = dialogo.getByRole('button', { name: 'Confirmar cambios' });
  const passwordAdmin = process.env.PLAYWRIGHT_LOGIN_PASSWORD;
  const soloLocal = route => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort();
  await page.route('**/*', soloLocal);
  await page.addInitScript(() => {
    window.infraccionesCsp = new Set();
    document.addEventListener('securitypolicyviolation', evento => {
      window.infraccionesCsp.add(evento.disposition + ':' + evento.effectiveDirective);
    });
  });

  await test.step('la página requiere sesión y muestra los valores actuales a ADMIN', async () => {
    await page.goto(destino);
    await expect(page).toHaveURL(login);
    await iniciarSesion(page, login, 'admin');
    await page.getByRole('navigation').getByRole('link', titulo).click();
    await expect(page).toHaveURL(destino);
    await expect(page.getByRole('heading', titulo)).toBeVisible();
    await expect(remoto).toHaveValue('5');
    await expect(presencial).toHaveValue('3');
    await sinAvisosCsp(page);
  });

  await test.step('cancelar cierra el diálogo, limpia la contraseña y conserva los valores escritos', async () => {
    await remoto.fill('7');
    await presencial.fill('4');
    // Registrar cualquier POST de guardado durante la cancelación.
    let envios = 0;
    const registrarEnvio = peticion => {
      if (peticion.url() === destino && peticion.method() === 'POST') envios++;
    };
    page.on('request', registrarEnvio);
    try {
      await guardar.click();
      await expect(password).toBeFocused();
      await password.fill('cancelar-prueba');
      await dialogo.getByRole('button', { name: 'Cancelar' }).click();
      await expect(dialogo).toBeHidden();
      await expect(guardar).toBeFocused();
      await expect(remoto).toHaveValue('7');
      await expect(presencial).toHaveValue('4');
      await guardar.click();
      await expect(password).toHaveValue('');
      await page.keyboard.press('Escape');
      await expect(dialogo).toBeHidden();
      expect(envios).toBe(0);
    } finally {
      page.off('request', registrarEnvio);
    }
  });

  await test.step('conserva el diálogo abierto durante la solicitud y ante una contraseña incorrecta', async () => {
    await guardar.click();
    await password.fill('incorrecta-prueba');
    let liberar;
    const esperar = new Promise(resolve => { liberar = resolve; });
    await page.route(destino, async route => {
      await esperar;
      await route.continue();
    }, { times: 1 });
    try {
      await confirmar.click();
      await expect(dialogo).toBeVisible();
      await expect(dialogo.getByRole('button', { name: 'Confirmando…' })).toBeDisabled();
      await expect(dialogo.getByRole('alert')).toBeEmpty();
    } finally {
      liberar();
    }
    await expect(dialogo.getByRole('alert')).toHaveText('La contraseña no es correcta. Vuelva a intentarlo.');
    await expect(page.locator('.limites-intentos-panel > [role="alert"]')).toHaveCount(0);
    await expect(password).toHaveValue('');
    await expect(password).toBeFocused();
    await expect(password).toHaveAttribute('aria-invalid', 'true');
    await expect(password).toHaveCSS('animation-name', 'ui-login-password-shake');
    await expect(remoto).toHaveValue('7');
    await expect(presencial).toHaveValue('4');
  });

  await test.step('permite reintentar en el diálogo y solo lo cierra después de guardar', async () => {
    await expect(dialogo).toBeVisible();
    await expect(password).toHaveValue('');
    await password.fill(passwordAdmin);
    await expect(dialogo.getByRole('alert')).toBeEmpty();
    await confirmar.click();
    await expect(dialogo).toBeHidden();
    await expect(page.getByRole('status')).toHaveText('Se guardaron los límites de intentos.');
    await sinAvisosCsp(page);
    await page.reload();
    await expect(remoto).toHaveValue('7');
    await expect(presencial).toHaveValue('4');
    await page.goto(new URL('Panel', origen).href);
    await expect(page.getByText('Hasta 4 intentos de verificación', { exact: true })).toBeVisible();
    await page.goto(destino);
  });

  await test.step('el servidor rechaza valores inválidos sin guardar el otro campo', async () => {
    const csrf = await campoCsrf(formulario);
    const casos = [
      { datos: { max_intentos_remotos: '0', max_intentos_locales: '8' }, campo: remoto },
      { datos: { max_intentos_remotos: '8', max_intentos_locales: '256' }, campo: presencial },
      { datos: { max_intentos_remotos: '1.5', max_intentos_locales: '8' }, campo: remoto },
      { datos: { 'max_intentos_remotos[]': '8', max_intentos_locales: '8' }, campo: remoto },
      { datos: { max_intentos_remotos: '8' }, campo: presencial },
    ];
    for (const { datos, campo } of casos) {
      const respuesta = await page.request.post(destino, {
        form: { ...csrf, ...datos, confirmacion_password: passwordAdmin }, maxRedirects: 0,
      });
      expect(respuesta.status()).toBe(303);
      await page.goto(destino);
      await expect(page.getByRole('alert')).toHaveText('No se guardaron los cambios. Revise los campos indicados.');
      await expect(campo).toHaveAttribute('aria-invalid', 'true');
      await sinAvisosCsp(page);
    }
    const sinCsrf = await page.request.post(destino, {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      form: { max_intentos_remotos: '8', max_intentos_locales: '8', confirmacion_password: passwordAdmin },
      maxRedirects: 0,
    });
    expect(sinCsrf.status()).toBe(403);
    expect(await sinCsrf.json()).toMatchObject({ code: 'csrf_invalid' });
    await page.reload();
    await expect(remoto).toHaveValue('7');
    await expect(presencial).toHaveValue('4');
  });

  for (const [rol, inicio] of [['user', './'], ['operador', 'Panel']]) {
    await test.step(`${rol} no puede consultar ni guardar los límites`, async () => {
      const otraPagina = await browser.newPage();
      try {
        await otraPagina.route('**/*', soloLocal);
        await iniciarSesion(otraPagina, login, rol);
        await expect(otraPagina).toHaveURL(new URL(inicio, origen).href);
        await expect(otraPagina.getByRole('navigation').getByRole('link', titulo)).toHaveCount(0);
        const respuesta = await otraPagina.request.post(destino, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          maxRedirects: 0,
          form: {
            ...await campoCsrf(otraPagina.locator('form[action$="/logout"]')),
            max_intentos_remotos: '8',
            max_intentos_locales: '8',
            confirmacion_password: passwordAdmin,
          },
        });
        expect(respuesta.status()).toBe(403);
        expect(await respuesta.json()).toMatchObject({ message: 'No tiene permiso para realizar esta acción.' });
        await otraPagina.goto(destino);
        await expect(otraPagina).toHaveURL(new URL(inicio, origen).href);
        await expect(otraPagina.getByRole('heading', titulo)).toHaveCount(0);
      } finally {
        await otraPagina.close();
      }
    });
  }

  await page.reload();
  await expect(remoto).toHaveValue('7');
  await expect(presencial).toHaveValue('4');
  await page.setViewportSize({ width: 360, height: 740 });
  await expect(page.getByRole('button', { name: 'Guardar cambios' })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  await sinAvisosCsp(page);
});

async function sinAvisosCsp(page) {
  const avisos = await page.evaluate(async () => {
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    return [...window.infraccionesCsp];
  });
  expect(avisos).toEqual([]);
}

async function iniciarSesion(page, login, cuenta) {
  await page.goto(login);
  await page.getByLabel('Correo electrónico', { exact: true }).fill(`${cuenta}@login.example.invalid`);
  await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
}

async function campoCsrf(formulario) {
  const campo = formulario.locator('input[type="hidden"]');
  return { [await campo.getAttribute('name')]: await campo.inputValue() };
}
