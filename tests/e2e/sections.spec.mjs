// Task 2.1c on the wp-env dev site (admin / password): the section patterns in the post editor's inserter, the
// ishot/contact-details contact variant and the ishot/marquee block in the editor, and the marquee's Interactivity
// module on the front end (toggle, 5-minute stop, reduced motion, no JavaScript). Posts and pages made here are
// created through the REST API or the editor and deleted with wp-cli in afterAll. Screenshots go to
// ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { AXE_TAGS } from '../visual/axe-config.mjs';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const wp = (args) =>
  execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;
const created = [];

test.afterAll(() => {
  for (const id of created) wp(`post delete ${id} --force`);
});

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

const invalidBlocks = (page) =>
  page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    return be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b && !b.isValid).map((b) => b.name);
  });

/** The block inspector, whatever sidebar state an earlier spec left in the user's preferences. */
async function openBlockSettings(page) {
  await page.evaluate(() => window.wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'));
}

async function openNewPost(page) {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('core/paragraph') && window.wp.apiFetch && window.wp.data.select('core/editor')?.getCurrentPostType());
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

const PATTERNS = [
  ['Section heading', 'fo-heading'],
  ['Feature list', 'fo-features'],
  ['Stats', 'fo-stats'],
  ['Why us', 'ish-split'],
  ['Call-to-action band', 'fo-cta'],
];

test('the five section patterns insert from the inserter, are valid, and stay valid after a reload', async ({ page }, testInfo) => {
  test.setTimeout(180_000);
  await openNewPost(page);
  await page.evaluate(() => window.wp.data.dispatch('core/editor').editPost({ title: 'e2e section patterns' }));

  // Inserter > Patterns > iShot sections: every pattern is listed under its title.
  await page.getByRole('button', { name: /block inserter/i }).first().click();
  await page.getByRole('tab', { name: 'Patterns' }).click();
  await page.getByRole('tab', { name: 'iShot sections' }).click();
  for (const [title] of PATTERNS) {
    const option = page.getByRole('option', { name: title, exact: true });
    await expect(option, `${title} is offered`).toBeVisible({ timeout: 30000 });
    await option.click();
    await expect(page.locator('.components-snackbar').filter({ hasText: title }).first()).toBeVisible();
  }

  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  for (const [title, cls] of PATTERNS) {
    await expect(canvas.locator(`.${cls}`).first(), `${title} on the canvas`).toBeVisible();
  }
  // Content-only: the outer group of each inserted pattern carries the lock (D6).
  const locks = await page.evaluate(() => window.wp.data.select('core/block-editor').getBlocks().filter((b) => b.name === 'core/group').map((b) => b.attributes.templateLock));
  expect(locks).toEqual(['contentOnly', 'contentOnly', 'contentOnly', 'contentOnly', 'contentOnly']);
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  // The list semantics survive in the canvas (R-2-4).
  await expect(canvas.locator('ol.fo-features > li.fo-feature').first()).toBeVisible();
  await expect(canvas.locator('dl.fo-stats > div.fo-stat > dt.fo-stat__label').first()).toBeVisible();
  await saveShot(page, testInfo, 'task-2.1c-post-editor-section-patterns.png');

  await saveAndReload(page);
  expect(await invalidBlocks(page)).toEqual([]);
  const reloaded = page.frameLocator('iframe[name="editor-canvas"]');
  await expect(reloaded.locator('.fo-cta h2')).toHaveText("Let's create that magic", { timeout: 30000 });
  // The anchors that label the sections survive the save (the canvas shows the editor's own block ids instead).
  const anchors = await page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    return be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b.name === 'core/heading' && b.attributes.anchor).map((b) => b.attributes.anchor);
  });
  expect(anchors).toEqual(['process-title', 'why-title', 'cta-title']);
  await expect(reloaded.locator('body')).not.toContainText(UNSUPPORTED);
});

test('the contact variant of contact details renders in the editor with its note controls', async ({ page }, testInfo) => {
  await openNewPost(page);
  await page.evaluate(() => {
    const { createBlock } = window.wp.blocks;
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e contact variant' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([createBlock('ishot/contact-details', { variant: 'contact' })]);
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const list = canvas.locator('[data-type="ishot/contact-details"] .ish-contact-list');
  await expect(list).toBeVisible({ timeout: 30000 });
  await expect(list.locator('.h5.fo-display')).toHaveText(['Studio', 'Phone', 'Email']);
  await expect(list).toContainText('studio & on-location');
  await expect(list).toContainText('Call or WhatsApp');
  expect(await invalidBlocks(page)).toEqual([]);

  // Notes are edited in the inspector; an emptied note disappears from the server render.
  await canvas.locator('[data-type="ishot/contact-details"]').click();
  await openBlockSettings(page);
  const phoneNote = page.getByLabel('Note under the phone number');
  await expect(phoneNote).toHaveValue('Call or WhatsApp');
  await phoneNote.fill('');
  await expect(list).not.toContainText('Call or WhatsApp');
  await saveShot(page, testInfo, 'task-2.1c-post-editor-contact-variant.png');
});

// Fix round 1 (quality M2): the Contact page section (Stage 3) is a contentOnly pattern (D6); the notes must stay
// editable there, which needs content-role attributes (a child with none cannot even be selected).
test('the contact notes stay editable when the block sits inside a contentOnly section', async ({ page }) => {
  await openNewPost(page);
  await page.evaluate(() => {
    const { createBlock } = window.wp.blocks;
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e contact notes in contentOnly' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([
      createBlock('core/group', { tagName: 'section', templateLock: 'contentOnly' }, [createBlock('ishot/contact-details', { variant: 'contact' })]),
    ]);
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const block = canvas.locator('[data-type="ishot/contact-details"]');
  const list = block.locator('.ish-contact-list');
  await expect(list).toBeVisible({ timeout: 30000 });
  const mode = await page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    const id = be.getClientIdsWithDescendants().find((cid) => be.getBlockName(cid) === 'ishot/contact-details');
    return be.getBlockEditingMode(id);
  });
  expect(mode, 'selectable and editable as content').toBe('contentOnly');

  // What an owner does: click the list, then the block toolbar's "Notes" button (inside a contentOnly section WP 6.7
  // shows the section's card in the inspector, not the block's panel), and edit both notes.
  await block.click();
  await page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name: 'Notes', exact: true }).click();
  await page.getByLabel('Note under the phone number').fill('Calls only');
  await page.getByLabel('Note after the address').fill('by appointment');
  await expect(list).toContainText('Calls only');
  await expect(list).toContainText('by appointment');
  expect(await invalidBlocks(page)).toEqual([]);
});

test('the marquee is offered in the inserter and renders paused in the editor', async ({ page }, testInfo) => {
  await openNewPost(page);
  const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().some((i) => i.name === 'ishot/marquee'));
  expect(offered).toBe(true);
  await page.evaluate(() => {
    const { createBlock } = window.wp.blocks;
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e marquee editor' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([createBlock('ishot/marquee')]);
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const marquee = canvas.locator('[data-type="ishot/marquee"] .fo-marquee');
  await expect(marquee).toBeVisible({ timeout: 30000 });
  await expect(marquee).toHaveClass(/(^|\s)is-paused(\s|$)/);
  await expect(marquee.locator('.fo-sr')).toHaveText('Portraits, Weddings, Corporate, Creative concepts, Studio, Outdoor, Reels & films');
  expect(await invalidBlocks(page)).toEqual([]);
  await canvas.locator('[data-type="ishot/marquee"]').click();
  await openBlockSettings(page);
  // Fix round 1 (M4): the label is empty by default, so the translated default name is used; the field shows it.
  const label = page.getByLabel('Section label (read by screen readers)');
  await expect(label).toHaveValue('');
  await expect(label).toHaveAttribute('placeholder', 'Categories we shoot');
  await expect(marquee).toHaveAttribute('aria-label', 'Categories we shoot');
  await saveShot(page, testInfo, 'task-2.1c-post-editor-marquee.png');
});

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

/** A published page holding only the marquee block. Returns its URL. */
const marqueePage = (page) => publishPage(page, 'e2e marquee', '<!-- wp:ishot/marquee /-->');

// Fix round 1 (quality I1 / spec M2): the same patterns twice on one page. The second copies get another title, as an
// owner editing a repeated section in contentOnly would type (other prototype titles), so the regions keep distinct
// names; their anchors cannot be edited there, which is what the render-time de-duplication covers.
test('a page using the section patterns twice prints unique heading ids, labels each section by its own heading and passes axe', async ({ page, browser }) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wp?.apiFetch);
  const patterns = await page.evaluate(() =>
    window.wp.apiFetch({ path: '/wp/v2/block-patterns/patterns' }).then((all) => Object.fromEntries(all.filter((p) => p.name.startsWith('ishot-concept/')).map((p) => [p.name.split('/')[1], p.content])))
  );
  const inSection = (inner) =>
    `<!-- wp:group {"tagName":"section","className":"fo-section","layout":{"type":"default"}} --><section class="wp-block-group fo-section">${inner}</section><!-- /wp:group -->`;
  const retitled = (slug, from, to) => patterns[slug].replace(`>${from}</h2>`, `>${to}</h2>`);
  const content = [
    inSection(patterns['section-heading']),
    patterns['why-us'],
    patterns['cta-band'],
    inSection(retitled('section-heading', 'Our process', 'Explore the work')),
    retitled('why-us', 'Why clients choose us', 'Selected frames'),
    retitled('cta-band', 'Let&#39;s create that magic', 'Ready to tell your story?'),
  ].join('');
  expect(content.match(/id="process-title"/g), 'the owner cannot change the anchors').toHaveLength(2);
  const url = await publishPage(page, 'e2e repeated patterns', content);

  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
  const visitor = await context.newPage();
  await visitor.goto(url);
  const report = await visitor.evaluate(() => {
    const ids = [...document.querySelectorAll('[id]')].map((e) => e.id);
    const sections = [...document.querySelectorAll('main section[aria-labelledby]')].map((s) => ({
      label: s.getAttribute('aria-labelledby'),
      own: s.querySelector('h2')?.id ?? '',
    }));
    return { duplicates: ids.filter((id, i) => ids.indexOf(id) !== i), sections };
  });
  expect(report.duplicates, 'no id is printed twice').toEqual([]);
  expect(report.sections.map((s) => s.label)).toEqual(['process-title', 'why-title', 'cta-title', 'process-title-2', 'why-title-2', 'cta-title-2']);
  for (const s of report.sections) expect(s.label, 'each section is named by its own heading').toBe(s.own);
  const { violations } = await new AxeBuilder({ page: visitor }).withTags(AXE_TAGS).analyze();
  expect(violations.map((v) => `${v.id}: ${v.nodes.length}`), 'axe violations').toEqual([]);
  await context.close();
});

const PAUSED = /(^|\s)is-paused(\s|$)/;
const iconOf = (button) => button.locator('svg').getAttribute('class');

let marqueeUrl;
test.describe('marquee module', () => {
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    marqueeUrl = await marqueePage(page);
    await page.close();
  });

  test('plays on hydration, and the toggle swaps class, label and icon both ways', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'no-preference' });
    const page = await context.newPage();
    await page.goto(marqueeUrl);
    const marquee = page.locator('main .fo-marquee');
    const toggle = marquee.locator('button.ish-marquee__toggle');
    await expect(marquee).not.toHaveClass(PAUSED);
    await expect(toggle).toHaveAttribute('aria-label', 'Pause scrolling categories');
    expect(await iconOf(toggle)).toContain('lucide-pause');
    expect(await marquee.locator('.fo-marquee__track').evaluate((t) => getComputedStyle(t).animationPlayState)).toBe('running');

    await toggle.click();
    await expect(marquee).toHaveClass(PAUSED);
    await expect(toggle).toHaveAttribute('aria-label', 'Play scrolling categories');
    expect(await iconOf(toggle)).toContain('lucide-play');
    expect(await marquee.locator('.fo-marquee__track').evaluate((t) => getComputedStyle(t).animationPlayState)).toBe('paused');

    await toggle.click();
    await expect(marquee).not.toHaveClass(PAUSED);
    await expect(toggle).toHaveAttribute('aria-label', 'Pause scrolling categories');
    expect(await iconOf(toggle)).toContain('lucide-pause');
    await expect(toggle).toBeFocused();
    await context.close();
  });

  test('stops itself after 5 minutes (WCAG 2.2.2), not before', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'no-preference' });
    const page = await context.newPage();
    await page.clock.install();
    await page.goto(marqueeUrl);
    const marquee = page.locator('main .fo-marquee');
    await expect(marquee).not.toHaveClass(PAUSED);
    await page.clock.fastForward('04:59');
    await expect(marquee).not.toHaveClass(PAUSED);
    await page.clock.fastForward('00:02');
    await expect(marquee).toHaveClass(PAUSED);
    await expect(marquee.locator('button')).toHaveAttribute('aria-label', 'Play scrolling categories');
    expect(await iconOf(marquee.locator('button'))).toContain('lucide-play');
    await context.close();
  });

  // Fix round 1 (quality M7b): a pause cancels the running 5-minute timer, and a replay starts a new one.
  test('a pause cancels the 5-minute stop and a replay starts a new one', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'no-preference' });
    const page = await context.newPage();
    await page.clock.install();
    await page.goto(marqueeUrl);
    const marquee = page.locator('main .fo-marquee');
    const toggle = marquee.locator('button.ish-marquee__toggle');
    await expect(marquee).not.toHaveClass(PAUSED);
    await page.clock.fastForward('02:00');
    await toggle.click(); // pause at 2:00
    await expect(marquee).toHaveClass(PAUSED);
    await page.clock.fastForward('00:30');
    await toggle.click(); // play again at 2:30
    await expect(marquee).not.toHaveClass(PAUSED);
    await page.clock.fastForward('03:30'); // 6:00: the first play's stop (5:00) was cancelled
    await expect(marquee).not.toHaveClass(PAUSED);
    await page.clock.fastForward('01:29'); // 7:29
    await expect(marquee).not.toHaveClass(PAUSED);
    await page.clock.fastForward('00:02'); // 7:31: the replay's own stop (2:30 + 5:00)
    await expect(marquee).toHaveClass(PAUSED);
    await expect(toggle).toHaveAttribute('aria-label', 'Play scrolling categories');
    await context.close();
  });

  test('starts paused under reduced motion and stays paused once the module has hydrated', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    const moduleLoaded = page.waitForResponse((r) => r.url().includes('/marquee/view.js'));
    await page.goto(marqueeUrl);
    await moduleLoaded;
    await page.waitForLoadState('networkidle');
    const marquee = page.locator('main .fo-marquee');
    const toggle = marquee.locator('button');
    await expect(marquee).toHaveClass(PAUSED);
    await expect(toggle).toHaveAttribute('aria-label', 'Play scrolling categories');
    // As in the prototype (app.css: `.ish-marquee__toggle { display: none }` under reduced motion), nothing moves, so
    // there is no control to show; the design system also stops the track animation.
    await expect(toggle).toBeHidden();
    // The module has started: it removed the no-JS `hidden` (fix round 1, M5); app.css keeps the toggle out of sight.
    await expect(toggle).not.toHaveAttribute('hidden', /.*/);
    expect(await marquee.locator('.fo-marquee__track').evaluate((t) => getComputedStyle(t).animationName)).toBe('none');
    // The module has hydrated (its click handler answers a scripted click), yet it never started the row on its own.
    await toggle.evaluate((b) => b.click());
    await expect(marquee).not.toHaveClass(PAUSED);
    await expect(toggle).toHaveAttribute('aria-label', 'Pause scrolling categories');
    await context.close();
  });

  test('without JavaScript it is printed paused and every word is in the document', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, javaScriptEnabled: false, reducedMotion: 'no-preference' });
    const page = await context.newPage();
    await page.goto(marqueeUrl);
    const marquee = page.locator('main .fo-marquee');
    await expect(marquee).toHaveClass(PAUSED);
    await expect(marquee).toHaveAttribute('aria-label', 'Categories we shoot');
    await expect(marquee.locator('button')).toHaveAttribute('aria-label', 'Play scrolling categories');
    // Fix round 1 (M5): without JavaScript the toggle could do nothing, so it is not shown or focusable.
    await expect(marquee.locator('button')).toHaveAttribute('hidden', '');
    await expect(marquee.locator('button')).toBeHidden();
    expect(await marquee.locator('.fo-marquee__track').evaluate((t) => getComputedStyle(t).animationPlayState)).toBe('paused');
    await expect(marquee.locator('.fo-sr')).toHaveText('Portraits, Weddings, Corporate, Creative concepts, Studio, Outdoor, Reels & films');
    await expect(marquee.locator('.fo-marquee__track > span:not([aria-hidden])')).toHaveCount(14);
    await context.close();
  });
});
