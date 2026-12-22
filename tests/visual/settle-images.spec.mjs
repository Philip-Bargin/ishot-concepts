// Task 3.0b (N-2): settleImages(page, rootSelector) waits for every image inside the root to load (or error) and
// decode before a screenshot. `npm run test:scripts` runs this spec (playwright test -c tests/visual/playwright.unit.config.mjs);
// scripts/visual-reference.mjs and run-visual-spec.mjs name their specs, so harness runs never include it.
// The page is served through page.route on a made-up host: no network and no dev server are involved.
import { test, expect } from '@playwright/test';
import { PNG } from 'pngjs';
import { settleImages } from './capture.mjs';

const ORIGIN = 'http://settle.test';
const GREEN = [20, 200, 60];
const BACKGROUND = [230, 30, 30];

function solidPng(width, height, [r, g, b]) {
  const png = new PNG({ width, height });
  for (let i = 0; i < width * height; i += 1) png.data.set([r, g, b, 255], i * 4);
  return PNG.sync.write(png);
}

// The image sits far below the fold with loading="lazy", so without settling it would not even be requested.
const HTML = `<!doctype html><html><head><style>
  body { margin: 0; background: rgb(${BACKGROUND.join(',')}); }
  .spacer { height: 3000px; }
  #box img { display: block; width: 120px; height: 80px; }
</style></head><body><div class="spacer"></div>
<div id="box"><img id="slow" src="/slow.png" loading="lazy" alt=""></div>
<div id="broken-box"><img id="broken" src="/missing.png" alt=""></div>
<div class="spacer"></div></body></html>`;

async function serve(page, { slowDelay = 1500 } = {}) {
  await page.route(`${ORIGIN}/**`, async (route) => {
    const { pathname } = new URL(route.request().url());
    if (pathname === '/') return route.fulfill({ status: 200, contentType: 'text/html', body: HTML });
    if (pathname === '/slow.png') {
      await new Promise((r) => setTimeout(r, slowDelay));
      return route.fulfill({ status: 200, contentType: 'image/png', body: solidPng(120, 80, GREEN) });
    }
    return route.fulfill({ status: 404, contentType: 'text/plain', body: 'not found' });
  });
  await page.setViewportSize({ width: 400, height: 600 });
  await page.goto(`${ORIGIN}/`, { waitUntil: 'domcontentloaded' });
}

const centrePixel = (buffer) => {
  const png = PNG.sync.read(buffer);
  const i = (png.width * Math.floor(png.height / 2) + Math.floor(png.width / 2)) * 4;
  return [png.data[i], png.data[i + 1], png.data[i + 2]];
};

test('settleImages: an image delayed 1500 ms is painted in the crop taken right after it', async ({ page }) => {
  await serve(page);
  const result = await settleImages(page, '#box');
  expect(result).toEqual({ settled: 1, failed: [] });
  const box = await page.locator('#slow').boundingBox();
  const shot = await page.screenshot({ fullPage: true, clip: box, animations: 'disabled' });
  expect(centrePixel(shot)).toEqual(GREEN);
});

test('settleImages: every image is set to draw with the page (Task 3.7), so a full-page screenshot has no blank photo', async ({ page }) => {
  await serve(page, { slowDelay: 0 });
  await page.evaluate(() => document.querySelectorAll('img').forEach((img) => { img.decoding = 'async'; }));
  await settleImages(page, '#box');
  expect(await page.locator('#box img').evaluateAll((imgs) => imgs.map((img) => img.decoding))).toEqual(['sync']);
});

test('settleImages: a 404 image does not hang and is reported in failed', async ({ page }) => {
  await serve(page);
  const t0 = Date.now();
  const result = await settleImages(page, '#broken-box');
  expect(Date.now() - t0).toBeLessThan(5000);
  expect(result).toEqual({ settled: 0, failed: [`${ORIGIN}/missing.png`] });
});

test('settleImages: without a root it settles every image in the document', async ({ page }) => {
  await serve(page);
  const result = await settleImages(page);
  expect(result.settled).toBe(1);
  expect(result.failed).toEqual([`${ORIGIN}/missing.png`]);
});

test('settleImages: an image still loading after the timeout fails the capture with its src', async ({ page }) => {
  await serve(page, { slowDelay: 4000 });
  await expect(settleImages(page, '#box', { timeoutMs: 500 })).rejects.toThrow(`images not settled: ${ORIGIN}/slow.png`);
});
