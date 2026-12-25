// Phase 3e Task 2 (fix round 1): what only a browser can show of the booking blocks' shared parts: where focus really
// goes, what reaches the live region, and that `hidden` hides the alert classes under the theme's own CSS.
// Run by `npm run test:scripts` (tests/visual/playwright.unit.config.mjs). Served through page.route: no dev server.
import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const ORIGIN = 'http://booking.test';
const read = (path) => readFileSync(new URL(`../../wordpress/wp-content/${path}`, import.meta.url), 'utf8');
const css = ['bundle', 'app', 'theme'].map((name) => read(`themes/ishot-concept/assets/css/${name}.css`)).join('\n');

const HTML = `<!doctype html><html lang="en"><head><title>t</title><style>${css}</style></head><body>
<h2 id="step">Date &amp; time</h2><button id="button" type="button">Send</button>
<p id="line" class="fo-error" hidden><svg width="16" height="16"></svg><span></span></p>
<div id="alert" class="fo-alert fo-alert--success" role="status" hidden><p>Text</p></div>
<div id="summary" tabindex="-1" class="fo-alert fo-alert--danger" role="alert" hidden><div><strong>There is 1 problem to fix.</strong>
<ul><li hidden id="item"><a href="#b-name">Full name: Enter your name.</a></li></ul></div></div>
<div id="stack" class="ish-stack" hidden><p>Text</p></div>
<input id="b-name"></body></html>`;

test.beforeEach(async ({ page }) => {
  await page.route(`${ORIGIN}/**`, (route) =>
    /\/(focus|format)\.js$/.test(route.request().url())
      ? route.fulfill({ contentType: 'text/javascript', body: read(`plugins/ishot-booking/blocks/shared${new URL(route.request().url()).pathname}`) })
      : route.fulfill({ contentType: 'text/html', body: HTML })
  );
  await page.goto(`${ORIGIN}/`);
  await page.evaluate(async () => Object.assign(window, await import('/focus.js')));
});

const focused = (page) => page.evaluate(() => document.activeElement.id || document.activeElement.tagName);

test('hidden really hides the error line, an alert, the summary and its items, and a stack', async ({ page }) => {
  for (const id of ['line', 'alert', 'summary', 'item', 'stack']) await expect(page.locator(`#${id}`), id).toBeHidden();
  await page.evaluate(() => document.querySelectorAll('[hidden]').forEach((el) => el.removeAttribute('hidden')));
  for (const id of ['line', 'alert', 'summary', 'item', 'stack']) await expect(page.locator(`#${id}`), id).toBeVisible();
});

test('moveFocus: a heading takes focus and does not become a tab stop', async ({ page }) => {
  expect(await page.evaluate(() => window.moveFocus(document.getElementById('step')).id)).toBe('step');
  expect(await focused(page)).toBe('step');
  await expect(page.locator('#step')).toHaveAttribute('tabindex', '-1');
});

test('moveFocus: a control keeps its place in the tab order', async ({ page }) => {
  await page.evaluate(() => window.moveFocus(document.getElementById('button')));
  expect(await focused(page)).toBe('button');
  await expect(page.locator('#button')).not.toHaveAttribute('tabindex');
});

test('moveFocus: a shown error summary, whose links lead to the fields', async ({ page }) => {
  await page.evaluate(() => {
    document.getElementById('summary').hidden = false;
    document.getElementById('item').hidden = false;
    window.moveFocus(document.getElementById('summary'));
  });
  expect(await focused(page)).toBe('summary');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Enter');
  expect(await focused(page)).toBe('b-name');
});

test('moveFocus: a hidden, removed or missing target is passed over for the next one', async ({ page }) => {
  const result = await page.evaluate(() => {
    const gone = document.createElement('h2');
    const taken = window.moveFocus(null, gone, document.getElementById('summary'), document.getElementById('line'), document.getElementById('step'));
    return [taken.id, gone.hasAttribute('tabindex'), document.getElementById('line').hasAttribute('tabindex')];
  });
  expect(result).toEqual(['step', false, false]);
});

test('moveFocus: with nowhere to go it answers null and leaves focus where it is', async ({ page }) => {
  await page.locator('#button').focus();
  expect(await page.evaluate(() => window.moveFocus(null, document.getElementById('summary')))).toBeNull();
  expect(await focused(page)).toBe('button');
});

test('moveFocus: a target that had focus and was just hidden or disabled is passed over', async ({ page }) => {
  for (const change of ['hidden', 'disabled']) {
    await page.goto(`${ORIGIN}/`);
    const taken = await page.evaluate(async (property) => {
      const { moveFocus } = await import('/focus.js');
      const button = document.getElementById('button');
      button.focus();
      button[property] = true; // The browser takes its focus away only later.
      return moveFocus(button, document.getElementById('step'))?.id;
    }, change);
    expect(taken, change).toBe('step');
    expect(await focused(page), change).toBe('step');
  }
});

test.describe('a visitor whose browser is German', () => {
  test.use({ locale: 'de-DE' });
  test('a site language the browser has no data for gives English dates, not German ones', async ({ page }) => {
    const [known, text] = await page.evaluate(async () => {
      const { dateLong, setFormat } = await import('/format.js');
      setFormat({ locale: 'arq' }); // Algerian Arabic, a WordPress language.
      return [Intl.DateTimeFormat.supportedLocalesOf('arq'), dateLong('2026-12-14')];
    });
    expect(known).toEqual([]);
    expect(text).toBe('Monday 14 December 2026');
  });
});

test('announce: one polite region for all, and the same text twice is two announcements', async ({ page }) => {
  await page.evaluate(() => {
    window.said = [];
    new MutationObserver((records) => records.forEach((r) => {
      if (r.target.getAttribute?.('aria-live')) r.addedNodes.forEach((n) => window.said.push(n.textContent));
    })).observe(document.body, { childList: true, subtree: true });
    window.announce('No times left.');
    window.announce('No times left.');
    window.announce('');
  });
  await expect.poll(() => page.evaluate(() => window.said)).toEqual(['No times left.', 'No times left.']);
  const region = page.locator('[aria-live]');
  await expect(region).toHaveCount(1);
  await expect(region).toHaveAttribute('aria-live', 'polite');
  await expect(region).toHaveClass('fo-sr');
  // Announced texts do not stay behind for someone reading the page.
  await expect(region).toBeEmpty({ timeout: 10000 });
});
