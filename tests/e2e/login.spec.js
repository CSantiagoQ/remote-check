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
