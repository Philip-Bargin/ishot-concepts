// Task 2.3a on the wp-env dev site (admin / password, the prototype photos imported by npm run wp:import): the
// ishot/project-gallery block in the post editor (valid, not in the inserter, rendered through ServerSideRender), the
// filter chips as links that navigate without JavaScript (R-2-11), the aria-live count with no Load more at 6 photos,
// Load more with and without JavaScript on 17 photos (11 seeded by wordpress/dev/e2e-gallery-dev.php and removed in
// afterAll), and the recent-work heading's bound Instagram button with and without a studio address (the site's own
// stored value snapshotted and restored exactly). Pages and posts made here are created through the REST API or the
// editor and deleted with wp-cli in afterAll. Screenshots go to ISHOT_EVIDENCE_DIR when it is set, else to the test's
// output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/project-gallery.spec.mjs --workers=1
// After an interrupted run (seeded photos left on the dev site), clean up with:
//   npx wp-env run cli wp eval-file wp-content/ishot-dev/e2e-gallery-dev.php remove
// (the spec also runs it first, so a later run heals on its own).
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

/** wp-cli on the dev site through the local wp-env, as an argument list: no shell, so no value is ever re-parsed. */
const WP_ENV = createRequire(import.meta.url).resolve('@wordpress/env/bin/wp-env');
const wp = (...args) =>
  execFileSync(process.execPath, [WP_ENV, 'run', 'cli', 'wp', ...args], { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();

/** The dev-only e2e data script (wordpress/dev/e2e-gallery-dev.php, guarded like every dev script). */
const devGallery = (...args) => wp('eval-file', 'wp-content/ishot-dev/e2e-gallery-dev.php', ...args);
const INSTAGRAM = 'https://www.instagram.com/ishot_concept/';

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;
const VIEWPORT = { width: 1440, height: 900 };
const created = [];

/** The prototype's categories (src/data.js), in order: the chips after "All". */
const CATEGORIES = ['Portraits', 'Weddings', 'Corporate', 'Creative concepts', 'Studio', 'Outdoor', 'Reels & films'];

// Fix round 2 (spec M2, quality m3): seeded photos left by an interrupted run would break the 6-photo tests; remove only
// what carries the e2e marker before anything else.
test.beforeAll(() => {
  test.setTimeout(120_000);
  devGallery('remove');
});

/** The studio's stored Instagram entry while the Instagram test has changed it (b64 snapshot), else null. */
let instagramSnapshot = null;
const restoreInstagram = () => {
  if (instagramSnapshot !== null) {
    devGallery('instagram', 'restore', instagramSnapshot);
    instagramSnapshot = null;
  }
};

test.afterAll(() => {
  test.setTimeout(120_000);
  try {
    // A timed-out Instagram test may never reach its finally (fix round 2, quality m2).
    restoreInstagram();
  } finally {
    for (const id of created) wp('post', 'delete', String(id), '--force');
  }
});

test.use({ viewport: VIEWPORT });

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

const invalidBlocks = (page) =>
  page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    return be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b && !b.isValid).map((b) => b.name);
  });

async function openNewPost(page) {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/project-gallery') && window.wp.apiFetch && window.wp.data.select('core/editor')?.getCurrentPostType());
}

async function saveAndReload(page) {
  await page.evaluate(() => window.wp.data.dispatch('core/editor').savePost());
  await page.waitForFunction(() => {
    const ed = window.wp.data.select('core/editor');
    return !ed.isSavingPost() && ed.getCurrentPostId() && !ed.isEditedPostDirty();
  });
  const id = await page.evaluate(() => window.wp.data.select('core/editor').getCurrentPostId());
  created.push(id);
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
  return id;
}

/** A published page with this block markup, made through the REST API. Returns its URL. */
async function publishPage(page, title, content) {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wp?.apiFetch);
  const id = await page.evaluate(
    ({ t, c }) => window.wp.apiFetch({ path: '/wp/v2/pages', method: 'POST', data: { title: t, status: 'publish', content: c } }).then((p) => p.id),
    { t: title, c: content }
  );
  created.push(id);
  return page.evaluate((pid) => window.wp.apiFetch({ path: `/wp/v2/pages/${pid}?_fields=link` }).then((p) => p.link), id);
}

/** The portfolio gallery section as the portfolio fixture builds it (Portfolio.jsx:29-64). */
const portfolioSection = (attrs) =>
  `<!-- wp:group {"tagName":"section","className":"fo-section","layout":{"type":"default"}} --><section class="wp-block-group fo-section"><!-- wp:group {"className":"fo-container","layout":{"type":"default"}} --><div class="wp-block-group fo-container"><!-- wp:ishot/project-gallery ${JSON.stringify(attrs)} /--></div><!-- /wp:group --></section><!-- /wp:group -->`;

/** The recent-work heading's action row (Home.jsx:127-135): the portfolio link and the Instagram button bound to ishot/studio. */
const ACTIONS =
  '<!-- wp:group {"className":"ish-actions","layout":{"type":"default"}} --><div class="wp-block-group ish-actions"><!-- wp:paragraph --><p><a class="fo-btn fo-btn--text" href="/portfolio/">Full portfolio</a></p><!-- /wp:paragraph --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"className":"is-style-text","linkTarget":"_blank","rel":"noreferrer noopener","metadata":{"bindings":{"url":{"source":"ishot/studio","args":{"key":"instagram_url"}}}}} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" target="_blank" rel="noreferrer noopener">Instagram</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:group -->';

test('the gallery is not in the inserter, renders both modes in the editor, and stays valid after a reload', async ({ page }, testInfo) => {
  test.setTimeout(120_000);
  await openNewPost(page);
  const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().some((i) => i.name === 'ishot/project-gallery'));
  expect(offered, 'part of the recent-work and portfolio sections: not offered on its own').toBe(false);
  await page.evaluate(() => {
    const { createBlock } = window.wp.blocks;
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e project gallery' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([
      createBlock('ishot/project-gallery', { mode: 'portfolio' }),
      createBlock('ishot/project-gallery', { mode: 'recent', limit: 3 }),
    ]);
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const [portfolio, recent] = [canvas.locator('[data-type="ishot/project-gallery"]').nth(0), canvas.locator('[data-type="ishot/project-gallery"]').nth(1)];
  await expect(portfolio.locator('.fo-filters a.fo-chip')).toHaveText(['All', ...CATEGORIES], { timeout: 30000 });
  await expect(portfolio.locator('ul.fo-masonry.ish-masonry--page > li')).toHaveCount(6);
  await expect(portfolio.locator('.ish-count p')).toHaveText('Showing 06 / 06');
  await expect(recent.locator('ul.fo-masonry > li')).toHaveCount(3);
  await expect(recent.locator('.fo-filters')).toHaveCount(0);
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await saveShot(page, testInfo, 'task-2.3a-post-editor-project-gallery.png');

  await saveAndReload(page);
  expect(await invalidBlocks(page)).toEqual([]);
  const reloaded = page.frameLocator('iframe[name="editor-canvas"]');
  await expect(reloaded.locator('[data-type="ishot/project-gallery"] .fo-filters a.fo-chip').first()).toHaveText('All', { timeout: 30000 });
  await expect(reloaded.locator('body')).not.toContainText(UNSUPPORTED);
});

test('the recent-work action row with the bound Instagram button is valid in the editor', async ({ page }, testInfo) => {
  await openNewPost(page);
  await page.evaluate((markup) => {
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e recent-work actions' });
    window.wp.data.dispatch('core/block-editor').insertBlocks(window.wp.blocks.parse(markup));
  }, ACTIONS);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await expect(canvas.locator('.ish-actions')).toContainText('Full portfolio', { timeout: 30000 });
  await expect(canvas.locator('.ish-actions .wp-block-button')).toContainText('Instagram');
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  const binding = await page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    const id = be.getClientIdsWithDescendants().find((cid) => be.getBlockName(cid) === 'core/button');
    return be.getBlockAttributes(id).metadata?.bindings?.url;
  });
  expect(binding).toEqual({ source: 'ishot/studio', args: { key: 'instagram_url' } });
  expect(await page.evaluate(() => Boolean(window.wp.blocks.getBlockBindingsSource?.('ishot/studio')?.getValues))).toBe(true);
  await saveShot(page, testInfo, 'task-2.3a-post-editor-recent-work-actions.png');
});

let galleryUrl;
let portraitsUrl;
let actionsUrl;
test.describe('front end', () => {
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    galleryUrl = await publishPage(page, 'e2e portfolio gallery', portfolioSection({ mode: 'portfolio' }));
    portraitsUrl = await publishPage(page, 'e2e portfolio gallery portraits', portfolioSection({ mode: 'portfolio', category: 'portraits' }));
    actionsUrl = await publishPage(page, 'e2e recent-work actions', ACTIONS);
    await page.close();
  });

  test('the filter chips are links that navigate with JavaScript off; aria-current is "page" only on the chip’s own address (D13)', async ({ browser }, testInfo) => {
    const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto(galleryUrl);
    const group = page.getByRole('group', { name: 'Filter by category' });
    const chips = group.locator('a.fo-chip');
    await expect(chips).toHaveText(['All', ...CATEGORIES], { useInnerText: false });
    // D13: the fixture page is not /portfolio/, so "All" is the current item of the set, not the current page.
    await expect(group.locator('[aria-current]')).toHaveText(['All']);
    await expect(group.locator('[aria-current="true"]')).toHaveText(['All']);
    await expect(group.locator('[aria-current="page"]')).toHaveCount(0);
    await expect(group.locator('[aria-pressed]')).toHaveCount(0);
    expect(new URL(await chips.first().getAttribute('href')).pathname).toBe('/portfolio/');
    await expect(page.locator('main h2#gallery-title')).toHaveText('All work');
    await saveShot(page, testInfo, 'task-2.3a-portfolio-no-js.png');

    const response = page.waitForResponse((r) => r.request().isNavigationRequest());
    await group.getByRole('link', { name: 'Portraits', exact: true }).click();
    expect((await response).status(), 'the category archive answers').toBe(200);
    await expect(page).toHaveURL(/\/portfolio\/portraits\/?$/);

    // D13: a page whose gallery has the category set by attribute is not that category's archive, so its chip is the
    // current item ("true"), not the current page. "page" on the archive and on /portfolio/ is covered by PHPUnit
    // (ProjectGalleryBlockTest); the archive gets its gallery with the Stage 3 templates, and this check then.
    await page.goto(portraitsUrl);
    const current = page.getByRole('group', { name: 'Filter by category' }).locator('[aria-current]');
    await expect(current).toHaveText(['Portraits']);
    await expect(current).toHaveAttribute('aria-current', 'true');
    expect(new URL(await current.getAttribute('href')).pathname).toBe('/portfolio/portraits/');
    await expect(page.locator('main h2#gallery-title')).toHaveText('Portraits');
    await context.close();
  });

  test('with the 6 prototype photos there is no Load more, and the count is aria-live', async ({ browser }) => {
    for (const js of [true, false]) {
      const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: js });
      const page = await context.newPage();
      await page.goto(galleryUrl);
      await expect(page.locator('main ul.fo-masonry > li')).toHaveCount(6);
      await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(0);
      await expect(page.locator('main ul.fo-masonry button.ish-tile')).toHaveCount(6);
      // Task 2.3b, D12: the tiles announce a dialog only when the module runs and can open it.
      await expect(page.locator('main ul.fo-masonry button.ish-tile[aria-haspopup="dialog"]')).toHaveCount(js ? 6 : 0);
      const count = page.locator('main .ish-count p');
      await expect(count).toHaveText('Showing 06 / 06');
      await expect(count).toHaveAttribute('aria-live', 'polite');
      await expect(page.locator('main .ish-count a, main .ish-count button')).toHaveCount(0);
      await expect(page.getByRole('link', { name: 'Load more' })).toHaveCount(0);
      await context.close();
    }
  });

  // Fix round 1 (spec M6): both states are set explicitly through the dev script. Fix round 2 (spec M1, quality m4): the
  // site's stored entry is snapshotted raw (base64) and restored exactly, here and again in the file's afterAll.
  test('the bound Instagram button is a real new-tab link when the studio has an address, and is not printed without one', async ({ browser }) => {
    test.setTimeout(120_000);
    const snapshot = devGallery('instagram', 'snapshot');
    expect(snapshot).toMatch(/^b64:[A-Za-z0-9+/=]*$/);
    instagramSnapshot = snapshot;
    try {
      devGallery('instagram', 'set', INSTAGRAM);
      const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: false });
      const page = await context.newPage();
      await page.goto(actionsUrl);
      const actions = page.locator('main .ish-actions');
      await expect(actions.getByRole('link', { name: /Full portfolio/ })).toHaveAttribute('href', /\/portfolio\/$/);
      const instagram = actions.locator('a', { hasText: 'Instagram' });
      await expect(instagram).toHaveCount(1);
      await expect(instagram).toHaveAttribute('href', INSTAGRAM);
      await expect(instagram).toHaveAttribute('target', '_blank');
      await expect(instagram).toHaveClass(/(^|\s)fo-btn--text(\s|$)/);
      await expect(instagram.locator('span[aria-hidden="true"]')).toHaveText('↗');
      await expect(instagram.locator('.fo-sr')).toHaveText(' (opens in a new tab)', { useInnerText: false });
      // The Buttons wrappers generate no box: the link is an .ish-actions flex item beside the portfolio link.
      expect(await instagram.evaluate((a) => getComputedStyle(a.closest('.wp-block-buttons')).display)).toBe('contents');

      devGallery('instagram', 'clear');
      await page.goto(actionsUrl);
      await expect(actions.getByRole('link', { name: /Full portfolio/ })).toBeVisible();
      await expect(actions.locator('a', { hasText: 'Instagram' })).toHaveCount(0);
      await expect(actions.locator('.wp-block-buttons, .wp-block-button')).toHaveCount(0);
      await expect(actions.locator('a:not([href]), a[href=""]')).toHaveCount(0);
      await context.close();
    } finally {
      restoreInstagram();
    }
  });
});

// Fix round 1 (quality M8): Load more with JavaScript, on the dev site's 6 photos plus 11 seeded ones (17: one page of
// 16 and one more). The seeded photos are removed in afterAll whatever happens, so the dev data returns to 6 photos.
let pagedUrl;
test.describe('Load more', () => {
  test.beforeAll(async ({ browser }) => {
    test.setTimeout(120_000);
    devGallery('seed', '11');
    const page = await browser.newPage();
    pagedUrl = await publishPage(page, 'e2e portfolio gallery paging', portfolioSection({ mode: 'portfolio' }));
    await page.close();
  });

  test.afterAll(() => {
    test.setTimeout(120_000);
    let removed = '';
    try {
      removed = devGallery('remove');
    } finally {
      // A second attempt if the first failed half-way; it deletes only what carries the e2e marker.
      if (removed === '') devGallery('remove');
    }
  });

  test('without JavaScript, Load more is a link to the next page that keeps the other query arguments', async ({ browser }) => {
    const context = await browser.newContext({ viewport: VIEWPORT, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto(`${pagedUrl}?foo=bar`);
    await expect(page.locator('main ul.fo-masonry > li')).toHaveCount(17);
    await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(1);
    await expect(page.locator('main .ish-count p')).toHaveText('Showing 16 / 17');
    const more = page.getByRole('link', { name: 'Load more' });
    const href = new URL(await more.getAttribute('href'), page.url());
    expect(href.searchParams.get('shown')).toBe('32');
    expect(href.searchParams.get('foo')).toBe('bar');
    await more.click();
    await expect(page).toHaveURL(/[?&]shown=32(&|$)/);
    await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(0);
    await expect(page.locator('main .ish-count p')).toHaveText('Showing 17 / 17');
    await expect(page.getByRole('link', { name: 'Load more' })).toHaveCount(0);
    await context.close();
  });

  test('with JavaScript, Load more reveals in place, updates the count, focuses the first new tile and replaces the address', async ({ browser }, testInfo) => {
    const context = await browser.newContext({ viewport: VIEWPORT, reducedMotion: 'reduce' });
    const page = await context.newPage();
    const warnings = [];
    page.on('console', (m) => { if (/withSyncEvent|deprecat|interactivity/i.test(m.text())) warnings.push(`${m.type()}: ${m.text()}`); });
    page.on('pageerror', (e) => warnings.push(`pageerror: ${e.message}`));
    const moduleLoaded = page.waitForResponse((r) => r.url().includes('/project-gallery/view.js'));
    await page.goto(`${pagedUrl}?foo=bar`);
    await moduleLoaded;
    await page.waitForLoadState('networkidle');
    const before = page.url();
    const historyLength = await page.evaluate(() => history.length);
    const count = page.locator('main .ish-count p');
    await expect(count).toHaveText('Showing 16 / 17');
    await expect(count).toHaveAttribute('aria-live', 'polite');

    // A modified click is left to the browser: it opens the link elsewhere and nothing is revealed here.
    const popup = context.waitForEvent('page');
    await page.getByRole('link', { name: 'Load more' }).click({ modifiers: ['ControlOrMeta'] });
    await (await popup).close();
    await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(1);
    expect(page.url()).toBe(before);

    await page.getByRole('link', { name: 'Load more' }).click();
    expect(page.url().split('?')[0], 'no navigation: same page').toBe(before.split('?')[0]);
    await expect(page.locator('main ul.fo-masonry > li[hidden]')).toHaveCount(0);
    await expect(count).toHaveText('Showing 17 / 17');
    await expect(page.getByRole('link', { name: 'Load more' })).toHaveCount(0, { timeout: 5000 });
    await expect(page.locator('main ul.fo-masonry > li:nth-child(17) > button.ish-tile')).toBeFocused();
    const url = new URL(page.url());
    expect(url.searchParams.get('shown')).toBe('32');
    expect(url.searchParams.get('foo'), 'other query arguments are kept').toBe('bar');
    expect(await page.evaluate(() => history.length), 'the address is replaced, not pushed').toBe(historyLength);
    expect(warnings, 'D15: no withSyncEvent deprecation or module error').toEqual([]);
    await saveShot(page, testInfo, 'task-2.3a-load-more-revealed.png');
    await context.close();
  });

  for (const [label, viewport] of [['desktop', VIEWPORT], ['phone', { width: 390, height: 844 }]]) {
  test(`D11 (${label}): from the keyboard, Enter on Load more moves focus to the first new tile, fully visible below the sticky bars`, async ({ browser }, testInfo) => {
    const context = await browser.newContext({ viewport, reducedMotion: 'reduce' });
    const page = await context.newPage();
    const warnings = [];
    page.on('console', (m) => { if (/withSyncEvent|deprecat|interactivity/i.test(m.text())) warnings.push(`${m.type()}: ${m.text()}`); });
    page.on('pageerror', (e) => warnings.push(`pageerror: ${e.message}`));
    const moduleLoaded = page.waitForResponse((r) => r.url().includes('/project-gallery/view.js'));
    await page.goto(pagedUrl);
    await moduleLoaded;
    await page.waitForLoadState('networkidle');

    const more = page.getByRole('link', { name: 'Load more' });
    await more.focus();
    await expect(more).toBeFocused();
    await page.keyboard.press('Enter');
    const tile = page.locator('main ul.fo-masonry > li:nth-child(17) > button.ish-tile');
    await expect(tile).toBeFocused();
    await expect(page.locator('main .ish-count p')).toHaveText('Showing 17 / 17');
    expect(new URL(page.url()).searchParams.get('shown'), 'no navigation, the address replaced').toBe('32');

    // WCAG 2.4.11: the focused tile is not hidden under the sticky header or the sticky filter bar.
    const box = await page.evaluate(() => {
      const t = document.activeElement.getBoundingClientRect();
      const bottoms = [...document.querySelectorAll('header, .ish-filters')]
        .filter((el) => ['sticky', 'fixed'].includes(getComputedStyle(el).position))
        .map((el) => el.getBoundingClientRect().bottom);
      return { top: t.top, bottom: t.bottom, covered: Math.max(0, ...bottoms), viewport: innerHeight };
    });
    expect(box.top, `tile top ${box.top} is below the sticky bars (${box.covered})`).toBeGreaterThanOrEqual(box.covered - 1);
    expect(box.top, 'the tile is on screen').toBeLessThan(box.viewport);
    expect(box.bottom, `tile bottom ${box.bottom} fits in the viewport (${box.viewport})`).toBeLessThanOrEqual(box.viewport);

    // Tab continues from the revealed tile, in document order (predictable focus): nothing is skipped or trapped.
    await page.keyboard.press('Shift+Tab');
    await expect(page.locator('main ul.fo-masonry > li:nth-child(16) > button.ish-tile')).toBeFocused();
    expect(warnings, 'D15: no withSyncEvent deprecation or module error').toEqual([]);
    await saveShot(page, testInfo, `task-2.3a-load-more-keyboard-${label}.png`);
    await context.close();
  });
  }
});
