import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './e2e',
  reporter: [['html', { open: 'never' }], ['list']],
  use: {
    baseURL: process.env.BASE_URL || 'http://localhost:5173',
    screenshot: 'on',
    trace: 'on',
    // use your own Edge locally, Playwright's Chromium on GitHub
    channel: process.env.CI ? undefined : 'msedge',
  },
  projects: [
    { name: 'Desktop Chrome', use: { ...devices['Desktop Chrome'] } },
    { name: 'Mobile (Pixel 7)', use: { ...devices['Pixel 7'] } },
  ],
});