// Task 2.5 and Task 3.0a on the wp-env dev site: ishot/founder (Founder.jsx:10-44 at eafae59). On its component fixture
// page /ishot-fixtures/founder/ the block shows the pending-biography state (D34 b): approved with the owner-supplied name,
// title and photo (data.js:40-45) and no biography, so the placeholder biography is muted and labelled with the
// "Placeholder biography." notice. In the post editor the block is offered in the inserter, is edited in place, saves
// valid, and keeps the placeholder styling and notice until it is approved; approved with an empty biography the canvas
// and the front end show the pending state and its notice; with a biography, neither. The editor test works on a temporary draft
// post whose title carries MARKER; beforeAll and afterAll delete every post carrying it (also one left by an
// interrupted run). Screenshots go to ISHOT_EVIDENCE_DIR when set, else to the test's output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/founder.spec.mjs --workers=1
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

const PAGE_URL = '/ishot-fixtures/founder/';
const MARKER = '[e2e task 2.5 founder]';
const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

// Deletes every post this spec made (any status), found by the marker in its title.
const removeDrafts = () =>
  wp(
    'eval',
    `foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 's' => '${MARKER}', 'search_columns' => array( 'post_title' ) ) ) as $id ) { if ( false !== strpos( get_the_title( $id ), '${MARKER}' ) ) { wp_delete_post( $id, true ); } }`
  );

test.beforeAll(() => {
  test.setTimeout(120_000);
  removeDrafts();
});

test.afterAll(() => {
  test.setTimeout(120_000);
  removeDrafts();
});

for (const width of [375, 1440]) {
  test(`at ${width} px the fixture shows the pending-biography state`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width, height: 900 });
    const response = await page.goto(PAGE_URL);
    expect(response.status(), `${PAGE_URL} exists (run component-fixtures-dev.php)`).toBe(200);
    const section = page.locator('main section:has(#founder-title)');
    await expect(section).toHaveAttribute('aria-labelledby', 'founder-title');
    await expect(section.locator('h2#founder-title')).toHaveText('Judah Darlington Lindah');
    await expect(section.locator('h2#founder-title')).not.toHaveClass(/\bish-placeholder\b/);
    await expect(section.locator('.ish-stack > p.small')).toHaveText('Founder');
    await expect(section.locator('.ish-stack > p.small')).toHaveClass(/\bfo-muted\b/);
    await expect(section.locator('p.body-lg')).toHaveClass(/\bish-placeholder\b/);
    await expect(section.locator('.fo-alert')).toHaveCount(1);
    await expect(section.locator('.fo-alert')).toContainText('Placeholder biography.');
    await expect(section.locator('.fo-img--ph')).toHaveCount(0);
    await expect(section.locator('.fo-img img')).toHaveAttribute('alt', 'Judah Darlington Lindah, Founder');
    await expect(section.getByRole('link', { name: 'Read our story' })).toHaveAttribute('href', '/about/');
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'no horizontal overflow').toBe(0);
    await section.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, `task-3.0a-${width}-founder-pending.png`);
  });
}

test.describe('editor', () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  async function blockState(page) {
    return page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      const block = be.getBlocks().find((b) => b.name === 'ishot/founder');
      const invalid = be.getClientIdsWithDescendants().map((cid) => be.getBlock(cid)).filter((b) => b && !b.isValid).map((b) => b.name);
      return { found: Boolean(block), attributes: block?.attributes, invalid };
    });
  }

  async function save(page) {
    await page.evaluate(() => window.wp.data.dispatch('core/editor').savePost());
    await page.waitForFunction(() => {
      const ed = window.wp.data.select('core/editor');
      return ! ed.isSavingPost() && ! ed.isEditedPostDirty();
    });
  }

  async function open(page, url) {
    await page.goto(url);
    await page.waitForFunction(() => window.wp?.data?.select('core/preferences') && window.wp?.blocks?.getBlockType('ishot/founder') && window.wp.data.select('core/editor')?.getCurrentPostType());
    await page.evaluate(() => {
      const prefs = window.wp.data.dispatch('core/preferences');
      prefs.set('core/edit-post', 'welcomeGuide', false);
      prefs.set('core', 'welcomeGuide', false);
    });
  }

  test('the founder is edited in place, saves valid, stays placeholder-styled until approved and shows the pending biography when approved without one', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);

    await open(page, '/wp-admin/post-new.php');
    const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().some((i) => i.name === 'ishot/founder'));
    expect(offered, 'a whole section: offered in the inserter').toBe(true);
    await page.evaluate((title) => {
      window.wp.data.dispatch('core/editor').editPost({ title });
      window.wp.data.dispatch('core/block-editor').insertBlocks(window.wp.blocks.createBlock('ishot/founder'));
    }, `${MARKER} draft`);

    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    const block = canvas.locator('[data-type="ishot/founder"]');
    const name = block.locator('h2[aria-label="Name"]');
    await expect(name).toHaveText("Founder's name", { timeout: 30000 });
    await expect(name).toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('p[aria-label="Biography"]')).toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('.fo-alert')).toContainText('Placeholder profile.');

    // Edit the name in place (test text, not business content).
    await name.click();
    await page.keyboard.press('ControlOrMeta+A');
    await page.keyboard.type('Test Person');
    await expect(name).toHaveText('Test Person');
    await expect(name, 'still a placeholder until approved').toHaveClass(/\bish-placeholder\b/);
    await save(page);
    const postId = await page.evaluate(() => window.wp.data.select('core/editor').getCurrentPostId());

    await open(page, `/wp-admin/post.php?post=${postId}&action=edit`);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    let state = await blockState(page);
    expect(state.found).toBe(true);
    expect(state.invalid, 'saved valid').toEqual([]);
    expect(state.attributes.name).toBe('Test Person');
    expect(state.attributes.status).toBe('placeholder');
    await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
    await expect(name).toHaveClass(/\bish-placeholder\b/);
    await block.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, 'task-2.5-editor-founder-placeholder.png');

    // Approve it in the inspector with an empty biography (Task 3.0a, D34 b): the profile's placeholder styling and
    // notice go; the biography stays muted with the "Placeholder biography." notice.
    const bio = block.locator('p[aria-label="Biography"]');
    const openInspector = async () => {
      await name.click();
      await page.evaluate(() => {
        const ui = window.wp.data.dispatch('core/edit-post');
        if (!window.wp.data.select('core/edit-post').isEditorSidebarOpened()) ui.openGeneralSidebar('edit-post/block');
      });
    };
    await openInspector();
    const approved = page.getByRole('checkbox', { name: 'Approved' });
    await expect(approved).not.toBeChecked();
    await approved.check();
    await bio.click();
    await page.keyboard.press('ControlOrMeta+A');
    await page.keyboard.press('Delete');
    await expect(bio).toHaveText('');
    await expect(name).not.toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('p[aria-label="Title"]')).toHaveClass(/\bfo-muted\b/);
    await expect(bio).toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('.fo-alert')).toHaveCount(1);
    await expect(block.locator('.fo-alert')).toContainText('Placeholder biography.');
    await save(page);

    await open(page, `/wp-admin/post.php?post=${postId}&action=edit`);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    state = await blockState(page);
    expect(state.invalid, 'saved valid').toEqual([]);
    expect(state.attributes.status).toBe('approved');
    expect(state.attributes.bio).toBe('');
    await expect(name).not.toHaveClass(/\bish-placeholder\b/);
    await expect(bio).toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('.fo-alert')).toContainText('Placeholder biography.');
    await expect(block.locator('.fo-alert')).not.toContainText('Placeholder profile.');
    await block.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, 'task-3.0a-editor-founder-pending.png');

    // The front end (the draft's preview) shows the same pending state.
    const front = await page.context().newPage();
    await front.goto(`/?p=${postId}&preview=true`);
    const section = front.locator('main section:has(#founder-title)');
    await expect(section.locator('h2#founder-title')).toHaveText('Test Person');
    await expect(section.locator('h2#founder-title')).not.toHaveClass(/\bish-placeholder\b/);
    await expect(section.locator('p.body-lg')).toHaveClass(/\bish-placeholder\b/);
    await expect(section.locator('.fo-alert')).toHaveCount(1);
    await expect(section.locator('.fo-alert')).toContainText('Placeholder biography.');
    await section.scrollIntoViewIfNeeded();
    await saveShot(front, testInfo, 'task-3.0a-front-founder-pending.png');
    await front.close();

    // With a biography (test text, not business content) neither the placeholder styling nor a notice remains.
    await bio.click();
    await page.keyboard.type('A test biography.');
    await expect(bio).not.toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('.fo-alert')).toHaveCount(0);
    await save(page);

    await open(page, `/wp-admin/post.php?post=${postId}&action=edit`);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    state = await blockState(page);
    expect(state.invalid, 'saved valid').toEqual([]);
    expect(state.attributes.status).toBe('approved');
    await expect(name).not.toHaveClass(/\bish-placeholder\b/);
    await expect(block.locator('.fo-alert')).toHaveCount(0);
    await block.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, 'task-2.5-editor-founder-approved.png');
  });
});
