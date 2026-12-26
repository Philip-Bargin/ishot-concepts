// Phase 3e Task 2 on the wp-env dev site (admin / password): the four booking blocks are offered in the inserter, can be
// inserted, moved, saved and opened again without a validation error, and their view modules load on the page without an error.
// Makes one draft page and deletes it.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-blocks.spec.mjs --workers=1
import { execSync } from 'node:child_process';
import { test, expect } from '@playwright/test';
import { isLeftPage } from './left-page.mjs';

const BLOCKS = ['ishot/booking-flow', 'ishot/my-bookings', 'ishot/manage-booking', 'ishot/contact-form'];
const TITLES = ['Booking form', 'My bookings', 'Manage booking', 'Contact form'];
const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

const wp = (args) => execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();

let draft = null;

async function openEditor(page, url) {
  await page.goto(url);
  await page.waitForFunction(() => window.wp?.data?.select('core/preferences') && window.wp.data.select('core/editor')?.getCurrentPostId());
  await page.evaluate(() => {
    const prefs = window.wp.data.dispatch('core/preferences');
    prefs.set('core/edit-post', 'welcomeGuide', false);
    prefs.set('core', 'welcomeGuide', false);
    prefs.set('core', 'enableChoosePatternModal', false);
  });
}

const blocks = (page) => page.evaluate(() => window.wp.data.select('core/block-editor').getBlocks().map((b) => [b.name, b.isValid]));

test.afterEach(() => {
  if (draft) wp(`post delete ${draft} --force`);
  draft = null;
});

test('the four blocks are inserted, moved, saved and opened again valid, and load on the page', async ({ page, baseURL, browserName }) => {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/);

  const client = []; // The editor shows placeholders: it never asks the booking API.
  page.on('request', (r) => /\/ishot\/v1\/|rest_route=(%2F|\/)ishot(%2F|\/)v1/.test(r.url()) && client.push(r.url()));
  await openEditor(page, '/wp-admin/post-new.php?post_type=page');
  const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().map((i) => i.name));
  expect(offered).toEqual(expect.arrayContaining(BLOCKS));
  draft = await page.evaluate(async (names) => {
    const { dispatch, select } = window.wp.data;
    dispatch('core/editor').editPost({ title: 'Task 2 booking blocks (test)' });
    await dispatch('core/block-editor').insertBlocks(names.map((n) => window.wp.blocks.createBlock(n)));
    await dispatch('core/editor').savePost();
    return select('core/editor').didPostSaveRequestSucceed() ? select('core/editor').getCurrentPostId() : null;
  }, BLOCKS);
  expect(draft).toBeTruthy();

  await openEditor(page, `/wp-admin/post.php?post=${draft}&action=edit`);
  await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
  expect(await blocks(page)).toEqual(BLOCKS.map((n) => [n, true]));
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  for (const title of TITLES) await expect(canvas.locator('.components-placeholder__label', { hasText: title })).toBeVisible();
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);

  // Moved and saved: valid in the new order.
  const moved = [...BLOCKS.slice(1), BLOCKS[0]];
  expect(await page.evaluate(async () => {
    const { dispatch, select } = window.wp.data;
    const editor = select('core/block-editor');
    const first = editor.getBlockOrder()[0];
    if (!editor.canMoveBlock(first)) return false;
    await dispatch('core/block-editor').moveBlockToPosition(first, '', '', 3);
    await dispatch('core/editor').savePost();
    return select('core/editor').didPostSaveRequestSucceed();
  })).toBe(true);
  await openEditor(page, `/wp-admin/post.php?post=${draft}&action=edit`);
  await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
  expect(await blocks(page)).toEqual(moved.map((n) => [n, true]));
  expect(client).toEqual([]);

  const problems = [];
  const modules = [];
  page.on('pageerror', (e) => isLeftPage(browserName, baseURL, e.message) || problems.push(String(e)));
  page.on('console', (m) => m.type() === 'error' && !isLeftPage(browserName, baseURL, m.text()) && problems.push(m.text()));
  page.on('response', (r) => r.url().includes('/ishot-booking/build/blocks/') && modules.push(`${r.status()} ${r.url().match(/blocks\/([^?]+)/)[1]}`));
  await page.goto(`/?page_id=${draft}&preview=true`, { waitUntil: 'load' });
  for (const name of BLOCKS) await expect(page.locator(`[data-wp-interactive="${name}"]`)).toHaveCount(1);
  expect(modules.sort()).toEqual(BLOCKS.map((n) => `200 ${n.slice(6)}/view.js`).sort());
  expect(problems).toEqual([]);
});
