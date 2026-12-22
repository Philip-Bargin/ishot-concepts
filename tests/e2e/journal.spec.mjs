// Task 3.5a on the wp-env dev site: the journal (templates/home.html and archive.html, src/pages/Journal.jsx at eafae59)
// with the prototype's sample posts. Checks: the featured post and the cards; the filter chips are links with
// aria-current, with and without JavaScript; the newsletter shell sends nothing and shows its status, with and without
// JavaScript; a card is one keyboard stop; both templates open in the Site Editor with every block valid.
// The sample posts exist only while wordpress/dev/page-fixtures-dev.php run is in effect: when they are missing,
// beforeAll runs it and afterAll runs remove.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/journal.spec.mjs --workers=1
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });
const WP_ENV = createRequire(import.meta.url).resolve('@wordpress/env/bin/wp-env');
const wp = (...args) =>
  execFileSync(process.execPath, [WP_ENV, 'run', 'cli', 'wp', ...args], { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();
const pageFixtures = (mode) => wp('eval-file', 'wp-content/ishot-dev/page-fixtures-dev.php', mode);

const FIRST = '/journal/what-to-wear-for-your-portrait-session/';
const TITLE = 'What to wear for your portrait session';
const STATUS = 'Prototype: nothing was sent. Newsletter sign-up arrives in a later phase.';
const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

test.use({ viewport: { width: 1440, height: 900 } });

let created = false;
test.beforeAll(async ({ request }) => {
  test.setTimeout(120_000);
  if ((await request.get(FIRST)).status() !== 200) {
    created = true; // first, so a run that fails part-way is removed too
    pageFixtures('run');
  }
});
test.afterAll(() => {
  test.setTimeout(120_000);
  if (created) pageFixtures('remove');
});

const cards = (page) => page.locator('main a.fo-card h3');
const current = (page) => page.locator('main .fo-filters a[aria-current="page"]');

test('the journal shows the featured post, then the others as whole-card links', async ({ page }, testInfo) => {
  const response = await page.goto('/journal/');
  expect(response.status()).toBe(200);
  await expect(page).toHaveTitle('Journal · iShot Concept');
  await expect(page.locator('h1')).toHaveText(['Stories & guides']);
  const featured = page.getByRole('region', { name: TITLE });
  await expect(featured.locator('.fo-alert')).toHaveText('Sample content. These posts show how the journal looks.');
  await expect(featured.getByRole('link', { name: `Read the guide : ${TITLE}` })).toHaveAttribute('href', new RegExp(`${FIRST}$`));
  await expect(cards(page)).toHaveText(['How to prepare for a studio session', 'Behind the birthday call concept', 'Planning your graduation photos']);

  // One link per card, reached by a single Tab each (the prototype's whole-card links).
  const list = page.locator('main a.fo-card');
  await page.locator('main .fo-filters a').last().focus();
  for (let i = 0; i < 3; i += 1) {
    await page.keyboard.press('Tab');
    await expect(list.nth(i)).toBeFocused();
  }
  await saveShot(page, testInfo, 'journal-card-focused.png');
  await page.keyboard.press('Enter');
  await page.waitForURL('**/journal/planning-your-graduation-photos/');
});

for (const javaScriptEnabled of [true, false]) {
  test.describe(`JavaScript ${javaScriptEnabled ? 'on' : 'off'}`, () => {
    test.use({ javaScriptEnabled });

    test('the chips are links to the category archives and mark the shown one', async ({ page }) => {
      await page.goto('/journal/');
      const chips = page.getByRole('group', { name: 'Filter posts by category' }).getByRole('link');
      await expect(chips).toHaveText(['All', 'Guides', 'Behind the scenes']);
      await expect(current(page)).toHaveText(['All']);
      await chips.nth(1).click();
      await page.waitForURL('**/journal/category/guides/');
      await expect(current(page)).toHaveText(['Guides']);
      await expect(cards(page)).toHaveText([TITLE, 'How to prepare for a studio session', 'Planning your graduation photos']);
      await expect(page.locator('#featured-title'), 'the featured post stays while filtering').toHaveText(TITLE);
      await chips.first().click();
      await page.waitForURL('**/journal/');
      await expect(current(page)).toHaveText(['All']);
    });

    test('the newsletter form shows its status and never sends the address', async ({ page }, testInfo) => {
      const sent = [];
      page.on('request', (r) => { if (r.method() !== 'GET') sent.push(r.postData() ?? ''); });
      await page.goto('/journal/');
      const region = page.getByRole('region', { name: 'New stories, now and then' });
      await region.getByRole('button', { name: 'Subscribe' }).click();
      await expect(region.getByRole('status'), 'an empty address is refused by the browser').toHaveCount(0);
      await region.getByLabel('Email address').fill('jane.secret@example.com');
      await region.getByRole('button', { name: 'Subscribe' }).click();
      await expect(region.getByRole('status')).toHaveText(STATUS);
      await expect(region.getByRole('status')).toBeInViewport();
      await expect(region.locator('form')).toHaveCount(0);
      expect(sent).toEqual(javaScriptEnabled ? [] : ['ishot_form_shell=newsletter']);
      await saveShot(page, testInfo, `journal-newsletter-status-${javaScriptEnabled ? 'js' : 'nojs'}.png`);
    });
  });
}

for (const slug of ['home', 'archive']) {
  test(`the ${slug} template opens in the Site Editor with valid, supported blocks`, async ({ page }, testInfo) => {
    test.setTimeout(90_000);
    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
    await page.goto(`/wp-admin/site-editor.php?postType=wp_template&postId=ishot-concept%2F%2F${slug}&canvas=edit`);
    await page.waitForFunction(() => window.wp?.data?.select('core/preferences'));
    await page.evaluate(() => {
      const prefs = window.wp.data.dispatch('core/preferences');
      prefs.set('core/edit-site', 'welcomeGuide', false);
      prefs.set('core', 'welcomeGuide', false);
    });
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    await expect(canvas.locator('article.ish-featured')).toBeVisible({ timeout: 30_000 });
    await expect(canvas.locator('.fo-filters a.fo-chip').first()).toBeVisible();
    await expect(canvas.locator('a.fo-card').first()).toBeVisible({ timeout: 30_000 });
    await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
    await expect(canvas.locator('.block-editor-warning, .wp-block-missing')).toHaveCount(0);
    const invalid = await page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      return be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b && !b.isValid).map((b) => b.name);
    });
    expect(invalid).toEqual([]);
    await saveShot(page, testInfo, `site-editor-template-${slug}.png`);
  });
}
