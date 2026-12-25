// Task 3.1 on the wp-env dev site, after `page-fixtures-dev.php retire-shells` and `wp ishot-theme setup`: the setup's
// Manage booking page answers, with the privacy headers the booking plugin sends on it (ManageUrl::headers()).
import { test, expect } from '@playwright/test';

test('/manage-booking/ answers 200 with the ManageUrl privacy headers', async ({ request }) => {
  const response = await request.get('/manage-booking/', { maxRedirects: 0 });
  expect(response.status()).toBe(200);
  const headers = response.headers();
  expect(headers['content-security-policy']).toContain("default-src 'self'");
  expect(headers['content-security-policy']).toContain("frame-ancestors 'none'");
  expect(headers['cache-control']).toContain('no-store');
  expect(headers['referrer-policy']).toBe('no-referrer');
  expect(headers['x-robots-tag']).toContain('noindex');
});

test('/manage-booking/ is the setup page, with its block and no sample notice', async ({ page }) => {
  await page.goto('/manage-booking/');
  await expect(page.locator('main#main h1:visible')).toHaveText('Open the link in your email again');
  await expect(page.locator('main#main')).not.toContainText('Sample content.');
  await expect(page).toHaveTitle('Manage booking · iShot Concept');
});
