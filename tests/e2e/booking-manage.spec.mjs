// Phase 3e Task 6 on the wp-env dev site: the manage page. The guest journey (docs/phase-3e-integration.md §6), the token's
// path, two tabs and a withdrawn service are real; answers that cannot be had on demand are mocked. Everything it makes
// (marked services, their bookings and emails) is deleted. So are ALL counters of the booking, manage and reading rate limits
// on this local site: the caller's address, their key, is not known here. What a killed run has left is deleted too.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-manage.spec.mjs --workers=1
import { test, expect } from '@playwright/test';
import { axeOn } from '../visual/axe-page.mjs';
import { MARKER, clearMarked, onDevSite } from './dev-site.mjs';
import { expectReadable } from './readable.mjs';

/** The axe tests book nothing: with E2E_PART=-light or -dark they can run (-g "axe and overflow, light") beside the others. */
const PART = process.env.E2E_PART ?? '';
const MINE = `booking-manage${PART}`;
const MAILPIT = 'http://localhost:8026/api/v1';
const EMAIL = `e2e-manage${PART}@client.test`;
const SERVICES = `get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '${MARKER}', 'meta_value' => '${MINE}' ) )`;
const LIMITS = `global $wpdb; foreach ( $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name REGEXP '^_transient_ishot_rl_(book|manage|read)_'" ) as $name ) { delete_transient( substr( $name, 11 ) ); }`;
/** Only bookings of the marked services AND of this file's client; then the services themselves. */
const BOOKINGS = `${LIMITS} $gone = 0;
  $tables = array( \\IShot\\Booking\\Persistence\\Schema::locks(), \\IShot\\Booking\\Persistence\\Schema::events(), \\IShot\\Booking\\Persistence\\Schema::notifications(), \\IShot\\Booking\\Persistence\\Schema::links() );
  $bookings = \\IShot\\Booking\\Persistence\\Schema::bookings();
  foreach ( ${SERVICES} as $service ) {
    foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $bookings WHERE service_id = %d AND client_email = %s", $service, '${EMAIL}' ) ) as $id ) {
      foreach ( $tables as $table ) { $wpdb->delete( $table, array( 'booking_id' => $id ) ); }
      $gone += $wpdb->delete( $bookings, array( 'id' => $id ) );
    }
  }`;
const CLEAR = `${BOOKINGS}
  ${clearMarked(MINE)}`;
const clearMail = () => fetch(`${MAILPIT}/search?query=${encodeURIComponent(`to:"${EMAIL}"`)}`, { method: 'DELETE' }).catch(() => {});

let made;
test.beforeAll(async ({ baseURL }) => {
  await clearMail();
  made = onDevSite(`${CLEAR}
    $service = static fn( $title ) => wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => $title, 'menu_order' => 900, 'meta_input' => array( 'bookable' => '1', 'duration_min' => 90, '${MARKER}' => '${MINE}' ) ) );
    return array( 'path' => $service( 'E2E manage path' ), 'gone' => $service( 'E2E manage withdrawn' ) );`, baseURL);
});
/** One address may have three requests waiting, so each test starts without those of the others. */
test.beforeEach(({ baseURL }) => onDevSite(`${BOOKINGS} return true;`, baseURL));
test.afterAll(async ({ baseURL }) => {
  onDevSite(`${CLEAR} return $gone;`, baseURL);
  await clearMail();
});

/** A guest's real request for the first free time of the last open day there is: { token, reference, start, ... }. */
async function book(baseURL, service) {
  const api = `${baseURL}/wp-json/ishot/v1`;
  const get = async (path) => (await fetch(api + path)).json();
  const first = await get(`/availability/month?service=${service}&month=${new Date().toISOString().slice(0, 7)}`);
  const { open } = await get(`/availability/month?service=${service}&month=${first.last_month}`);
  const date = (open.length ? open : first.open).at(-1);
  const { times } = await get(`/availability?service=${service}&date=${date}`);
  const response = await fetch(`${api}/bookings`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ service, start: `${date}T${times[0]}`, name: 'Ada Test', email: EMAIL, consent: true }),
  });
  expect(response.status).toBe(201);
  return response.json();
}
const staff = (baseURL, reference, action, args = 'array()') => onDevSite(`global $wpdb; $repo = new \\IShot\\Booking\\Persistence\\BookingRepository( $wpdb, 30 ); $id = ${Number(reference.slice(1))};
  ( new \\IShot\\Booking\\Application\\StaffActions( $repo ) )->perform( $id, '${action}', (int) $repo->find( $id )['version'], 1, ${args} ); return $repo->find( $id )['status'];`, baseURL);

/** Sends what waits, and gives this client's emails with this in the subject, newest first. */
async function emails(baseURL, subject) {
  onDevSite('do_action( \\IShot\\Booking\\Notifications\\Queue::SEND_HOOK ); return true;', baseURL);
  const { messages } = await (await fetch(`${MAILPIT}/search?query=${encodeURIComponent(`to:${EMAIL} subject:"${subject}"`)}`)).json();
  return messages;
}
async function linkIn(baseURL, subject) {
  let found = [];
  await expect.poll(async () => (found = await emails(baseURL, subject)).length, { timeout: 20_000 }).toBeGreaterThan(0);
  const { Text } = await (await fetch(`${MAILPIT}/message/${found[0].ID}`)).json();
  return Text.match(/https?:\/\/\S+\/manage-booking\/#token=[0-9a-f]{64}/)[0];
}

const json = (body, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
const wpError = (status, code, data = {}, message = `Text of ${code}.`) => json({ code, message, data: { status, ...data } }, status);
const TOKEN = '0a1b2c3d'.repeat(8);
const BOOKING = {
  reference: '#12', status: 'confirmed', name: 'Ada', service: { id: 5, title: 'Portrait session' }, start: '2026-12-14T09:00:00+00:00', end: '2026-12-14T10:30:00+00:00',
  location: 'Studio', deposit: { amount: 50, currency: 'USD', status: 'received', instructions: null }, hold_expires_at: null, change_deadline: '2026-12-12T09:00:00+00:00', can_cancel: true, can_reschedule: true,
};
const CLOSED = { can_cancel: false, can_reschedule: false };
const DUE = { ...BOOKING, status: 'pending_deposit', hold_expires_at: '2026-12-13T09:00:00+00:00', deposit: { amount: 50, currency: 'USD', status: 'awaiting', instructions: 'Line one <b>bold</b>\n\nLine three' } };
const REQUESTED = { ...BOOKING, status: 'requested', hold_expires_at: '2026-12-13T09:00:00+00:00', deposit: { amount: null, currency: 'USD', status: 'none', instructions: null } };

const title = (page) => page.locator('main h1:visible');
const main = (page) => page.locator('main');
const press = (page, name) => page.getByRole('button', { name, exact: true }).and(page.locator(':visible')).click();
const problem = (page) => page.locator('#m-problem');
const success = (page) => page.locator('#m-success');

/** Opens the page with a mocked API. `gets` and `patches` answer in turn, the last one stays; returns the changes sent. */
async function opened(page, { gets = [json(BOOKING)], patches = [], theme = 'light', hash = `#token=${TOKEN}` } = {}) {
  const sent = [];
  let asked = 0;
  await page.addInitScript((choice) => localStorage.setItem('ishot-theme', choice), theme);
  await page.route('**/manage-booking/**', async (route) => {
    const response = await route.fetch();
    return route.fulfill({ response, body: (await response.text()).replace(/data-month="[^"]*"/, 'data-month="2026-12"') });
  });
  await page.route('**/ishot/v1/manage/availability**', (route) => {
    const params = new URL(route.request().url()).searchParams;
    return route.fulfill(json(params.get('month')
      ? { month: params.get('month'), today: '2026-12-10', first_month: '2026-12', last_month: '2026-12', open: ['2026-12-14', '2026-12-15'] }
      : { date: params.get('date'), times: ['11:00', '12:30'] }));
  });
  await page.route('**/ishot/v1/manage', (route) => {
    const change = route.request().method() === 'PATCH';
    if (change) sent.push(route.request().postDataJSON());
    const list = change ? patches : gets;
    const reply = list[Math.min(change ? sent.length : ++asked, list.length) - 1];
    return 'function' === typeof reply ? reply(route) : route.fulfill(reply);
  });
  await page.goto(`/manage-booking/${hash}`);
  await expect(page.locator('.ish-book__wait')).toBeHidden();
  return sent;
}
async function pickTime(page, day = 0) {
  await expect(page.locator('#m-move')).toBeFocused();
  await page.locator('#resched .ish-cal__day:enabled').nth(day).click();
  await page.locator('#resched .fo-slot:enabled').first().click();
}

test.use({ viewport: { width: 1440, height: 900 } });

test('main path: from the emailed link, a guest reschedules and then cancels', async ({ page, baseURL }) => {
  test.setTimeout(120_000); // About ten calls of wp-cli, 3 s each, and now and then one takes 10 s more in Docker itself.
  const saved = await book(baseURL, made.path);
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
  await page.goto(await linkIn(baseURL, 'received your booking request'));
  await expect(title(page)).toHaveText('Your booking');
  expect(new URL(page.url()).hash).toBe('');
  await expect(main(page)).toContainText(`Reference ${saved.reference}`);
  await expect(page.locator('.fo-badge:visible')).toHaveText('Requested');
  await expect(main(page)).toContainText(/holding this time for you until \w+day \d/);

  expect(staff(baseURL, saved.reference, 'request_deposit', "array( 'deposit_amount' => 50.0 )")).toBe('pending_deposit');
  await page.goto('about:blank');
  await page.goto(await linkIn(baseURL, 'deposit'));
  await expect(page.locator('.fo-badge:visible')).toHaveText('Awaiting deposit');
  await expect(main(page)).toContainText(/Deposit: \w+ 50\.00/);
  expect(staff(baseURL, saved.reference, 'deposit_received')).toBe('confirmed');
  await page.goto('about:blank');
  await page.goto(await linkIn(baseURL, 'Your session is confirmed'));
  await expect(page.locator('.fo-badge:visible')).toHaveText('Confirmed');
  await expect(page.locator('.ish-timeline .is-done')).toHaveText([/Request received/, /Deposit received/, /Booking confirmed/]);

  const time = page.locator('.fo-summary dt', { hasText: 'Time' }).locator('xpath=following-sibling::dd[1]');
  const before = await time.textContent();
  await press(page, 'Reschedule');
  await expect(page.locator('#m-move')).toBeFocused();
  // Not the first open day: late in the day all its times are past the cut-off, and the booking could not be cancelled after.
  await expect(page.locator('#resched .ish-cal__day:enabled').first()).toBeVisible();
  await page.locator('#resched').getByRole('button', { name: 'Next month' }).click();
  await page.locator('#resched .ish-cal__day:enabled').last().click();
  await page.locator('#resched .fo-slot:enabled').last().click();
  const chosen = await page.locator('#resched .fo-slot[aria-pressed="true"]').textContent();
  await press(page, 'Confirm new time');
  await expect(success(page)).toContainText(/Rescheduled to \w+day \d.*, \d\d:\d\d\./);
  await expect(success(page)).toContainText(chosen);
  await expect(success(page)).toBeFocused();
  await expect(time).toContainText(`${chosen}–`);
  expect(await time.textContent()).not.toBe(before);

  await press(page, 'Cancel booking');
  await expect(page.locator('#m-cancel')).toBeFocused();
  await press(page, 'Keep my booking');
  await expect(page.locator('#m-to-cancel')).toBeFocused();
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await expect(success(page)).toContainText('Your booking is cancelled.');
  await expect(page.locator('.fo-badge:visible')).toHaveText('Cancelled');
  await expect(page.getByRole('button', { name: /Reschedule|Cancel booking/ })).toHaveCount(0);

  await expect.poll(async () => (await emails(baseURL, 'is cancelled')).length, { timeout: 20_000 }).toBe(1);
  expect((await emails(baseURL, 'has moved to')).length, 'one email per change').toBe(1);
  expect(errors).toEqual([]);
});

test('the token is taken out of the address at once and is nowhere else; Back and reload do not bring it back', async ({ page, baseURL }) => {
  const { token, reference } = await book(baseURL, made.path);
  const seen = [];
  page.on('request', (r) => seen.push(`${r.url()} ${r.headers().referer ?? ''} ${r.postData() ?? ''}`));
  page.on('console', (m) => seen.push(m.text()));
  const requests = [];
  page.on('request', (r) => r.url().includes('/ishot/v1/manage') && requests.push([r.url(), r.headers()['x-ishot-manage-token'], page.url()]));
  const response = await page.goto(`/manage-booking/#token=${token}`);
  expect(response.headers()['referrer-policy']).toBe('no-referrer');
  await expect(main(page)).toContainText(`Reference ${reference}`);
  expect(requests).toEqual([[`${baseURL}/wp-json/ishot/v1/manage`, token, `${baseURL}/manage-booking/`]]);
  const kept = await page.evaluate(async () => {
    const { store } = await import('@wordpress/interactivity');
    const values = (name) => Object.entries(Object.getOwnPropertyDescriptors(store(name).state)).filter(([, d]) => !d.get).map(([key, d]) => [key, d.value]);
    return [document.documentElement.outerHTML, document.cookie, JSON.stringify(localStorage), JSON.stringify(sessionStorage), JSON.stringify(history.state), location.href, JSON.stringify([values('ishot/manage-panel'), values('ishot/manage-booking')])].join('\n');
  });
  expect(kept).toContain(reference);
  expect(kept.includes(token)).toBe(false);
  await press(page, 'Reschedule');
  await expect(page.locator('#resched .ish-cal__day:enabled').first()).toBeVisible();
  await page.goto('/contact/');
  await page.goBack();
  await expect(title(page)).toHaveText('Open the link in your email again');
  expect(page.url()).toBe(`${baseURL}/manage-booking/`);
  await page.reload();
  await expect(title(page)).toHaveText('Open the link in your email again');
  await page.goto('/manage-booking/#main'); // "Skip to content", then a reload.
  await page.reload();
  await expect(title(page)).toHaveText('Open the link in your email again');
  expect(seen.filter((s) => s.includes(token))).toEqual([]);
});

test('a third-party script is blocked, with one violation; the page itself causes none', async ({ page }) => {
  await page.addInitScript(() => {
    window.cspViolations = [];
    document.addEventListener('securitypolicyviolation', (e) => window.cspViolations.push(`${e.effectiveDirective} ${e.blockedURI}`));
  });
  await opened(page);
  await expect(title(page)).toHaveText('Your booking');
  await press(page, 'Reschedule');
  await pickTime(page);
  expect(await page.evaluate(() => window.cspViolations)).toEqual([]);
  await page.evaluate(() => {
    const script = document.createElement('script');
    script.src = 'https://tracker.example/t.js';
    document.head.append(script);
  });
  await expect.poll(() => page.evaluate(() => window.cspViolations)).toEqual(['script-src-elem https://tracker.example/t.js']);
});

test('no link, a malformed one, an unknown one and a second one in the same tab', async ({ page, baseURL }) => {
  await page.goto('/manage-booking/');
  await expect(title(page)).toHaveText('Open the link in your email again');
  const texts = [];
  for (const hash of ['#token=abc', `#token=${'0'.repeat(64)}`]) {
    await page.goto('about:blank');
    await page.goto(`/manage-booking/${hash}`);
    await expect(title(page)).toHaveText("This link isn't valid");
    expect(page.url()).toBe(`${baseURL}/manage-booking/`);
    texts.push(await main(page).innerText());
  }
  expect(texts[0]).toBe(texts[1]);
  await expect(main(page).getByRole('link', { name: 'Contact us' })).toBeVisible();
  await expect(main(page).getByRole('link', { name: 'My bookings' })).toBeVisible();
  const { token, reference } = await book(baseURL, made.path);
  await page.evaluate((hash) => (location.hash = hash), `#token=${token}`);
  await expect(main(page)).toContainText(`Reference ${reference}`);
  expect(page.url()).toBe(`${baseURL}/manage-booking/`);
});

test('two tabs: cancelled in one, then rescheduled in the other', async ({ page, context, baseURL }) => {
  const { token } = await book(baseURL, made.path);
  const other = await context.newPage();
  for (const tab of [page, other]) await tab.goto(`/manage-booking/#token=${token}`);
  await press(page, 'Reschedule');
  await pickTime(page);
  await press(other, 'Cancel booking');
  await press(other, 'Yes, cancel booking');
  await expect(success(other)).toBeVisible();
  await press(page, 'Confirm new time');
  await expect(problem(page)).toContainText('This booking can no longer be changed.');
  await expect(problem(page)).toBeFocused();
  await expect(page.locator('.fo-badge:visible')).toHaveText('Cancelled');
  await expect(page.getByRole('button', { name: 'Reschedule' })).toHaveCount(0);
});

test('a withdrawn service: the booking still moves, to times of its own length', async ({ page, baseURL }) => {
  const { token } = await book(baseURL, made.gone);
  onDevSite(`update_post_meta( ${made.gone}, 'bookable', '0' ); update_post_meta( ${made.gone}, 'duration_min', 30 ); return true;`, baseURL);
  await page.goto(`/manage-booking/#token=${token}`);
  await expect(main(page)).toContainText('1 hr 30 min');
  await press(page, 'Reschedule');
  await pickTime(page);
  await press(page, 'Confirm new time');
  await expect(success(page)).toContainText('Rescheduled to');
  await expect(main(page)).toContainText('1 hr 30 min');
});

for (const [name, booking, badge, texts, not] of [
  ['requested', REQUESTED, 'Requested', ['Request received', "We're holding this time for you until Sunday 13 December 2026, 09:00."], ['Deposit needed', 'USD', '0.00']],
  ['deposit due', DUE, 'Awaiting deposit', ['Deposit needed to confirm', 'Deposit: USD 50.00', 'Line one <b>bold</b>', 'Line three', 'Please quote reference #12.', 'until Sunday 13 December 2026, 09:00.'], []],
  ['deposit due, no amount', { ...DUE, deposit: { ...DUE.deposit, amount: null } }, 'Awaiting deposit', ['The studio will confirm the amount'], ['0.00', 'USD']],
  ['confirmed', BOOKING, 'Confirmed', ['Deposit received (done)', 'Session day (to come)', 'until Saturday 12 December 2026, 09:00.'], ['Deposit needed']],
  ['confirmed without deposit', { ...BOOKING, deposit: REQUESTED.deposit }, 'Confirmed', ['No deposit needed (done)'], ['Deposit received']],
  ['confirmed, deposit still due', { ...BOOKING, deposit: { ...BOOKING.deposit, status: 'awaiting' } }, 'Confirmed', ['Deposit received (to come)'], []],
  ['moved too often', { ...BOOKING, status: 'requested', can_reschedule: false }, 'Requested', ['You can still cancel it online until Saturday 12 December 2026, 09:00. To move it, contact the studio:'], ['Online changes closed']],
  ['past the deadline', { ...BOOKING, ...CLOSED }, 'Confirmed', ['Online changes closed on Saturday 12 December 2026, 09:00.'], ['until Saturday']],
  ['completed', { ...BOOKING, ...CLOSED, status: 'completed' }, 'Completed', ['Session day (done)'], ['Reschedule', 'Online changes']],
  ['cancelled', { ...BOOKING, ...CLOSED, status: 'cancelled' }, 'Cancelled', ['This booking is cancelled.'], ['Progress', 'Reschedule', 'Book again']],
  ['expired', { ...REQUESTED, ...CLOSED, status: 'expired' }, 'Expired', ['not confirmed in time', 'Book again'], ['Progress', 'Reschedule', 'holding this time']],
  ['missed', { ...BOOKING, ...CLOSED, status: 'no_show' }, 'Missed', ['This session has passed.'], ['Progress', 'Reschedule']],
  ['service deleted, no location', { ...BOOKING, service: { id: null, title: '' }, location: '' }, 'Confirmed', ['Photo session'], ['Location']],
]) {
  test(`status: ${name}`, async ({ page }) => {
    await opened(page, { gets: [json(booking)] });
    await expect(title(page)).toHaveText('Your booking');
    await expect(page.locator('.fo-badge:visible')).toHaveText(badge);
    // innerText is what is shown, except for hidden text of screen readers, which counts.
    const shown = (await main(page).evaluate((el) => [...el.querySelectorAll('*')].filter((e) => !e.children.length && e.checkVisibility()).map((e) => e.textContent).join('|'))).replace(/\|( \()/g, '$1');
    for (const text of texts) expect(shown).toContain(text);
    for (const text of not) expect(shown).not.toContain(text);
    await expect(main(page).locator('b')).toHaveCount(0);
    if ('expired' === name) await expect(page.getByRole('link', { name: 'Book again' })).toHaveAttribute('href', /\/book\/\?service=5$/);
    if ('past the deadline' === name) {
      await expect(page.getByRole('button', { name: 'Cancel booking' })).toHaveAttribute('aria-disabled', 'true');
      await page.getByRole('button', { name: 'Cancel booking' }).click({ force: true }); // Playwright waits for aria-disabled to end.
      await expect(page.locator('#m-cancel')).toBeHidden();
    }
  });
}

test('reschedule: taken by somebody else, then one of the nearest times', async ({ page }) => {
  const moved = { ...BOOKING, start: '2026-12-15T11:00:00+00:00', end: '2026-12-15T12:30:00+00:00' };
  const sent = await opened(page, { patches: [wpError(409, 'ishot_slot_taken', { alternatives: ['2026-12-15T11:00:00+00:00'] }), json(moved)] });
  await press(page, 'Reschedule');
  await expect(page.getByRole('button', { name: 'Confirm new time' })).toHaveAttribute('aria-disabled', 'true');
  await expect(page.getByRole('button', { name: 'Confirm new time' })).toHaveAccessibleDescription('Choose a new time first.');
  await pickTime(page);
  await press(page, 'Confirm new time');
  await expect(problem(page)).toBeFocused();
  await expect(problem(page)).toContainText('Your original booking is unchanged');
  await expect(page.locator('#resched .fo-slot[aria-pressed="true"]')).toHaveCount(0);
  await press(page, 'Tue 15 Dec, 11:00');
  await expect(problem(page)).toBeHidden();
  await expect(page.locator('#m-move')).toBeFocused();
  await expect(page.locator('#resched .fo-slot[aria-pressed="true"]')).toHaveText('11:00');
  await press(page, 'Confirm new time');
  await expect(success(page)).toContainText('Rescheduled to Tuesday 15 December 2026, 11:00.');
  expect(sent.map((body) => body.start)).toEqual(['2026-12-14T11:00', '2026-12-15T11:00']);
});

test('cancel: a lost answer is never a success; Try again looks first', async ({ page }) => {
  const sent = await opened(page, { gets: [json(BOOKING), json({ ...BOOKING, ...CLOSED, status: 'cancelled' })], patches: [{ status: 503, contentType: 'text/html', body: '<h1>Down</h1>' }] });
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await expect(problem(page)).toContainText('It may not have been saved.');
  await expect(problem(page)).toBeFocused();
  await expect(success(page)).toBeHidden();
  await press(page, 'Try again');
  await expect(success(page)).toContainText('Your booking is cancelled.');
  await expect(success(page)).toBeFocused();
  expect(sent).toHaveLength(1);
});

test('stale, too many requests and busy', async ({ page }) => {
  await opened(page, { patches: [wpError(409, 'ishot_stale'), wpError(503, 'ishot_busy', { retry_after: 1 }), wpError(429, 'ishot_rate_limited')] });
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await expect(problem(page)).toContainText('This booking was just updated.');
  await expect(page.locator('#m-cancel')).toBeHidden();
  await press(page, 'Cancel booking');
  await expect(page.getByRole('button', { name: 'Yes, cancel booking' })).toHaveAccessibleDescription('');
  await press(page, 'Yes, cancel booking');
  await expect(problem(page)).toContainText('Nothing was changed.');
  await expect(page.getByRole('button', { name: 'Try again' })).not.toHaveAttribute('aria-disabled');
  await press(page, 'Try again');
  await expect(problem(page)).toContainText('Too many requests.');
  await press(page, 'Keep my booking'); // It does not wait, and the reason for the wait stays.
  await press(page, 'Cancel booking');
  const yes = page.getByRole('button', { name: 'Yes, cancel booking' });
  await expect(yes).toHaveAttribute('aria-disabled', 'true');
  await expect(yes).toHaveAccessibleDescription('Please wait a moment, then try again.');
  await expect(page.locator('#m-confirmCancel-why')).toBeVisible();
});

test('a lost move that was saved, then another time: the first is shown, and the dates can be used again', async ({ page }) => {
  const moved = { ...BOOKING, start: '2026-12-14T11:00:00+00:00', end: '2026-12-14T12:30:00+00:00' };
  const sent = await opened(page, { gets: [json(BOOKING), json(moved)], patches: [(route) => route.abort()] });
  await press(page, 'Reschedule');
  await pickTime(page);
  await press(page, 'Confirm new time');
  await expect(problem(page)).toContainText('It may not have been saved.');
  await page.locator('#resched .fo-slot:enabled').last().click();
  await press(page, 'Confirm new time');
  await expect(success(page)).toContainText('Rescheduled to Monday 14 December 2026, 11:00.');
  expect(sent).toHaveLength(1);
  await press(page, 'Reschedule');
  await expect(page.locator('#resched .ish-cal__day:enabled').first()).toBeVisible();
});

test('"Keep my booking" works at once after a lost answer that asked to wait', async ({ page }) => {
  await opened(page, { patches: [{ status: 503, contentType: 'text/html', headers: { 'Retry-After': '30' }, body: 'Down' }] });
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await expect(problem(page)).toBeFocused();
  await press(page, 'Keep my booking');
  await expect(page.locator('#m-cancel')).toBeHidden();
  await expect(page.locator('#m-to-cancel')).toBeFocused();
  await expect(problem(page)).toContainText('It may not have been saved.');
  await expect(page.getByRole('button', { name: 'Try again' })).toHaveAccessibleDescription('Please wait a moment, then try again.');
});

test('the booking cannot be loaded: Try again, with the focus kept on the page', async ({ page }) => {
  await opened(page, { gets: [(route) => route.abort(), json(BOOKING)] });
  await expect(title(page)).toHaveText("We couldn't load your booking");
  await press(page, 'Try again');
  await expect(title(page)).toHaveText('Your booking');
  await expect(title(page)).toBeFocused();
});

test('a double press on Cancel booking does not answer the question', async ({ page }) => {
  const sent = await opened(page);
  await page.getByRole('button', { name: 'Cancel booking' }).dblclick();
  await expect(page.locator('#m-cancel')).toBeFocused();
  expect(sent).toEqual([]);
});

test('keyboard alone: reschedule', async ({ page }) => {
  const sent = await opened(page, { patches: [json({ ...BOOKING, start: '2026-12-14T11:00:00+00:00', end: '2026-12-14T12:30:00+00:00' })] });
  await page.getByRole('button', { name: 'Reschedule' }).focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('#m-move')).toBeFocused();
  await expect(page.locator('#resched .ish-cal__day:enabled').first()).toBeVisible();
  const to = async (name) => {
    for (let i = 0; i < 12; i++) {
      await page.keyboard.press('Tab');
      if ((await page.evaluate(() => document.activeElement.getAttribute('aria-label') ?? document.activeElement.textContent)).includes(name)) return;
    }
    throw new Error(`Tab does not reach ${name}`);
  };
  await to('14 December');
  await page.keyboard.press('Enter');
  await expect(page.locator('#resched .fo-slot').first()).toBeVisible();
  await to('11:00');
  await page.keyboard.press('Enter');
  await to('Confirm new time');
  await page.keyboard.press('Enter');
  await expect(success(page)).toBeFocused();
  expect(sent).toEqual([{ action: 'reschedule', start: '2026-12-14T11:00' }]);
});

test('without JavaScript, or with a broken script, the studio can be reached', async ({ browser, baseURL }) => {
  const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto('/manage-booking/');
  await expect(main(page)).toContainText('needs JavaScript');
  await context.close();
  const blocked = await browser.newPage({ baseURL });
  await blocked.route('**/build/blocks/manage-booking/view.js*', (route) => route.abort());
  await blocked.goto('/manage-booking/');
  await expect(blocked.locator('.ish-book__wait')).toBeVisible();
  await blocked.close();
});

const LONG = { ...DUE, service: { id: 5, title: 'Familienfotografieversicherungsgesellschaftsangebote' }, location: 'https://maps.example/place/a-very-long-address-without-any-space-in-it/0123456789', deposit: { ...DUE.deposit, instructions: `Pay here: https://pay.example/${'a1b2c3d4'.repeat(16)}` } };
const SCREENS = {
  'long texts': { gets: [json(LONG)] },
  'long texts, cancel': { gets: [json(LONG)], act: (page) => press(page, 'Cancel booking') },
  requested: { gets: [json(REQUESTED)] },
  deposit: { gets: [json(DUE)] },
  confirmed: {},
  closed: { gets: [json({ ...BOOKING, ...CLOSED })] },
  completed: { gets: [json({ ...BOOKING, ...CLOSED, status: 'completed' })] },
  cancelled: { gets: [json({ ...BOOKING, ...CLOSED, status: 'cancelled' })] },
  expired: { gets: [json({ ...REQUESTED, ...CLOSED, status: 'expired' })] },
  invalid: { hash: '#token=x' },
  none: { hash: '' },
  failed: { gets: [wpError(429, 'ishot_rate_limited')] },
  reschedule: { act: async (page) => { await press(page, 'Reschedule'); await pickTime(page); } },
  cancel: { act: (page) => press(page, 'Cancel booking') },
  conflict: {
    patches: [wpError(409, 'ishot_slot_taken', { alternatives: ['2026-12-15T11:00:00+00:00', '2026-12-15T12:30:00+00:00'] })],
    act: async (page) => { await press(page, 'Reschedule'); await pickTime(page); await press(page, 'Confirm new time'); await expect(problem(page)).toBeFocused(); },
  },
  done: { patches: [json({ ...BOOKING, ...CLOSED, status: 'cancelled' })], act: async (page) => { await press(page, 'Cancel booking'); await press(page, 'Yes, cancel booking'); await expect(success(page)).toBeFocused(); } },
};
for (const theme of ['light', 'dark']) {
  for (const [name, { act, ...mocks }] of Object.entries(SCREENS)) {
    test(`axe and overflow, ${theme}: ${name}`, async ({ browser, baseURL }) => {
      const context = await browser.newContext({ baseURL, viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
      const page = await context.newPage();
      await opened(page, { ...mocks, theme });
      await expect(title(page)).not.toHaveText('Manage booking');
      await act?.(page);
      for (const [width, height] of [[1440, 900], [768, 1024], [375, 812], [320, 640]]) {
        await page.setViewportSize({ width, height });
        const { violations } = await (await axeOn(page)).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), `${name} ${width}`).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${name} ${width}: overflow`).toBeLessThanOrEqual(0);
        if (process.env.ISHOT_EVIDENCE_DIR) await page.screenshot({ fullPage: true, path: `${process.env.ISHOT_EVIDENCE_DIR}/manage-${name}-${theme}-${width}.png` });
      }
      await expectReadable(page, `${name}, ${theme}`);
      await context.close();
    });
  }
}
