// Task 2.4b on the wp-env dev site: ishot/testimonials (Testimonials.jsx at eafae59) on its component fixture page
// /ishot-fixtures/testimonials/ (wordpress/dev/component-fixtures-dev.php creates the page and three dev-only testimonials
// carrying the prototype's placeholder copy, R-2-19). Previous/next move the track by one card at 375 px; the nav is
// hidden from 768 px (and without JavaScript); the track is reachable by keyboard; a 600-character quote (the field's
// maximum, a temporary testimonial made and deleted here) does not overflow at 375 px; the block is offered in the
// inserter and renders through ServerSideRender in the editor. Every front-end test fails on a page error or an
// Interactivity deprecation warning (D15). Screenshots go to ISHOT_EVIDENCE_DIR when set, else to the test's output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/testimonials.spec.mjs --workers=1
// The fixtures must exist: npx wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const WP_ENV = createRequire(import.meta.url).resolve('@wordpress/env/bin/wp-env');
const wp = (...args) =>
  execFileSync(process.execPath, [WP_ENV, 'run', 'cli', 'wp', ...args], { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();

const PAGE_URL = '/ishot-fixtures/testimonials/';
const E2E_META = '_ishot_e2e_testimonial';
const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

// Deletes the temporary long-quote testimonial(s) this spec makes (also one left by an interrupted run).
const removeLong = () =>
  wp('eval', `foreach ( get_posts( array( 'post_type' => 'ishot_testimonial', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '${E2E_META}' ) ) as $id ) { wp_delete_post( $id, true ); }`);

test.beforeAll(() => {
  test.setTimeout(120_000);
  removeLong();
});

function watchConsole(page) {
  const warnings = [];
  page.on('console', (m) => {
    if (/withSyncEvent|deprecat|interactivity/i.test(m.text())) warnings.push(`${m.type()}: ${m.text()}`);
  });
  page.on('pageerror', (e) => warnings.push(`pageerror: ${e.message}`));
  return { check: () => expect(warnings, 'no console deprecation warning or error (D15)').toEqual([]) };
}

/** Opens the fixture page with the module running (the nav is revealed by its init callback). */
async function visit(page) {
  const loaded = page.waitForResponse((r) => r.url().includes('/testimonials/view.js'));
  const response = await page.goto(PAGE_URL);
  expect(response.status(), `${PAGE_URL} exists (run component-fixtures-dev.php)`).toBe(200);
  await loaded;
  await page.waitForLoadState('networkidle');
  await expect(page.locator('main .ish-quotes__nav')).not.toHaveAttribute('hidden', /.*/);
}

const track = (page) => page.locator('#testimonial-track');
const scrollLeft = (page) => track(page).evaluate((t) => t.scrollLeft);
const cardStep = (page) =>
  track(page).evaluate((t) => {
    const cards = [...t.children].map((c) => c.getBoundingClientRect().left);
    return { width: t.firstElementChild.getBoundingClientRect().width, pitch: cards[1] - cards[0] };
  });

test.describe('at 375 px', () => {
  test.use({ viewport: { width: 375, height: 812 }, reducedMotion: 'reduce' });

  test('previous and next move the track by one card, instantly under reduced motion', async ({ page }, testInfo) => {
    const consoleWatch = watchConsole(page);
    await visit(page);
    await expect(page.locator('main .fo-quote')).toHaveCount(3);
    const next = page.getByRole('button', { name: 'Next testimonial' });
    const prev = page.getByRole('button', { name: 'Previous testimonial' });
    await expect(next).toBeVisible();
    await expect(prev).toBeVisible();
    await expect(next).toHaveAttribute('aria-controls', 'testimonial-track');
    const { pitch } = await cardStep(page);
    expect(await scrollLeft(page)).toBe(0);

    await next.click();
    // Scroll snapping lands on the next card: one card's width plus the gap (the prototype scrolls by the width).
    await expect.poll(() => scrollLeft(page)).toBeCloseTo(pitch, 0);
    await saveShot(page, testInfo, 'task-2.4b-375-after-next.png');
    await next.click();
    const max = await track(page).evaluate((t) => t.scrollWidth - t.clientWidth);
    await expect.poll(() => scrollLeft(page)).toBeCloseTo(Math.min(2 * pitch, max), 0);
    await prev.click();
    await expect.poll(() => scrollLeft(page)).toBeCloseTo(pitch, 0);
    await prev.click();
    await prev.click();
    await expect.poll(() => scrollLeft(page)).toBe(0);
    consoleWatch.check();
  });

  test('the track is reachable by keyboard after the two buttons', async ({ page }) => {
    await visit(page);
    await page.getByRole('button', { name: 'Previous testimonial' }).focus();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: 'Next testimonial' })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(track(page)).toBeFocused();
    await expect(track(page)).toHaveAttribute('role', 'region');
    await expect(track(page)).toHaveAccessibleName('Testimonials, scroll sideways on small screens');
    // The focused track scrolls with the arrow keys (the browser's own scrolling).
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => scrollLeft(page)).toBeGreaterThan(0);
  });

  test('a 600-character quote does not overflow its card or the page', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    const words = 'Wonderful session, patient direction and beautiful light; ';
    const quote = words.repeat(Math.ceil(600 / words.length)).slice(0, 599) + '.';
    expect(quote.length).toBe(600);
    try {
      wp(
        'eval',
        `wp_insert_post( array( 'post_type' => 'ishot_testimonial', 'post_status' => 'publish', 'post_title' => 'E2E long quote', 'menu_order' => -1, 'meta_input' => array( 'quote' => '${quote}', 'client_name' => 'E2E client', 'session_type' => 'Portrait', 'consent' => true, 'content_status' => 'approved', '${E2E_META}' => 1 ) ) );`
      );
      await visit(page);
      const first = page.locator('main .fo-quote').first();
      await expect(first.locator('blockquote')).toHaveText(quote);
      const box = await first.evaluate((f) => {
        const q = f.querySelector('blockquote');
        return { figure: f.scrollWidth - f.clientWidth, quote: q.scrollWidth - q.clientWidth, page: document.documentElement.scrollWidth - document.documentElement.clientWidth };
      });
      expect(box, 'no horizontal overflow of the quote, its card or the page').toEqual({ figure: 0, quote: 0, page: 0 });
      await saveShot(page, testInfo, 'task-2.4b-375-600-char-quote.png');
    } finally {
      removeLong();
    }
  });

  test('without JavaScript the nav stays hidden and every quote shows', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 375, height: 812 } });
    const page = await context.newPage();
    await page.goto(PAGE_URL);
    await expect(page.locator('main .ish-quotes__nav')).toBeHidden();
    await expect(page.locator('main .fo-quote')).toHaveCount(3);
    await expect(page.locator('main .fo-quote blockquote').first()).toBeVisible();
    await context.close();
  });
});

for (const width of [768, 1440]) {
  test(`at ${width} px the nav is hidden and the three quotes sit in one row`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width, height: 900 });
    const consoleWatch = watchConsole(page);
    await visit(page);
    await expect(page.locator('main .ish-quotes__nav')).toBeHidden();
    const tops = await page.locator('main .fo-quote').evaluateAll((qs) => qs.map((q) => Math.round(q.getBoundingClientRect().top)));
    expect(new Set(tops).size, 'one row').toBe(1);
    expect(await track(page).evaluate((t) => t.scrollWidth - t.clientWidth)).toBe(0);
    // Still reachable by keyboard (it is focusable at every width, as the prototype).
    await expect(track(page)).toHaveAttribute('tabindex', '0');
    await track(page).focus();
    await expect(track(page)).toBeFocused();
    await track(page).scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, `task-2.4b-${width}.png`);
    consoleWatch.check();
  });
}

test.describe('editor', () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  async function logIn(page) {
    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
  }

  async function dismissGuides(page) {
    await page.waitForFunction(() => window.wp?.data?.select('core/preferences'));
    await page.evaluate(() => {
      const prefs = window.wp.data.dispatch('core/preferences');
      prefs.set('core/edit-post', 'welcomeGuide', false);
      prefs.set('core', 'welcomeGuide', false);
    });
  }

  test('the block is offered in the inserter and renders the fixture testimonials through ServerSideRender', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await logIn(page);
    await page.goto('/wp-admin/post-new.php?post_type=page');
    await dismissGuides(page);
    await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/testimonials') && window.wp.data.select('core/editor')?.getCurrentPostType());
    const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().some((i) => i.name === 'ishot/testimonials'));
    expect(offered, 'a whole section: offered in the inserter').toBe(true);

    const id = await page.evaluate(() =>
      window.wp.apiFetch({ path: '/wp/v2/pages?slug=testimonials&status=publish&_fields=id,link' }).then((pages) => pages.find((p) => p.link.includes('/ishot-fixtures/'))?.id)
    );
    expect(id, 'the testimonials fixture page exists (run component-fixtures-dev.php)').toBeTruthy();
    await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
    await dismissGuides(page);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    const block = canvas.locator('[data-type="ishot/testimonials"]');
    await expect(block.locator('figure.fo-quote')).toHaveCount(3, { timeout: 30000 });
    await expect(block.locator('h2#testimonials-title')).toHaveText('What clients say');
    const invalid = await page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      return be.getClientIdsWithDescendants().map((cid) => be.getBlock(cid)).filter((b) => b && !b.isValid).map((b) => b.name);
    });
    expect(invalid).toEqual([]);
    await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
    await block.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, 'task-2.4b-editor-testimonials.png');
  });

  // Review 2.4b r0 M-3: with fewer than three qualifying testimonials the server prints nothing, and the canvas explains
  // why (EmptyResponsePlaceholder). The server render is stubbed empty so the dev site's fixtures stay untouched.
  test('with no qualifying testimonials the editor explains why the section is empty', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await logIn(page);
    await page.goto('/wp-admin/post-new.php?post_type=page');
    await dismissGuides(page);
    await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/testimonials') && window.wp.data.select('core/editor')?.getCurrentPostType());
    // Answered in the page: in WebKit the editor's canvas (a blob: address) stays empty while Playwright intercepts requests.
    await page.evaluate(() => window.wp.apiFetch.use((options, next) => (/block-renderer\/ishot\/testimonials/.test(options.path ?? '') ? Promise.resolve({ rendered: '' }) : next(options))));
    await page.evaluate(() => window.wp.data.dispatch('core/block-editor').insertBlocks(window.wp.blocks.createBlock('ishot/testimonials')));
    const block = page.frameLocator('iframe[name="editor-canvas"]').locator('[data-type="ishot/testimonials"]');
    await expect(block).toContainText('Testimonials appear here once at least 3 approved testimonials with client consent are published.', { timeout: 30000 });
    await expect(block.locator('figure.fo-quote')).toHaveCount(0);
    await saveShot(page, testInfo, 'task-2.4b-editor-testimonials-empty.png');
  });
});
