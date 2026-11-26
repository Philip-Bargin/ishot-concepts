// Task 2.1b on the wp-env dev site (admin / password): the theme's block styles in the post editor, and the
// @ishot/reveal module on the front end. Posts and pages made here are drafts/throwaways created through the
// editor's own data API (no shell quoting) and deleted with wp-cli in afterAll. Screenshots go to
// ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';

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

/** Creates a post or page through the REST API (the logged-in editor's nonce) and remembers it for deletion. */
async function createEntity(page, type, record) {
  const id = await page.evaluate(([t, r]) => window.wp.apiFetch({ path: `/wp/v2/${t}`, method: 'POST', data: r }).then((p) => p.id), [type, record]);
  created.push(id);
  return id;
}

/** What each style must put on the canvas element (the block wrapper carries data-type). */
const CANVAS = [
  ['core/paragraph', 'is-style-eyebrow', ['fo-eyebrow']],
  ['core/heading', 'is-style-statement', ['fo-statement']],
  ['core/group', 'is-style-band', ['fo-band']],
  ['core/group', 'is-style-mist', ['fo-mist']],
  ['core/image', 'is-style-portrait', ['fo-img', 'ish-r-portrait']],
  ['core/image', 'is-style-landscape', ['fo-img', 'ish-r-landscape']],
  ['core/image', 'is-style-square', ['fo-img', 'ish-r-square']],
  ['core/gallery', 'is-style-strip', ['ish-strip']],
  ['core/post-terms', 'is-style-eyebrow', ['fo-eyebrow']],
];

async function expectStylesOnCanvas(canvas) {
  for (const [type, style, classes] of CANVAS) {
    const el = canvas.locator(`[data-type="${type}"].${style}`).first();
    await expect(el, `${type} ${style}`).toBeVisible({ timeout: 30000 });
    for (const cls of classes) await expect(el, `${type} ${style} has ${cls}`).toHaveClass(new RegExp(`(^|\\s)${cls}(\\s|$)`));
  }
  // The text button is styled on its link by the theme.css alias (fo-btn--text: no box, a hairline underline).
  const link = canvas.locator('[data-type="core/button"].is-style-text .wp-block-button__link');
  const box = await link.evaluate((a) => {
    const cs = getComputedStyle(a);
    return { bg: cs.backgroundColor, top: cs.paddingTop, bottom: cs.borderBottomStyle, left: cs.borderLeftStyle };
  });
  expect(box).toEqual({ bg: 'rgba(0, 0, 0, 0)', top: '0px', bottom: 'solid', left: 'none' });
  // Image ratios come from the design system (fo-img aspect-ratio with the ish-r-* ratio token).
  const ratios = await canvas.locator('[data-type="core/image"].fo-img').evaluateAll((els) => els.map((e) => getComputedStyle(e).aspectRatio));
  expect(ratios.slice(0, 3)).toEqual(['4 / 5', '4 / 3', '1 / 1']);
}

test('each block style shows its design-system class on the canvas element and stays valid after a reload', async ({ page }, testInfo) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('core/paragraph') && window.wp.apiFetch);

  const media = await page.evaluate(() => window.wp.apiFetch({ path: '/wp/v2/media?per_page=5&media_type=image&_fields=id,source_url' }));
  expect(media.length).toBe(5);

  await page.evaluate((photos) => {
    const { createBlock } = window.wp.blocks;
    const image = (p, className) => createBlock('core/image', { id: p.id, url: p.source_url, alt: '', sizeSlug: 'large', linkDestination: 'none', ...(className ? { className } : {}) });
    window.wp.data.dispatch('core/editor').editPost({ title: 'e2e block styles' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([
      createBlock('core/paragraph', { content: 'Who we are', className: 'is-style-eyebrow' }),
      createBlock('core/heading', { content: 'Your moments, made timeless', level: 2, className: 'is-style-statement' }),
      createBlock('core/buttons', {}, [createBlock('core/button', { text: 'Read our story', url: '/about/', className: 'is-style-text' })]),
      createBlock('core/group', { tagName: 'section', className: 'fo-section is-style-band' }, [createBlock('core/paragraph', { content: 'What we do' })]),
      createBlock('core/group', { tagName: 'section', className: 'fo-section is-style-mist' }, [createBlock('core/paragraph', { content: 'Recent work' })]),
      image(photos[0], 'is-style-portrait'),
      image(photos[1], 'is-style-landscape'),
      image(photos[2], 'is-style-square'),
      createBlock('core/gallery', { linkTo: 'none', className: 'is-style-strip' }, photos.map((p) => image(p))),
      createBlock('core/post-terms', { term: 'category', className: 'is-style-eyebrow' }),
    ]);
  }, media);

  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await expectStylesOnCanvas(canvas);
  expect(await invalidBlocks(page)).toEqual([]);

  // Save, reload: every block still valid, the classes come back from the saved className alone.
  await page.evaluate(() => window.wp.data.dispatch('core/editor').savePost());
  await page.waitForFunction(() => {
    const ed = window.wp.data.select('core/editor');
    return !ed.isSavingPost() && ed.getCurrentPostId() && !ed.isEditedPostDirty();
  });
  const id = await page.evaluate(() => window.wp.data.select('core/editor').getCurrentPostId());
  created.push(id);
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await dismissGuides(page);
  const reloaded = page.frameLocator('iframe[name="editor-canvas"]');
  await expectStylesOnCanvas(reloaded);
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(reloaded.locator('body')).not.toContainText(UNSUPPORTED);
  await expect(page.getByText(UNSUPPORTED)).toHaveCount(0);
  await saveShot(page, testInfo, 'post-editor-block-styles.png');
});

test('a registered style is offered in the block inspector and applying it adds the class on the canvas', async ({ page }) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('core/paragraph'));
  const clientId = await page.evaluate(() => {
    const block = window.wp.blocks.createBlock('core/paragraph', { content: 'Who we are' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([block]);
    window.wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
    window.wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
    return block.clientId;
  });
  const inspector = page.locator('.block-editor-block-inspector');
  const stylesTab = inspector.getByRole('tab', { name: 'Styles' });
  if (await stylesTab.count()) await stylesTab.click();
  await inspector.getByRole('button', { name: 'Eyebrow', exact: true }).click();
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const p = canvas.locator(`[data-block="${clientId}"]`);
  await expect(p).toHaveClass(/(^|\s)is-style-eyebrow(\s|$)/);
  await expect(p).toHaveClass(/(^|\s)fo-eyebrow(\s|$)/);
  expect(await p.evaluate((el) => getComputedStyle(el).textTransform)).toBe('uppercase');
});

/** A published page with a reveal group far below the fold. Returns its URL. */
async function revealPage(page) {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wp?.apiFetch);
  const id = await createEntity(page, 'pages', {
    title: 'e2e reveal',
    status: 'publish',
    content:
      '<!-- wp:spacer {"height":"2400px"} --><div style="height:2400px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->' +
      '<!-- wp:group {"className":"ish-reveal","layout":{"type":"default"}} --><div class="wp-block-group ish-reveal"><!-- wp:paragraph --><p>Revealed content</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
  });
  return page.evaluate((pid) => window.wp.apiFetch({ path: `/wp/v2/pages/${pid}?_fields=link` }).then((p) => p.link), id);
}

let revealUrl;
test.describe('scroll reveal', () => {
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    revealUrl = await revealPage(page);
    await page.close();
  });

  test('a below-the-fold reveal group gets fo-reveal, then is-in when scrolled into view', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'no-preference' });
    const page = await context.newPage();
    await page.goto(revealUrl);
    const group = page.locator('main .ish-reveal');
    await expect(group).toHaveAttribute('data-wp-interactive', 'ishot/reveal');
    await expect(group).toHaveClass(/(^|\s)fo-reveal(\s|$)/);
    await expect(group).not.toHaveClass(/(^|\s)is-in(\s|$)/);
    await group.scrollIntoViewIfNeeded();
    await expect(group).toHaveClass(/(^|\s)is-in(\s|$)/);
    await expect.poll(() => group.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
    await context.close();
  });

  test('under reduced motion it is shown at once (fo-reveal is-in before any scroll)', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    await page.goto(revealUrl);
    const group = page.locator('main .ish-reveal');
    await expect(group).toHaveClass(/(^|\s)fo-reveal(\s|$)/);
    await expect(group).toHaveClass(/(^|\s)is-in(\s|$)/);
    expect(await group.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
    await context.close();
  });

  test('without JavaScript the content is printed visible (no fo-reveal from the server)', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto(revealUrl);
    const group = page.locator('main .ish-reveal');
    await expect(group).toHaveText('Revealed content');
    await expect(group).not.toHaveClass(/fo-reveal/);
    await group.scrollIntoViewIfNeeded();
    expect(await group.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
    await expect(group).toBeVisible();
    await context.close();
  });
});
