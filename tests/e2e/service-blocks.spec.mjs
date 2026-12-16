// Task 2.4a on the wp-env dev site (admin / password, the prototype content imported by npm run wp:import and the
// component fixture pages made by wordpress/dev/component-fixtures-dev.php, which also publishes the imported services):
// ishot/service-tiles, ishot/service-list and ishot/category-cards are not offered in the inserter, and each renders
// through ServerSideRender in the post editor of its fixture page (/ishot-fixtures/services-band/, …/service-details/,
// …/explore-work/), valid and with the prototype's content. Nothing is saved: the fixture pages are only opened.
// Screenshots go to ISHOT_EVIDENCE_DIR when it is set, else to the test's output folder.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/service-blocks.spec.mjs --workers=1
import path from 'node:path';
import { test, expect } from '@playwright/test';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;
const BLOCKS = ['ishot/service-tiles', 'ishot/service-list', 'ishot/category-cards'];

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

/** Opens the fixture page /ishot-fixtures/{slug}/ in the post editor (its id from the REST API). */
async function openFixture(page, slug) {
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wp?.apiFetch);
  const id = await page.evaluate(
    (s) => window.wp.apiFetch({ path: `/wp/v2/pages?slug=${s}&status=publish&_fields=id,link` }).then((pages) => pages.find((p) => p.link.includes('/ishot-fixtures/'))?.id),
    slug
  );
  expect(id, `the ${slug} fixture page exists (run component-fixtures-dev.php)`).toBeTruthy();
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await dismissGuides(page);
  await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
  return page.frameLocator('iframe[name="editor-canvas"]');
}

test('the three blocks are registered and not offered in the inserter', async ({ page }) => {
  await logIn(page);
  await page.goto('/wp-admin/post-new.php');
  await dismissGuides(page);
  await page.waitForFunction((names) => names.every((n) => window.wp?.blocks?.getBlockType(n)), BLOCKS);
  const offered = await page.evaluate((names) => window.wp.data.select('core/block-editor').getInserterItems().filter((i) => names.includes(i.name)).map((i) => i.name), BLOCKS);
  expect(offered, 'parts of their sections: placed by sections, never on their own').toEqual([]);
});

test('the services band fixture renders the four service tiles through ServerSideRender', async ({ page }, testInfo) => {
  test.setTimeout(120_000);
  await logIn(page);
  const canvas = await openFixture(page, 'services-band');
  const tiles = canvas.locator('[data-type="ishot/service-tiles"] .fo-tiles a.fo-tile');
  await expect(tiles).toHaveCount(4, { timeout: 30000 });
  await expect(canvas.locator('[data-type="ishot/service-tiles"] .fo-tile__label')).toHaveText(['Birthday & portrait', 'Weddings & engagements', 'Corporate & executive', 'Creative direction']);
  await expect(canvas.locator('[data-type="ishot/service-tiles"] .fo-numeral')).toHaveText(['01', '02', '03', '04']);
  await expect(canvas.locator('[data-type="ishot/service-tiles"] .fo-tile__icon svg')).toHaveCount(4);
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await canvas.locator('[data-type="ishot/service-tiles"]').scrollIntoViewIfNeeded();
  await saveShot(page, testInfo, 'task-2.4a-editor-services-band.png');
});

test('the service details fixture renders the six services through ServerSideRender, with no price', async ({ page }, testInfo) => {
  test.setTimeout(120_000);
  await logIn(page);
  const canvas = await openFixture(page, 'service-details');
  const block = canvas.locator('[data-type="ishot/service-list"]');
  await expect(block.locator('article.ish-detail')).toHaveCount(6, { timeout: 30000 });
  await expect(block.locator('h3.ish-h3')).toHaveText([
    'Birthday & portrait photography',
    'Weddings, renewals & engagements',
    'Corporate & executive shoots',
    'Creative direction & concepts',
    'Videography & short reels',
    'Studio & outdoor sessions',
  ]);
  await expect(block.locator('article.ish-split--reverse')).toHaveCount(3);
  await expect(block.locator('a.fo-btn--secondary')).toHaveText(Array(6).fill('Book this'));
  await expect(block).not.toContainText(/price|deposit|\$|LRD/i);
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await saveShot(page, testInfo, 'task-2.4a-editor-service-details.png');
});

test('the explore-the-work fixture renders the four category cards through ServerSideRender', async ({ page }, testInfo) => {
  test.setTimeout(120_000);
  await logIn(page);
  const canvas = await openFixture(page, 'explore-work');
  const block = canvas.locator('[data-type="ishot/category-cards"]');
  await expect(block.locator('.fo-grid a.fo-card')).toHaveCount(4, { timeout: 30000 });
  await expect(block.locator('.fo-card__title')).toHaveText(['Portraits', 'Creative concepts', 'Studio', 'Outdoor']);
  await expect(block.locator('.fo-card img')).toHaveCount(4);
  // The editor never hides the grid: the reveal module is front-end only (R-2-3).
  await expect(block.locator('.fo-grid')).not.toHaveClass(/fo-reveal/);
  await expect(block.locator('.fo-grid')).toBeVisible();
  expect(await invalidBlocks(page)).toEqual([]);
  await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
  await block.scrollIntoViewIfNeeded();
  await saveShot(page, testInfo, 'task-2.4a-editor-explore-work.png');
});
