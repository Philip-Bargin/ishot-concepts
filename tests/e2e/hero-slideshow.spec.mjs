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

// Every visitor context is closed after its test, pass or fail (fix round 1, quality M8: a failing assertion must not
// leave a browser context open on this low-memory host).
const contexts = [];
test.afterEach(async () => {
  while (contexts.length) await contexts.pop().close().catch(() => {});
});

const HERO = 'main section.fo-hero';
const VIEWPORT = { width: 1440, height: 900 };

/** A visitor's page on `/`. The clock is installed before the page loads, so every module timer is controlled. */
async function visit(browser, { motion = true, js = true, clock = true, url = '/', heroes = 1, timers = false } = {}) {
  const context = await browser.newContext({ viewport: VIEWPORT, reducedMotion: motion ? 'no-preference' : 'reduce', javaScriptEnabled: js });
  contexts.push(context);
  const page = await context.newPage();
  if (clock) await page.clock.install();
  if (timers) await page.addInitScript(trackTimers);
  await page.goto(url);
  const hero = page.locator(HERO);
  await expect(hero).toHaveCount(heroes);
  return { context, page, hero: heroes === 1 ? hero : hero.first() };
}

/**
 * Init script (runs after the clock's, so it wraps the controlled timers): counts the live timers with the module's
 * delays, the 6000 ms advance interval and the 300 000 ms stop, as `window.__ishTimers()`. Fix round 2 (owner D7
 * condition): proves that timers never accumulate and are cleared when the hero goes.
 */
function trackTimers() {
  const live = { interval: new Map(), timeout: new Map() };
  const { setInterval: si, clearInterval: ci, setTimeout: st, clearTimeout: ct } = window;
  window.setInterval = function (fn, delay, ...rest) {
    const id = si.call(this, fn, delay, ...rest);
    live.interval.set(id, Number(delay));
    return id;
  };
  window.clearInterval = function (id) {
    live.interval.delete(id);
    return ci.call(this, id);
  };
  window.setTimeout = function (fn, delay, ...rest) {
    const id = st.call(this, function (...args) {
      live.timeout.delete(id);
      return typeof fn === 'function' ? fn.apply(this, args) : undefined;
    }, delay, ...rest);
    live.timeout.set(id, Number(delay));
    return id;
  };
  window.clearTimeout = function (id) {
    live.timeout.delete(id);
    return ct.call(this, id);
  };
  const count = (map, delay) => [...map.values()].filter((d) => d === delay).length;
  window.__ishTimers = () => ({ advance: count(live.interval, 6000), stop: count(live.timeout, 300000) });
}

const timersOf = (page) => page.evaluate(() => window.__ishTimers());

/** Releases the hold: the pointer leaves the hero and focus moves to the header logo. */
async function leaveHero(page) {
  await page.mouse.move(5, 5);
  await page.locator('.fo-header .fo-logo').first().focus();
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

let twoHeroesUrl;
let oneHeroUrl;
test.describe('front-page hero module', () => {
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    try {
      await logIn(page);
      await page.goto('/wp-admin/post-new.php?post_type=page');
      await page.waitForFunction(() => window.wp?.apiFetch);
      const made = await page.evaluate(async () => {
        const media = await window.wp.apiFetch({ path: '/wp/v2/media?per_page=4&media_type=image&_fields=id' });
        const ids = media.map((m) => m.id);
        const hero = (slides, line) =>
          `<!-- wp:ishot/hero-slideshow {"slides":[${slides.join(',')}],"titleLines":["${line}"],"primary":{"text":"Book a session","url":"/book/"}} /-->`;
        const page = await window.wp.apiFetch({
          path: '/wp/v2/pages',
          method: 'POST',
          data: { title: 'e2e two heroes', status: 'publish', content: hero(ids.slice(0, 2), 'First') + hero(ids.slice(2, 4), 'Second') },
        });
        // Task 3.2: the front page now also runs the marquee, whose own 5-minute stop uses the same delay, so the
        // timer-count test uses a page holding the hero alone.
        const one = await window.wp.apiFetch({
          path: '/wp/v2/pages',
          method: 'POST',
          data: { title: 'e2e one hero', status: 'publish', content: hero(ids.slice(0, 2), 'Only') },
        });
        return { id: page.id, link: page.link, oneId: one.id, oneLink: one.link };
      });
      created.push(made.id, made.oneId);
      twoHeroesUrl = made.link;
      oneHeroUrl = made.oneLink;
    } finally {
      await page.close();
    }
  });

  test('the server prints the paused safe state, and without JavaScript nothing moves and no dead control shows', async ({ browser }) => {
    const { page, hero } = await visit(browser, { js: false, clock: false });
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
  });

  test('plays on hydration and advances every 6 s without moving focus or announcing anything', async ({ browser }) => {
    const { page, hero } = await visit(browser);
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
  });

  test('hover holds the slideshow and leaving releases it', async ({ browser }) => {
    const { page, hero } = await visit(browser);
    await started(hero);
    await hero.locator('h1').hover();
    await page.clock.runFor(13000);
    expect(await activeSlide(hero)).toBe(0);
    await page.mouse.move(5, 5); // the header
    await page.clock.runFor(6100);
    expect(await activeSlide(hero)).toBe(1);
  });

  test('focus inside holds the slideshow and focus leaving releases it', async ({ browser }) => {
    const { page, hero } = await visit(browser);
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
  });

  test('the pause/play button swaps its label and icon, and a pause stops the advance', async ({ browser }) => {
    const { page, hero } = await visit(browser);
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
  });

  test('a dot shows its slide and carries aria-current', async ({ browser }) => {
    const { hero } = await visit(browser);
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
  });

  test('stops itself after 5 minutes (WCAG 2.2.2), not before', async ({ browser }) => {
    const { page, hero } = await visit(browser);
    await started(hero);
    await page.clock.fastForward('04:59');
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Pause slideshow');
    await page.clock.fastForward('00:02');
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Play slideshow');
    expect(await iconOf(toggleOf(hero))).toContain('lucide-play');
    const at = await activeSlide(hero);
    await page.clock.runFor(30000);
    expect(await activeSlide(hero)).toBe(at);
  });

  test('starts paused under reduced motion and never auto-plays, with the controls shown', async ({ browser }) => {
    const { page, hero } = await visit(browser, { motion: false });
    await started(hero);
    await expect(toggleOf(hero)).toHaveAttribute('aria-label', 'Play slideshow');
    await page.clock.runFor(60000);
    expect(await activeSlide(hero)).toBe(0);
  });

  test('keyboard: Tab reaches the pause button then each dot, with a visible focus, and Enter/Space operate them', async ({ browser }) => {
    const { page, hero } = await visit(browser, { motion: false });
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
  });

  // Fix round 1 (spec M1/M5b, quality M8): every Play, automatic or manual, gets its own 5 minutes and a pause cancels
  // the running stop. Pause at 2:00 and play at 2:30: still playing at 7:00 (the first play's 5:00 stop was
  // cancelled), stopped at 7:31 (2:30 + 5:00). The prototype stops 5:00 after page load whatever is pressed.
  test('a manual Play gets its own 5 minutes, and a pause cancels the running stop', async ({ browser }) => {
    const { page, hero } = await visit(browser);
    await started(hero);
    const toggle = toggleOf(hero);
    await page.clock.fastForward('02:00');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', 'Play slideshow');
    await page.clock.fastForward('00:30');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', 'Pause slideshow');
    await leaveHero(page);
    await page.clock.fastForward('04:30'); // 7:00
    await expect(toggle).toHaveAttribute('aria-label', 'Pause slideshow');
    // Fix round 2 (r1 spec M2): exactly one step per 6 s (a second running interval would make it two).
    const before = await activeSlide(hero);
    await page.clock.runFor(6000);
    expect(await activeSlide(hero), 'one step 7:00 → 7:06').toBe((before + 1) % 4);
    await page.clock.runFor(6000);
    expect(await activeSlide(hero), 'one step 7:06 → 7:12').toBe((before + 2) % 4);
    await page.clock.fastForward('00:17'); // 7:29
    await expect(toggle, 'still playing at 7:29').toHaveAttribute('aria-label', 'Pause slideshow');
    await page.clock.fastForward('00:02'); // 7:31
    await expect(toggle, 'stopped at 7:31').toHaveAttribute('aria-label', 'Play slideshow');
    expect(await iconOf(toggle)).toContain('lucide-play');
    const stoppedAt = await activeSlide(hero);
    await page.clock.runFor(18000);
    expect(await activeSlide(hero), 'no movement after the stop').toBe(stoppedAt);
  });

  // Fix round 2 (owner D7 condition): at most one advance interval and one stop timer, however often the visitor
  // toggles, holds and releases; none while paused or after the stop; and none once the hero leaves the page.
  test('timers never accumulate and are cleared when the hero is removed', async ({ browser }) => {
    const { page, hero } = await visit(browser, { timers: true, url: oneHeroUrl });
    await started(hero);
    expect(await timersOf(page), 'playing').toEqual({ advance: 1, stop: 1 });
    const toggle = toggleOf(hero);
    for (let i = 0; i < 5; i += 1) {
      await toggle.click();
      await toggle.click();
    }
    await leaveHero(page);
    await expect(toggle).toHaveAttribute('aria-label', 'Pause slideshow');
    expect(await timersOf(page), 'after 5 pause/play pairs').toEqual({ advance: 1, stop: 1 });
    await hero.hover();
    expect(await timersOf(page), 'held: the advance stops, the 5-minute stop keeps running').toEqual({ advance: 0, stop: 1 });
    await leaveHero(page);
    expect(await timersOf(page), 'released').toEqual({ advance: 1, stop: 1 });
    await toggle.click();
    expect(await timersOf(page), 'paused').toEqual({ advance: 0, stop: 0 });
    await toggle.click();
    await leaveHero(page);
    await page.clock.fastForward('05:01');
    await expect(toggle).toHaveAttribute('aria-label', 'Play slideshow');
    expect(await timersOf(page), 'after the 5-minute stop').toEqual({ advance: 0, stop: 0 });

    // Play again, then take the hero out of the page (as another script could): the next tick clears both timers.
    await toggle.click();
    await leaveHero(page);
    expect(await timersOf(page)).toEqual({ advance: 1, stop: 1 });
    await hero.evaluate((section) => section.remove());
    await page.clock.runFor(6100);
    expect(await timersOf(page), 'hero removed').toEqual({ advance: 0, stop: 0 });
  });

  // Fix round 1 (quality M8): each hero keeps its own state (one WeakMap entry per section).
  test('two heroes on one page run independently', async ({ browser }) => {
    const { page: visitor } = await visit(browser, { url: twoHeroesUrl, heroes: 2 });
    const [first, second] = [visitor.locator(HERO).nth(0), visitor.locator(HERO).nth(1)];
    await started(first);
    await started(second);
    await toggleOf(first).click();
    await expect(toggleOf(first)).toHaveAttribute('aria-label', 'Play slideshow');
    await expect(toggleOf(second)).toHaveAttribute('aria-label', 'Pause slideshow');
    await leaveHero(visitor);
    await visitor.clock.runFor(6100);
    expect(await activeSlide(first), 'the paused hero stays').toBe(0);
    expect(await activeSlide(second), 'the other one advances').toBe(1);
    await dotsOf(first).nth(1).click();
    expect(await activeSlide(first)).toBe(1);
    expect(await activeSlide(second)).toBe(1);
    await leaveHero(visitor);
    await visitor.clock.runFor(6100);
    expect(await activeSlide(first)).toBe(1);
    expect(await activeSlide(second)).toBe(0);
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
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/hero-slideshow') && window.wp.data.select('core/editor')?.getCurrentPostType());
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
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/hero-slideshow') && window.wp.data.select('core/editor')?.getCurrentPostType());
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

// Fix round 1 (quality M4, spec M2): switching the variant keeps the slides and title lines, and the canvas crops each
// image at its focus point as the front end does.
test('switching the variant keeps slides and title lines, and the canvas applies each focus point', async ({ page }, testInfo) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('ishot/hero-slideshow') && window.wp.data.select('core/editor')?.getCurrentPostType());
  const media = await page.evaluate(() =>
    window.wp.apiFetch({ path: '/wp/v2/media?per_page=20&media_type=image&_fields=id,meta' }).then((m) => m.filter((x) => /%/.test(x.meta?.focus ?? '')).slice(0, 3))
  );
  expect(media.length, 'imported photos with a focus point (npm run wp:import)').toBe(3);
  const slides = media.map((m) => m.id);
  await page.evaluate((s) => {
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e hero variant switch' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([window.wp.blocks.createBlock('ishot/hero-slideshow', { slides: s, titleLines: ['iShot', 'Concept'] })]);
  }, slides);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const hero = canvas.locator('[data-type="ishot/hero-slideshow"]');
  await expect(hero.locator('.ish-slide img.ish-cover')).toHaveCount(3, { timeout: 30000 });
  const positions = await hero.locator('.ish-slide img.ish-cover').evaluateAll((imgs) => imgs.map((i) => i.style.objectPosition));
  expect(positions).toEqual(media.map((m) => m.meta.focus));

  await hero.click({ position: { x: 20, y: 20 } });
  await page.evaluate(() => window.wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'));
  await page.getByLabel('Variant').selectOption('static');
  await expect(hero.locator('h1.ish-display-xl')).toHaveText('iShot Concept');
  await expect(hero.locator('.fo-hero__media > img.ish-cover')).toHaveCount(1);
  expect(await hero.locator('.fo-hero__media > img.ish-cover').evaluate((i) => i.style.objectPosition)).toBe(media[0].meta.focus);
  // Fix round 2 (r1 spec M1, quality M2): the static panel says how many slides are kept, and what Remove does.
  await expect(page.locator('.ish-hero-kept-slides')).toHaveText(/^2 more slides are kept for the slideshow variant\. Replace image keeps them; Remove image removes them too\.$/);
  let attrs = await heroAttrs(page);
  expect(attrs.slides).toEqual(slides);
  expect(attrs.titleLines).toEqual(['iShot', 'Concept']);
  await saveShot(page, testInfo, 'task-2.2-fix1-post-editor-static-switch.png');

  await page.getByLabel('Variant').selectOption('slideshow');
  await expect(hero.locator('.ish-slide')).toHaveCount(3);
  await expect(hero.locator('h1.fo-hero__title .ish-hero__line')).toHaveCount(2);
  attrs = await heroAttrs(page);
  expect(attrs.slides).toEqual(slides);
  expect(attrs.titleLines).toEqual(['iShot', 'Concept']);
  await expect(page.locator('.components-base-control__help', { hasText: 'Use once per page, at the top' })).toBeVisible();

  // Remove image (static) removes every slide, so the canvas never silently shows the next slide as the image.
  await page.getByLabel('Variant').selectOption('static');
  await page.getByRole('button', { name: 'Remove image' }).click();
  attrs = await heroAttrs(page);
  expect(attrs.slides).toEqual([]);
  await expect(hero.locator('.fo-hero__media img')).toHaveCount(0);
  await expect(page.locator('.ish-hero-kept-slides')).toHaveCount(0);
  expect(await invalidBlocks(page)).toEqual([]);

  // Fix round 2: the saved post keeps no slide, and the front end prints the static hero with no image.
  await page.evaluate(() => window.wp.data.dispatch('core/editor').savePost());
  await page.waitForFunction(() => {
    const ed = window.wp.data.select('core/editor');
    return !ed.isSavingPost() && ed.getCurrentPostId() && !ed.isEditedPostDirty();
  });
  const id = await page.evaluate(() => window.wp.data.select('core/editor').getCurrentPostId());
  created.push(id);
  const saved = await page.evaluate((pid) => window.wp.apiFetch({ path: `/wp/v2/posts/${pid}?context=edit&_fields=link,content` }), id);
  expect(saved.content.raw).toMatch(/<!-- wp:ishot\/hero-slideshow \{[^}]*"variant":"static"/);
  expect(saved.content.raw).not.toMatch(/"slides":\[\d/);
  await page.goto(saved.link);
  const front = page.locator('main section.fo-hero');
  await expect(front).toHaveCount(1);
  await expect(front.locator('.fo-hero__media')).toHaveCount(1);
  await expect(front.locator('.fo-hero__media img')).toHaveCount(0);
  await expect(front.locator('h1.ish-display-xl')).toHaveText('iShot Concept');
});
