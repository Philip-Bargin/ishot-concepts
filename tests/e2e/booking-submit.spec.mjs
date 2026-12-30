// Phase 3e Task 5 on the wp-env dev site: sending a booking. The answers that cannot be had on demand are mocked, one
// test per row of the plan's table; the bookings, the lost answer and the race are real. Everything it makes (three
// services, their bookings and emails) is marked or belongs to those services, and is deleted. So are ALL counters of the
// booking and manage rate limits on this local site: the caller's address, their key, is not
// known here. What a killed run has left is deleted too.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-submit.spec.mjs --workers=1
import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { axeOn } from '../visual/axe-page.mjs';
import { MARKER, clearBookings, onDevSite } from './dev-site.mjs';
import { expectReadable } from './readable.mjs';

const MINE = 'booking-submit';
const MAILPIT = 'http://localhost:8026/api/v1';
const EMAIL = 'e2e-submit@client.test';
const OTHER = 'e2e-submit-2@client.test';
/** Only bookings of the marked services AND of this file's clients; then the services themselves. */
const CLEAR = clearBookings(MINE, EMAIL, OTHER);
const bookings = (baseURL, service) => onDevSite(`global $wpdb; return $wpdb->get_results( $wpdb->prepare( 'SELECT id, start_utc, status FROM ' . \\IShot\\Booking\\Persistence\\Schema::bookings() . ' WHERE service_id = %d', ${service} ), ARRAY_A );`, baseURL);

let made;
test.beforeAll(({ baseURL }) => {
  made = onDevSite(`${CLEAR}
    $service = static fn( $title ) => wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => $title, 'menu_order' => 900, 'meta_input' => array( 'bookable' => '1', 'duration_min' => 90, '${MARKER}' => '${MINE}' ) ) );
    return array( 'path' => $service( 'E2E submit path' ), 'lost' => $service( 'E2E submit lost' ), 'race' => $service( 'E2E submit race' ) );`, baseURL);
});
test.afterAll(async ({ baseURL }) => {
  onDevSite(`${CLEAR} return $gone;`, baseURL);
  // The client's emails and the studio's: both name one of the marked services.
  await fetch(`${MAILPIT}/search?query=${encodeURIComponent('"E2E submit"')}`, { method: 'DELETE' }).catch(() => {});
});

const json = (body, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
const wpError = (status, code, data = {}, message = `Text of ${code}.`) => json({ code, message, data: { status, ...data } }, status);
const TOKEN = 'ab'.repeat(32);
const SAVED = { reference: '#12', status: 'requested', start: '2026-12-14T09:00:00+00:00', end: '2026-12-14T10:30:00+00:00', hold_expires_at: '2026-12-12T09:00:00+00:00' };
const CREATED = json({ ...SAVED, token: TOKEN }, 201);

/** GET /availability with sessions of an hour only: then the finish needs no choice. */
const dayAnswer = (times, date = '2026-12-14') => ({ date, times, min: 60, step: 30, longest: Object.fromEntries(times.map((t) => [t, 60])) });

const heading = (page) => page.locator('main h2.ish-step-title');
const next = (page) => page.getByRole('button', { name: 'Continue' }).and(page.locator(':visible'));
const send = (page) => page.getByRole('button', { name: 'Send request' });
const again = (page) => page.getByRole('button', { name: 'Try again' }).and(page.locator(':visible'));
const problem = (page) => page.locator('#b-problem');
const when = (page) => page.locator('.fo-summary:not(.ish-book__aside) dt', { hasText: 'When' }).locator('xpath=following-sibling::dd[1]');
const done = (page) => page.locator('#done-title');

/** To Confirm. With `replies` the API is mocked, and POST /bookings answers with them in turn (the last one stays). */
async function toConfirm(page, { replies, email = EMAIL, service = 'E2E submit path', theme = 'light', pick = (days) => days.first() } = {}) {
  const posts = [];
  await page.addInitScript((choice) => localStorage.setItem('ishot-theme', choice), theme);
  if (replies) {
    await page.route('**/book/**', async (route) => {
      const response = await route.fetch();
      return route.fulfill({ response, body: (await response.text()).replace(/data-month="[^"]*"/, 'data-month="2026-12"') });
    });
    await page.route('**/ishot/v1/availability**', (route) => {
      const params = new URL(route.request().url()).searchParams;
      return route.fulfill(json(params.get('month')
        ? { month: params.get('month'), today: '2026-12-10', first_month: '2026-12', last_month: '2026-12', open: ['2026-12-14', '2026-12-15'] }
        : dayAnswer(['09:00', '11:00'], params.get('date'))));
    });
    await page.route('**/ishot/v1/bookings', async (route) => {
      posts.push({ key: route.request().headers()['idempotency-key'], body: route.request().postDataJSON() });
      const reply = replies[Math.min(posts.length, replies.length) - 1];
      return 'function' === typeof reply ? reply(route) : route.fulfill(reply);
    });
  }
  await page.goto('/book/');
  await page.locator('.ish-option', { hasText: service }).click();
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await pick(page.locator('.ish-cal__day:enabled')).click();
  await page.locator('.fo-slot').first().click();
  if (!replies) await page.locator('.fo-slot[data-minutes]').first().click(); // The real API offers several finish times.
  await next(page).click();
  await expect(heading(page)).toHaveText('03 · Your details');
  await expect(heading(page)).toBeFocused();
  await page.getByLabel('Full name').fill('Ada Test');
  await page.getByLabel('Email address').fill(email);
  await page.locator('#b-consent').check();
  await next(page).click();
  await expect(heading(page)).toHaveText('04 · Confirm');
  await expect(heading(page)).toBeFocused();
  return posts;
}
async function detailsKept(page) {
  await expect(page.locator('#b-name')).toHaveValue('Ada Test');
  await expect(page.locator('#b-email')).toHaveValue(EMAIL);
  await expect(page.locator('#b-consent')).toBeChecked();
}

test.use({ viewport: { width: 1440, height: 900 } });

test('main path: a real booking, its calendar file, email and link', async ({ page, baseURL }) => {
  const seen = [];
  page.on('request', (r) => seen.push(r.url()));
  page.on('console', (m) => seen.push(m.text()));
  page.on('pageerror', (e) => seen.push(`ERROR ${e.message}`));
  await toConfirm(page);
  const chosen = (await when(page).textContent()).replace(/Studio time.*/, '');
  const answered = page.waitForResponse((r) => r.url().endsWith('/ishot/v1/bookings'));
  await send(page).click();
  const saved = await (await answered).json();
  await expect(done(page)).toHaveText('Request received');
  await expect(done(page)).toBeFocused();
  await expect(page.locator('h1:visible')).toHaveCount(1);
  await expect(page.locator('.ish-option:visible, .fo-steps:visible')).toHaveCount(0);
  const main = page.locator('main');
  await expect(main).toContainText(`Reference ${saved.reference}`);
  await expect(main).toContainText(`E2E submit path, ${chosen}`);
  await expect(main).toContainText(`We'll email ${EMAIL} to confirm`);
  await expect(main).toContainText(/Held until \w+day \d{1,2} \w+ \d{4}, \d\d:\d\d\. Studio time/);
  const whatsapp = await page.getByRole('link', { name: 'Message on WhatsApp' }).getAttribute('href');
  expect(decodeURIComponent(whatsapp)).toContain(`I just requested E2E submit path on`);
  expect(decodeURIComponent(whatsapp)).toContain(`Reference ${saved.reference}.`);

  const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Add to calendar' }).click()]);
  expect(file.suggestedFilename()).toBe(`ishot-${saved.reference.slice(1)}.ics`);
  const ics = readFileSync(await file.path(), 'utf8');
  const stamp = new Date(saved.start).toISOString().replace(/[-:]|\.\d+/g, '');
  expect(ics).toContain(`DTSTART:${stamp}`);
  expect(ics).toContain('STATUS:TENTATIVE');

  // The token is nowhere but in memory.
  expect(saved.token).toMatch(/^[0-9a-f]{64}$/);
  const kept = await page.evaluate(() => [document.documentElement.outerHTML, document.cookie, JSON.stringify(localStorage), JSON.stringify(sessionStorage), location.href].join('\n'));
  const inStore = await page.evaluate(async () => {
    // Every value that is no getter: those need a scope, and can only repeat these.
    const { state } = (await import('@wordpress/interactivity')).store('ishot/booking-flow');
    return JSON.stringify(Object.entries(Object.getOwnPropertyDescriptors(state)).filter(([, d]) => !d.get).map(([name, d]) => [name, d.value]));
  });
  expect(inStore).toContain(saved.reference);
  expect(inStore.includes(saved.token)).toBe(false);
  expect(kept.includes(saved.token)).toBe(false);
  expect(seen.filter((s) => s.includes(saved.token) || s.startsWith('ERROR'))).toEqual([]);

  // The email says the same.
  onDevSite('do_action( \\IShot\\Booking\\Notifications\\Queue::SEND_HOOK ); return true;', baseURL);
  let mail;
  await expect.poll(async () => {
    const found = await (await fetch(`${MAILPIT}/search?query=${encodeURIComponent(`to:${EMAIL} subject:"received your booking request"`)}`)).json();
    mail = found.messages[0];
    return found.messages.length;
  }, { timeout: 20_000 }).toBeGreaterThan(0);
  const { HTML, Text } = await (await fetch(`${MAILPIT}/message/${mail.ID}`)).json();
  const text = `${HTML}\n${Text}`;
  // Only hashes are stored, so every email has a token of its own: it opens the same booking.
  const [, emailed] = text.match(/\/manage-booking\/#token=([0-9a-f]{64})/);
  const opened = async (token) => (await fetch(`${baseURL}/wp-json/ishot/v1/manage`, { headers: { 'X-Ishot-Manage-Token': token } })).json();
  const [byEmail, byPage] = [await opened(emailed), await opened(saved.token)];
  expect(byEmail.reference).toBe(saved.reference);
  expect(byEmail.start).toBe(saved.start);
  expect(byEmail).toEqual(byPage);
  expect(text).toContain(saved.reference);
  // Emails write times in the site's own format, such as 9:00 am.
  const [hours, minutes] = chosen.match(/\d\d:\d\d/)[0].split(':');
  expect(text).toMatch(new RegExp(`Time: 0?(${Number(hours)}|${Number(hours) % 12 || 12}):${minutes}`));

  await page.getByRole('button', { name: 'Change or cancel' }).click();
  await page.waitForURL((url) => url.pathname === '/manage-booking/');
  await expect(page.locator('main h1:visible')).toHaveText('Your booking'); // The link was good, and Task 6's page has taken it out of the address.
  await expect(page.locator('main')).toContainText(`Reference ${saved.reference}`);
  expect(page.url().endsWith('/manage-booking/')).toBe(true);
  expect(seen.filter((s) => s.includes(saved.token) && !s.includes('#token='))).toEqual([]);
});

test('a lost answer: "Try again" shows the one booking there is', async ({ page, baseURL }) => {
  await toConfirm(page, { service: 'E2E submit lost' });
  let lose = true;
  const keys = [];
  await page.route('**/ishot/v1/bookings', async (route) => {
    keys.push(route.request().headers()['idempotency-key']);
    if (!lose) return route.continue();
    lose = false;
    await route.fetch(); // The server has answered; the browser never hears of it.
    return route.abort('connectionreset');
  });
  await send(page).click();
  await expect(problem(page)).toContainText("We couldn't confirm that your request arrived.Try again: you won't be booked twice.");
  await expect(problem(page)).toBeFocused();
  expect(bookings(baseURL, made.lost)).toHaveLength(1);
  await again(page).click();
  await expect(done(page)).toBeFocused();
  await expect(page.locator('main')).toContainText('Your link to change or cancel it is in the email we sent you.');
  await expect(page.getByRole('button', { name: 'Change or cancel' })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Add to calendar' })).toBeHidden();
  expect(new Set(keys).size).toBe(1);
  expect(bookings(baseURL, made.lost)).toHaveLength(1);
});

test('two visitors, one time: one gets it, the other an alternative', async ({ browser, baseURL }) => {
  const contexts = await Promise.all([browser.newContext({ baseURL }), browser.newContext({ baseURL })]);
  const pages = await Promise.all(contexts.map((c) => c.newPage()));
  // Two addresses: one address may have three requests waiting, and the tests above made two.
  for (const [i, page] of pages.entries()) await toConfirm(page, { service: 'E2E submit race', email: [EMAIL, OTHER][i], pick: (days) => days.last() });
  await Promise.all(pages.map((page) => send(page).click()));
  await Promise.all(pages.map((page) => expect(done(page).or(problem(page)).and(page.locator(':visible'))).toBeVisible()));
  const loser = (await done(pages[0]).isVisible()) ? pages[1] : pages[0];
  await expect(problem(loser)).toContainText('That time was just booked by someone else.');
  await expect(problem(loser)).toBeFocused();
  expect(bookings(baseURL, made.race)).toHaveLength(1);
  await expect(when(loser)).not.toContainText(':');
  const choice = problem(loser).getByRole('button').first();
  const [, time] = (await choice.textContent()).split(', ');
  await choice.click();
  await expect(heading(loser)).toBeFocused();
  await expect(problem(loser)).toBeHidden();
  await expect(when(loser)).toContainText(time);
  await send(loser).click();
  await expect(done(loser)).toBeFocused();
  const rows = bookings(baseURL, made.race);
  expect(rows).toHaveLength(2);
  expect(new Set(rows.map((r) => r.start_utc)).size).toBe(2);
  for (const context of contexts) await context.close();
});

test('after a lost answer another time is not sent without a warning', async ({ page }) => {
  const posts = await toConfirm(page, { replies: [(route) => route.abort(), CREATED] });
  const warning = page.locator('main').getByText('Your earlier request may have been saved.');
  await expect(warning).toBeHidden();
  await send(page).click();
  await expect(problem(page)).toBeFocused();
  await expect(warning, 'the alert says it').toBeHidden();
  // Their own request holds the time now.
  await page.route('**/ishot/v1/availability?**', (route) => route.fulfill(json(dayAnswer(['11:00']))));
  await page.evaluate(() => (Date.now = ((now) => () => now() + 61_000)(Date.now)));
  for (const step of ['03 · Your details', '02 · Date & time']) {
    await page.getByRole('button', { name: 'Back', exact: true }).click();
    await expect(heading(page)).toHaveText(step);
    await expect(heading(page)).toBeFocused();
    await expect(warning).toBeVisible();
  }
  await expect(page.locator('main')).toContainText('It may be held by your earlier request.');
  await expect(page.getByText('The time you chose is no longer free.')).toHaveCount(0);
  await page.locator('.fo-slot', { hasText: '11:00' }).click();
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await next(page).click();
  await expect(heading(page)).toHaveText('04 · Confirm');
  await expect(warning).toBeVisible();
  await send(page).click();
  await expect(done(page)).toBeFocused();
  await expect(page.getByText('An earlier request of yours may have been saved too.')).toBeVisible();
  expect(posts[0].key).not.toBe(posts[1].key);
});

test('two lost answers: both are named, and another lost time is not blamed on them', async ({ page }) => {
  await toConfirm(page, { replies: [(route) => route.abort()] });
  let times = ['09:00', '11:00', '13:00'];
  await page.route('**/ishot/v1/availability?**', (route) => route.fulfill(json(dayAnswer(times))));
  const backToDates = async () => {
    for (const step of ['03 · Your details', '02 · Date & time']) {
      await page.getByRole('button', { name: 'Back', exact: true }).click();
      await expect(heading(page)).toHaveText(step);
      await expect(heading(page)).toBeFocused();
    }
  };
  const later = () => page.evaluate(() => (Date.now = ((now) => () => now() + 61_000)(Date.now)));
  await send(page).click();
  await expect(problem(page)).toContainText("you won't be booked twice");
  await later();
  await backToDates();
  await page.locator('.fo-slot', { hasText: '11:00' }).click();
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await send(page).click();
  await expect(problem(page)).toContainText('This one and your earlier request may both have been saved.');
  await expect(problem(page)).not.toContainText('booked twice');
  await backToDates();
  await page.locator('.fo-slot', { hasText: '13:00' }).click();
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  times = ['09:00'];
  await later();
  await page.getByRole('button', { name: 'Back', exact: true }).click();
  await expect(page.locator('main')).toContainText('The time you chose is no longer free.');
  await expect(page.getByText('It may be held by your earlier request.')).toHaveCount(0);
});

test('a calendar file that cannot be had: the reason, as an alert', async ({ page }) => {
  await toConfirm(page, { replies: [CREATED] });
  await page.route('**/manage/calendar.ics', (route) => route.fulfill(wpError(422, 'ishot_not_changeable', {}, 'This booking no longer holds a time.')));
  await send(page).click();
  await page.getByRole('button', { name: 'Add to calendar' }).click();
  await expect(page.getByRole('alert').filter({ hasText: 'This booking no longer holds a time.' })).toBeVisible();
  await page.route('**/manage/calendar.ics', (route) => route.abort());
  await page.getByRole('button', { name: 'Add to calendar' }).click();
  await expect(page.getByRole('alert').filter({ hasText: "We couldn't get the calendar file. Please try again." })).toBeVisible();
});

test('while it is sending: once, busy, and Back waits', async ({ page }) => {
  let answer;
  const posts = await toConfirm(page, { replies: [(route) => new Promise((r) => (answer = () => r(route.fulfill(CREATED))))] });
  await send(page).focus();
  for (let i = 0; i < 3; i++) await page.keyboard.press('Enter');
  await expect(send(page)).toHaveAttribute('aria-busy', 'true');
  await page.getByRole('button', { name: 'Back', exact: true }).focus();
  await page.keyboard.press('Enter');
  await expect(heading(page)).toHaveText('04 · Confirm');
  await expect.poll(() => posts.length).toBe(1);
  answer();
  await expect(done(page)).toBeFocused();
  expect(posts).toHaveLength(1);
});

test('200 replayed: received, without a link', async ({ page }) => {
  await toConfirm(page, { replies: [json({ ...SAVED, replayed: true })] });
  await send(page).click();
  await expect(done(page)).toBeFocused();
  await expect(page.locator('main')).toContainText('Your link to change or cancel it is in the email we sent you.');
});

test('200 replayed, but expired: no success', async ({ page }) => {
  await toConfirm(page, { replies: [json({ ...SAVED, status: 'expired', replayed: true })] });
  await send(page).click();
  await expect(problem(page)).toContainText('Your earlier request no longer holds a time.');
  await expect(problem(page)).toBeFocused();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await expect(done(page)).toBeHidden();
});

test('an account asked for: the one neutral sentence', async ({ page }) => {
  await toConfirm(page, { replies: [json({ ...SAVED, token: TOKEN, account: 'not_created' }, 201)] });
  await send(page).click();
  await expect(page.getByText("If you don't have an account yet, check your email to set a password.")).toBeVisible();
});

test('409: the free times named, or another date', async ({ page }) => {
  const posts = await toConfirm(page, { replies: [wpError(409, 'ishot_slot_taken', { alternatives: ['2026-12-14T11:00:00+00:00', '2026-12-15T09:00:00+00:00'] }), CREATED] });
  await send(page).click();
  await expect(problem(page)).toBeFocused();
  await expect(problem(page).getByRole('button').and(page.locator(':visible'))).toHaveText([/14 Dec.*, 11:00/, /15 Dec.*, 09:00/, 'Pick another date']);
  await expect(send(page)).toHaveAttribute('aria-disabled', 'true');
  await detailsKept(page);
  await problem(page).getByRole('button', { name: 'Pick another date' }).click();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await expect(heading(page)).toBeFocused();
  await expect(problem(page)).toBeHidden();
  await page.locator('.fo-slot', { hasText: '11:00' }).click();
  await next(page).click();
  await next(page).click();
  await send(page).click();
  await expect(done(page)).toBeFocused();
  expect(posts.map((p) => p.body.start)).toEqual(['2026-12-14T09:00', '2026-12-14T11:00']);
  expect(posts[0].key).not.toBe(posts[1].key);
});

test('422: the server\'s message at the dates; it goes with a new choice', async ({ page }) => {
  await toConfirm(page, { replies: [wpError(422, 'ishot_too_soon', {}, 'Please choose a later time.')] });
  await send(page).click();
  await expect(problem(page)).toContainText('Please choose a later time.');
  await expect(problem(page)).toBeFocused();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await page.locator('.fo-slot', { hasText: '11:00' }).click();
  await expect(problem(page)).toBeHidden();
  await detailsKept(page);
});

test('too many requests waiting: the studio is named, and the time and the details stay', async ({ page }) => {
  await toConfirm(page, { replies: [wpError(422, 'ishot_too_many_open', {}, 'You have several requests waiting for our answer already.')] });
  await send(page).click();
  await expect(problem(page)).toBeFocused();
  await expect(problem(page)).toContainText('You have several requests waiting for our answer already.');
  await expect(problem(page)).toContainText('Please contact the studio.');
  await expect(problem(page).getByRole('link').first()).toBeVisible();
  await expect(when(page)).toBeVisible();
  await expect(send(page)).toBeVisible();
});

test('the page cannot be put in a frame of another site', async ({ page }) => {
  const headers = (await page.goto('/book/')).headers();
  expect([headers['x-frame-options'], headers['content-security-policy']]).toEqual(['SAMEORIGIN', "frame-ancestors 'self'"]);
});

test('400: at its field; one that is no field is said at Confirm', async ({ page }) => {
  await toConfirm(page, { replies: [wpError(400, 'rest_invalid_param', { params: { email: 'x' } }), wpError(400, 'rest_invalid_param', { params: { start: 'x' } })] });
  await send(page).click();
  await expect(heading(page)).toHaveText('03 · Your details');
  await expect(page.locator('[data-titles]')).toBeFocused();
  await expect(page.locator('#b-email')).toHaveAttribute('aria-invalid', 'true');
  await page.locator('#b-email').fill('other@client.test');
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await send(page).click();
  await expect(problem(page)).toContainText('Some of your details were not accepted.');
  await expect(problem(page)).toBeFocused();
  await expect(heading(page)).toHaveText('04 · Confirm');
});

test('429: Send again after 30 seconds', async ({ page }) => {
  await page.clock.install();
  const posts = await toConfirm(page, { replies: [wpError(429, 'ishot_rate_limited'), CREATED] });
  await send(page).click();
  await expect(problem(page)).toContainText('Too many requests. Please wait a few minutes.');
  await expect(send(page)).toHaveAttribute('aria-disabled', 'true');
  // The reason stays with the button, also after going back and forth.
  await page.getByRole('button', { name: 'Back', exact: true }).click();
  await page.clock.runFor(100);
  await next(page).click();
  await page.clock.runFor(100);
  await expect(send(page)).toHaveAccessibleDescription('Please wait before you send again.');
  await page.clock.runFor(28_000);
  await expect(send(page)).toHaveAttribute('aria-disabled', 'true');
  await page.clock.runFor(2_800);
  await expect(send(page)).not.toHaveAttribute('aria-disabled', 'true');
  expect(posts, 'nothing is sent by itself').toHaveLength(1);
  await send(page).click();
  await page.clock.runFor(1_000);
  await expect(done(page)).toBeVisible();
  expect(posts[0].key).toBe(posts[1].key);
});

test('503 busy: "Try again" after the time the server names', async ({ page }) => {
  await page.clock.install();
  const posts = await toConfirm(page, { replies: [wpError(503, 'ishot_busy', { retry_after: 2 }), CREATED] });
  await send(page).click();
  await expect(problem(page)).toContainText('The calendar is busy right now. Nothing was changed.');
  await expect(problem(page)).toBeFocused();
  await expect(again(page)).toHaveAttribute('aria-disabled', 'true');
  await page.clock.runFor(2_100);
  await again(page).click();
  await page.clock.runFor(1_000);
  await expect(done(page)).toBeVisible();
  expect(posts[0].key).toBe(posts[1].key);
});

for (const [name, reply] of [['an error page', { status: 503, contentType: 'text/html', body: '<h1>Error</h1>' }], ['no connection', (route) => route.abort()]]) {
  test(`unknown, ${name}: it may have arrived`, async ({ page }) => {
    await toConfirm(page, { replies: [reply] });
    await send(page).click();
    await expect(problem(page)).toContainText("We couldn't confirm that your request arrived.");
    await expect(again(page)).toBeVisible();
    await detailsKept(page);
  });
}

test('a page open for hours: what to do, details kept', async ({ page }) => {
  await toConfirm(page, { replies: [wpError(403, 'rest_cookie_invalid_nonce')] });
  await send(page).click();
  await expect(problem(page)).toContainText('This page has been open too long.');
  await expect(problem(page)).toBeFocused();
  await detailsKept(page);
});

const SCREENS = {
  done: CREATED,
  conflict: wpError(409, 'ishot_slot_taken', { alternatives: ['2026-12-14T11:00:00+00:00', '2026-12-15T09:00:00+00:00'] }),
  unknown: { status: 503, contentType: 'text/html', body: 'x' },
};
for (const theme of ['light', 'dark']) {
  test(`axe and overflow, ${theme}`, async ({ browser, baseURL }) => {
    for (const [name, reply] of Object.entries(SCREENS)) {
      const context = await browser.newContext({ baseURL, viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
      const page = await context.newPage();
      await toConfirm(page, { replies: [reply], theme });
      await send(page).click();
      await expect('done' === name ? done(page) : problem(page)).toBeFocused();
      for (const [width, height] of [[1440, 900], [768, 1024], [375, 812], [320, 640]]) {
        await page.setViewportSize({ width, height });
        const { violations } = await (await axeOn(page)).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), `${name} ${width}`).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${name} ${width}: overflow`).toBeLessThanOrEqual(0);
        if (process.env.ISHOT_EVIDENCE_DIR) await page.screenshot({ fullPage: true, path: `${process.env.ISHOT_EVIDENCE_DIR}/submit-${name}-${theme}-${width}.png` });
      }
      await expectReadable(page, `${name}, ${theme}`);
      await context.close();
    }
  });
}
