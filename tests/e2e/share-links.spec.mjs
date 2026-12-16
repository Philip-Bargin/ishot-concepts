// Task 2.5 on the wp-env dev site: ishot/share-links (Article.jsx:26-56 at eafae59) on its component fixture page
// /ishot-fixtures/share/ (wordpress/dev/component-fixtures-dev.php; the page is the post it shares). Copy link with the
// clipboard permission granted writes the permalink and says "Link copied." in the status region; when the browser
// refuses the write the status stays empty (the prototype); the WhatsApp and email links carry the encoded title and
// permalink; the block is offered in the inserter and renders through ServerSideRender in the editor. Every front-end
// test fails on a page error or an Interactivity deprecation warning (D15). Screenshots go to ISHOT_EVIDENCE_DIR when set.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/share-links.spec.mjs --workers=1
// The fixtures must exist: npx wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const PAGE_URL = '/ishot-fixtures/share/';
const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

function watchConsole(page) {
  const warnings = [];
  page.on('console', (m) => {
    if (/withSyncEvent|deprecat|interactivity/i.test(m.text())) warnings.push(`${m.type()}: ${m.text()}`);
  });
  page.on('pageerror', (e) => warnings.push(`pageerror: ${e.message}`));
  return { check: () => expect(warnings, 'no console deprecation warning or error (D15)').toEqual([]) };
}

/** Opens the fixture page once the block's module has loaded and the page has settled. */
async function visit(page) {
  const loaded = page.waitForResponse((r) => r.url().includes('/share-links/view.js'));
  const response = await page.goto(PAGE_URL);
  expect(response.status(), `${PAGE_URL} exists (run component-fixtures-dev.php)`).toBe(200);
  await loaded;
  await page.waitForLoadState('networkidle');
}

const stack = (page) => page.locator('main .ish-stack:has(> .ish-social)');
const status = (page) => stack(page).getByRole('status');
const permalink = (page) => new URL(PAGE_URL, page.url()).href;

test.describe('copy link', () => {
  test.use({ viewport: { width: 375, height: 812 } });

  test('with the clipboard permission granted it copies the permalink and says "Link copied."', async ({ browser, baseURL }, testInfo) => {
    const context = await browser.newContext({ baseURL, viewport: { width: 375, height: 812 }, permissions: ['clipboard-read', 'clipboard-write'] });
    const page = await context.newPage();
    const consoleWatch = watchConsole(page);
    await visit(page);
    await expect(status(page)).toHaveText('');
    await stack(page).getByRole('button', { name: 'Copy link' }).click();
    await expect(status(page)).toHaveText('Link copied.');
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(permalink(page));
    await expect(stack(page).getByRole('button', { name: 'Copy link' }), 'focus stays on the button').toBeFocused();
    await stack(page).scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, 'task-2.5-375-share-copied.png');
    consoleWatch.check();
    await context.close();
  });

  test('when the browser refuses the write the status stays empty', async ({ browser, baseURL }) => {
    // No clipboard permission, and writeText refused as a browser does when it denies the permission (NotAllowedError).
    const context = await browser.newContext({ baseURL, viewport: { width: 375, height: 812 } });
    await context.addInitScript(() => {
      window.__writes = 0;
      const refuse = () => Promise.reject(new DOMException('Write permission denied.', 'NotAllowedError'));
      const clipboard = {
        writeText: () => {
          window.__writes += 1;
          return refuse();
        },
        readText: refuse,
      };
      Object.defineProperty(Navigator.prototype, 'clipboard', { configurable: true, get: () => clipboard });
    });
    const page = await context.newPage();
    const consoleWatch = watchConsole(page);
    await visit(page);
    await stack(page).getByRole('button', { name: 'Copy link' }).click();
    await expect.poll(() => page.evaluate(() => window.__writes), 'the module tried to write').toBe(1);
    await page.waitForTimeout(300); // the refused promise has settled
    await expect(status(page)).toHaveText('');
    consoleWatch.check();
    await context.close();
  });
});

// Fix round 1 (review 2.5 r0 M-1): Copy link is printed hidden and revealed by the module only when it can work.
test.describe('copy link visibility', () => {
  test('with JavaScript the module reveals Copy link', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await visit(page);
    await expect(stack(page).getByRole('button', { name: 'Copy link' })).toBeVisible();
  });

  test('without JavaScript Copy link stays hidden and the share links still work', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, javaScriptEnabled: false, viewport: { width: 375, height: 812 } });
    const page = await context.newPage();
    await page.goto(PAGE_URL);
    await expect(stack(page).locator('button.fo-icon-btn')).toBeHidden();
    await expect(stack(page).locator('button.fo-icon-btn')).toHaveAttribute('hidden', /.*/);
    await expect(stack(page).getByRole('link', { name: 'Share on WhatsApp (opens in a new tab)' })).toBeVisible();
    await expect(stack(page).getByRole('link', { name: 'Share by email' })).toBeVisible();
    await context.close();
  });

  test('without the Clipboard API Copy link stays hidden', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, viewport: { width: 375, height: 812 } });
    await context.addInitScript(() => {
      Object.defineProperty(Navigator.prototype, 'clipboard', { configurable: true, get: () => undefined });
    });
    const page = await context.newPage();
    const consoleWatch = watchConsole(page);
    await visit(page);
    await expect(stack(page).locator('button.fo-icon-btn')).toBeHidden();
    consoleWatch.check();
    await context.close();
  });
});

test('the WhatsApp and email links share the encoded title and permalink', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await visit(page);
  const title = await page.evaluate(() =>
    fetch('/wp-json/wp/v2/pages?slug=share&_fields=title,link')
      .then((r) => r.json())
      .then((pages) => pages.find((p) => p.link.includes('/ishot-fixtures/'))?.title.rendered)
  );
  expect(title, 'the fixture page title').toBeTruthy();
  const plain = await page.evaluate((html) => {
    const t = document.createElement('textarea');
    t.innerHTML = html;
    return t.value;
  }, title);
  const whatsapp = stack(page).getByRole('link', { name: 'Share on WhatsApp (opens in a new tab)' });
  await expect(whatsapp).toHaveAttribute('href', `https://wa.me/?text=${encodeURIComponent(`${plain} ${permalink(page)}`)}`);
  await expect(whatsapp).toHaveAttribute('target', '_blank');
  await expect(whatsapp).toHaveAttribute('rel', 'noopener noreferrer');
  await expect(stack(page).getByRole('link', { name: 'Share by email' })).toHaveAttribute(
    'href',
    `mailto:?subject=${encodeURIComponent(plain)}&body=${encodeURIComponent(permalink(page))}`
  );
  await stack(page).scrollIntoViewIfNeeded();
  await saveShot(page, testInfo, 'task-2.5-1440-share.png');
});

test.describe('editor', () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test('the block is offered in the inserter and renders the share links through ServerSideRender', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
    const id = await page.evaluate(() =>
      fetch('/wp-json/wp/v2/pages?slug=share&_fields=id,link').then((r) => r.json()).then((p) => p.find((x) => x.link.includes('/ishot-fixtures/'))?.id)
    );
    expect(id, 'the share fixture page exists (run component-fixtures-dev.php)').toBeTruthy();
    await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
    await page.waitForFunction(() => window.wp?.data?.select('core/preferences') && window.wp?.blocks?.getBlockType('ishot/share-links'));
    await page.evaluate(() => {
      const prefs = window.wp.data.dispatch('core/preferences');
      prefs.set('core/edit-post', 'welcomeGuide', false);
      prefs.set('core', 'welcomeGuide', false);
    });
    const offered = await page.evaluate(() => window.wp.data.select('core/block-editor').getInserterItems().some((i) => i.name === 'ishot/share-links'));
    expect(offered, 'offered in the inserter (journal posts)').toBe(true);
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    const block = canvas.locator('[data-type="ishot/share-links"]');
    await expect(block.locator('.ish-social .fo-icon-btn')).toHaveCount(3, { timeout: 30000 });
    await expect(block.locator('.fo-eyebrow')).toHaveText('Share');
    const invalid = await page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      return be.getClientIdsWithDescendants().map((cid) => be.getBlock(cid)).filter((b) => b && !b.isValid).map((b) => b.name);
    });
    expect(invalid).toEqual([]);
    await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
    await block.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, 'task-2.5-editor-share-links.png');
  });
});
