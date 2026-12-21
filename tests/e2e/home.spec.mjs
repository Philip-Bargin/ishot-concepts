// Task 3.2: the front page in the prototype's section order (src/pages/Home.jsx at eafae59), on the wp-env dev site after
// `wp ishot-theme setup --user=admin` filled the Home page with the `home` pattern (front-page.html prints its content).
// Front end: skip link, hero controls, a recent-work tile opening the lightbox, the marquee toggle. Post editor: the Home
// page opens valid, its sections locked (contentOnly) and the hero's slides editable. Site Editor (D10): no block-list
// top margin above the hero, so the header's bottom meets the hero's top as on the front end.
// Named screenshots go to ISHOT_EVIDENCE_DIR when it is set (review evidence), else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const wp = (args) => execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

test.use({ viewport: { width: 1440, height: 900 } });

let homeId;
test.beforeAll(() => {
  homeId = Number(wp('option get page_on_front').split('\n').pop());
});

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
    prefs.set('core/edit-site', 'welcomeGuide', false);
    prefs.set('core/edit-site', 'welcomeGuidePage', false);
    prefs.set('core/edit-site', 'welcomeGuideTemplate', false);
    prefs.set('core/edit-post', 'welcomeGuide', false);
    prefs.set('core', 'welcomeGuide', false);
  });
}

const invalidBlocks = (page) =>
  page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    return be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b && !b.isValid).map((b) => b.name);
  });

test.describe('the front page', () => {
  test('is the Home page in the prototype order, inside main#main', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveTitle('iShot Concept');
    const order = await page.evaluate(() =>
      [...document.querySelectorAll('main#main section')]
        .filter((s) => !s.parentElement.closest('section'))
        .map((s) => s.getAttribute('aria-labelledby') || [...s.classList].find((c) => c === 'fo-hero' || c === 'fo-marquee'))
    );
    // Testimonials print only approved testimonials (none on the dev site without the component fixtures).
    expect(order.filter((x) => x !== 'testimonials-title')).toEqual([
      'fo-hero',
      'statement-title',
      'services-title',
      'categories-title',
      'recent-title',
      'why-title',
      'founder-title',
      'cta-title',
      'fo-marquee',
    ]);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('main#main section.fo-hero h1')).toHaveText('iShot Concept');
  });

  test('the skip link moves focus to main', async ({ page }) => {
    await page.goto('/');
    await page.keyboard.press('Tab');
    const skip = page.locator('.ish-skip');
    await expect(skip).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('main#main')).toBeFocused();
  });

  test('the hero controls pause and play the slideshow', async ({ page }) => {
    await page.goto('/');
    const hero = page.locator('main section.fo-hero');
    const controls = hero.locator('.ish-hero__controls');
    await expect(controls).toBeVisible();
    const toggle = controls.locator('button.fo-icon-btn');
    const before = await toggle.getAttribute('aria-label');
    await toggle.click();
    await expect(toggle).not.toHaveAttribute('aria-label', before);
    await expect(hero.locator('.fo-dots > button')).toHaveCount(4);
  });

  test('a recent-work tile opens the lightbox, and Close returns focus', async ({ page }, testInfo) => {
    await page.goto('/');
    const section = page.locator('main section[aria-labelledby="recent-title"]');
    const tile = section.locator('button.ish-tile').first();
    await tile.scrollIntoViewIfNeeded();
    await expect(tile).toHaveAttribute('aria-haspopup', 'dialog');
    await tile.click();
    const dialog = page.locator('.fo-lightbox');
    await expect(dialog).toBeVisible();
    await expect(page.getByRole('button', { name: 'Close' })).toBeFocused();
    await saveShot(page, testInfo, 'home-lightbox-open-1440.png');
    await page.getByRole('button', { name: 'Close' }).click();
    await expect(dialog).toBeHidden();
    await expect(tile).toBeFocused();
  });

  test('the marquee toggle pauses and plays the category words', async ({ page }, testInfo) => {
    await page.goto('/');
    const marquee = page.locator('main section.fo-marquee');
    const toggle = marquee.locator('button.ish-marquee__toggle');
    await toggle.scrollIntoViewIfNeeded();
    await expect(toggle).toHaveAttribute('aria-label', 'Pause scrolling categories');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', 'Play scrolling categories');
    await expect(marquee).toHaveClass(/(^|\s)is-paused(\s|$)/);
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', 'Pause scrolling categories');
    await page.goto('/');
    await saveShot(page, testInfo, 'home-front-end-1440.png');
  });
});

test('the Home page opens valid in the post editor, with locked sections and editable hero slides', async ({ page }, testInfo) => {
  test.setTimeout(120_000);
  await logIn(page);
  await page.goto(`/wp-admin/post.php?post=${homeId}&action=edit`);
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await expect(canvas.locator('[data-type="ishot/hero-slideshow"].fo-hero')).toBeVisible({ timeout: 30000 });
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await expect(page.getByText(UNSUPPORTED)).toHaveCount(0);

  const top = await page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    return be.getBlockOrder().map((id) => ({ name: be.getBlockName(id), lock: be.getBlockAttributes(id).templateLock ?? null, mode: be.getTemplateLock(id) ?? null }));
  });
  expect(top.map((b) => b.name)).toEqual([
    'ishot/hero-slideshow',
    'core/group',
    'core/group',
    'core/group',
    'core/group',
    'core/group',
    'ishot/testimonials',
    'ishot/founder',
    'core/group',
    'ishot/marquee',
  ]);
  for (const b of top.filter((x) => x.name === 'core/group')) {
    expect(b.lock).toBe('contentOnly');
    expect(b.mode).toBe('contentOnly');
  }
  // The live counts (Q-3 b) show in the canvas, never the source's label.
  await expect(canvas.locator('.fo-stat__value').first()).not.toContainText('iShot live counts');

  // The hero's slides are editable: selecting it offers the slide picker.
  const hero = canvas.locator('[data-type="ishot/hero-slideshow"]');
  await hero.click({ position: { x: 20, y: 20 } });
  await page.evaluate(() => window.wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'));
  const settings = page.getByRole('region', { name: /editor settings/i });
  await expect(settings.getByRole('button', { name: /slides/i }).first()).toBeEnabled();
  await saveShot(page, testInfo, 'home-post-editor.png');
  // Nothing was changed: leave without saving.
  expect(await page.evaluate(() => window.wp.data.select('core/editor').isEditedPostDirty())).toBe(false);
});

// D10. The front-page template's own canvas shows core's Content placeholder in main (no page is previewed there), so the
// hero is checked on the front page opened in the Site Editor (the front page shown in its front-page template); the
// template canvas checks that main itself starts at the header's bottom.
test('D10: in the Site Editor the hero meets the header with no block-list top margin', async ({ page }, testInfo) => {
  test.setTimeout(150_000);
  await logIn(page);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const bottomOf = async (locator) => {
    const box = await locator.boundingBox();
    return box.y + box.height;
  };

  await page.goto('/wp-admin/site-editor.php?postType=wp_template&postId=ishot-concept%2F%2Ffront-page&canvas=edit');
  await dismissGuides(page);
  await expect(canvas.locator('header.fo-header')).toBeVisible({ timeout: 30000 });
  await expect(canvas.locator('main [data-type="core/post-content"]')).toHaveCount(1);
  expect(Math.abs((await bottomOf(canvas.locator('header.fo-header'))) - (await canvas.locator('main').boundingBox()).y)).toBeLessThanOrEqual(1);
  await saveShot(page, testInfo, 'site-editor-template-front-page-d10.png');

  await page.goto(`/wp-admin/site-editor.php?postType=page&postId=${homeId}&canvas=edit`);
  await dismissGuides(page);
  const hero = canvas.locator('main .fo-hero').first();
  await expect(canvas.locator('header.fo-header')).toBeVisible({ timeout: 30000 });
  await expect(hero).toBeVisible({ timeout: 30000 });
  expect(Math.abs((await bottomOf(canvas.locator('header.fo-header'))) - (await hero.boundingBox()).y)).toBeLessThanOrEqual(1);
  await saveShot(page, testInfo, 'site-editor-front-page-home-d10.png');
});

// Task 3.2 fix round 2 (review 3.3a r0, open item; D6): as an editor, no top-level block of Home (sections, hero,
// testimonials, founder, marquee) can be moved or removed; `contentOnly` alone did not stop that. A temporary
// editor-role user is created and deleted; nothing is saved.
test.describe('as an editor', () => {
  const EDITOR = { login: 'e2e-editor-32', password: 'e2e-editor-32-pass' };
  test.beforeAll(() => {
    try {
      wp(`user delete ${EDITOR.login} --yes`);
    } catch {
      // not there yet
    }
    wp(`user create ${EDITOR.login} ${EDITOR.login}@example.test --role=editor --user_pass=${EDITOR.password}`);
  });
  test.afterAll(() => {
    wp(`user delete ${EDITOR.login} --yes`);
  });

  test('D6: Home opens valid and none of its ten top-level blocks can be moved or removed', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.goto('/wp-login.php');
    await page.fill('#user_login', EDITOR.login);
    await page.fill('#user_pass', EDITOR.password);
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
    await page.goto(`/wp-admin/post.php?post=${homeId}&action=edit`);
    await dismissGuides(page);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    await expect(canvas.locator('[data-type="ishot/hero-slideshow"].fo-hero')).toBeVisible({ timeout: 30000 });
    expect(await invalidBlocks(page)).toEqual([]);
    const top = await page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      return be.getBlockOrder().map((id) => [be.getBlockName(id), be.canMoveBlock(id), be.canRemoveBlock(id)]);
    });
    expect(top).toHaveLength(10);
    expect(top.map(([, move, remove]) => [move, remove]), JSON.stringify(top)).toEqual(Array(10).fill([false, false]));
    expect(await page.evaluate(() => window.wp.data.select('core/block-editor').getSettings().canLockBlocks), 'D6: only administrators unlock').toBe(false);
    await saveShot(page, testInfo, 'home-post-editor-editor-role.png');
  });
});
