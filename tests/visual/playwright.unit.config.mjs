import { defineConfig } from '@playwright/test';

// Browser-based unit specs (settle-images.spec.mjs, booking-shared.spec.mjs): they serve their own pages through page.route, so no
// webServer is started and no dist/ build is needed. Run by `npm run test:scripts` (and so by CI).
// Same browser choice as playwright.config.mjs: bundled Chromium, VISUAL_CHANNEL=chrome for system Chrome.
const channel = process.env.VISUAL_CHANNEL || undefined;

export default defineConfig({
  testDir: '.',
  testMatch: ['settle-images.spec.mjs', 'booking-shared.spec.mjs'],
  outputDir: '.output/unit-results',
  timeout: 60_000,
  retries: 0,
  reporter: [['list']],
  use: { channel },
});
