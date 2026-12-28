const { defineConfig, devices } = require('@playwright/test');

const baseURL = process.env.PLAYWRIGHT_BASE_URL?.trim();

module.exports = defineConfig({
  testDir: './tests/e2e',
  use: {
    baseURL: baseURL ? `${baseURL.replace(/\/+$/, '')}/` : undefined,
    trace: 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
});
