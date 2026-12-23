// Task 3.3c: the Contact page (src/pages/Contact.jsx at eafae59) on the wp-env dev site after `wp ishot-theme setup
// --user=admin` filled it with the `contact` pattern. The enquiry form is a shell (R-3-9): it sends nothing.
// - With JavaScript: submit shows the prototype's "not switched on" alert and no request leaves for the submit.
// - Without JavaScript: the form posts only its marker; the page answers with the same alert and echoes nothing back.
// - Keyboard order and labels as the prototype; axe with the alert shown.
// - D6: an editor opens the page valid, its sections locked, and edits both contact notes from the "Notes" toolbar
//   dropdown inside the contentOnly section. Nothing is saved.
// Named screenshots go to ISHOT_EVIDENCE_DIR when it is set (review evidence), else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { AXE_TAGS } from '../visual/axe-config.mjs';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const wp = (args) => execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();
const last = (out) => out.split('\n').pop().trim();

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;
const EDITOR = { login: 'e2e-editor-33c', password: 'e2e-editor-33c-pass' };
const SECRET = 'Jane Nojs-secret-33c';

test.use({ viewport: { width: 1440, height: 900 } });

/** The alert text the prototype prints (Contact.jsx:43), with the studio email the page itself lists. */
async function expectedFailure(page) {
  const email = (await page.locator('main .ish-contact-list a[href^="mailto:"]').textContent())?.trim() ?? '';
  expect(email, 'the dev studio has an email').not.toBe('');
  return `Online enquiries aren't switched on yet. Please email us at ${email}.`;
}

test('the front end prints the prototype sections in order with one h1, the form beside the details and the map', async ({ page }, testInfo) => {
  await page.goto('/contact/');
  const order = await page.evaluate(() =>
    [...document.querySelectorAll('main#main > .wp-block-post-content > section, main#main > section')].map((el) =>
      el.classList.contains('ish-title') ? `section.ish-title[${el.getAttribute('aria-labelledby')}]` : `section[${el.getAttribute('aria-labelledby')}]`
    )
  );
  expect(order).toEqual(['section.ish-title[contact-title]', 'section[map-title]', 'section[cta-title]']);
  await expect(page.locator('h1')).toHaveCount(1);
  await expect(page.locator('main h1')).toHaveText("Let's talk");
  await expect(page.locator('main .ish-split--top > form.ish-form h2#form-title')).toHaveText('Send an enquiry');
  await expect(page.locator('main .ish-split--top .ish-social .fo-icon-btn')).toHaveCount(3);
  await expect(page.locator('main section[aria-labelledby="map-title"] .fo-img.ish-r-wide')).toHaveAttribute('data-ishot-map-title', /^Map of /);
  await expect(page.locator('main form.ish-form [role="alert"]')).toHaveCount(0);
  await saveShot(page, testInfo, 'contact-front-end-1440.png');
});

test('with JavaScript, submit shows the alert and sends no request', async ({ page }, testInfo) => {
  await page.goto('/contact/');
  await page.waitForLoadState('networkidle');
  const origin = new URL(page.url()).origin;
  const failure = await expectedFailure(page);
  await page.locator('#f-name').fill(SECRET);
  await page.locator('#f-email').fill('jane@example.test');

  const requests = [];
  page.on('request', (r) => requests.push({ url: r.url(), method: r.method(), nav: r.isNavigationRequest(), main: r.frame() === page.mainFrame() }));
  const before = page.url();
  await page.getByRole('button', { name: 'Send message' }).click();
  const alert = page.locator('main form.ish-form > div.fo-alert.fo-alert--danger[role="alert"]');
  await expect(alert).toHaveCount(1);
  await expect(alert.locator('p')).toHaveText(failure);
  await expect(alert.locator('svg.lucide-circle-alert')).toHaveCount(1);
  await expect(page.locator('main form.ish-form > .ish-actions')).toHaveCount(1);
  expect(await alert.evaluate((el) => el.nextElementSibling?.classList.contains('ish-actions')), 'where the prototype prints `failure`').toBe(true);
  await page.waitForTimeout(750);
  expect(page.url()).toBe(before);
  expect(requests.filter((r) => r.method !== 'GET' || (r.nav && r.main)), 'no submit or navigation').toEqual([]);
  expect(requests.filter((r) => r.main && !r.url.startsWith(origin)), 'nothing leaves the origin from the page').toEqual([]);
  expect(requests.filter((r) => /web3forms/i.test(r.url))).toEqual([]);

  // A second submit keeps the one alert (the prototype sets the same message again).
  await page.getByRole('button', { name: 'Send message' }).click();
  await expect(page.locator('main form.ish-form [role="alert"]')).toHaveCount(1);
  await saveShot(page, testInfo, 'contact-submit-js-alert-1440.png');

  const { violations } = await new AxeBuilder({ page }).withTags(AXE_TAGS).analyze();
  expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), 'axe with the alert shown').toEqual([]);
});

// Fix round 1 (review 3.3c r0, I-1): the form posts to `#form-alert`, so the reply opens at the alert, in view at both
// widths (before, it reloaded at the top of the page with the alert below the fold).
for (const viewport of [{ width: 375, height: 667 }, { width: 1440, height: 900 }]) {
test(`without JavaScript (${viewport.width}px), the form posts only its marker and the page answers with the alert in view, echoing nothing`, async ({ browser, baseURL }, testInfo) => {
  const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport });
  try {
    const page = await context.newPage();
    await page.goto('/contact/');
    const failure = await expectedFailure(page);
    await page.locator('#f-name').fill(SECRET);
    await page.locator('#f-email').fill('jane.nojs@example.test');
    await page.locator('#f-message').fill(`${SECRET} message`);
    await page.locator('#f-consent').check();
    const posted = page.waitForRequest((r) => r.method() === 'POST' && r.isNavigationRequest());
    await page.getByRole('button', { name: 'Send message' }).click();
    const request = await posted;
    expect(request.postData(), 'the personal fields have no name: only the marker is sent').toBe('ishot_form_shell=enquiry');
    const response = await request.response();
    expect(response?.status()).toBe(200);
    await page.waitForLoadState('load');
    await expect(page.locator('main form.ish-form > div.fo-alert--danger[role="alert"] p')).toHaveText(failure);
    expect(await page.content()).not.toContain('Nojs-secret');
    expect(await page.content()).not.toContain('jane.nojs@example.test');
    await expect(page.locator('#f-name')).toHaveValue('');
    expect(new URL(page.url()).hash).toBe('#form-alert');
    await expect(page.locator('#form-alert')).toBeInViewport({ ratio: 1 });
    await saveShot(page, testInfo, `contact-submit-nojs-alert-${viewport.width}.png`);
  } finally {
    await context.close();
  }
});
}

// Q-8 (owner decision 2026-12-21): nothing is requested from Google before "Show map". Google itself is stubbed.
for (const [name, viewport] of [['375', { width: 375, height: 667 }], ['1440', { width: 1440, height: 900 }]]) {
  test(`the map loads only when Show map is pressed (${name}px, keyboard)`, async ({ page }, testInfo) => {
    await page.setViewportSize(viewport);
    const google = [];
    await page.route(/google\.|gstatic\./, (route) => {
      google.push(route.request().url());
      return route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>map</title>' });
    });
    await page.goto('/contact/');
    const frame = page.locator('main section[aria-labelledby="map-title"] .ish-map');
    const show = frame.getByRole('link', { name: 'Show map', exact: true });
    await show.scrollIntoViewIfNeeded();
    await page.waitForLoadState('networkidle');
    expect(google, 'nothing before the press').toEqual([]);
    await expect(frame.locator('iframe')).toHaveCount(0);
    const before = await frame.boundingBox();
    expect(before.width / before.height, 'the prototype frame, 21:9').toBeCloseTo(21 / 9, 1);
    expect(await frame.evaluate((el) => el.scrollHeight <= el.clientHeight), 'nothing is cut off').toBe(true);
    await saveShot(page, testInfo, `contact-map-ask-${name}.png`);
    const { violations } = await new AxeBuilder({ page }).withTags(AXE_TAGS).include('.ish-map').analyze();
    expect(violations.map((v) => v.id)).toEqual([]);

    await show.focus();
    await page.keyboard.press('Enter');
    const map = frame.locator('iframe');
    await expect(map).toHaveAttribute('title', /^Map of /);
    await expect(map).toBeFocused();
    await expect(show).toHaveCount(0);
    await expect.poll(() => google.length).toBe(1);
    expect(google[0]).toMatch(/^https:\/\/www\.google\.com\/maps\?q=.+&output=embed$/);
    const after = await map.boundingBox();
    expect([after.width, after.height]).toEqual([before.width, before.height]);
    expect(new URL(page.url()).pathname, 'still on the page').toBe('/contact/');
  });
}

test('without JavaScript, Show map is a link to Google Maps and nothing is loaded from Google', async ({ browser, baseURL }) => {
  const context = await browser.newContext({ javaScriptEnabled: false, baseURL });
  try {
    const page = await context.newPage();
    const google = [];
    page.on('request', (r) => /google\.|gstatic\./.test(r.url()) && google.push(r.url()));
    await page.goto('/contact/');
    await expect(page.getByRole('link', { name: 'Show map', exact: true })).toHaveAttribute('href', /^https:\/\/www\.google\.com\/maps\/search\/\?api=1&query=.+/);
    expect(google).toEqual([]);
  } finally {
    await context.close();
  }
});

test('the fields are labelled as the prototype and Tab moves through them in order, skipping the honeypot', async ({ page }) => {
  await page.goto('/contact/');
  const labelled = [
    ['textbox', 'Full name', 'f-name'],
    ['textbox', 'Email address', 'f-email'],
    ['textbox', 'Phone number', 'f-phone'],
    ['combobox', 'Enquiry type', 'f-enquiry'],
    ['textbox', 'Message', 'f-message'],
    ['checkbox', 'I agree to iShot Concept using these details to reply to my enquiry.', 'f-consent'],
  ];
  const form = page.locator('main form.ish-form');
  for (const [role, name, id] of labelled) {
    await expect(form.getByRole(role, { name, exact: true }), name).toHaveAttribute('id', id);
  }
  await expect(page.locator('#f-date')).toHaveAccessibleName('Preferred date');
  await expect(page.locator('#f-phone')).toHaveAccessibleDescription('Optional. We may call or WhatsApp you.');
  await expect(page.locator('#f-date')).toHaveAccessibleDescription("Optional. We'll confirm availability.");
  await expect(form.getByRole('combobox', { name: 'Enquiry type' }).locator('option').first()).toHaveText('Choose one');
  await expect(form.getByRole('combobox', { name: 'Enquiry type' }).locator('option').last()).toHaveText('General question');

  await page.locator('#f-name').focus();
  const order = ['f-name'];
  for (let i = 0; i < 20 && order[order.length - 1] !== 'submit'; i += 1) {
    await page.keyboard.press('Tab');
    const id = await page.evaluate(() => (document.activeElement?.matches('button[type="submit"]') ? 'submit' : document.activeElement?.id || document.activeElement?.tagName));
    if (id !== order[order.length - 1]) order.push(id); // a date input's parts keep the focus on it
  }
  expect(order).toEqual(['f-name', 'f-email', 'f-phone', 'f-enquiry', 'f-date', 'f-message', 'f-consent', 'submit']);
});

test.describe('editor', () => {
  let id = 0;
  test.beforeAll(() => {
    id = Number(last(wp('post list --post_type=page --name=contact --field=ID')));
    try {
      wp(`user delete ${EDITOR.login} --yes`);
    } catch {
      // not there yet
    }
    wp(`user create ${EDITOR.login} ${EDITOR.login}@example.test --role=editor --user_pass=${EDITOR.password}`);
  });
  test.afterAll(() => {
    wp(`user delete ${EDITOR.login} --yes`);
  });

  test('D6: an editor opens it valid, sections locked, and edits both contact notes from the Notes toolbar dropdown', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.goto('/wp-login.php');
    await page.fill('#user_login', EDITOR.login);
    await page.fill('#user_pass', EDITOR.password);
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
    await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
    await page.waitForFunction(() => window.wp?.data?.select('core/preferences'));
    await page.evaluate(() => {
      const prefs = window.wp.data.dispatch('core/preferences');
      prefs.set('core/edit-post', 'welcomeGuide', false);
      prefs.set('core', 'welcomeGuide', false);
    });
    await page.waitForFunction(() => window.wp.data.select('core/block-editor').getBlockCount() > 0);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    const block = canvas.locator('[data-type="ishot/contact-details"]');
    const list = block.locator('.ish-contact-list');
    await expect(list).toBeVisible({ timeout: 30000 });
    await expect(canvas.locator('[data-type="ishot/form-shell"] form.ish-form')).toBeVisible({ timeout: 30000 });

    const state = await page.evaluate(() => {
      const be = window.wp.data.select('core/block-editor');
      const all = be.getClientIdsWithDescendants();
      const details = all.find((cid) => be.getBlockName(cid) === 'ishot/contact-details');
      return {
        invalid: all.map((cid) => be.getBlock(cid)).filter((b) => b && !b.isValid).map((b) => b.name),
        top: be.getBlockOrder().map((cid) => [be.getBlockName(cid), be.getBlockAttributes(cid).templateLock ?? null, be.canMoveBlock(cid), be.canRemoveBlock(cid)]),
        mode: be.getBlockEditingMode(details),
      };
    });
    expect(state.invalid).toEqual([]);
    await expect(canvas.locator('body')).not.toContainText(UNSUPPORTED);
    expect(state.top).toEqual(Array(3).fill(['core/group', 'contentOnly', false, false]));
    expect(state.mode, 'the contact details are content inside the locked section').toBe('contentOnly');

    const modal = page.locator('.components-modal__frame');
    if (await modal.count()) {
      await page.keyboard.press('Escape');
      await expect(modal).toHaveCount(0);
    }
    await expect(list).toContainText('studio & on-location');
    await expect(list).toContainText('Call or WhatsApp');
    await block.click();
    await page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name: 'Notes', exact: true }).click();
    await page.getByLabel('Note after the address').fill('by appointment');
    await page.getByLabel('Note under the phone number').fill('Calls only');
    await expect(list).toContainText('by appointment');
    await expect(list).toContainText('Calls only');
    expect(await page.evaluate(() => window.wp.data.select('core/editor').isEditedPostDirty())).toBe(true);
    await saveShot(page, testInfo, 'contact-post-editor-notes-editor-role.png');
    // Nothing is saved: the test leaves the editor with the change unsaved.
  });
});
