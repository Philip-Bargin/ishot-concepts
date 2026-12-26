// Task 3.6 (R-3-14) on the wp-env dev site, after `wp ishot-theme setup`. The booking pages are no shells any more: /book/ has
// its flow since Phase 3e Task 4 (booking-flow.spec.mjs), /manage-booking/ since Task 6 (booking-manage.spec.mjs) and /account/
// since Task 7 (booking-account.spec.mjs). Here only that using the theme's own parts of /manage-booking/ loads nothing from
// another origin.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-shells.spec.mjs --workers=1
import { test, expect } from '@playwright/test';

test.use({ viewport: { width: 1440, height: 900 } });

test('/manage-booking/ sends its privacy headers and loads nothing from elsewhere', async ({ page, baseURL }) => {
  const hash = `#token=${'0a1b2c3d'.repeat(8)}`;
  const errors = [];
  const urls = [];
  page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('request', (r) => urls.push(r.url() + (r.headers().referer ?? '') + (r.postData() ?? '')));
  await page.addInitScript(() => {
    window.cspViolations = [];
    document.addEventListener('securitypolicyviolation', (e) => window.cspViolations.push(`${e.violatedDirective} ${e.blockedURI}`));
  });
  const response = await page.goto(`/manage-booking/${hash}`);
  const headers = response.headers();
  expect(headers['content-security-policy']).toContain("default-src 'self'");
  expect(headers['referrer-policy']).toBe('no-referrer');
  expect(headers['cache-control']).toContain('no-store');
  expect(headers['x-robots-tag']).toContain('noindex');
  // Use the page: the menu opens and closes, then the footer scrolls into view.
  await page.getByRole('button', { name: /menu/i }).first().click();
  await page.keyboard.press('Escape');
  await page.locator('footer').last().scrollIntoViewIfNeeded();
  await page.waitForLoadState('networkidle');
  expect(await page.evaluate(() => window.cspViolations)).toEqual([]);
  // Chromium and WebKit write one line of their own about the 404 to a link nobody was sent; Firefox writes none.
  const own = 'Failed to load resource: the server responded with a status of 404 (Not Found)';
  expect([[], [own]]).toContainEqual(errors);
  await expect(page.locator('main h1:visible')).toHaveText("This link isn't valid");
  const origin = new URL(baseURL).origin;
  expect(urls.filter((u) => !u.startsWith(origin) && !u.startsWith('data:') && !u.startsWith('blob:'))).toEqual([]);
  expect(urls.filter((u) => u.includes('0a1b2c3d')), 'the token is in no request').toEqual([]);
});
