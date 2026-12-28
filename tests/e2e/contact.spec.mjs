// The Contact page (src/pages/Contact.jsx at eafae59) on the wp-env dev site after `wp ishot-theme setup --user=admin`
// filled it with the `contact` pattern (Task 3.3c), with iShot Booking's enquiry form (Phase 3e Task 8).
// - One real enquiry reaches Bookings, Enquiries and the studio's inbox (Mailpit) with the right Reply-To. Every other
//   answer is mocked. What it stores and sends is found by its address and deleted, and so are ALL counters of the contact
//   form's rate limit on this local site: the caller's address, their key, is not known here.
// - Without JavaScript the form's place names the ways to reach the studio, and nothing can be sent.
// - Keyboard order and labels as the prototype; axe and overflow with each result shown, light and Night.
// - D6: an editor opens the page valid, its sections locked, and edits both contact notes from the "Notes" toolbar
//   dropdown inside the contentOnly section. Nothing is saved.
// Named screenshots go to ISHOT_EVIDENCE_DIR when it is set (review evidence), else to the test's output folder.
import { execSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import { axeOn } from '../visual/axe-page.mjs';
import { onDevSite } from './dev-site.mjs';
import { expectReadable } from './readable.mjs';

const saveShot = (page, testInfo, name) =>
  page.screenshot({ path: process.env.ISHOT_EVIDENCE_DIR ? path.join(process.env.ISHOT_EVIDENCE_DIR, name) : testInfo.outputPath(name) });

const wp = (args) => execSync(`npx wp-env run cli wp ${args}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }).trim();
const last = (out) => out.split('\n').pop().trim();

const UNSUPPORTED = /doesn.t include support|This block contains unexpected or invalid content|has encountered an error/i;
const EDITOR = { login: 'e2e-editor-33c', password: 'e2e-editor-33c-pass' };

test.use({ viewport: { width: 1440, height: 900 } });

const MAILPIT = 'http://localhost:8026/api/v1';
const SENDER = 'e2e-contact@client.test';
const CLEAR = `global $wpdb; $wpdb->delete( \\IShot\\Booking\\Persistence\\Schema::enquiries(), array( 'email' => '${SENDER}' ) );
  foreach ( $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE '\\\\_transient\\\\_ishot\\\\_rl\\\\_contact\\\\_%'" ) as $name ) { delete_transient( substr( $name, 11 ) ); }`;
const stored = (baseURL) => onDevSite(`global $wpdb; return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . \\IShot\\Booking\\Persistence\\Schema::enquiries() . ' WHERE email = %s', '${SENDER}' ), ARRAY_A );`, baseURL);

const json = (body, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
const wpError = (status, code, data = {}) => json({ code, message: `Text of ${code}.`, data: { status, ...data } }, status);
const RECEIVED = json({ status: 'received' }, 202);

const form = (page) => page.locator('main form.ish-form');
const send = (page) => page.getByRole('button', { name: 'Send message' });
const problem = (page) => page.locator('#f-problem');
const summary = (page) => page.locator('#f-errors');
const sent = (page) => page.locator('#f-sent');

/** Opens the page. With `replies` POST /contact answers with them in turn (the last one stays). Gives what was sent. */
async function open(page, { replies, theme = 'light' } = {}) {
  const posts = [];
  await page.addInitScript((choice) => localStorage.setItem('ishot-theme', choice), theme);
  if (replies) {
    await page.route('**/ishot/v1/contact', async (route) => {
      posts.push({ headers: route.request().headers(), key: route.request().headers()['idempotency-key'], body: route.request().postDataJSON() });
      const reply = replies[Math.min(posts.length, replies.length) - 1];
      return 'function' === typeof reply ? reply(route) : route.fulfill(reply);
    });
  }
  await page.goto('/contact/');
  await expect(send(page)).toBeEnabled();
  return posts;
}

async function fill(page) {
  await page.getByLabel('Full name').fill('Ada Test');
  await page.getByLabel('Email address').fill(SENDER);
  await page.getByLabel('Enquiry type').selectOption('General question');
  await page.locator('#f-message').fill('Do you photograph\nnaming ceremonies?');
  await page.locator('#f-consent').check();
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
  await expect(page.locator('main .ish-split--top > .ish-enquiry form.ish-form h2#form-title')).toHaveText('Send an enquiry');
  await expect(page.locator('main .ish-split--top .ish-social .fo-icon-btn')).toHaveCount(3);
  await expect(page.locator('main section[aria-labelledby="map-title"] .fo-img.ish-r-wide')).toHaveAttribute('data-ishot-map-title', /^Map of /);
  await expect(page.locator('main form.ish-form').getByRole('alert')).toHaveCount(0);
  await saveShot(page, testInfo, 'contact-front-end-1440.png');
});

test.describe('a real enquiry', () => {
  const clear = async (baseURL) => {
    onDevSite(`${CLEAR} return true;`, baseURL);
    await fetch(`${MAILPIT}/search?query=${encodeURIComponent(`reply-to:${SENDER}`)}`, { method: 'DELETE' }).catch(() => {});
  };
  test.beforeAll(({ baseURL }) => clear(baseURL));
  test.afterAll(({ baseURL }) => clear(baseURL));

  test('it is stored, reaches the studio with the sender as Reply-To, and shows in wp-admin', async ({ page, baseURL }, testInfo) => {
    test.setTimeout(120_000);
    await open(page);
    await fill(page);
    await page.getByLabel('Phone number').fill('0880000000');
    await page.locator('#f-date').fill('2030-05-04');
    await send(page).click();
    await expect(sent(page)).toBeFocused();
    await expect(sent(page)).toContainText('Message sent.');
    await expect(form(page)).toBeHidden();
    await saveShot(page, testInfo, 'contact-sent-1440.png');

    const rows = stored(baseURL);
    expect(rows).toHaveLength(1);
    expect(rows[0]).toMatchObject({ name: 'Ada Test', phone: '0880000000', enquiry_type: 'General question', preferred_date: '2030-05-04', message: 'Do you photograph\nnaming ceremonies?' });
    onDevSite('\\IShot\\Booking\\Contact\\Enquiries::run(); return true;', baseURL); // Else the site's own queue does, in its time.
    const search = async () => (await (await fetch(`${MAILPIT}/search?query=${encodeURIComponent(`reply-to:${SENDER}`)}`)).json()).messages;
    await expect.poll(async () => (await search()).length).toBe(1);
    const mail = await (await fetch(`${MAILPIT}/message/${(await search())[0].ID}`)).json();
    expect(mail.ReplyTo.map((to) => to.Address)).toEqual([SENDER]);
    expect(mail.Text).toContain('naming ceremonies?');

    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
    await page.goto('/wp-admin/admin.php?page=ishot-enquiries');
    await expect(page.locator('#wpbody-content')).toContainText(SENDER);
  });
});

test('"Send another message" gives an empty form, and the next message a key of its own', async ({ page }) => {
  const posts = await open(page, { replies: [RECEIVED] });
  await fill(page);
  await send(page).click();
  await page.getByRole('button', { name: 'Send another message' }).click();
  await expect(page.locator('#f-name')).toBeFocused();
  await expect(sent(page)).toBeHidden();
  for (const id of ['name', 'email', 'enquiry', 'message']) await expect(page.locator(`#f-${id}`)).toHaveValue('');
  await expect(page.locator('#f-consent')).not.toBeChecked();
  await expect(form(page).locator('[aria-invalid]')).toHaveCount(0);
  await fill(page);
  await send(page).click();
  await expect(sent(page)).toBeFocused();
  expect(posts).toHaveLength(2);
  expect(posts[0].key).toMatch(/^[\w-]{16,}$/);
  expect(posts[1].key).not.toBe(posts[0].key);
  expect(posts[0].body).toEqual({ name: 'Ada Test', email: SENDER, phone: '', enquiry: 'General question', date: '', message: 'Do you photograph\nnaming ceremonies?', consent: true, website: '' });
});

test('sent with Enter, the next form is empty and without errors', async ({ page }) => {
  await open(page, { replies: [RECEIVED] });
  await fill(page);
  await page.locator('#f-email').press('Enter');
  await expect(sent(page)).toBeFocused();
  await page.getByRole('button', { name: 'Send another message' }).click();
  await expect(page.locator('#f-name')).toBeFocused();
  await expect(form(page).locator('[aria-invalid]')).toHaveCount(0);
  await expect(page.locator('#f-email-error')).toBeHidden();
});

test('half a date typed while the message is on its way is not lost without a word', async ({ page, browserName }) => {
  test.skip('webkit' === browserName, 'this build has no date field: any text is a value, which the next test covers');
  let release;
  const held = new Promise((done) => (release = done));
  await open(page, { replies: [async (route) => { await held; await route.fulfill(RECEIVED); }] });
  await fill(page);
  await send(page).click();
  await page.locator('#f-date').focus();
  await page.keyboard.type('05');
  release();
  await expect(problem(page)).toContainText('an earlier version had already arrived');
  await expect(sent(page)).toBeHidden();
});

test('an empty form is not sent: each error is named, linked and taken away once it is put right', async ({ page }) => {
  const posts = await open(page, { replies: [RECEIVED] });
  await send(page).click();
  await expect(summary(page)).toBeFocused();
  await expect(summary(page).locator('strong')).toHaveText('There are 5 problems to fix.');
  await expect(summary(page).locator('li:visible')).toHaveText(['Full name: Enter your name.', 'Email address: Enter your email address.', 'Enquiry type: Choose what your enquiry is about.', 'Message: Write at least 10 characters.', 'Consent: Tick the box so we can reply to you.']);
  await summary(page).getByRole('link', { name: /^Message/ }).click();
  await expect(page.locator('#f-message')).toBeFocused();
  await expect(page.locator('#f-message')).toHaveAccessibleDescription('Write at least 10 characters.');
  await page.locator('#f-message').fill('Long enough now');
  await expect(page.locator('#f-message')).not.toHaveAttribute('aria-invalid');
  await expect(page.locator('#f-message-error')).toBeHidden();
  expect(posts).toHaveLength(0);
});

test('a day gone by and half a date are named; the date can be left empty', async ({ page }) => {
  const posts = await open(page, { replies: [RECEIVED] });
  await fill(page);
  await page.locator('#f-date').fill('2020-01-01');
  await send(page).click();
  await expect(summary(page).locator('li:visible')).toHaveText(['Preferred date: Choose today or a later day.']);
  await page.locator('#f-date').fill('');
  await page.locator('#f-date').focus();
  await page.keyboard.type('05');
  await send(page).click();
  await expect(summary(page).locator('li:visible')).toHaveText(['Preferred date: Enter a full date, or leave it empty.']);
  expect(posts).toHaveLength(0);
  await page.locator('#f-date').focus();
  for (const key of ['Backspace', 'Backspace']) await page.keyboard.press(key);
  await page.locator('#f-message').focus();
  await expect(page.locator('#f-date-error'), 'emptied by keyboard').toBeHidden();
  await expect(page.locator('#f-date')).not.toHaveAttribute('aria-invalid');
  await send(page).click();
  await expect(sent(page)).toBeFocused();
});

test('fields the server refuses are shown in the form', async ({ page }) => {
  await open(page, { replies: [wpError(400, 'rest_invalid_param', { params: { email: 'x', date: 'x' } })] });
  await fill(page);
  await send(page).click();
  await expect(summary(page)).toBeFocused();
  await expect(summary(page).locator('li:visible')).toHaveText(['Email address: Enter an email address like name@example.com.', 'Preferred date: Choose today or a later day.']);
  await expect(page.locator('#f-email')).toHaveAttribute('aria-invalid', 'true');
});

const ANSWERS = {
  limited: [wpError(429, 'ishot_rate_limited'), 'Too many messages.', true],
  notSaved: [wpError(503, 'ishot_not_saved'), 'We could not save your message.', true],
  proxy: [{ status: 503, contentType: 'text/html', body: '<h1>Down</h1>' }, "We couldn't confirm that your message arrived.", true],
  lost: [(route) => route.abort(), "We couldn't confirm that your message arrived.", true],
  reused: [wpError(409, 'ishot_key_reused'), 'This message was not sent,', false],
  invalid: [wpError(400, 'rest_invalid_param', { params: { phone: 'x' } }), 'Your message was not accepted.', true],
  refused: [wpError(403, 'rest_forbidden'), "We couldn't send your message.", true],
};
for (const [name, [reply, text, sameKey]] of Object.entries(ANSWERS)) {
  test(`not received (${name}): the reason and the studio's email, the text stays, and the next press ${sameKey ? 'keeps' : 'changes'} the key`, async ({ page }) => {
    const posts = await open(page, { replies: [reply, RECEIVED] });
    await fill(page);
    await send(page).click();
    await expect(problem(page)).toBeFocused();
    await expect(problem(page)).toContainText(text);
    const email = (await page.locator('main .ish-contact-list a[href^="mailto:"]').textContent())?.trim();
    await expect(problem(page)).toContainText(`Or email us at ${email}.`);
    await expect(sent(page)).toBeHidden();
    await expect(page.locator('#f-message')).toHaveValue('Do you photograph\nnaming ceremonies?');
    expect(posts, 'nothing is sent again by itself').toHaveLength(1);
    await send(page).click();
    await expect(sent(page)).toBeFocused();
    expect(posts[1].key === posts[0].key).toBe(sameKey);
  });
}

test('a changed message gets a new key', async ({ page }) => {
  const posts = await open(page, { replies: [wpError(503, 'ishot_not_saved'), RECEIVED] });
  await fill(page);
  await send(page).click();
  await expect(problem(page)).toBeFocused();
  await page.locator('#f-message').fill('Another question altogether');
  await send(page).click();
  await expect(sent(page)).toBeFocused();
  expect(posts[1].key).not.toBe(posts[0].key);
});

test('a double press sends once, the button says it is busy, and no nonce or address is given away', async ({ page }) => {
  let release;
  const held = new Promise((done) => (release = done));
  const posts = await open(page, { replies: [async (route) => { await held; await route.fulfill(RECEIVED); }] });
  await fill(page);
  await send(page).dblclick();
  await expect(send(page)).toHaveAttribute('aria-busy', 'true');
  await expect(page.locator('[aria-live="polite"]').filter({ hasText: 'Sending your message…' })).toHaveCount(1);
  await page.locator('#f-name').press('Enter');
  release();
  await expect(sent(page)).toBeFocused();
  expect(posts).toHaveLength(1);
  expect(posts[0].headers['x-wp-nonce']).toBeUndefined();
  expect(new URL(page.url()).search).toBe('');
});

test('what is changed while the message is on its way is not called sent', async ({ page }) => {
  let release;
  const held = new Promise((done) => (release = done));
  const posts = await open(page, { replies: [async (route) => { await held; await route.fulfill(RECEIVED); }, RECEIVED] });
  await fill(page);
  await send(page).click();
  await page.getByLabel('Phone number').fill('0881');
  release();
  await expect(problem(page)).toContainText('an earlier version had already arrived');
  await expect(page.getByLabel('Phone number')).toBeFocused();
  await expect(sent(page)).toBeHidden();
  await send(page).click();
  await expect(sent(page)).toBeFocused();
  expect(posts[1].body.phone).toBe('0881');
  expect(posts[1].key).not.toBe(posts[0].key);
});

test('a sent message does not come back into the form', async ({ page }) => {
  await open(page, { replies: [RECEIVED] });
  await fill(page);
  await send(page).click();
  await expect(sent(page)).toBeFocused();
  await expect(page.locator('#f-message')).toHaveValue('');
  await page.reload();
  await expect(send(page)).toBeEnabled();
  await expect(page.locator('#f-message')).toHaveValue('');
  await expect(page.locator('#f-email')).toHaveValue('');
});

test('what a bot puts in the hidden field is sent along, for the server to drop', async ({ page }) => {
  const posts = await open(page, { replies: [RECEIVED] });
  await fill(page);
  await page.locator('#f-botcheck').evaluate((el) => (el.value = 'https://spam.example'));
  await send(page).click();
  await expect(sent(page)).toBeFocused();
  expect(posts[0].body.website).toBe('https://spam.example');
});

for (const viewport of [{ width: 375, height: 667 }, { width: 1440, height: 900 }]) {
  test(`without JavaScript (${viewport.width}px) the form's place names the ways to reach the studio`, async ({ browser, baseURL }, testInfo) => {
    const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport });
    try {
      const page = await context.newPage();
      await page.goto('/contact/');
      const box = page.locator('.ish-enquiry noscript .fo-alert');
      await expect(box.locator('p')).toHaveText('This form needs JavaScript. To reach us without it:');
      for (const scheme of ['tel:', 'https://wa.me/', 'mailto:']) await expect(box.locator(`a[href^="${scheme}"]`)).toBeVisible();
      for (const hidden of ['.ish-enquiry__wait', '#f-name', '.ish-enquiry button[type="submit"]', '#f-sent']) await expect(page.locator(hidden)).toBeHidden();
      await saveShot(page, testInfo, `contact-nojs-${viewport.width}.png`);
    } finally {
      await context.close();
    }
  });
}

test('when the script is blocked, the page says how to reach the studio and nothing can be sent', async ({ page }) => {
  await page.route(/\/contact-form\/view\.js/, (route) => route.abort());
  await page.goto('/contact/');
  await expect(page.locator('.ish-enquiry__wait')).toContainText('This form needs JavaScript.');
  await page.locator('#f-name').fill('Ada');
  await page.locator('#f-name').press('Enter');
  await expect(page).toHaveURL(/\/contact\/$/);
  await expect(page.locator('#f-name')).toHaveValue('Ada');
});

const SCREENS = {
  form: null,
  errors: null,
  problem: wpError(503, 'ishot_not_saved'),
  sent: RECEIVED,
};
for (const theme of ['light', 'dark']) {
  test(`axe and overflow, ${theme}`, async ({ browser, baseURL }) => {
    test.setTimeout(120_000);
    for (const [name, reply] of Object.entries(SCREENS)) {
      const context = await browser.newContext({ baseURL, viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
      const page = await context.newPage();
      await open(page, { replies: [reply ?? RECEIVED], theme });
      if (reply) await fill(page);
      if ('form' !== name) await send(page).click();
      if ('form' !== name) await expect({ errors: summary(page), problem: problem(page), sent: sent(page) }[name]).toBeFocused();
      for (const [width, height] of [[1440, 900], [768, 1024], [375, 812], [320, 640]]) {
        await page.setViewportSize({ width, height });
        const { violations } = await (await axeOn(page)).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), `${name} ${width}`).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${name} ${width}: overflow`).toBeLessThanOrEqual(0);
        if (process.env.ISHOT_EVIDENCE_DIR) await page.screenshot({ fullPage: true, path: path.join(process.env.ISHOT_EVIDENCE_DIR, `contact-${name}-${theme}-${width}.png`) });
      }
      await expectReadable(page, `${name}, ${theme}`);
      await context.close();
    }
  });
}

const MAP_NOTICE = 'This map is provided by Google. If you choose to display it, your browser connects to Google, which receives your IP address and may use cookies.';

// Q-8 (owner decision 2026-12-21): nothing is requested from Google before "Show map". Google itself is stubbed.
for (const [name, viewport] of [['375', { width: 375, height: 667 }], ['1440', { width: 1440, height: 900 }]]) {
  test(`the map loads only when Show map is pressed (${name}px, keyboard)`, async ({ page, baseURL, browserName }, testInfo) => {
    await page.setViewportSize(viewport);
    const google = [];
    const elsewhere = [];
    page.on('request', (r) => /^https?:/.test(r.url()) && new URL(r.url()).host !== new URL(baseURL).host && elsewhere.push(r.url()));
    await page.route(/google\.|gstatic\.|googleapis\./, (route) => {
      google.push(route.request().url());
      return route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>map</title>' });
    });
    await page.goto('/contact/');
    expect(await page.locator('link[rel="preconnect"], link[rel="dns-prefetch"]').evaluateAll((all) => all.map((l) => l.href)), 'no connection is prepared').toEqual([]);
    const frame = page.locator('main section[aria-labelledby="map-title"] .ish-map');
    const show = frame.getByRole('button', { name: 'Show map', exact: true });
    await expect(frame.getByText('Google Maps', { exact: true })).toBeVisible();
    await expect(frame.getByText(MAP_NOTICE, { exact: true })).toBeVisible();
    await expect(show, 'a screen reader reads the notice with the button').toHaveAccessibleDescription(MAP_NOTICE);
    await show.scrollIntoViewIfNeeded();
    await page.waitForLoadState('networkidle');
    expect(elsewhere, 'nothing from any other site before the press').toEqual([]);
    await expect(frame.locator('iframe')).toHaveCount(0);
    const before = await frame.boundingBox();
    if (viewport.width > 375) expect(before.width / before.height, 'the prototype frame, 21:9').toBeCloseTo(21 / 9, 1);
    // On phones it grows with the notice, and not further.
    const asks = await frame.locator('.ish-map__ask').boundingBox();
    expect(Math.abs(before.height - Math.max(asks.height, (before.width * 9) / 21)), 'no higher than the notice needs').toBeLessThanOrEqual(1);
    expect(await frame.evaluate((el) => el.scrollHeight <= el.clientHeight), 'nothing is cut off').toBe(true);
    await saveShot(page, testInfo, `contact-map-ask-${name}.png`);
    const { violations } = await (await axeOn(page)).include('.ish-map').analyze();
    expect(violations.map((v) => v.id)).toEqual([]);

    const open = page.getByRole('link', { name: 'Open in Google Maps', exact: true });
    await show.focus();
    await page.keyboard.press('Tab');
    if (browserName !== 'webkit') await expect(open, 'the link comes after the button').toBeFocused(); // Safari's Tab skips links.
    await show.focus();
    await page.keyboard.press(name === '375' ? 'Space' : 'Enter');
    const map = frame.locator('iframe');
    await expect(map).toHaveAttribute('title', /^Map of /);
    await expect(map).toBeFocused();
    await expect(show).toHaveCount(0);
    await expect.poll(() => google.length).toBe(1);
    expect(google[0]).toMatch(/^https:\/\/www\.google\.com\/maps\?q=.+&output=embed$/);
    const after = await map.boundingBox();
    expect(after.width / after.height, 'the loaded map is 21:9').toBeCloseTo(21 / 9, 1);
    if (viewport.width > 375) expect([after.width, after.height]).toEqual([before.width, before.height]);
    await expect(open, 'the link stays').toBeVisible();
    expect(new URL(page.url()).pathname, 'still on the page').toBe('/contact/');
  });
}

// Stage 4 review, R-4: the frame shows the browser's own error page then, which this page cannot detect.
test('when the map does not load, the link to Google Maps is still there', async ({ page }) => {
  await page.route(/google\.|gstatic\./, (route) => route.abort());
  await page.goto('/contact/');
  const section = page.locator('main section[aria-labelledby="map-title"]');
  const open = section.getByRole('link', { name: 'Open in Google Maps', exact: true });
  await expect(open, 'before the map too').toHaveAttribute('href', /^https:\/\/www\.google\.com\/maps\/search\/\?api=1&query=.+/);
  await section.getByRole('button', { name: 'Show map', exact: true }).click();
  await expect(section.locator('iframe')).toHaveCount(1);
  await expect(open).toHaveCount(1);
  const [frame, link] = [await section.locator('.ish-map').boundingBox(), await open.boundingBox()];
  expect(link.y, 'below the frame, never covered by it').toBeGreaterThanOrEqual(frame.y + frame.height);
  expect(link.height, 'target size').toBeGreaterThanOrEqual(24);
  const { violations } = await (await axeOn(page)).include('.ish-map__link').analyze();
  expect(violations.map((v) => v.id)).toEqual([]);
});

// Stage 4 review, R-5: 320 px, the zoom of the browser (200% of 1280 px is 640 px), WCAG 1.4.12's text spacing, and
// text alone at 200%, as Firefox can enlarge it.
for (const [name, width, change] of [['320 px', 320], ['200% zoom', 640], ['text spacing', 320, 'spacing'], ['text at 200%', 375, 'text'], ['text at 200%, 320 px', 320, 'text']]) {
  test(`the map question is not cut off: ${name}`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width, height: 640 });
    await page.goto('/contact/');
    const frame = page.locator('main section[aria-labelledby="map-title"] .ish-map');
    if (change === 'spacing') await page.addStyleTag({ content: '.ish-map * { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } .ish-map p { margin-bottom: 2em !important; }' });
    if (change === 'text') {
      await frame.evaluate((el) => {
        const sizes = [...el.querySelectorAll('*')].map((n) => [n, getComputedStyle(n)]).map(([n, s]) => [n, parseFloat(s.fontSize), parseFloat(s.lineHeight)]);
        for (const [n, size, line] of sizes) Object.assign(n.style, { fontSize: `${size * 2}px`, lineHeight: `${line * 2}px` });
      });
    }
    await frame.scrollIntoViewIfNeeded();
    await saveShot(page, testInfo, `contact-map-ask-${name.replace(/\W+/g, '-')}.png`);
    const cut = await frame.evaluate((el) => {
      const box = el.getBoundingClientRect();
      const out = (r) => r.left < box.left - 1 || r.right > box.right + 1 || r.top < box.top - 1 || r.bottom > box.bottom + 1;
      return [...el.querySelectorAll('p, button')].filter((n) => {
        const text = document.createRange();
        text.selectNodeContents(n);
        return out(n.getBoundingClientRect()) || out(text.getBoundingClientRect());
      }).map((n) => n.textContent);
    });
    expect(cut).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), 'no sideways scroll').toBe(true);
  });
}

test('without JavaScript there is the link to Google Maps, no dead button, and nothing is loaded from Google', async ({ browser, baseURL }) => {
  const context = await browser.newContext({ javaScriptEnabled: false, baseURL });
  try {
    const page = await context.newPage();
    const google = [];
    page.on('request', (r) => /google\.|gstatic\./.test(r.url()) && google.push(r.url()));
    await page.goto('/contact/');
    await expect(page.getByRole('button', { name: 'Show map', exact: true })).toHaveCount(0);
    await expect(page.getByText(MAP_NOTICE)).toBeHidden();
    await expect(page.getByRole('link', { name: 'Open in Google Maps', exact: true })).toHaveAttribute('href', /^https:\/\/www\.google\.com\/maps\/search\/\?api=1&query=.+/);
    expect(google).toEqual([]);
  } finally {
    await context.close();
  }
});

test('the fields are labelled as the prototype and Tab moves through them in order, skipping the honeypot', async ({ page }) => {
  await open(page);
  const labelled = [
    ['textbox', 'Full name', 'f-name'],
    ['textbox', 'Email address', 'f-email'],
    ['textbox', 'Phone number', 'f-phone'],
    ['combobox', 'Enquiry type', 'f-enquiry'],
    ['textbox', 'Message', 'f-message'],
    ['checkbox', 'I agree to iShot Concept using these details to reply to my enquiry.', 'f-consent'],
  ];
  for (const [role, name, id] of labelled) {
    await expect(form(page).getByRole(role, { name, exact: true }), name).toHaveAttribute('id', id);
  }
  await expect(page.locator('#f-date')).toHaveAccessibleName('Preferred date');
  await expect(page.locator('#f-phone')).toHaveAccessibleDescription('Optional. We may call or WhatsApp you.');
  await expect(page.locator('#f-date')).toHaveAccessibleDescription("Optional. We'll confirm availability.");
  await expect(form(page).getByRole('combobox', { name: 'Enquiry type' }).locator('option').first()).toHaveText('Choose one');
  await expect(form(page).getByRole('combobox', { name: 'Enquiry type' }).locator('option').last()).toHaveText('General question');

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
    await expect(canvas.locator('[data-type="ishot/contact-form"] .components-placeholder')).toBeVisible({ timeout: 30000 });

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
