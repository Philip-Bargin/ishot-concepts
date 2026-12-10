// Task 2.3b on the wp-env dev site: the ishot/project-gallery lightbox (Lightbox.jsx, hooks.js useFocusTrap at eafae59)
// on the component fixture pages (wordpress/dev/component-fixtures-dev.php): /ishot-fixtures/recent-work/ (the 6
// imported prototype photos), /ishot-fixtures/portfolio-studio/ (the studio category: one photo) and
// /ishot-fixtures/portfolio/ with 11 photos seeded by wordpress/dev/e2e-gallery-dev.php (17: Load more), removed in
// afterAll. Every test fails on a console deprecation warning or a page error (D15). Screenshots go to
// ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/lightbox.spec.mjs --workers=1
// The fixture pages must exist: npx wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const WP_ENV = createRequire(import.meta.url).resolve('@wordpress/env/bin/wp-env');
const wp = (...args) =>
  execFileSync(process.execPath, [WP_ENV, 'run', 'cli', 'wp', ...args], { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();
const devGallery = (...args) => wp('eval-file', 'wp-content/ishot-dev/e2e-gallery-dev.php', ...args);

const RECENT = '/ishot-fixtures/recent-work/';
const STUDIO = '/ishot-fixtures/portfolio-studio/';
const PORTFOLIO = '/ishot-fixtures/portfolio/';
const VIEWPORT = { width: 1440, height: 900 };

test.use({ viewport: VIEWPORT, reducedMotion: 'reduce' });

test.beforeAll(() => {
  test.setTimeout(120_000);
  devGallery('remove'); // photos left by an interrupted gallery run would change the counts
});

/** Collects console deprecation warnings and page errors; `check()` asserts there were none. */
function watchConsole(page) {
  const warnings = [];
  page.on('console', (m) => {
    if (/withSyncEvent|deprecat|interactivity/i.test(m.text())) warnings.push(`${m.type()}: ${m.text()}`);
  });
  page.on('pageerror', (e) => warnings.push(`pageerror: ${e.message}`));
  return { check: () => expect(warnings, 'no console deprecation warning or error (D15)').toEqual([]) };
}

/** Opens a fixture page with the gallery module running. */
async function visit(page, url) {
  const loaded = page.waitForResponse((r) => r.url().includes('/project-gallery/view.js'));
  const response = await page.goto(url);
  expect(response.status(), `${url} exists (run component-fixtures-dev.php)`).toBe(200);
  await loaded;
  await page.waitForLoadState('networkidle');
  await expect(page.locator('main .ish-tile').first()).toHaveAttribute('aria-haspopup', 'dialog');
}

const dialog = (page) => page.locator('.fo-lightbox');
const counter = (page) => page.locator('.fo-lightbox__bar > span');
const tile = (page, n) => page.locator(`main ul.fo-masonry > li:nth-child(${n}) > button.ish-tile`);

/** The tile's caption and alt text, as the lightbox must show them. */
const tileInfo = (page, n) =>
  tile(page, n).evaluate((b) => ({ label: b.querySelector('.ish-tile__cap').textContent.trim(), alt: b.querySelector('img').alt }));

const pad2 = (n) => String(n).padStart(2, '0');

async function expectShowing(page, n, total) {
  const { label, alt } = await tileInfo(page, n);
  await expect(counter(page)).toHaveText(`${pad2(n)} / ${pad2(total)} · ${label}`);
  await expect(dialog(page)).toHaveAttribute('aria-label', `${label} photograph, ${n} of ${total}`);
  await expect(page.locator('.ish-lb__img')).toHaveCount(1);
  await expect(page.locator('.ish-lb__img')).toHaveAttribute('alt', alt);
  await expect(page.locator('.ish-lb__caption')).toHaveText(alt);
}

test.describe('six photos (recent work)', () => {
  test('closed on load; without JavaScript the tiles do not announce a dialog and open nothing (D12)', async ({ browser }, testInfo) => {
    for (const js of [true, false]) {
      const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: js });
      const page = await context.newPage();
      await page.goto(RECENT);
      await expect(page.locator('main button.ish-tile')).toHaveCount(6);
      await expect(page.locator('main button.ish-tile[aria-haspopup="dialog"]')).toHaveCount(js ? 6 : 0);
      await expect(dialog(page)).toHaveCount(1);
      await expect(dialog(page), 'printed hidden, and the [hidden] guard beats .fo-lightbox display: grid').toBeHidden();
      if (!js) {
        await tile(page, 1).click();
        await expect(dialog(page)).toBeHidden();
        await saveShot(page, testInfo, 'task-2.3b-no-js-tiles.png');
      }
      await context.close();
    }
  });

  test('a click opens the dialog at that tile: focus on Close, counter, name, photo, caption, scroll lock; Close returns focus', async ({ page }, testInfo) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    const overflow = await page.evaluate(() => document.body.style.overflow);
    await tile(page, 2).click();
    await expect(dialog(page)).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveAttribute('aria-modal', 'true');
    await expect(page.getByRole('button', { name: 'Close' })).toBeFocused();
    await expectShowing(page, 2, 6);
    const img = page.locator('.ish-lb__img');
    await expect(img).toHaveAttribute('sizes', '100vw');
    await expect(img).toHaveAttribute('draggable', 'false');
    expect(await img.getAttribute('srcset')).toMatch(/\d+w/);
    await expect(page.locator('.ish-lb__caption')).toHaveAttribute('aria-hidden', 'true');
    await expect.poll(() => img.evaluate((i) => i.complete && i.naturalWidth > 0)).toBe(true);

    // Scroll lock: the body does not scroll under the open dialog.
    expect(await page.evaluate(() => getComputedStyle(document.body).overflow)).toBe('hidden');
    const y = await page.evaluate(() => window.scrollY);
    await page.mouse.move(700, 450);
    await page.mouse.wheel(0, 800);
    await page.waitForTimeout(300);
    expect(await page.evaluate(() => window.scrollY)).toBe(y);
    await saveShot(page, testInfo, 'task-2.3b-lightbox-open-1440.png');

    await page.getByRole('button', { name: 'Close' }).click();
    await expect(dialog(page)).toBeHidden();
    await expect(tile(page, 2)).toBeFocused();
    expect(await page.evaluate(() => document.body.style.overflow)).toBe(overflow);
    await expect(page.locator('.ish-lb__img'), 'the photo is dropped on close').toHaveCount(0);
    watch.check();
  });

  test('from the keyboard: Enter and Space open, Tab and Shift+Tab wrap, Escape closes and returns focus', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    await tile(page, 1).focus();
    await page.keyboard.press('Enter');
    await expect(dialog(page)).toBeVisible();
    const close = page.getByRole('button', { name: 'Close' });
    const prev = page.getByRole('button', { name: 'Previous photograph' });
    const next = page.getByRole('button', { name: 'Next photograph' });
    await expect(close).toBeFocused();
    await expectShowing(page, 1, 6);
    await page.keyboard.press('Tab');
    await expect(prev).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(next).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(close, 'Tab from the last control wraps to the first').toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(next, 'Shift+Tab from the first control wraps to the last').toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog(page)).toBeHidden();
    await expect(tile(page, 1)).toBeFocused();

    await tile(page, 3).focus();
    await page.keyboard.press('Space');
    await expect(dialog(page)).toBeVisible();
    await expectShowing(page, 3, 6);
    await expect(close).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(tile(page, 3)).toBeFocused();
    watch.check();
  });

  test('arrows and the previous and next buttons navigate and wrap; the neighbours are preloaded', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    // The file stem shared by every size of a photo (WordPress names its big original "{stem}-scaled").
    const names = await page.evaluate(() =>
      JSON.parse(document.querySelector('main ul.fo-masonry').dataset.wpContext).items.map((i) => i.src.split('/').pop().replace(/\.\w+$/, '').replace(/-scaled$/, ''))
    );
    const requested = [];
    page.on('request', (r) => requested.push(r.url()));
    await tile(page, 1).click();
    await expectShowing(page, 1, 6);
    await expect.poll(() => [names[1], names[5]].every((n) => requested.some((u) => u.includes(n))), { message: 'photos 2 and 6 preloaded' }).toBe(true);
    await page.keyboard.press('ArrowLeft');
    await expectShowing(page, 6, 6);
    await page.keyboard.press('ArrowRight');
    await expectShowing(page, 1, 6);
    await page.keyboard.press('ArrowRight');
    await expectShowing(page, 2, 6);
    await page.getByRole('button', { name: 'Previous photograph' }).click();
    await expectShowing(page, 1, 6);
    await page.getByRole('button', { name: 'Previous photograph' }).click();
    await expectShowing(page, 6, 6);
    await page.getByRole('button', { name: 'Next photograph' }).click();
    await expectShowing(page, 1, 6);
    await expect(dialog(page)).toBeVisible();
    watch.check();
  });

  test('a click on the backdrop (the dialog itself) closes it; a click on the photo or the stage does not', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    await tile(page, 4).click();
    await page.locator('.ish-lb__img').click();
    await page.locator('.ish-lb__figure').click({ position: { x: 2, y: 2 } });
    await expect(dialog(page)).toBeVisible();
    await expectShowing(page, 4, 6);
    // The bar, stage and caption cover the whole dialog (as in the prototype), so the backdrop is the dialog element.
    await dialog(page).dispatchEvent('click');
    await expect(dialog(page)).toBeHidden();
    await expect(tile(page, 4)).toBeFocused();
    watch.check();
  });

  test('a pointer swipe of 50 px or more navigates (left = next, right = previous); a shorter one does not', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    await tile(page, 1).click();
    const box = await page.locator('.ish-lb__figure').boundingBox();
    const swipe = async (dx) => {
      const x = box.x + box.width / 2;
      const y = box.y + box.height / 2;
      await page.mouse.move(x, y);
      await page.mouse.down();
      await page.mouse.move(x + dx, y, { steps: 5 });
      await page.mouse.up();
    };
    await swipe(-60);
    await expectShowing(page, 2, 6);
    await swipe(60);
    await expectShowing(page, 1, 6);
    await swipe(-49);
    await expectShowing(page, 1, 6);
    await swipe(50);
    await expectShowing(page, 6, 6);
    await expect(dialog(page)).toBeVisible();
    watch.check();
  });
});

test('one photo (portfolio-studio): previous and next are disabled, focus stays on Close, arrows stay put', async ({ page }, testInfo) => {
  const watch = watchConsole(page);
  await visit(page, STUDIO);
  await expect(page.locator('main button.ish-tile')).toHaveCount(1);
  await tile(page, 1).click();
  await expectShowing(page, 1, 1);
  await expect(counter(page)).toHaveText('01 / 01 · Studio');
  await expect(page.getByRole('button', { name: 'Previous photograph' })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Next photograph' })).toBeDisabled();
  const close = page.getByRole('button', { name: 'Close' });
  await expect(close).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(close).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(close).toBeFocused();
  await page.keyboard.press('ArrowRight');
  await expectShowing(page, 1, 1);
  await saveShot(page, testInfo, 'task-2.3b-lightbox-single-photo.png');
  await page.keyboard.press('Escape');
  await expect(tile(page, 1)).toBeFocused();
  watch.check();
});

test.describe('after Load more (17 photos)', () => {
  test.beforeAll(() => {
    test.setTimeout(120_000);
    devGallery('seed', '11');
  });

  test.afterAll(() => {
    test.setTimeout(120_000);
    let removed = '';
    try {
      removed = devGallery('remove');
    } finally {
      if (removed === '') devGallery('remove');
    }
  });

  test('only the photos shown take part: 16 before Load more, 17 after; Load more still focuses the new tile (D11)', async ({ page }, testInfo) => {
    const watch = watchConsole(page);
    await visit(page, PORTFOLIO);
    await expect(page.locator('main ul.fo-masonry > li')).toHaveCount(17);
    await tile(page, 1).click();
    await expectShowing(page, 1, 16);
    await page.keyboard.press('ArrowLeft');
    await expectShowing(page, 16, 16);
    await page.keyboard.press('Escape');
    await expect(tile(page, 1)).toBeFocused();

    await page.getByRole('link', { name: 'Load more' }).click();
    await expect(tile(page, 17)).toBeFocused();
    await expect(page.locator('main .ish-count p')).toHaveText('Showing 17 / 17');
    await page.keyboard.press('Enter');
    await expect(dialog(page)).toBeVisible();
    await expectShowing(page, 17, 17);
    await page.keyboard.press('ArrowRight');
    await expectShowing(page, 1, 17);
    await saveShot(page, testInfo, 'task-2.3b-lightbox-after-load-more.png');
    await page.keyboard.press('Escape');
    await expect(tile(page, 17)).toBeFocused();
    watch.check();
  });
});
