// Task 2.2 on the wp-env dev site (admin / password): the ishot/hero-slideshow module on the real front page `/`
// (the home-hero pattern with the four imported Home slides; npm run wp:import), and the block's edit UI in the post
// editor. Timing uses Playwright's clock. Posts made here are deleted with wp-cli in afterAll. Screenshots go to
// ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const wp = (args) => execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();

const created = [];
test.afterAll(() => {
  for (const id of created) wp(`post delete ${id} --force`);
});

const HERO = 'main section.fo-hero';
const VIEWPORT = { width: 1440, height: 900 };

/** A visitor's page on `/`. The clock is installed before the page loads, so every module timer is controlled. */
async function visit(browser, { motion = true, js = true, clock = true } = {}) {
  const context = await browser.newContext({ viewport: VIEWPORT, reducedMotion: motion ? 'no-preference' : 'reduce', javaScriptEnabled: js });
  const page = await context.newPage();
  if (clock) await page.clock.install();
  await page.goto('/');
  const hero = page.locator(HERO);
  await expect(hero).toHaveCount(1);
  return { context, page, hero };
}

/** Waits until the module has started: it removes the controls' no-JS `hidden`. */
async function started(hero) {
  await expect(hero.locator('.ish-hero__controls')).toBeVisible();
}

/** Index of the active slide, after checking that exactly one is active and only it is exposed. */
async function activeSlide(hero) {
  return hero.evaluate((section) => {
    const slides = [...section.querySelectorAll('.fo-hero__media > .ish-slide')];
    const active = slides.map((s, i) => (s.classList.contains('is-active') ? i : -1)).filter((i) => i >= 0);
    const exposed = slides.map((s, i) => (s.getAttribute('aria-hidden') === 'true' ? -1 : i)).filter((i) => i >= 0);
    const current = [...section.querySelectorAll('.fo-dots > button')].map((d, i) => (d.getAttribute('aria-current') === 'true' ? i : -1)).filter((i) => i >= 0);
    if (active.length !== 1) return `active: ${active}`;
    if (exposed.join() !== active.join()) return `exposed ${exposed} but active ${active}`;
    if (current.join() !== active.join()) return `aria-current ${current} but active ${active}`;
    return active[0];
  });
}

const toggleOf = (hero) => hero.locator('.ish-hero__controls button.fo-icon-btn');
const dotsOf = (hero) => hero.locator('.fo-dots > button');
const iconOf = (button) => button.locator('svg').getAttribute('class');

test.describe('front-page hero module', () => {
  test('the server prints the paused safe state, and without JavaScript nothing moves and no dead control shows', async ({ browser }) => {
    const { context, page, hero } = await visit(browser, { js: false, clock: false });
    await expect(hero).toHaveAttribute('aria-roledescription', 'carousel');
    await expect(hero).toHaveAttribute('aria-label', 'Featured work');
    await expect(hero.locator('.ish-slide')).toHaveCount(4);
    expect(await activeSlide(hero)).toBe(0);
    await expect(hero.locator('.ish-hero__controls')).toHaveAttribute('hidden', '');
    await expect(hero.locator('.ish-hero__controls')).toBeHidden();
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Play slideshow');
    await page.waitForTimeout(6500);
    expect(await activeSlide(hero)).toBe(0);
    await expect(hero.locator('h1.fo-hero__title')).toHaveText('iShot Concept');
    await context.close();
  });

  test('plays on hydration and advances every 6 s without moving focus or announcing anything', async ({ browser }) => {
    const { context, page, hero } = await visit(browser);
    await started(hero);
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Pause slideshow');
    expect(await iconOf(toggleOf(hero))).toContain('lucide-pause');
    expect(await hero.locator('[aria-live], [role="status"], [role="alert"]').count()).toBe(0);
    const focusBefore = await page.evaluate(() => document.activeElement?.tagName);
    expect(await activeSlide(hero)).toBe(0);
    await page.clock.runFor(5900);
    expect(await activeSlide(hero)).toBe(0);
    await page.clock.runFor(200);
    expect(await activeSlide(hero)).toBe(1);
    await page.clock.runFor(6000);
    expect(await activeSlide(hero)).toBe(2);
    await page.clock.runFor(12000);
    expect(await activeSlide(hero)).toBe(0); // wraps after the fourth
    expect(await page.evaluate(() => document.activeElement?.tagName)).toBe(focusBefore);
    await context.close();
  });

  test('hover holds the slideshow and leaving releases it', async ({ browser }) => {
    const { context, page, hero } = await visit(browser);
    await started(hero);
    await hero.locator('h1').hover();
    await page.clock.runFor(13000);
    expect(await activeSlide(hero)).toBe(0);
    await page.mouse.move(5, 5); // the header
    await page.clock.runFor(6100);
    expect(await activeSlide(hero)).toBe(1);
    await context.close();
  });

  test('focus inside holds the slideshow and focus leaving releases it', async ({ browser }) => {
    const { context, page, hero } = await visit(browser);
    await started(hero);
    await hero.locator('a.fo-btn--primary').focus();
    await page.clock.runFor(13000);
    expect(await activeSlide(hero)).toBe(0);
    await hero.locator('a.fo-btn--outline').focus(); // still inside: still held
    await page.clock.runFor(7000);
    expect(await activeSlide(hero)).toBe(0);
    await page.locator('.fo-header .fo-logo').first().focus();
    await page.clock.runFor(6100);
    expect(await activeSlide(hero)).toBe(1);
    await context.close();
  });

  test('the pause/play button swaps its label and icon, and a pause stops the advance', async ({ browser }) => {
    const { context, page, hero } = await visit(browser);
    await started(hero);
    const toggle = toggleOf(hero);
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', 'Play slideshow');
    expect(await iconOf(toggle)).toContain('lucide-play');
    await page.mouse.move(5, 5);
    await page.locator('.fo-header .fo-logo').first().focus();
    await page.clock.runFor(13000);
    expect(await activeSlide(hero)).toBe(0);
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', 'Pause slideshow');
    expect(await iconOf(toggle)).toContain('lucide-pause');
    await expect(toggle).toBeFocused();
    await context.close();
  });

  test('a dot shows its slide and carries aria-current', async ({ browser }) => {
    const { context, hero } = await visit(browser);
    await started(hero);
    await expect(dotsOf(hero)).toHaveCount(4);
    await expect(hero.locator('.fo-dots')).toHaveAttribute('role', 'group');
    await expect(hero.locator('.fo-dots')).toHaveAttribute('aria-label', 'Choose a slide');
    await dotsOf(hero).nth(2).click();
    expect(await activeSlide(hero)).toBe(2);
    await expect(dotsOf(hero).nth(2)).toHaveAttribute('aria-current', 'true');
    await expect(dotsOf(hero).nth(0)).not.toHaveAttribute('aria-current', /.*/);
    await expect(hero.locator('.ish-slide').nth(2)).toHaveAttribute('aria-label', '3 of 4');
    await dotsOf(hero).nth(0).click();
    expect(await activeSlide(hero)).toBe(0);
    await context.close();
  });

  test('stops itself after 5 minutes (WCAG 2.2.2), not before', async ({ browser }) => {
    const { context, page, hero } = await visit(browser);
    await started(hero);
    await page.clock.fastForward('04:59');
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Pause slideshow');
    await page.clock.fastForward('00:02');
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Play slideshow');
    expect(await iconOf(toggleOf(hero))).toContain('lucide-play');
    const at = await activeSlide(hero);
    await page.clock.runFor(30000);
    expect(await activeSlide(hero)).toBe(at);
    await context.close();
  });

  test('starts paused under reduced motion and never auto-plays, with the controls shown', async ({ browser }) => {
    const { context, page, hero } = await visit(browser, { motion: false });
    await started(hero);
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Play slideshow');
    await page.clock.runFor(60000);
    expect(await activeSlide(hero)).toBe(0);
    await context.close();
  });

  test('keyboard: Tab reaches the pause button then each dot, with a visible focus, and Enter/Space operate them', async ({ browser }) => {
    const { context, page, hero } = await visit(browser, { motion: false });
    await started(hero);
    await hero.locator('a.fo-btn--outline').focus();
    await page.keyboard.press('Tab');
    await expect(toggleOf(hero)).toBeFocused();
    const outline = (loc) => loc.evaluate((el) => ({ style: getComputedStyle(el).outlineStyle, width: parseFloat(getComputedStyle(el).outlineWidth) }));
    const ring = await outline(toggleOf(hero));
    expect(ring.style).not.toBe('none');
    expect(ring.width).toBeGreaterThan(0);
    for (let i = 0; i < 4; i += 1) {
      await page.keyboard.press('Tab');
      await expect(dotsOf(hero).nth(i)).toBeFocused();
      expect((await outline(dotsOf(hero).nth(i))).style).not.toBe('none');
    }
    await dotsOf(hero).nth(2).focus();
    await page.keyboard.press('Enter');
    expect(await activeSlide(hero)).toBe(2);
    await dotsOf(hero).nth(3).focus();
    await page.keyboard.press('Space');
    expect(await activeSlide(hero)).toBe(3);
    await toggleOf(hero).focus();
    await page.keyboard.press('Space');
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Pause slideshow');
    await page.keyboard.press('Enter');
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Play slideshow');
    await context.close();
  });
});

// ---------- editor ----------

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

const heroAttrs = (page) =>
  page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    const id = be.getClientIdsWithDescendants().find((cid) => be.getBlockName(cid) === 'ishot/hero-slideshow');
    return be.getBlockAttributes(id);
  });

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

test('the edit UI picks slides in the gallery, edits words and links in place, never autoplays, and saves valid', async ({ page }, testInfo) => {
  test.setTimeout(180_000);
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/hero-slideshow'));
  const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().some((i) => i.name === 'ishot/hero-slideshow'));
  expect(offered, 'offered in the inserter').toBe(true);
  await page.evaluate(() => {
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e hero slideshow' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([window.wp.blocks.createBlock('ishot/hero-slideshow')]);
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const hero = canvas.locator('[data-type="ishot/hero-slideshow"]');
  await expect(hero).toBeVisible({ timeout: 30000 });
  await expect(hero).toHaveClass(/fo-hero/);
  await hero.click({ position: { x: 20, y: 20 } });
  await page.evaluate(() => window.wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'));

  // Gallery picker: choose three library images, create the gallery, insert it.
  await page.getByRole('region', { name: /editor settings/i }).getByRole('button', { name: 'Choose slides' }).click();
  const modal = page.locator('.media-modal:visible');
  await expect(modal).toBeVisible();
  const library = modal.getByRole('tab', { name: 'Media Library' });
  if (await library.count()) await library.click();
  const items = modal.locator('li.attachment');
  await expect(items.first()).toBeVisible({ timeout: 30000 });
  for (let i = 0; i < 3; i += 1) await items.nth(i).click({ modifiers: i ? ['Control'] : [] });
  await modal.getByRole('button', { name: /create a new gallery/i }).click();
  // Gallery edit state: reorder is drag and drop there; remove the third image, then insert.
  await expect(modal.locator('.attachments li.attachment')).toHaveCount(3);
  await modal.locator('.attachments li.attachment').nth(2).hover();
  await modal.locator('.attachments li.attachment').nth(2).locator('button.attachment-close').click();
  await expect(modal.locator('.attachments li.attachment')).toHaveCount(2);
  await modal.getByRole('button', { name: /insert gallery/i }).click();
  await expect(modal).toBeHidden();
  let attrs = await heroAttrs(page);
  expect(attrs.slides).toHaveLength(2);
  await expect(hero.locator('.ish-slide')).toHaveCount(2);
  await expect(hero.locator('.ish-slide.is-active img.ish-cover')).toHaveCount(1, { timeout: 30000 });

  // Words in place, plain text only.
  await hero.getByLabel('Eyebrow').click();
  await page.keyboard.type('Monrovia · Liberia');
  await hero.getByLabel('Title line 1').click();
  await page.keyboard.type('iShot');
  await page.getByRole('button', { name: 'Title lines' }).click();
  await page.getByRole('button', { name: 'Add a line' }).click();
  await hero.getByLabel('Title line 2').click();
  await page.keyboard.type('Concept');
  await hero.getByLabel('Primary button text').click();
  await page.keyboard.type('Book a session');
  await expect(page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name: 'Bold' })).toHaveCount(0);

  // Link control for the primary button.
  await page.getByRole('button', { name: 'Primary button link' }).click();
  const linkInput = page.locator('.block-editor-link-control__search-input input, .block-editor-link-control input.block-editor-url-input__input').first();
  await linkInput.fill('/book/');
  await linkInput.press('Enter');
  await expect.poll(async () => (await heroAttrs(page)).primary.url).toBe('/book/');

  attrs = await heroAttrs(page);
  expect(attrs.eyebrow).toBe('Monrovia · Liberia');
  expect(attrs.titleLines).toEqual(['iShot', 'Concept']);
  expect(attrs.primary.text).toBe('Book a session');

  // No autoplay in the editor: the canvas holds no module and slide 1 stays active.
  await expect(hero.locator('[data-wp-interactive]')).toHaveCount(0);
  await page.waitForTimeout(6500);
  await expect(hero.locator('.ish-slide').first()).toHaveClass(/is-active/);
  await expect(hero.locator('.ish-slide.is-active')).toHaveCount(1);
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await saveShot(page, testInfo, 'task-2.2-post-editor-hero-slideshow.png');

  // Saves valid and comes back the same.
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
  expect(await invalidBlocks(page)).toEqual([]);
  const reloaded = await heroAttrs(page);
  expect(reloaded.slides).toEqual(attrs.slides);
  expect(reloaded.titleLines).toEqual(['iShot', 'Concept']);
  expect(reloaded.primary).toEqual({ text: 'Book a session', url: '/book/' });

  // The saved post renders the hero on the front end with one h1.
  const link = await page.evaluate((pid) => window.wp.apiFetch({ path: `/wp/v2/posts/${pid}?_fields=link` }).then((p) => p.link), id);
  await page.goto(link);
  await expect(page.locator('section.fo-hero h1.fo-hero__title')).toHaveText('iShot Concept');
  await expect(page.locator('section.fo-hero .ish-slide')).toHaveCount(2);
});

test('the static variant shows one image and the plain display title in the editor', async ({ page }, testInfo) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/hero-slideshow'));
  const ids = await page.evaluate(() => window.wp.apiFetch({ path: '/wp/v2/media?per_page=2&media_type=image&_fields=id' }).then((m) => m.map((x) => x.id)));
  await page.evaluate((slides) => {
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e hero static' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([
      window.wp.blocks.createBlock('ishot/hero-slideshow', { variant: 'static', slides, eyebrow: 'Creative direction', titleLines: ['Ideas, directed into images'] }),
    ]);
  }, ids);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const hero = canvas.locator('[data-type="ishot/hero-slideshow"]');
  await expect(hero.locator('h1.ish-display-xl')).toHaveText('Ideas, directed into images', { timeout: 30000 });
  await expect(hero.locator('.fo-hero__media > img.ish-cover')).toHaveCount(1, { timeout: 30000 });
  await expect(hero.locator('.ish-hero__controls')).toHaveCount(0);
  expect(await invalidBlocks(page)).toEqual([]);
  await saveShot(page, testInfo, 'task-2.2-post-editor-hero-static.png');
});
