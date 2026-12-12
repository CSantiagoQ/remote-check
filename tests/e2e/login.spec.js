const { test, expect } = require('@playwright/test');

test('muestra el formulario de inicio de sesión', async ({ page, baseURL }) => {
  if (!baseURL) {
    throw new Error('Configure PLAYWRIGHT_BASE_URL con la URL base de la aplicación para ejecutar esta prueba.');
  }

  await page.goto('./login');

  await expect(page.getByRole('heading', { name: 'Iniciar sesión', exact: true })).toBeVisible();
  await expect(page.getByLabel('Correo electrónico', { exact: true })).toBeVisible();
  await expect(page.getByLabel('Contraseña', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Iniciar sesión', exact: true })).toBeVisible();
});

test('Mi cuenta requiere iniciar sesión', async ({ page, baseURL }) => {
  await page.goto('./mi-cuenta');

  await expect(page).toHaveURL(new URL('./login', baseURL).href);
  await expect(page.getByRole('heading', { name: 'Iniciar sesión', exact: true })).toBeVisible();
});

test.describe('sesión con cuentas de prueba', () => {
  test.skip(!process.env.PLAYWRIGHT_LOGIN_PASSWORD, 'Ejecute php tests/e2e/support/run-login.php.');

  const perfiles = [
    { rol: 'USER', inicio: './', titulo: 'Verifique su identidad', opcion: 'Mi historial', sinOpciones: ['Personal', 'Aprobaciones', 'Periodos'] },
    { rol: 'OPERADOR', inicio: './Panel', titulo: 'Registro y verificación', opcion: 'Verificación', sinOpciones: ['Aprobaciones', 'Periodos'] },
    { rol: 'ADMIN', inicio: './Panel', titulo: 'Registro y verificación', opcion: 'Periodos', sinOpciones: [] },
  ];

  for (const { rol, inicio, titulo, opcion, sinOpciones } of perfiles) {
    test(`${rol} inicia sesión y pierde el acceso al cerrar sesión`, async ({ page, baseURL }) => {
      const origen = new URL(baseURL);
      expect(origen.hostname).toBe('127.0.0.1');
      const login = new URL('./login', origen).href;
      const destino = new URL(inicio, origen).href;
      await page.route('**/*', (route) => new URL(route.request().url()).origin === origen.origin
        ? route.continue() : route.abort());

      await page.goto(login);
      await page.getByLabel('Correo electrónico', { exact: true }).fill(`${rol.toLowerCase()}@login.example.invalid`);
      await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
      await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();

      await expect(page).toHaveURL(destino);
      await expect(page.getByRole('heading', { name: titulo, exact: true })).toBeVisible();
      const menu = page.getByRole('navigation', { name: 'Navegación principal' });
      await expect(menu.getByRole('link', { name: opcion, exact: true })).toBeVisible();
      for (const nombre of sinOpciones) {
        await expect(menu.getByRole('link', { name: nombre, exact: true })).toHaveCount(0);
      }

      const cierreGlobal = page.getByRole('button', { name: 'Cerrar sesión en todos los dispositivos', exact: true });
      await expect(cierreGlobal).toHaveCount(0);
      if (rol === 'USER') {
        await page.setViewportSize({ width: 360, height: 740 });
      }
      const miCuenta = menu.getByRole('link', { name: 'Mi cuenta', exact: true });
      await miCuenta.click();
      await expect(page).toHaveURL(new URL('./mi-cuenta', origen).href);
      await expect(miCuenta).toHaveAttribute('aria-current', 'page');
      await expect(page.getByRole('heading', { name: 'Mi cuenta', exact: true })).toBeVisible();
      await expect(page.getByRole('heading', { name: 'Sesión', exact: true })).toBeVisible();
      await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(4, 5, 6)');
      await expect(page.locator('html')).toHaveCSS('color-scheme', 'dark');
      await expect(page.locator('body')).toHaveCSS('color', 'rgb(237, 244, 239)');
      await expect(page.getByRole('region', { name: 'Sesión', exact: true }))
        .toHaveCSS('background-color', 'rgb(23, 29, 25)');
      await expect(cierreGlobal).toBeVisible();
      await expect(cierreGlobal).toHaveAccessibleDescription(/incluida esta sesión/);
      if (rol === 'USER') {
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
      }

      await page.getByRole('button', { name: 'Cerrar sesión', exact: true }).click();
      await expect(page).toHaveURL(login);
      await page.goto(destino);
      await expect(page).toHaveURL(login);
      await expect(page.getByRole('heading', { name: 'Iniciar sesión', exact: true })).toBeVisible();
    });
  }

  test('ADMIN ve otras sesiones propias; el cierre local y global tienen alcances distintos', async ({ browser, baseURL }) => {
    const [primera, segunda, operador, otroOperador] = await Promise.all(
      Array.from({ length: 4 }, () => browser.newPage()),
    );
    const aviso = page => page.getByText('Hay 1 sesión activa además de esta.', { exact: false });
    try {
      await Promise.all([primera, segunda, operador, otroOperador].map(page => limitarAOrigen(page, baseURL)));
      await iniciarSesion(primera, baseURL, 'admin-sesiones');
      await expect(aviso(primera)).toHaveCount(0);
      await iniciarSesion(segunda, baseURL, 'admin-sesiones');
      await expect(aviso(segunda)).toBeVisible();
      await primera.reload();
      await expect(aviso(primera)).toBeVisible();

      await iniciarSesion(operador, baseURL, 'operador-sesiones');
      await iniciarSesion(otroOperador, baseURL, 'operador-sesiones');
      await expect(aviso(otroOperador)).toHaveCount(0);

      await segunda.getByRole('button', { name: 'Cerrar sesión', exact: true }).click();
      await expect(segunda).toHaveURL(new URL('./login', baseURL).href);
      await primera.reload();
      await expect(aviso(primera)).toHaveCount(0);

      await iniciarSesion(segunda, baseURL, 'admin-sesiones');
      await expect(aviso(segunda)).toBeVisible();
      await primera.reload();
      await expect(aviso(primera)).toBeVisible();
      await aviso(primera).getByRole('link', { name: 'Mi cuenta', exact: true }).click();
      await expect(primera).toHaveURL(new URL('./mi-cuenta', baseURL).href);
      await primera.getByRole('button', { name: 'Cerrar sesión en todos los dispositivos', exact: true }).click();
      await expect(primera).toHaveURL(new URL('./login', baseURL).href);

      const protegida = new URL('./admin/periodos', baseURL).href;
      const ajax = await segunda.request.get(protegida, { headers: { Accept: 'application/json' } });
      expect(ajax.status()).toBe(401);
      await segunda.goto(protegida);
      await expect(segunda).toHaveURL(new URL('./login', baseURL).href);

      await operador.reload();
      await expect(operador).toHaveURL(new URL('./Panel', baseURL).href);
    } finally {
      await Promise.all([primera, segunda, operador, otroOperador].map(page => page.close()));
    }
  });
});

function limitarAOrigen(page, baseURL) {
  const origen = new URL(baseURL);
  expect(origen.hostname).toBe('127.0.0.1');
  return page.route('**/*', route => new URL(route.request().url()).origin === origen.origin
    ? route.continue() : route.abort());
}

async function iniciarSesion(page, baseURL, alias) {
  await page.goto(new URL('./login', baseURL).href);
  await page.getByLabel('Correo electrónico', { exact: true }).fill(`${alias}@login.example.invalid`);
  await page.getByLabel('Contraseña', { exact: true }).fill(process.env.PLAYWRIGHT_LOGIN_PASSWORD);
  await page.getByRole('button', { name: 'Iniciar sesión', exact: true }).click();
  await expect(page).toHaveURL(new URL('./Panel', baseURL).href);
}

for (const reducedMotion of ['no-preference', 'reduce']) {
  test(`rechaza las credenciales sin recargar ni mover el formulario (${reducedMotion})`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion });
    await page.goto('./login');

    const card = page.locator('.ui-login-panel');
    const email = page.getByLabel('Correo electrónico', { exact: true });
    const password = page.getByLabel('Contraseña', { exact: true });
    const submit = page.getByRole('button', { name: 'Iniciar sesión', exact: true });
    const initialCard = await card.boundingBox();
    const initialButton = await submit.boundingBox();
    let navigations = 0;
    page.on('framenavigated', (frame) => {
      if (frame === page.mainFrame()) navigations++;
    });

    const invalidEmail = 'playwright-login@example.invalid';
    await email.fill(invalidEmail);
    await password.fill('not-a-valid-password');
    await submit.click();

    await expect(page.getByRole('alert')).toHaveText('Credenciales inválidas');
    expect(navigations).toBe(0);
    expect(await card.boundingBox()).toEqual(initialCard);
    expect(await submit.boundingBox()).toEqual(initialButton);
    await expect(email).toHaveValue(invalidEmail);
    await expect(password).toHaveValue('');
    await expect(password).toBeFocused();
    await expect(password).toHaveAttribute('aria-invalid', 'true');
    await expect(password).toHaveCSS('animation-name', reducedMotion === 'reduce' ? 'none' : 'ui-login-password-shake');
    await expect(card).toHaveCSS('animation-name', 'none');
  });
}
