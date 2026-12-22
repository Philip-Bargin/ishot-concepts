// Task 3.4b on the wp-env dev site (the prototype photos and projects imported by npm run wp:import): the project
// single (templates/single-ishot_project.html, src/pages/Project.jsx:35-99 at eafae59). Checks: /work/birthday-call-concept/
// prints the article (labelled by its h1, R-3-24) with the cover, the notice and its message, the badges, the lead and
// the photo rhythm; the previous/next cards are reached by keyboard and follow their link; a missing project is a 404
// (R-3-25); the template opens in the Site Editor with every block valid and supported.
// The imported projects are drafts on dev until wordpress/dev/page-fixtures-dev.php run publishes them. When they are
// not published, beforeAll runs it and afterAll runs remove; when they already are, both leave them as they are.
// Screenshots go to ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/project.spec.mjs --workers=1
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

const PROJECT = '/work/birthday-call-concept/';
const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;

test.use({ viewport: { width: 1440, height: 900 } });

let published = false; // true when this spec published the projects, so afterAll puts them back
test.beforeAll(() => {
  test.setTimeout(120_000);
  const status = (slug) => wp('post', 'list', '--post_type=ishot_project', `--name=${slug}`, '--post_status=any', '--field=post_status').split('\n').pop();
  if (status('birthday-call-concept') !== 'publish' || status('studio-portrait-series') !== 'publish') {
    pageFixtures('run');
    published = true;
  }
});
test.afterAll(() => {
  test.setTimeout(120_000);
  if (published) pageFixtures('remove');
});

test('the project page prints the article, the previous/next cards and the CTA band', async ({ page }, testInfo) => {
  const response = await page.goto(PROJECT);
  expect(response.status()).toBe(200);
  await expect(page).toHaveTitle('Birthday call concept · iShot Concept');
  await expect(page.locator('h1')).toHaveCount(1);
  await expect(page.locator('h1#project-title')).toHaveText('Birthday call concept');

  const main = page.locator('main#main');
  expect(await main.evaluate((el) => [...el.children].map((c) => c.tagName.toLowerCase()))).toEqual(['article', 'nav', 'section']);
  const article = page.getByRole('article', { name: 'Birthday call concept' });
  await expect(article).toHaveAttribute('aria-labelledby', 'project-title');

  // Cover: loaded first, in the 16:9 frame.
  const cover = article.locator('.ish-media-band--top .fo-img.ish-r-video img');
  await expect(cover).toHaveAttribute('fetchpriority', 'high');
  await expect.poll(() => cover.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);

  await expect(article.locator('.fo-alert')).toHaveText('Sample content. This project shows the project-detail layout using existing portfolio photos.');
  await expect(article.locator('header .fo-eyebrow')).toHaveText('Project');
  await expect(page.getByRole('list', { name: 'Project details' }).getByRole('listitem')).toHaveText(['Creative concepts', 'Monrovia']);
  await expect(article.locator('p.lead')).toHaveText('A creative-direction shoot built around one idea: a birthday wish that arrives as an incoming call.');

  // Rhythm (Project.jsx:62-79): wide, pair, text, trio.
  const rhythm = article.locator('.fo-section.ish-stack--lg > .fo-container');
  expect(await rhythm.evaluateAll((els) => els.map((e) => e.className))).toEqual([
    'fo-container',
    'fo-container ish-pair',
    'fo-container fo-container--text',
    'fo-container ish-trio',
  ]);
  await expect(article.locator('.fo-section.ish-stack--lg img')).toHaveCount(6);

  const nav = page.getByRole('navigation', { name: 'Previous & next' });
  await expect(nav.locator('a.fo-card')).toHaveCount(2);
  const cta = page.getByRole('region', { name: "Let's create yours" });
  await expect(cta.locator('.fo-eyebrow')).toHaveText('Your story next');
  await expect(cta.getByRole('link', { name: 'Book a session' })).toHaveAttribute('href', '/book/');

  await saveShot(page, testInfo, 'project-page-1440.png');
  await page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, 'project-page-1440-full.png') : testInfo.outputPath('project-page-1440-full.png'), fullPage: true });
});

test('the previous and next cards are reached by keyboard, in order, and Enter follows the link', async ({ page }, testInfo) => {
  await page.goto(PROJECT);
  const cards = page.getByRole('navigation', { name: 'Previous & next' }).locator('a.fo-card');
  const hrefs = await cards.evaluateAll((as) => as.map((a) => new URL(a.href).pathname));
  expect(hrefs).toHaveLength(2);
  expect(hrefs.every((h) => h.startsWith('/work/') && h !== PROJECT)).toBe(true);

  // Tab from the top of the page until focus reaches the first card; the next Tab must land on the second.
  const reached = [];
  for (let i = 0; i < 80 && reached.length < 2; i += 1) {
    await page.keyboard.press('Tab');
    const href = await page.evaluate(() => (document.activeElement?.matches('nav a.fo-card') ? new URL(document.activeElement.href).pathname : null));
    if (href) reached.push(href);
    else if (reached.length === 1) break; // focus left the cards after the first one
  }
  expect(reached).toEqual(hrefs);
  await expect(cards.nth(1)).toBeFocused();
  await expect(cards.nth(1)).toBeInViewport();
  await saveShot(page, testInfo, 'project-next-card-focused.png');

  await page.keyboard.press('Enter');
  await page.waitForURL(`**${hrefs[1]}`);
  await expect(page.locator('h1#project-title')).toHaveCount(1);
});

test('a missing project is a 404', async ({ page }) => {
  const response = await page.goto('/work/no-such-project/');
  expect(response.status()).toBe(404);
  await expect(page.locator('main h1')).toHaveText('Page not found');
});

test('the project template opens in the Site Editor with valid, supported blocks', async ({ page }, testInfo) => {
  test.setTimeout(90_000);
  await page.goto('/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/);
  await page.goto('/wp-admin/site-editor.php?postType=wp_template&postId=ishot-concept%2F%2Fsingle-ishot_project&canvas=edit');
  await page.waitForFunction(() => window.wp?.data?.select('core/preferences'));
  await page.evaluate(() => {
    const prefs = window.wp.data.dispatch('core/preferences');
    prefs.set('core/edit-site', 'welcomeGuide', false);
    prefs.set('core', 'welcomeGuide', false);
  });
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const root = canvas.locator('.fo-root.ish-app');
  await expect(root.locator('header.fo-header')).toBeVisible({ timeout: 30_000 });
  await expect(root.locator('main article')).toHaveCount(1);
  for (const name of ['ishot/post-media', 'ishot/post-meta', 'ishot/notice', 'ishot/project-cards', 'core/post-title']) {
    await expect(root.locator(`[data-type="${name}"]`).first(), name).toBeVisible();
  }

  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await expect(canvas.locator('.block-editor-warning, .wp-block-missing')).toHaveCount(0);
  const invalid = await page.evaluate(() => {
    const be = window.wp.data.select('core/block-editor');
    return be.getClientIdsWithDescendants().map((id) => be.getBlock(id)).filter((b) => b && !b.isValid).map((b) => b.name);
  });
  expect(invalid).toEqual([]);
  await saveShot(page, testInfo, 'site-editor-template-single-ishot_project.png');
});
