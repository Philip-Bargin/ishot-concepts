// Task 3.5b on the wp-env dev site: a journal article (templates/single-post.html, src/pages/Article.jsx:58-141 at eafae59)
// with the prototype's sample posts. Checks: the page's parts and its accessible names; the keyboard order from the share
// links to the related cards and the closing button; the share links and Copy link on the real post, with and without
// JavaScript. The template in the Site Editor is covered by site-editor.spec.mjs.
// The sample posts exist only while wordpress/dev/page-fixtures-dev.php run is in effect: when they are missing,
// beforeAll runs it and afterAll runs remove.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/article.spec.mjs --workers=1
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { AXE_TAGS } from '../visual/axe-config.mjs';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });
const WP_ENV = createRequire(import.meta.url).resolve('@wordpress/env/bin/wp-env');
const wp = (...args) => execFileSync(process.execPath, [WP_ENV, 'run', 'cli', 'wp', ...args], { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();
const pageFixtures = (mode) => wp('eval-file', 'wp-content/ishot-dev/page-fixtures-dev.php', mode);

const URL_PATH = '/journal/what-to-wear-for-your-portrait-session/';
const TITLE = 'What to wear for your portrait session';
const RELATED = ['How to prepare for a studio session', 'Behind the birthday call concept', 'Planning your graduation photos'];

test.use({ viewport: { width: 1440, height: 900 } });

let created = false;
test.beforeAll(async ({ request }) => {
  test.setTimeout(120_000);
  if ((await request.get(URL_PATH)).status() !== 200) {
    created = true; // first, so a run that fails part-way is removed too
    pageFixtures('run');
  }
});
test.afterAll(() => {
  test.setTimeout(120_000);
  if (created) pageFixtures('remove');
});

test('the article prints its header, photo, text and the related posts', async ({ page }, testInfo) => {
  const response = await page.goto(URL_PATH);
  expect(response.status()).toBe(200);
  await expect(page).toHaveTitle(`${TITLE} · iShot Concept`);
  await expect(page.locator('h1')).toHaveText([TITLE]);
  const article = page.getByRole('article', { name: TITLE });
  await expect(article.locator('.fo-alert')).toHaveText('Sample content. This post demonstrates the article template.');
  await expect(article.locator('header .fo-eyebrow')).toHaveText(/^Guides · \d+ min read$/);
  await expect(article.locator('.ish-byline time')).toHaveText('2 Nov 2026');
  const photo = article.locator('.ish-media-band .fo-img.ish-r-wide img');
  await expect(photo).toHaveAttribute('fetchpriority', 'high');
  await expect(photo).toHaveAttribute('sizes', '(min-width: 1152px) 1152px, 100vw');
  await expect.poll(() => photo.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
  await expect(page.getByRole('region', { name: 'Related posts' }).locator('a.fo-card h3'), 'never the post itself').toHaveText(RELATED);
  await saveShot(page, testInfo, 'article-1440.png');
});

test('the keyboard goes from the share links to the related cards, then the button', async ({ page }) => {
  await page.goto(URL_PATH);
  const main = page.locator('main#main');
  const share = main.locator('.ish-social');
  await expect(share.getByRole('button', { name: 'Copy link' })).toBeVisible();
  await share.getByRole('link', { name: 'Share on WhatsApp (opens in a new tab)' }).focus();
  const stops = [share.getByRole('link', { name: 'Share by email' }), share.getByRole('button', { name: 'Copy link' }), ...[0, 1, 2].map((i) => main.locator('a.fo-card').nth(i)), main.getByRole('link', { name: 'Book a session' })];
  for (const stop of stops) {
    await page.keyboard.press('Tab');
    await expect(stop).toBeFocused();
  }
});

test('the share links carry the real title and address, and Copy link copies it', async ({ browser, baseURL }, testInfo) => {
  const context = await browser.newContext({ baseURL, viewport: { width: 375, height: 812 }, permissions: ['clipboard-read', 'clipboard-write'] });
  const page = await context.newPage();
  await page.goto(URL_PATH);
  const share = page.locator('main article .ish-stack:has(> .ish-social)');
  const url = new URL(URL_PATH, page.url()).href;
  const whatsapp = new URL(await share.getByRole('link', { name: /WhatsApp/ }).getAttribute('href'));
  expect([whatsapp.host, whatsapp.searchParams.get('text')]).toEqual(['wa.me', `${TITLE} ${url}`]);
  const mail = new URL(await share.getByRole('link', { name: 'Share by email' }).getAttribute('href'));
  expect([mail.searchParams.get('subject'), mail.searchParams.get('body')]).toEqual([TITLE, url]);
  await share.getByRole('button', { name: 'Copy link' }).click();
  await expect(share.getByRole('status')).toHaveText('Link copied.');
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(url);
  await saveShot(page, testInfo, 'article-375-share-copied.png');
  await context.close();
});

// Review 3.5b r0, I-2, m-4, m-6: what an owner may add that the sample posts do not have. The post is created here and
// deleted at the end. It is the newest post meanwhile, so do not capture /journal/ (visual gate) at the same time.
test('buttons, nested and numbered lists and a quote with a citation read well in an article', async ({ page }) => {
  test.setTimeout(120_000);
  const li = (text, inner = '') => `<!-- wp:list-item --><li>${text}${inner}</li><!-- /wp:list-item -->`;
  const list = (items, tag = 'ul') => `<!-- wp:list${tag === 'ol' ? ' {"ordered":true}' : ''} --><${tag} class="wp-block-list">${items}</${tag}><!-- /wp:list -->`;
  const button = (text, style) => `<!-- wp:button${style ? ` {"className":"is-style-${style}"}` : ''} --><div class="wp-block-button${style ? ` is-style-${style}` : ''}"><a class="wp-block-button__link wp-element-button" href="/book/">${text}</a></div><!-- /wp:button -->`;
  const quote = (inner, cite = '') => `<!-- wp:quote --><blockquote class="wp-block-quote">${inner}${cite}</blockquote><!-- /wp:quote -->`;
  const p = (text) => `<!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph -->`;
  const content = [
    p('Intro.'), list(li('One', list(li('Nested'))) + li('Two')), list(li('First') + li('Second'), 'ol'),
    quote(p('Cited.'), '<cite>A client</cite>'), quote(p('Before.') + list(li('Last'))),
    `<!-- wp:buttons --><div class="wp-block-buttons">${button('Default')}${button('Outlined', 'outline')}${button('Text', 'text')}</div><!-- /wp:buttons -->`,
  ].join('');
  const id = wp('post', 'create', '--post_type=post', '--post_status=publish', '--post_title=E2E prose', '--post_name=e2e-prose', `--post_content=${content}`, '--porcelain').split('\n').pop().trim();
  expect(id).toMatch(/^\d+$/);
  try {
    for (const theme of ['light', 'dark']) {
      await page.goto('/journal/e2e-prose/');
      await page.evaluate((t) => localStorage.setItem('ishot-theme', t), theme);
      await page.reload();
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
      const prose = page.locator('main .fo-prose');
      const css = (selector, prop) => prose.locator(selector).first().evaluate((el, name) => getComputedStyle(el)[name], prop);
      const root = (name) => page.locator('.fo-root').evaluate((el, token) => {
        const probe = el.appendChild(document.createElement('i'));
        probe.style.color = `var(${token})`;
        const { color } = getComputedStyle(probe);
        probe.remove();
        return color;
      }, name);
      expect(await css('.wp-block-button:not([class*="is-style"]) a', 'color')).toBe(await root('--paper'));
      expect(await css('.is-style-outline a', 'color')).toBe(await root('--ink'));
      const { violations } = await new AxeBuilder({ page }).include('main .fo-prose').withTags(AXE_TAGS).analyze();
      expect(violations.map((v) => `${v.id}: ${v.nodes[0]?.target}`), theme).toEqual([]);
      expect(await css('> ul', 'marginBottom')).toBe('24px');
      expect(await css('> ol', 'marginBottom')).toBe('24px');
      expect(await css('ul ul', 'marginBottom')).toBe('0px');
      expect(await css('blockquote:has(cite) p', 'marginBottom')).toBe('0px');
      expect(await css('blockquote:has(ul) ul', 'marginBottom')).toBe('0px');
    }
  } finally {
    wp('post', 'delete', id, '--force');
  }
});

test.describe('JavaScript off', () => {
  test.use({ javaScriptEnabled: false });
  test('the text, share links and related cards are there, without a dead Copy link button', async ({ page }) => {
    await page.goto(URL_PATH);
    await expect(page.locator('main .fo-prose > h2').first()).toBeVisible();
    await expect(page.locator('main .ish-social a')).toHaveCount(2);
    await expect(page.locator('main .ish-social button')).toBeHidden();
    await expect(page.locator('main a.fo-card')).toHaveCount(3);
  });
});
