// Task 2.1b on the wp-env dev site (admin / password): the theme's block styles in the post editor, and the
// @ishot/reveal module on the front end. Posts and pages made here are drafts/throwaways created through the
// editor's own data API (no shell quoting) and deleted with wp-cli in afterAll. Screenshots go to
// ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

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
  ['core/image', 'is-style-tall', ['fo-img', 'ish-r-tall']],
  ['core/image', 'is-style-wide', ['fo-img', 'ish-r-wide']],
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
  const link = canvas.locator('[data-type="core/button"].is-style-text .wp-block-button__link').first();
  const box = await link.evaluate((a) => {
    const cs = getComputedStyle(a);
    return { bg: cs.backgroundColor, top: cs.paddingTop, bottom: cs.borderBottomStyle, left: cs.borderLeftStyle };
  });
  expect(box).toEqual({ bg: 'rgba(0, 0, 0, 0)', top: '0px', bottom: 'solid', left: 'none' });
  // Image ratios come from the design system (fo-img aspect-ratio with the ish-r-* ratio token).
  const ratios = await canvas.locator('[data-type="core/image"].fo-img').evaluateAll((els) => els.map((e) => getComputedStyle(e).aspectRatio));
  expect(ratios.slice(0, 3)).toEqual(['4 / 5', '4 / 3', '1 / 1']);
}

/** Fix round 1 (M1, M2, M9): the canvas shows the strip crops and the focal points the front end prints. */
async function expectImagesAsOnTheFrontEnd(page, canvas, media) {
  // M1: each strip image gets the strip figure classes, the middle one of five the tall ratio.
  const strip = canvas.locator('[data-type="core/gallery"].ish-strip [data-type="core/image"]');
  await expect(strip).toHaveCount(5);
  const stripRatios = await strip.evaluateAll((els) => els.map((e) => [e.classList.contains('fo-img'), getComputedStyle(e).aspectRatio]));
  expect(stripRatios).toEqual([[true, '1 / 2'], [true, '1 / 2'], [true, '2 / 3'], [true, '1 / 2'], [true, '1 / 2']]);
  // M9: every styled image fills its ratio frame (core's editor wrapper must not leave it at its natural height).
  const fills = await canvas.locator('[data-type="core/image"].fo-img').evaluateAll((els) =>
    els.map((fig) => {
      const f = fig.getBoundingClientRect();
      const i = fig.querySelector('img').getBoundingClientRect();
      return { fig: [f.x, f.y, f.width, f.height].map(Math.round), img: [i.x, i.y, i.width, i.height].map(Math.round) };
    })
  );
  expect(fills).toHaveLength(10);
  // Task 3.3a: the About ratios, from the design tokens (--ratio-tall, --ratio-wide).
  const ratio = (style) => canvas.locator(`[data-type="core/image"].${style}`).first().evaluate((e) => getComputedStyle(e).aspectRatio);
  expect([await ratio('is-style-tall'), await ratio('is-style-wide')]).toEqual(['2 / 3', '21 / 9']);
  for (const { fig, img } of fills) {
    for (let k = 0; k < 4; k++) expect(Math.abs(fig[k] - img[k]), `img box ${img} fills figure box ${fig}`).toBeLessThanOrEqual(1);
  }
  // M2: the image takes its attachment's focus as object-position, as the front end's inline style does.
  const focus = await page.evaluate((ids) => window.wp.apiFetch({ path: `/wp/v2/media?include=${ids.join(',')}&_fields=id,meta` }), media.map((m) => m.id));
  const byId = Object.fromEntries(focus.map((m) => [m.id, m.meta?.focus || '50% 50%']));
  expect(Object.values(byId).some((f) => f !== '50% 50%'), 'at least one test photo has a focus').toBe(true);
  // The attachment record loads asynchronously in the editor, so poll until every image shows its focus.
  // The canvas img has no wp-image-N class: the attachment id comes from the block's attributes (data-block = clientId).
  const mismatches = async () => {
    const shown = await canvas.locator('[data-type="core/image"].fo-img').evaluateAll((figs) => figs.map((f) => [f.dataset.block, getComputedStyle(f.querySelector('img')).objectPosition]));
    const ids = await page.evaluate((clientIds) => clientIds.map((c) => window.wp.data.select('core/block-editor').getBlockAttributes(c)?.id), shown.map(([c]) => c));
    return shown.map(([, position], k) => [ids[k], position]).filter(([id, position]) => !id || position !== (byId[id] || '50% 50%'));
  };
  await expect.poll(mismatches, { message: 'canvas object-position equals the attachment focus' }).toEqual([]);
}

/** Fix round 1 (I1): a text button in a band stays on-band (app.css .fo-band .fo-btn--text), at rest and on hover. */
async function expectBandTextButtonOnBand(root) {
  const band = root.locator('.fo-band:has(.is-style-text)').first();
  const link = band.locator('.is-style-text > .wp-block-button__link');
  const onBand = await band.evaluate((el) => getComputedStyle(el).color);
  const background = await band.evaluate((el) => getComputedStyle(el).backgroundColor);
  expect(onBand).not.toBe(background);
  // Polled: the link's colour transition (theme.css, duration-fast) runs after a theme switch.
  await expect.poll(() => link.evaluate((a) => getComputedStyle(a).color), 'text button colour').toBe(onBand);
  await link.hover();
  await expect.poll(() => link.evaluate((a) => getComputedStyle(a).color), 'text button hover colour').toBe(onBand);
  const heading = band.locator('h2:not(.ish-placeholder)').first();
  if (await heading.count()) expect(await heading.evaluate((h) => getComputedStyle(h).color), 'band heading colour').toBe(onBand);
}

test('each block style shows its design-system class on the canvas element and stays valid after a reload', async ({ page }, testInfo) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('core/paragraph') && window.wp.apiFetch && window.wp.data.select('core/editor')?.getCurrentPostType());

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
      createBlock('core/group', { tagName: 'section', className: 'fo-section is-style-band' }, [
        createBlock('core/paragraph', { content: 'What we do' }),
        createBlock('core/heading', { content: 'Our services', level: 2 }),
        createBlock('core/buttons', {}, [createBlock('core/button', { text: 'Back to home', url: '/', className: 'is-style-text' })]),
      ]),
      createBlock('core/group', { tagName: 'section', className: 'fo-section is-style-mist' }, [createBlock('core/paragraph', { content: 'Recent work' })]),
      image(photos[0], 'is-style-portrait'),
      image(photos[1], 'is-style-landscape'),
      image(photos[2], 'is-style-square'),
      image(photos[3], 'is-style-tall'),
      image(photos[4], 'is-style-wide'),
      createBlock('core/gallery', { linkTo: 'none', className: 'is-style-strip' }, photos.map((p) => image(p))),
      createBlock('core/post-terms', { term: 'category', className: 'is-style-eyebrow' }),
    ]);
  }, media);

  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await expectStylesOnCanvas(canvas);
  await expectImagesAsOnTheFrontEnd(page, canvas, media);
  await expectBandTextButtonOnBand(canvas);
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

  // Fix round 1: the same checks after the reload, and the band in Night (the canvas document's data-theme).
  await expectImagesAsOnTheFrontEnd(page, reloaded, media);
  await expectBandTextButtonOnBand(reloaded);
  await reloaded.locator('html').evaluate((html) => { html.dataset.theme = 'dark'; });
  await expectBandTextButtonOnBand(reloaded);
  await reloaded.locator('html').evaluate((html) => { html.dataset.theme = 'light'; });
  // I2: the saved post has a category, so post-terms prints a term link: the muted eyebrow, no underline.
  const terms = reloaded.locator('[data-type="core/post-terms"].fo-eyebrow');
  const term = terms.locator('a').first();
  await expect(term).toBeVisible();
  const eyebrow = await terms.first().evaluate((el) => getComputedStyle(el).color);
  expect(await term.evaluate((a) => [getComputedStyle(a).color, getComputedStyle(a).textDecorationLine])).toEqual([eyebrow, 'none']);

  // M9 evidence: the styled images and the strip, scrolled into view.
  await reloaded.locator('[data-type="core/image"].is-style-portrait').scrollIntoViewIfNeeded();
  await reloaded.locator('[data-type="core/image"].is-style-portrait').evaluate((el) => el.scrollIntoView({ block: 'start' }));
  await saveShot(page, testInfo, 'post-editor-block-styles-r1-images.png');
  await reloaded.locator('[data-type="core/gallery"].ish-strip').evaluate((el) => el.scrollIntoView({ block: 'center' }));
  await saveShot(page, testInfo, 'post-editor-block-styles-r1.png');
});

test('the strip style tells the owner its five-photo design and that alt text is not used (fix round 1, M3)', async ({ page }) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('core/gallery') && window.wp.data.select('core/editor')?.getCurrentPostType());
  await page.evaluate(() => {
    const block = window.wp.blocks.createBlock('core/gallery', { linkTo: 'none', className: 'is-style-strip' });
    window.wp.data.dispatch('core/block-editor').insertBlocks([block]);
    window.wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
    window.wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
  });
  const inspector = page.locator('.block-editor-block-inspector');
  const settingsTab = inspector.getByRole('tab', { name: 'Settings' });
  if (await settingsTab.count()) await settingsTab.click();
  const help = inspector.locator('.ishot-strip-help');
  await expect(help).toContainText('five photos');
  await expect(help).toContainText('alt text is not used');
});

test('a registered style is offered in the block inspector and applying it adds the class on the canvas', async ({ page }) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp?.blocks?.getBlockType('core/paragraph') && window.wp.data.select('core/editor')?.getCurrentPostType());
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

/** A published page with a band (heading, placeholder heading, text button) and a post-terms eyebrow. Returns its URL. */
async function bandPage(page) {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wp?.apiFetch);
  const id = await createEntity(page, 'pages', {
    title: 'e2e band styles',
    status: 'publish',
    content:
      '<!-- wp:group {"tagName":"section","className":"fo-section is-style-band","layout":{"type":"default"}} --><section class="wp-block-group fo-section is-style-band">' +
      '<!-- wp:heading --><h2 class="wp-block-heading">Our services</h2><!-- /wp:heading -->' +
      '<!-- wp:heading {"className":"ish-placeholder"} --><h2 class="wp-block-heading ish-placeholder">Placeholder</h2><!-- /wp:heading -->' +
      '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"className":"is-style-text"} --><div class="wp-block-button is-style-text"><a class="wp-block-button__link wp-element-button" href="/">Back to home</a></div><!-- /wp:button --></div><!-- /wp:buttons -->' +
      '</section><!-- /wp:group -->' +
      '<!-- wp:query {"queryId":7,"query":{"perPage":1,"postType":"post","order":"desc","orderBy":"date","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-terms {"term":"category","className":"is-style-eyebrow"} /--><!-- /wp:post-template --></div><!-- /wp:query -->',
  });
  return page.evaluate((pid) => window.wp.apiFetch({ path: `/wp/v2/pages/${pid}?_fields=link` }).then((p) => p.link), id);
}

/** A context whose pages start in the given theme (the stored Night choice the head script reads). */
async function themedPage(browser, theme, url) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await context.addInitScript((t) => {
    try {
      localStorage.setItem('ishot-theme', t);
    } catch (e) {
      /* storage blocked: the page stays light */
    }
  }, theme);
  const page = await context.newPage();
  await page.goto(url);
  await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
  return { context, page };
}

let bandUrl;
test.describe('band and eyebrow colours on the front end (fix round 1)', () => {
  test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    bandUrl = await bandPage(page);
    await page.close();
  });

  for (const theme of ['light', 'dark']) {
    test(`a text button and a heading in a band are on-band and pass axe colour contrast (${theme})`, async ({ browser }) => {
      const { context, page } = await themedPage(browser, theme, bandUrl);
      await expectBandTextButtonOnBand(page.locator('main'));
      // M6: the band heading rule yields to a class colour, and does not depend on stylesheet order.
      const band = page.locator('main .fo-band');
      const colours = () =>
        band.evaluate((el) => [
          getComputedStyle(el).color,
          getComputedStyle(el.querySelector('h2:not(.ish-placeholder)')).color,
          getComputedStyle(el.querySelector('h2.ish-placeholder')).color,
        ]);
      const before = await colours();
      expect(before[1]).toBe(before[0]);
      expect(before[2]).not.toBe(before[0]);
      await page.evaluate(() => {
        const theme = document.getElementById('ishot-theme-css');
        const global = document.getElementById('global-styles-inline-css');
        global.parentNode.insertBefore(theme, global);
      });
      expect(await page.evaluate(() => document.getElementById('ishot-theme-css').nextElementSibling.id)).toBe('global-styles-inline-css');
      expect(await colours(), 'same colours with theme.css printed before the global styles').toEqual(before);
      // The placeholder heading is the contrived class-colour case above, not content: left out of the contrast scan.
      const axe = await new AxeBuilder({ page }).include('main .fo-band').exclude('.ish-placeholder').withRules(['color-contrast']).analyze();
      expect(axe.violations).toEqual([]);
      await context.close();
    });

    test(`a post-terms eyebrow reads as the muted eyebrow at rest, on hover and on focus (${theme})`, async ({ browser }) => {
      const { context, page } = await themedPage(browser, theme, bandUrl);
      const wrapper = page.locator('main .wp-block-post-terms.fo-eyebrow');
      const term = wrapper.locator('a').first();
      const muted = await wrapper.evaluate((el) => getComputedStyle(el).color);
      const look = () => term.evaluate((a) => [getComputedStyle(a).color, getComputedStyle(a).textDecorationLine]);
      expect(await look()).toEqual([muted, 'none']);
      await term.hover();
      await expect.poll(look).toEqual([muted, 'none']);
      await page.mouse.move(0, 0);
      await term.focus();
      await expect(term).toBeFocused();
      expect(await look()).toEqual([muted, 'none']);
      expect(await term.evaluate((a) => getComputedStyle(a).outlineStyle), 'the focus outline is kept').not.toBe('none');
      const axe = await new AxeBuilder({ page }).include('main .wp-block-post-terms').withRules(['color-contrast']).analyze();
      expect(axe.violations).toEqual([]);
      await context.close();
    });
  }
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
