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
    /\/(focus|format|errors)\.js$/.test(route.request().url())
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

// Task 4: the errors of a form (shared/errors.js), drawn into FormMarkup's own structure.
const FORM = `<div id="form" class="ish-form">
<div id="f-errors" tabindex="-1" class="fo-alert fo-alert--danger" role="alert" data-titles='["There is 1 problem to fix.","There are 2 problems to fix.","There are 3 problems to fix."]' hidden><div><strong></strong><ul>
<li hidden><a href="#f-name">Full name: <span></span></a></li><li hidden><a href="#f-email">Email address: <span></span></a></li><li hidden><a href="#f-consent">Consent: <span></span></a></li></ul></div></div>
<div class="fo-field"><label for="f-name">Full name</label><input id="f-name"><p id="f-name-error" class="fo-error" hidden><span></span></p></div>
<div class="fo-field"><label for="f-email">Email address</label><input id="f-email" aria-describedby="f-email-help"><p id="f-email-help">Help</p><p id="f-email-error" class="fo-error" hidden><span></span></p></div>
<div class="fo-field"><label for="f-phone">Phone</label><input id="f-phone"></div>
<div class="fo-field"><label for="f-consent"><input id="f-consent" type="checkbox">I agree</label><p id="f-consent-error" class="fo-error" hidden><span></span></p></div></div>
<button id="send" type="button">Continue</button>`;

test.describe('form errors', () => {
  test.beforeEach(async ({ page }) => {
    await page.evaluate(async (html) => {
      const { formErrors } = await import('/errors.js');
      document.body.innerHTML = html;
      const value = (id) => document.getElementById(id).value.trim();
      window.errors = formErrors(document.getElementById('form'), () => ({
        ...(value('f-name') ? {} : { name: 'Enter your name.' }),
        ...(/@/.test(value('f-email')) ? {} : { email: value('f-email') ? 'Enter an email address like name@example.com.' : 'Enter your email address.' }),
        ...(document.getElementById('f-consent').checked ? {} : { consent: 'Tick the box.' }),
      }));
      document.getElementById('send').addEventListener('click', () => (window.sent = window.errors.submit()));
    }, FORM);
  });
  const shown = (page) => page.locator('.fo-error:visible').allTextContents();

  test('an error appears on blur, never while typing, and goes as soon as it is put right', async ({ page }) => {
    const email = page.locator('#f-email');
    await email.pressSequentially('ada');
    expect(await shown(page)).toEqual([]);
    await page.keyboard.press('Tab');
    expect(await shown(page)).toEqual(['Enter an email address like name@example.com.']);
    await expect(email).toHaveAttribute('aria-invalid', 'true');
    await expect(email).toHaveAttribute('aria-describedby', 'f-email-help f-email-error');
    await expect(page.locator('#f-errors')).toBeHidden();
    await email.fill('');
    expect(await shown(page), 'not rewritten while typing').toEqual(['Enter an email address like name@example.com.']);
    await email.blur();
    expect(await shown(page)).toEqual(['Enter your email address.']);
    await email.focus();
    await page.keyboard.type('ada@');
    expect(await shown(page)).toEqual([]);
    await expect(email).not.toHaveAttribute('aria-invalid');
    await expect(email).toHaveAttribute('aria-describedby', 'f-email-help');
  });

  test('a check is wrong when left unticked and right once ticked', async ({ page }) => {
    await page.locator('#f-consent').focus();
    await page.keyboard.press('Tab');
    expect(await shown(page)).toEqual(['Tick the box.']);
    await page.locator('#f-consent').press('Space');
    expect(await shown(page)).toEqual([]);
    await expect(page.locator('#f-consent')).not.toHaveAttribute('aria-describedby');
  });

  test('submit shows every error, and the summary takes the focus and leads to the fields', async ({ page }) => {
    await page.locator('#send').click();
    expect(await page.evaluate(() => window.sent)).toBe(false);
    const summary = page.locator('#f-errors');
    await expect(summary).toBeFocused();
    await expect(summary.locator('strong')).toHaveText('There are 3 problems to fix.');
    await expect(summary.locator('li:visible')).toHaveText(['Full name: Enter your name.', 'Email address: Enter your email address.', 'Consent: Tick the box.']);
    expect(await shown(page)).toHaveLength(3);
    await summary.getByRole('link', { name: /Email address/ }).press('Enter');
    await expect(page.locator('#f-email')).toBeFocused();
    expect(new URL(page.url()).hash, 'the address stays as it is').toBe('');
    // The summary follows when a field is left, not on each key.
    await page.keyboard.type('ada@example.com');
    await expect(summary.locator('strong')).toHaveText('There are 3 problems to fix.');
    await page.keyboard.press('Tab');
    await expect(summary.locator('strong')).toHaveText('There are 2 problems to fix.');
    await page.locator('#f-name').fill('Ada');
    await page.locator('#f-consent').check();
    await page.locator('#send').click();
    await expect(summary).toBeHidden();
    expect(await page.evaluate(() => window.sent)).toBe(true);
  });

  test('errors from the server are shown the same way, and stay until that field changes', async ({ page }) => {
    await page.locator('#f-name').fill('Ada');
    await page.locator('#f-email').fill('ada@b');
    await page.locator('#f-consent').check();
    const passed = await page.evaluate(() => window.errors.show({ email: 'Enter an email address like name@example.com.', start: 'x' }));
    expect(passed, 'the names that have no place in the form').toEqual(['start']);
    await expect(page.locator('#f-errors')).toBeFocused();
    await expect(page.locator('#f-errors li:visible')).toHaveText(['Email address: Enter an email address like name@example.com.']);
    await page.locator('#f-email').focus();
    await page.locator('#f-name').focus();
    await page.locator('#f-email').focus();
    expect(await shown(page)).toHaveLength(1);
    await page.keyboard.type('c');
    expect(await shown(page)).toEqual([]);
  });

  test('a refusal of something that is not a field is not taken for no error', async ({ page }) => {
    expect(await page.evaluate(() => [window.errors.show({ service: 'x' }), window.errors.show({}), window.errors.show({ name: 'Enter your name.' })])).toEqual([['service'], [], []]);
  });

  test('a press on a button below reaches it although the field it leaves gets an error', async ({ page }) => {
    await page.locator('#f-name').focus();
    const box = await page.locator('#send').boundingBox();
    await page.mouse.move(box.x + 5, box.y + 2); // Its upper edge: an error line above would push it away.
    await page.mouse.down();
    expect(await shown(page)).toEqual([]);
    await page.mouse.up();
    expect(await page.evaluate(() => window.sent)).toBe(false);
    expect(await shown(page)).toHaveLength(3);
  });

  test('a press elsewhere shows the error once it is over', async ({ page }) => {
    await page.locator('#f-name').focus();
    await page.mouse.click(600, 500);
    await expect(page.locator('#f-name-error')).toBeVisible();
  });
});

test('the parts of the booking page that wait for its script are hidden by the theme', async ({ page }) => {
  const html = '<div class="ish-bookbar" hidden>x</div><span class="fo-badge fo-badge--success" hidden>x</span><div class="ish-stepnav" hidden>x</div><div class="ish-stepnav"><button class="fo-btn fo-btn--text" hidden>x</button><div class="ish-actions" hidden>x</div></div>';
  await page.evaluate((body) => (document.body.innerHTML = body), html);
  for (const part of await page.locator('[hidden]').all()) await expect(part).toBeHidden();
  await expect(page.locator('[hidden]')).toHaveCount(5);
});
