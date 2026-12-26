// Task 3.3a (and 3.3b: Creative direction): the About and Services pages (src/pages/About.jsx, Services.jsx at eafae59), on the wp-env dev site after
// `wp ishot-theme setup --user=admin` filled them with the `about` and `services` patterns (template page-sections).
// Front end: the prototype's sections in order, one h1, the About media band photo loaded first. Post editor, as an
// editor-role user (D6 contentOnly): each page opens valid, its sections can be neither moved nor removed, and their
// copy stays editable. Nothing is saved.
// Named screenshots go to ISHOT_EVIDENCE_DIR when it is set (review evidence), else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const wp = (args) => execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();
const last = (out) => out.split('\n').pop().trim();

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;
const EDITOR = { login: 'e2e-editor-33a', password: 'e2e-editor-33a-pass' };

test.use({ viewport: { width: 1440, height: 900 } });

const ids = {};
test.beforeAll(() => {
  for (const slug of ['about', 'services', 'creative-direction']) ids[slug] = Number(last(wp(`post list --post_type=page --name=${slug} --field=ID`)));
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

const PAGES = {
  about: {
    path: '/about/',
    title: 'Rooted in Monrovia, made to last',
    // section/div: the title, the media band (a div, About.jsx:18), story, values, CTA.
    order: ['section.ish-title', 'div.ish-media-band', 'section[story-title]', 'section[values-title]', 'section[cta-title]'],
    heading: 'Capturing emotion, identity & legacy',
    top: Array(5).fill(['core/group', 'contentOnly']),
    ready: 'h1.fo-h1',
  },
  services: {
    path: '/services/',
    title: 'Our services',
    order: ['section.ish-title', 'section[Featured services]', 'section[details-title]', 'section[process-title]', 'section[cta-title]'],
    heading: 'Our process',
    top: Array(5).fill(['core/group', 'contentOnly']),
    ready: 'h1.fo-h1',
  },
  // Task 3.3b. The hero is a block (its h1 in the hero), then the process, featured concepts and CTA sections.
  'creative-direction': {
    path: '/creative-direction/',
    title: 'Ideas, directed into images',
    order: ['section.fo-hero', 'section[process-title]', 'section[concepts-title]', 'section[cta-title]'],
    heading: 'Featured concepts',
    top: [['ishot/hero-slideshow', null], ...Array(3).fill(['core/group', 'contentOnly'])],
    ready: '[data-type="ishot/project-cards"] .fo-card',
  },
};

async function logIn(page, user, password) {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', user);
  await page.fill('#user_pass', password);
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

for (const [slug, spec] of Object.entries(PAGES)) {
  test(`${slug}: the front end prints the prototype sections in order with one h1`, async ({ page }, testInfo) => {
    await page.goto(spec.path);
    const order = await page.evaluate(() =>
      [...document.querySelectorAll('main#main > .wp-block-post-content > *, main#main > *:not(.wp-block-post-content)')]
        .filter((el) => el.matches('section, div.ish-media-band'))
        .map((el) => {
          const tag = el.tagName.toLowerCase();
          if (el.classList.contains('ish-title')) return `${tag}.ish-title`;
          if (el.classList.contains('ish-media-band')) return `${tag}.ish-media-band`;
          if (el.classList.contains('fo-hero')) return `${tag}.fo-hero`;
          return `${tag}[${el.getAttribute('aria-labelledby') || el.getAttribute('aria-label')}]`;
        })
    );
    expect(order).toEqual(spec.order);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('main#main h1')).toHaveText(spec.title);
    await saveShot(page, testInfo, `${slug}-front-end-1440.png`);
  });
}

test('creative-direction: the hero and the CTA start a concept with the imported s4 service; the concepts link to the projects', async ({ page }) => {
  // The service the importer wrote under service:s4 (a draft on the dev site), by its import key (Importer::KEY_META).
  const s4 = Number(last(wp('post list --post_type=ishot_service --post_status=any --meta_key=_ishot_import_key --meta_value=service:s4 --field=ID')));
  expect(s4).toBeGreaterThan(0);
  await page.goto('/creative-direction/');
  await expect(page.locator('main section.fo-hero a.fo-btn--primary')).toHaveAttribute('href', `/book/?service=${s4}`);
  await expect(page.locator('main section[aria-labelledby="cta-title"] a.fo-btn--primary')).toHaveAttribute('href', `/book/?service=${s4}`);
  const cards = page.locator('main section[aria-labelledby="concepts-title"] a.fo-card');
  await expect(cards).toHaveCount(2);
  await expect(cards.locator('.fo-card__title')).toHaveText(['Birthday call concept', 'Studio portrait series']);
  await expect(cards.first()).toHaveAttribute('href', /\/work\/birthday-call-concept\/$/);
});

test('about: the media band photo loads first, full width; the story photo is not prioritised', async ({ page }) => {
  await page.goto('/about/');
  const band = page.locator('main .ish-media-band img');
  await expect(band).toHaveCount(1);
  await expect(band).toHaveAttribute('sizes', '100vw');
  await expect(band).toHaveAttribute('fetchpriority', 'high');
  await expect(band).toHaveAttribute('loading', 'eager');
  await expect(page.locator('main section[aria-labelledby="story-title"] figure.ish-r-tall img')).not.toHaveAttribute('fetchpriority', 'high');
});

for (const [slug, spec] of Object.entries(PAGES)) {
  test(`${slug}: an editor opens it valid; sections cannot be moved or removed; copy stays editable`, async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await logIn(page, EDITOR.login, EDITOR.password);
    await page.goto(`/wp-admin/post.php?post=${ids[slug]}&action=edit`);
    await dismissGuides(page);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    await expect(canvas.locator(spec.ready).first()).toBeVisible({ timeout: 30000 });

    const state = await page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      const invalid = be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b && !b.isValid).map((b) => b.name);
      const top = be.getBlockOrder().map((id) => ({
        name: be.getBlockName(id),
        lock: be.getBlockAttributes(id).templateLock ?? null,
        move: be.canMoveBlock(id),
        remove: be.canRemoveBlock(id),
      }));
      return { invalid, top };
    });
    expect(state.invalid).toEqual([]);
    await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
    await expect(page.getByText(UNSUPPORTED)).toHaveCount(0);
    expect(state.top.map((b) => [b.name, b.lock])).toEqual(spec.top);
    expect(state.top.map((b) => [b.move, b.remove]), 'D6: no section can be moved or removed').toEqual(spec.top.map(() => [false, false]));

    // A first-visit modal for the new user (the welcome guide) is closed before typing.
    const modal = page.locator('.components-modal__frame');
    await modal.first().waitFor({ timeout: 5000 }).catch(() => {}); // It can open some time after the blocks.
    if (await modal.count()) {
      testInfo.annotations.push({ type: 'modal closed', description: (await modal.first().getAttribute('aria-label')) ?? '' });
      await page.keyboard.press('Escape');
      await expect(modal).toHaveCount(0);
    }

    // The copy is content: an editor types into a section heading.
    const found = canvas.getByRole('document', { name: /heading/i }).filter({ hasText: spec.heading }).first();
    const heading = canvas.locator(`[data-block="${await found.getAttribute('data-block')}"]`);
    await heading.click();
    await heading.focus();
    await expect(heading).toBeFocused();
    await page.keyboard.press('ControlOrMeta+End'); // the end of the text, not of a wrapped line
    await page.keyboard.type(' (edited)');
    await expect(heading).toHaveText(`${spec.heading} (edited)`);
    expect(await page.evaluate(() => window.wp.data.select('core/editor').isEditedPostDirty())).toBe(true);
    await saveShot(page, testInfo, `${slug}-post-editor-editor-role.png`);
    // Nothing is saved: the test leaves the editor with the change unsaved.
  });
}
