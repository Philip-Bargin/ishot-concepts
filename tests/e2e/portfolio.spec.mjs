// Task 3.4a on the wp-env dev site (the prototype photos imported by npm run wp:import, the Portfolio page made by
// wp ishot-theme setup): the real Portfolio page (page-portfolio.html) and the category archive
// (taxonomy-ishot_category.html), both printing the part portfolio-body (R-3-3). Checks: the chip of the address being
// viewed carries aria-current="page" and no other chip has it (D13), the chips navigate with JavaScript off, Load more
// works without JavaScript on the real page (11 photos seeded by wordpress/dev/e2e-gallery-dev.php and removed in
// afterAll), a tile opens the lightbox, the archive's document title, and an unknown category is a 404 (R-3-25).
// Screenshots go to ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/portfolio.spec.mjs --workers=1
// After an interrupted run, clean up with: npx wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php remove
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

const VIEWPORT = { width: 1440, height: 900 };
const CATEGORIES = ['Portraits', 'Weddings', 'Corporate', 'Creative concepts', 'Studio', 'Outdoor', 'Reels & films'];

test.use({ viewport: VIEWPORT });

test.beforeAll(() => {
  test.setTimeout(120_000);
  devGallery('remove'); // photos left by an interrupted run
});

const chipsOf = (page) => page.getByRole('group', { name: 'Filter by category' }).locator('a.fo-chip');

test('the Portfolio page and the archive print the prototype sections, one h1, the gallery in main', async ({ page }, testInfo) => {
  for (const [url, heading, title] of [
    ['/portfolio/', 'All work', 'Portfolio · iShot Concept'],
    ['/portfolio/portraits/', 'Portraits', 'Portraits · Portfolio · iShot Concept'],
  ]) {
    const response = await page.goto(url);
    expect(response.status(), url).toBe(200);
    await expect(page).toHaveTitle(title);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('main section.ish-title.ish-title--compact h1')).toHaveText('Portfolio');
    await expect(page.locator('main section.ish-title .fo-eyebrow')).toHaveText('Our work');
    const gallery = page.locator('main section[aria-labelledby="gallery-title"]');
    await expect(gallery.locator('h2#gallery-title')).toHaveText(heading);
    await expect(gallery.locator('ul.fo-masonry')).toHaveCount(1);
    await expect(page.locator('main section.fo-band h2#cta-title')).toHaveText('Picture yourself here');
    await expect(page.locator('main section.fo-band p.lead')).toHaveText('Every portfolio frame started with a booking.');
    await expect(page.locator('main > section, main > .wp-block-template-part > section')).toHaveCount(3);
  }
  await saveShot(page, testInfo, 'portfolio-category-portraits-1440.png');
});

test('aria-current="page" is on the chip of the address being viewed and on no other chip (D13)', async ({ page }) => {
  await page.goto('/portfolio/');
  await expect(chipsOf(page)).toHaveText(['All', ...CATEGORIES], { useInnerText: false });
  await expect(chipsOf(page).filter({ hasText: /^All$/ })).toHaveAttribute('aria-current', 'page');
  await expect(page.locator('a.fo-chip[aria-current]')).toHaveCount(1);

  await page.goto('/portfolio/portraits/');
  await expect(chipsOf(page).filter({ hasText: /^Portraits$/ })).toHaveAttribute('aria-current', 'page');
  await expect(chipsOf(page).filter({ hasText: /^All$/ })).not.toHaveAttribute('aria-current', /.*/);
  await expect(page.locator('a.fo-chip[aria-current]')).toHaveCount(1);
});

test('with JavaScript off, the chips navigate between the page and the archives', async ({ browser }, testInfo) => {
  const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto('/portfolio/');
  let nav = page.waitForResponse((r) => r.request().isNavigationRequest());
  await chipsOf(page).filter({ hasText: /^Portraits$/ }).click();
  expect((await nav).status()).toBe(200);
  await expect(page).toHaveURL(/\/portfolio\/portraits\/$/);
  await expect(page.locator('h2#gallery-title')).toHaveText('Portraits');
  await saveShot(page, testInfo, 'portfolio-portraits-no-js-1440.png');

  nav = page.waitForResponse((r) => r.request().isNavigationRequest());
  await chipsOf(page).filter({ hasText: /^All$/ }).click();
  expect((await nav).status()).toBe(200);
  await expect(page).toHaveURL(/\/portfolio\/$/);
  await expect(page.locator('h2#gallery-title')).toHaveText('All work');
  await context.close();
});

test('an unknown category is the 404 page (R-3-25)', async ({ page }) => {
  const response = await page.goto('/portfolio/no-such-category/');
  expect(response.status()).toBe(404);
  await expect(page.locator('h1')).toHaveText('Page not found');
});

test('a tile opens the lightbox on the real page', async ({ page }, testInfo) => {
  await page.goto('/portfolio/');
  const tile = page.locator('main ul.fo-masonry button.ish-tile[aria-haspopup="dialog"]').first();
  await tile.click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toHaveAttribute('aria-modal', 'true');
  await saveShot(page, testInfo, 'portfolio-lightbox-open-1440.png');
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(tile).toBeFocused();
});

/** How much of the focused element the header and the sticky filter row cover, in CSS pixels (0 = none). */
const coveredByBars = (page) =>
  page.evaluate(() => {
    const el = document.activeElement;
    const box = el.getBoundingClientRect();
    let bottom = 0;
    document.querySelectorAll('header, .ish-filters').forEach((bar) => {
      const r = bar.getBoundingClientRect();
      // A bar on screen whose box overlaps the element's top edge.
      if (r.bottom > 0 && r.top < box.top + 1 && r.bottom > box.top) bottom = Math.max(bottom, r.bottom);
    });
    return { tile: el.classList.contains('ish-tile'), covered: Math.max(0, bottom - box.top) };
  });

// D18 (owner 2026-12-21: scroll tiles clear): tabbing backwards, every focused tile ends fully below the header and the
// sticky filter row. Before: up to 84% of a tile hidden at 390 px, where the chips wrap to three rows.
/** Waits until the page has not scrolled for three animation frames (a smooth scroll has finished). */
const settled = (page) =>
  page.evaluate(
    () =>
      new Promise((resolve) => {
        let last = window.scrollY;
        let still = 0;
        const tick = () => {
          still = window.scrollY === last ? still + 1 : 0;
          last = window.scrollY;
          if (still >= 3) resolve();
          else requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
      })
  );

// Review 3.4a r0 I-1: checked with and without reduced motion (the smooth scroll must not be undone by the browser's
// own focus scroll), measured once the page has stopped scrolling.
for (const motion of ['reduce', 'no-preference'])
for (const viewport of [{ width: 390, height: 844 }, { width: 1440, height: 900 }]) {
  test(`D18 (${viewport.width}px, motion ${motion}): Shift+Tab back through the gallery leaves each focused tile clear of the sticky bars`, async ({ browser }, testInfo) => {
    const context = await browser.newContext({ viewport, reducedMotion: motion });
    const page = await context.newPage();
    await page.goto('/portfolio/');
    const tiles = page.locator('main ul.fo-masonry > li:not([hidden]) button.ish-tile');
    const n = await tiles.count();
    expect(n).toBeGreaterThan(1);
    // Start after the gallery: the CTA band's button, then move backwards through every tile.
    await page.locator('main section.fo-band a.fo-btn').focus();
    let seen = 0;
    for (let i = 0; i < n + 3 && seen < n; i++) {
      await page.keyboard.press('Shift+Tab');
      await settled(page);
      const { tile, covered } = await coveredByBars(page);
      if (!tile) continue;
      seen += 1;
      expect(covered, `tile ${n - seen + 1} of ${n} covered by ${covered}px`).toBeLessThanOrEqual(0.5);
    }
    expect(seen).toBe(n);
    if (motion === 'reduce') await saveShot(page, testInfo, `portfolio-d18-shift-tab-${viewport.width}.png`);
    await context.close();
  });
}

// Reduced motion: a wrong scroll would be instant, before the lightbox's scroll lock (a smooth one would be cancelled by
// it and go unseen; review 3.4a r0 m-1, checked against a mutant that treats every focus as keyboard focus).
test('D18: a pointer click on a tile does not scroll the page (only keyboard focus is moved clear)', async ({ browser }) => {
  const context = await browser.newContext({ viewport: VIEWPORT, reducedMotion: 'reduce' });
  const page = await context.newPage();
  await page.goto('/portfolio/');
  const tile = page.locator('main ul.fo-masonry button.ish-tile').nth(2);
  await tile.scrollIntoViewIfNeeded();
  // Put the tile partly under the sticky filter row, then click its visible part.
  await page.evaluate(() => {
    const t = document.querySelectorAll('main ul.fo-masonry button.ish-tile')[2];
    const bars = document.querySelector('.ish-filters').getBoundingClientRect();
    window.scrollBy(0, t.getBoundingClientRect().top - bars.bottom + 40);
  });
  const before = await page.evaluate(() => window.scrollY);
  const box = await tile.boundingBox();
  await page.mouse.click(box.x + box.width / 2, box.y + box.height - 20);
  await expect(page.getByRole('dialog')).toBeVisible();
  expect(await page.evaluate(() => window.scrollY)).toBe(before);
  await page.keyboard.press('Escape');
  await context.close();
});

test.describe('Load more on the real page', () => {
  test.beforeAll(() => {
    test.setTimeout(120_000);
    devGallery('seed', '11'); // 6 prototype photos + 11 = 17: one page of 16 and one more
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

  test('without JavaScript, Load more is a link to the next page of /portfolio/', async ({ browser }) => {
    const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto('/portfolio/');
    await expect(page.locator('main ul.fo-masonry > li')).toHaveCount(17);
    await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(1);
    await expect(page.locator('main .ish-count p')).toHaveText('Showing 16 / 17');
    await page.getByRole('link', { name: 'Load more' }).click();
    await expect(page).toHaveURL(/\/portfolio\/\?(.*&)?shown=32(&|$)/);
    await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(0);
    await expect(page.locator('main .ish-count p')).toHaveText('Showing 17 / 17');
    await expect(page.getByRole('link', { name: 'Load more' })).toHaveCount(0);
    await context.close();
  });
});
