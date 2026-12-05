import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests',
  globalSetup: './global-setup.ts',
  // Le paiement passe par les serveurs de Stripe : on laisse du temps
  timeout: 150_000,
  expect: { timeout: 30_000 },
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    // Le conteneur e2e partage le réseau du conteneur front : « localhost:4200 » est le front,
    // exactement l'adresse sur laquelle Stripe renvoie le navigateur (FRONT_URL)
    baseURL: process.env.BASE_URL ?? 'http://localhost:4200',
    locale: 'fr-FR',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
