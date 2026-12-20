// Night bootstrap and the ishot/theme-toggle block, on the wp-env dev site. Since Task 1.3 the block is
// in the footer part's legal band on every page, so the tests use the footer's button on the home page.
import { test, expect } from '@playwright/test';

const KEY = 'ishot-theme';

const url = () => '/';
const toggle = (page) => page.getByRole('contentinfo').getByRole('button', { name: 'Night mode' });
const theme = (page) => page.evaluate(() => document.documentElement.dataset.theme);

test('a page starts in light with the button unpressed', async ({ page }) => {
  await page.goto(url());
  expect(await theme(page)).toBe('light');
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'false');
});

test('a stored dark choice is applied at DOMContentLoaded (no flash)', async ({ page }) => {
  await page.addInitScript((key) => {
    localStorage.setItem(key, 'dark');
    document.addEventListener('DOMContentLoaded', () => {
      window.__themeAtDcl = document.documentElement.dataset.theme;
    });
  }, KEY);
  await page.goto(url());
  expect(await page.evaluate(() => window.__themeAtDcl)).toBe('dark');
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'true');
});

// Task 3.2 regression: a click before the Interactivity region hydrated was lost (5 of 8 on the front page,
// v32-fix/probe-theme-toggle.log). The button is now printed hidden and revealed on hydration, so it is never shown
// while it cannot work; without JavaScript it stays hidden (Night mode needs scripts).
test('the button stays hidden without JavaScript, since it could do nothing', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto(url());
  await expect(toggle(page)).toBeHidden();
  await expect(page.getByRole('contentinfo').locator('button.ish-linkbtn')).toHaveAttribute('hidden', '');
  await context.close();
});

test('a click as soon as the button is shown always works (no click before hydration is lost)', async ({ browser }) => {
  for (let i = 0; i < 5; i += 1) {
    const context = await browser.newContext();
    const page = await context.newPage();
    const cdp = await context.newCDPSession(page);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 }); // a slow phone: hydration lands well after load
    await page.goto(url());
    await toggle(page).click();
    expect(await theme(page), `visit ${i + 1}`).toBe('dark');
    await context.close();
  }
});

test('clicking toggles the theme and aria-pressed, and the choice survives a reload', async ({ page }) => {
  await page.goto(url());
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'false');

  await toggle(page).click();
  expect(await theme(page)).toBe('dark');
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'true');
  expect(await page.evaluate((key) => localStorage.getItem(key), KEY)).toBe('dark');

  await page.reload();
  expect(await theme(page)).toBe('dark');
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'true');

  await toggle(page).click();
  expect(await theme(page)).toBe('light');
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'false');
  await page.reload();
  expect(await theme(page)).toBe('light');
});

test('with storage blocked the page loads in light and the toggle still works for the visit', async ({ page }) => {
  await page.addInitScript(() => {
    const blocked = () => {
      throw new DOMException('blocked', 'SecurityError');
    };
    Object.defineProperty(window, 'localStorage', { get: blocked, configurable: true });
  });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.goto(url());
  expect(await theme(page)).toBe('light');

  await toggle(page).click();
  expect(await theme(page)).toBe('dark');
  await expect(toggle(page)).toHaveAttribute('aria-pressed', 'true');
  expect(errors).toEqual([]);
});
