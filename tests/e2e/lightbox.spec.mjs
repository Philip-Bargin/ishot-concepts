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
    // Fix round 1 (WCAG 4.1.3): the polite live region is empty right after open (focus on Close names the dialog) …
    const live = dialog(page).locator('[aria-live="polite"][aria-atomic="true"].fo-sr');
    await expect(live).toHaveText('', { useInnerText: false });
    await expect.poll(() => [names[1], names[5]].every((n) => requested.some((u) => u.includes(n))), { message: 'photos 2 and 6 preloaded' }).toBe(true);
    await page.keyboard.press('ArrowLeft');
    await expectShowing(page, 6, 6);
    await page.keyboard.press('ArrowRight');
    await expectShowing(page, 1, 6);
    await page.keyboard.press('ArrowRight');
    await expectShowing(page, 2, 6);
    await page.getByRole('button', { name: 'Previous photograph' }).click();
    await expectShowing(page, 1, 6);
    // … and says the new name and the alt text on every change.
    await page.getByRole('button', { name: 'Next photograph' }).click();
    const second = await tileInfo(page, 2);
    await expect(live).toHaveText(`${second.label} photograph, 2 of 6. ${second.alt}`, { useInnerText: false });
    await page.getByRole('button', { name: 'Previous photograph' }).click();
    await expectShowing(page, 1, 6);
    await page.getByRole('button', { name: 'Previous photograph' }).click();
    await expectShowing(page, 6, 6);
    await page.getByRole('button', { name: 'Next photograph' }).click();
    await expectShowing(page, 1, 6);
    await expect(dialog(page)).toBeVisible();
    // Re-review m4: after close and reopen the region is empty again (opening is not announced).
    await page.keyboard.press('Escape');
    await expect(dialog(page)).toBeHidden();
    await tile(page, 3).click();
    await expectShowing(page, 3, 6);
    await expect(live).toHaveText('', { useInnerText: false });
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

  test('fix round 1: arrows with Alt, Ctrl or Meta are left to the browser (Alt+← is Back)', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    const url = page.url();
    await tile(page, 1).click();
    await expectShowing(page, 1, 6);
    // Blocked in the page so a real Back cannot leave it: the handler must not navigate the photos either way.
    await page.evaluate(() => document.addEventListener('keydown', (e) => { if (e.altKey) e.preventDefault(); }, { capture: true }));
    for (const combo of ['Alt+ArrowRight', 'Control+ArrowRight', 'Meta+ArrowRight', 'Alt+ArrowLeft']) {
      await page.keyboard.press(combo);
      await expectShowing(page, 1, 6);
    }
    expect(page.url()).toBe(url);
    await page.keyboard.press('ArrowRight');
    await expectShowing(page, 2, 6);
    watch.check();
  });

  test('fix round 1: a drag of 50 px or more from the stage onto the caption navigates and leaves the dialog open', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    await tile(page, 1).click();
    const figure = await page.locator('.ish-lb__figure').boundingBox();
    const caption = await page.locator('.ish-lb__caption').boundingBox();
    const start = { x: figure.x + figure.width / 2, y: figure.y + figure.height - 4 };
    const end = { x: start.x - 80, y: caption.y + caption.height / 2 };
    await page.mouse.move(start.x, start.y);
    await page.mouse.down();
    await page.mouse.move(end.x, end.y, { steps: 8 });
    expect(await page.evaluate(({ x, y }) => document.elementFromPoint(x, y)?.className, end)).toContain('ish-lb__caption');
    await page.mouse.up();
    await expectShowing(page, 2, 6);
    await expect(dialog(page)).toBeVisible();
    // A short drag onto the bar does not navigate and does not close either.
    const bar = await page.locator('.fo-lightbox__bar').boundingBox();
    const shortDrag = async () => {
      await page.mouse.move(start.x, figure.y + 4);
      await page.mouse.down();
      await page.mouse.move(start.x + 10, bar.y + bar.height / 2, { steps: 8 });
      await page.mouse.up();
    };
    await page.evaluate(() => getSelection().removeAllRanges());
    await shortDrag();
    await expectShowing(page, 2, 6);
    await expect(dialog(page)).toBeVisible();
    // With a text selection in the dialog the same drag becomes a native drag and the browser cancels the pointer
    // (pointercancel, no pointerup): the swipe is dropped, nothing navigates, and the dialog can still be closed.
    await page.evaluate(() => getSelection().selectAllChildren(document.querySelector('.fo-lightbox')));
    const cancelled = page.evaluate(() => new Promise((r) => document.addEventListener('pointercancel', () => r(true), { once: true })));
    await shortDrag();
    expect(await cancelled).toBe(true);
    await expectShowing(page, 2, 6);
    await expect(dialog(page)).toBeVisible();
    // Re-review m3: a real pointer click after the cancelled drag runs a full pointerdown/pointerup cycle: no stale
    // swipe start, so nothing navigates and nothing closes.
    await page.evaluate(() => getSelection().removeAllRanges());
    await page.locator('.ish-lb__img').click();
    await expectShowing(page, 2, 6);
    await expect(dialog(page)).toBeVisible();
    // An ordinary backdrop click afterwards still closes (D22 parity).
    await dialog(page).dispatchEvent('click');
    await expect(dialog(page)).toBeHidden();
    watch.check();
  });

  // Fix round 1 (D23): a click on the photo moves focus to the focusable <main> around the dialog (the skip link's
  // target), outside the dialog's controls; Tab and Shift+Tab bring it back in, and Escape still closes.
  test('fix round 1 (D23): after a click on the photo, Tab reaches Close, Shift+Tab Next, and Escape still closes', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, RECENT);
    await tile(page, 2).click();
    await page.locator('.ish-lb__img').click();
    expect(await page.evaluate(() => document.activeElement.tagName), 'evidence: focus left the controls').toBe('MAIN');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: 'Close' }), 'focus stays inside the dialog').toBeFocused();
    await page.locator('.ish-lb__img').click();
    await page.keyboard.press('Shift+Tab');
    await expect(page.getByRole('button', { name: 'Next photograph' })).toBeFocused();
    await page.locator('.ish-lb__img').click();
    await page.keyboard.press('Escape');
    await expect(dialog(page)).toBeHidden();
    await expect(tile(page, 2)).toBeFocused();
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
  // Re-review m1: nothing changed, so nothing is announced.
  await expect(dialog(page).locator('[aria-live="polite"]')).toHaveText('', { useInnerText: false });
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

// Fix round 1 (quality M7): two portfolio galleries on one page (published through the REST API, deleted in afterAll).
const created = [];
let twoUrl;
test.describe('two galleries on one page', () => {
  const section = (attrs) =>
    `<!-- wp:group {"tagName":"section","className":"fo-section","layout":{"type":"default"}} --><section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} --><div class="wp-block-group fo-container"><!-- wp:ishot/project-gallery ${JSON.stringify(attrs)} /--></div><!-- /wp:group --></section><!-- /wp:group -->`;

  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
    await page.goto('/wp-admin/post-new.php?post_type=page');
    await page.waitForFunction(() => window.wp?.apiFetch);
    const content = section({ mode: 'portfolio', category: 'portraits' }) + section({ mode: 'portfolio', category: 'creative' });
    const id = await page.evaluate((c) => window.wp.apiFetch({ path: '/wp/v2/pages', method: 'POST', data: { title: 'e2e two lightboxes', status: 'publish', content: c } }).then((p) => p.id), content);
    created.push(id);
    twoUrl = await page.evaluate((pid) => window.wp.apiFetch({ path: `/wp/v2/pages/${pid}?_fields=link` }).then((p) => p.link), id);
    await page.close();
  });

  test.afterAll(() => {
    test.setTimeout(120_000);
    for (const id of created) wp('post', 'delete', String(id), '--force');
  });

  test('each gallery opens its own dialog; arrows and Escape act on that one only', async ({ page }) => {
    const watch = watchConsole(page);
    await visit(page, twoUrl);
    const lists = page.locator('main ul.fo-masonry');
    await expect(lists).toHaveCount(2);
    const dialogs = page.locator('.fo-lightbox');
    await expect(dialogs).toHaveCount(2);
    const [first, second] = [dialogs.nth(0), dialogs.nth(1)];
    const secondTile = lists.nth(1).locator('li:nth-child(1) > button.ish-tile');
    const label = (await secondTile.locator('.ish-tile__cap').textContent()).trim();
    const n = await lists.nth(1).locator('li').count();
    await secondTile.click();
    await expect(second).toBeVisible();
    await expect(first).toBeHidden();
    await expect(second.locator('.fo-lightbox__bar > span')).toHaveText(`01 / ${pad2(n)} · ${label}`);
    await expect(second.getByRole('button', { name: 'Close' })).toBeFocused();
    const firstCounter = await first.locator('.fo-lightbox__bar > span').textContent();
    await page.keyboard.press('ArrowRight');
    await expect(second.locator('.fo-lightbox__bar > span')).toHaveText(new RegExp(`^02 / ${pad2(n)} · `));
    expect(await first.locator('.fo-lightbox__bar > span').textContent(), 'the first dialog is untouched').toBe(firstCounter);
    await expect(first).toBeHidden();
    await page.keyboard.press('Escape');
    await expect(second).toBeHidden();
    await expect(first).toBeHidden();
    await expect(secondTile).toBeFocused();
    watch.check();
  });
});
