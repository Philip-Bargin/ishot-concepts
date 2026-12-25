// Task 3.6 (R-3-14) on the wp-env dev site, after `wp ishot-theme setup`: the account page is still a shell: the
// prototype's title block and the sample notice, no booking UI yet (Phase 3e). /book/ has its flow since Task 4 (booking-flow.spec.mjs), /manage-booking/ since Task 6
// (booking-manage.spec.mjs); here only that using the theme's own parts of it loads nothing from another origin.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-shells.spec.mjs --workers=1
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

test.use({ viewport: { width: 1440, height: 900 } });

for (const [slug, eyebrow, title] of [
  ['account', 'Your account', 'My bookings'],
]) {
  test(`/${slug}/ is its title block with the sample notice and no booking UI`, async ({ page }, testInfo) => {
    const errors = [];
    page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
    page.on('pageerror', (e) => errors.push(e.message));
    const response = await page.goto(`/${slug}/`);
    expect(response.status()).toBe(200);
    await expect(page).toHaveTitle(`${title} · iShot Concept`);
    await expect(page.locator('h1')).toHaveText([title]);
    const main = page.locator('main#main');
    await expect(main.locator('.fo-eyebrow')).toHaveText([eyebrow]);
    await expect(main.locator('.fo-alert')).toHaveText(['Sample content.']);
    await expect(main.locator('form, input, button, iframe')).toHaveCount(0);
    expect(errors).toEqual([]);
    await saveShot(page, testInfo, `${slug}-1440.png`);
  });
}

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
  // The browser's own line about the answer to a link nobody was sent.
  expect(errors).toEqual(['Failed to load resource: the server responded with a status of 404 (Not Found)']);
  await expect(page.locator('main h1:visible')).toHaveText("This link isn't valid");
  const origin = new URL(baseURL).origin;
  expect(urls.filter((u) => !u.startsWith(origin) && !u.startsWith('data:') && !u.startsWith('blob:'))).toEqual([]);
  expect(urls.filter((u) => u.includes('0a1b2c3d')), 'the token is in no request').toEqual([]);
});
