// Phase 3e Task 7 on the wp-env dev site: My bookings with mocked answers of the API: paging, focus, failures, an ended
// sign-in, axe and overflow. Each worker makes one marked client account and deletes it; nothing is booked, so
// the tests can run side by side, and beside the other booking specs.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-account-screens.spec.mjs --workers=3
import { test, expect } from '@playwright/test';
import { axeOn } from '../visual/axe-page.mjs';
import { MARKER, clearMarked, onDevSite } from './dev-site.mjs';
import { expectReadable } from './readable.mjs';

test.describe.configure({ mode: 'parallel' });

const MINE = `booking-account-screens-${process.env.TEST_PARALLEL_INDEX}`;
const LOGIN = `e2e-account-screens-${process.env.TEST_PARALLEL_INDEX}`;
const PASSWORD = 'e2e only: Correct-horse 8';
let signedIn;
test.beforeAll(async ({ browser, baseURL }) => {
  onDevSite(`${clearMarked(MINE)} $id = wp_insert_user( array( 'user_login' => '${LOGIN}', 'user_pass' => '${PASSWORD}', 'user_email' => '${LOGIN}@client.test', 'display_name' => 'Ada Screens', 'role' => 'ishot_client', 'meta_input' => array( '${MARKER}' => '${MINE}' ) ) ); return is_wp_error( $id ) ? $id->get_error_message() : $id;`, baseURL);
  const context = await browser.newContext({ baseURL });
  const page = await context.newPage();
  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(LOGIN);
  await page.locator('#user_pass').fill(PASSWORD);
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/account/');
  signedIn = await context.storageState();
  await context.close();
});
test.afterAll(({ baseURL }) => onDevSite(`${clearMarked(MINE)} return true;`, baseURL));

const booking = (id, more = {}) => ({
  id, reference: `#${id}`, status: 'confirmed', name: 'Ada', service: { id: 5, title: `Session ${id}` }, start: '2026-12-14T09:00:00+00:00', end: '2026-12-14T10:30:00+00:00',
  location: 'Studio', deposit: { amount: 50, currency: 'USD', status: 'received', instructions: null }, hold_expires_at: null, change_deadline: '2026-12-12T09:00:00+00:00', can_cancel: true, can_reschedule: true, ...more,
});
const GONE = { status: 'cancelled', can_cancel: false, can_reschedule: false };
const json = (body, status = 200, headers = {}) => ({ status, headers, contentType: 'application/json', body: JSON.stringify(body) });
const wpError = (status, code) => json({ code, message: `Text of ${code}.`, data: { status } }, status);
const pages = (...all) => (page) => json(all[page - 1] ?? [], 200, { 'X-WP-Total': String(all.flat().length), 'X-WP-TotalPages': String(all.length) });
const range = (from, to) => Array.from({ length: to - from + 1 }, (_, i) => booking(from + i));
const EXPIRED = wpError(403, 'rest_cookie_invalid_nonce');

const title = (page) => page.locator('main h1:visible');
const press = (page, name) => page.getByRole('button', { name, exact: true }).and(page.locator(':visible')).click();
const rows = (page, list) => page.locator(`section[aria-labelledby="${list}-title"] .ish-booking`);

/** My bookings of the signed-in client. `upcoming` and `past` answer a page number; `one` and `patch` the booking. */
async function opened(browser, baseURL, { upcoming = pages([booking(1)]), past = pages([booking(2, GONE)]), one = () => json(booking(1)), patch, month = () => json({ first_month: '2026-12', last_month: '2027-01', open: [] }), hash = '', theme = 'light' } = {}) {
  const context = await browser.newContext({ baseURL, storageState: signedIn, viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  const asked = [];
  await page.addInitScript(() => { // What the live region says.
    window.said = [];
    new MutationObserver((all) => all.forEach(({ target, addedNodes }) => target.ariaLive === 'polite' && addedNodes.forEach((node) => window.said.push(node.textContent)))).observe(document, { childList: true, subtree: true });
  });
  await page.addInitScript((choice) => localStorage.setItem('ishot-theme', choice), theme);
  await page.route('**/ishot/v1/me/bookings**', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname.includes('/availability')) return route.fulfill(await month());
    const [, id] = url.pathname.match(/bookings\/(\d+)/) ?? [];
    const when = url.searchParams.get('when');
    asked.push(`${route.request().method()} ${id ?? `${when} ${url.searchParams.get('page')}`}`);
    expect(route.request().headers()['x-wp-nonce']).toMatch(/^[0-9a-f]{10}$/);
    if (id) return route.fulfill(await ('PATCH' === route.request().method() ? patch() : one(Number(id))));
    return route.fulfill(await ('past' === when ? past : upcoming)(Number(url.searchParams.get('page'))));
  });
  await page.goto(`/account/${hash}`);
  await expect(page.locator('.ish-book__wait').first()).toBeHidden();
  return { page, asked, context };
}

test('ten at a time: Load more puts the focus on the first new booking, and goes with the last page', async ({ browser, baseURL }) => {
  const { page, asked } = await opened(browser, baseURL, { upcoming: pages(range(1, 10), range(11, 12)) });
  await expect(rows(page, 'upcoming')).toHaveCount(10);
  await expect(page.getByRole('button', { name: 'Load more' }).and(page.locator(':visible'))).toHaveCount(1);
  await press(page, 'Load more');
  await expect(rows(page, 'upcoming')).toHaveCount(12);
  await expect(rows(page, 'upcoming').nth(10).getByRole('link')).toBeFocused();
  await expect(page.locator('button:visible', { hasText: 'Load more' })).toHaveCount(0);
  expect(asked.sort()).toEqual(['GET past 1', 'GET upcoming 1', 'GET upcoming 2']);
  await expect(rows(page, 'upcoming').first().getByRole('link')).toHaveAccessibleName('Manage Session 1 on Monday 14 December 2026');
  await expect(rows(page, 'past').first().getByRole('link')).toHaveAccessibleName(/^View Session 2/);
});

test('a page that fails keeps the bookings; Try again gets the same page', async ({ browser, baseURL }) => {
  let fails = 1;
  const { page } = await opened(browser, baseURL, { upcoming: (n) => (2 === n && fails-- > 0 ? wpError(500, 'x') : pages(range(1, 10), range(11, 11))(n)) });
  await press(page, 'Load more');
  await expect(page.getByRole('button', { name: 'Try again' }).and(page.locator(':visible'))).toBeFocused();
  await expect(rows(page, 'upcoming')).toHaveCount(10);
  await press(page, 'Try again');
  await expect(rows(page, 'upcoming').nth(10).getByRole('link')).toBeFocused();
});

test('open and back: by link, by Back, with the focus where it was; nothing is loaded twice', async ({ browser, baseURL }) => {
  const { page, asked } = await opened(browser, baseURL);
  const link = rows(page, 'upcoming').getByRole('link');
  await link.click();
  await expect(title(page)).toHaveText('Your booking');
  await expect(title(page)).toBeFocused();
  expect(new URL(page.url()).hash).toBe('#booking-1');
  await page.goBack();
  await expect(title(page)).toHaveText('My bookings');
  await expect(link).toBeFocused();
  await link.press('Enter');
  await expect(title(page)).toHaveText('Your booking');
  await page.evaluate(() => { location.hash = '#main'; }); // "Skip to content" does not close it.
  await expect(title(page)).toHaveText('Your booking');
  await page.getByRole('link', { name: 'Back to my bookings' }).and(page.locator(':visible')).click();
  await expect(link).toBeFocused();
  expect(asked.filter((a) => /upcoming|past/.test(a))).toHaveLength(2);
});

test('after a cancel the lists are loaded again', async ({ browser, baseURL }) => {
  let done = false;
  const { page } = await opened(browser, baseURL, {
    upcoming: () => pages(done ? [] : [booking(1)])(1), past: () => pages(done ? [booking(1, GONE)] : [])(1),
    one: () => json(booking(1, done ? GONE : {})), patch: () => ((done = true), json(booking(1, GONE))),
  });
  await rows(page, 'upcoming').getByRole('link').click();
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await expect(page.locator('#m-success')).toBeFocused();
  await page.getByRole('link', { name: 'Back to my bookings' }).and(page.locator(':visible')).click();
  await expect(title(page)).toBeFocused();
  await expect(page.getByText('No upcoming sessions yet.')).toBeVisible();
  await expect(rows(page, 'past').locator('.fo-badge:visible')).toHaveText('Cancelled');
});

test('an address with a booking opens it; one that is not the client\'s says so', async ({ browser, baseURL }) => {
  const { page, asked } = await opened(browser, baseURL, { hash: '#booking-7', one: () => wpError(404, 'ishot_not_found') });
  await expect(title(page)).toHaveText("We couldn't find that booking");
  expect(asked).toEqual(['GET 7']);
  await page.getByRole('link', { name: 'Back to my bookings' }).and(page.locator(':visible')).click();
  await expect(rows(page, 'upcoming')).toHaveCount(1);
});

test('an old nonce: reload the page, in the lists, on opening and after a change', async ({ browser, baseURL }) => {
  const lists = await opened(browser, baseURL, { upcoming: () => EXPIRED, past: () => EXPIRED });
  await expect(lists.page.locator('#account-outdated')).toContainText('This page has been open too long.');
  await expect(lists.page.locator('#upcoming-title')).toBeHidden();
  await Promise.all([lists.page.waitForEvent('load'), press(lists.page, 'Reload page')]);
  await lists.context.close();

  const one = await opened(browser, baseURL, { hash: '#booking-1', one: () => EXPIRED });
  await expect(title(one.page)).toHaveText('This page has been open too long');
  await expect(one.page.getByRole('button', { name: 'Reload page' }).and(one.page.locator(':visible'))).toHaveCount(1);
  await one.context.close();

  const change = await opened(browser, baseURL, { hash: '#booking-1', patch: () => EXPIRED });
  await press(change.page, 'Cancel booking');
  await press(change.page, 'Yes, cancel booking');
  await expect(change.page.locator('#m-problem')).toContainText('Your booking is unchanged. Please reload the page.');
  await expect(change.page.getByRole('button', { name: 'Reload page' }).and(change.page.locator(':visible'))).toHaveCount(1);
});

/** An answer that waits until it is let go. */
function held() {
  let give;
  const answer = new Promise((resolve) => { give = resolve; });
  return { answer, give };
}
const backLink = (page) => page.getByRole('link', { name: 'Back to my bookings' }).and(page.locator(':visible'));
const said = (page) => page.evaluate(() => window.said);
async function cancelling(page) {
  await rows(page, 'upcoming').first().getByRole('link').click();
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
}

for (const [name, answer, box, text] of [
  ['saved', json(booking(1, GONE)), 'account-saved', 'your change was saved.'],
  ['saved, answer missing', wpError(503, 'ishot_unconfirmed'), 'account-saved', 'your change was saved.'],
  ['stale', wpError(409, 'ishot_stale'), 'account-unsaved', 'your change was not saved.'],
  ['lost', { status: 502, body: 'x' }, 'account-unsaved', "we couldn't confirm that your change was saved."],
  ['not known to the server', { status: 503, contentType: 'application/json', body: '{"code":"ishot_unknown","message":"x","data":{"status":503,"retry_after":2}}' }, 'account-unsaved', "we couldn't confirm that your change was saved."],
]) {
  test(`back while a cancel is on its way (${name}): the lists say what became of it, and the focus stays`, async ({ browser, baseURL }) => {
    const { answer: patch, give } = held();
    const { page, asked } = await opened(browser, baseURL, { upcoming: pages([booking(1), booking(3)]), patch: () => patch });
    await cancelling(page);
    await page.goBack();
    await expect(title(page)).toHaveText('My bookings');
    // A change is on its way, so the lists load again and the page gives the title the focus, a moment after showing it.
    await expect(title(page)).toBeFocused();
    const link = rows(page, 'upcoming').nth(1).getByRole('link');
    await expect(link).toBeVisible();
    await link.focus();
    const before = asked.length;
    give(answer);
    await expect(page.locator(`#${box}`)).toContainText(`Session 1 on Monday 14 December 2026: ${text}`);
    await expect.poll(() => asked.length).toBe(before + 2); // Both lists again.
    await page.waitForTimeout(300);
    await expect(link).toBeFocused();
    await expect(title(page)).toHaveText('My bookings');
    expect(asked.filter((a) => /^\w+ 0$/.test(a))).toEqual([]);
    expect((await said(page)).join()).not.toContain("couldn't find");
    if ('account-saved' === box) expect((await said(page)).filter((what) => what.includes(text)), 'read out once').toHaveLength(1);
  });
}

test('the booking under the focus goes from the list: the focus goes to the title', async ({ browser, baseURL }) => {
  const { answer: patch, give } = held();
  let done = false;
  const { page } = await opened(browser, baseURL, { upcoming: () => pages(done ? [] : [booking(1)])(1), patch: () => patch });
  await cancelling(page);
  await page.goBack();
  await expect(title(page)).toBeFocused(); // By the page itself; only then can the test move it.
  const link = rows(page, 'upcoming').getByRole('link');
  await expect(link).toBeVisible();
  await link.focus();
  done = true;
  give(json(booking(1, GONE)));
  await expect(page.getByText('No upcoming sessions yet.')).toBeVisible();
  await expect(title(page)).toBeFocused();
});

test('the same booking opened again before its cancel is saved: it ends as cancelled', async ({ browser, baseURL }) => {
  const { answer: patch, give } = held();
  let done = false;
  const { page } = await opened(browser, baseURL, { one: () => json(booking(1, done ? GONE : {})), patch: () => patch });
  await cancelling(page);
  await page.goBack();
  await rows(page, 'upcoming').first().getByRole('link').click();
  const badge = page.locator('section[aria-labelledby="manage-title"] .fo-badge:visible');
  await expect(badge).toHaveText('Confirmed');
  done = true;
  give(json(booking(1, GONE)));
  await expect(badge).toHaveText('Cancelled');
  await expect.poll(async () => (await said(page)).join()).toContain('your change was saved.');
});

test('a message about an earlier cancel goes when a later one is answered', async ({ browser, baseURL }) => {
  const { answer: patch, give } = held();
  let calls = 0;
  let done = false;
  const { page } = await opened(browser, baseURL, { one: () => json(booking(1, done ? GONE : {})), patch: () => (1 === ++calls ? patch : ((done = true), json(booking(1, GONE)))) });
  await cancelling(page);
  await page.goBack();
  await rows(page, 'upcoming').first().getByRole('link').click();
  await expect(page.getByText('Reference #1')).toBeVisible();
  give(wpError(409, 'ishot_stale'));
  await expect.poll(async () => (await said(page)).join()).toContain('your change was not saved.');
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await expect(page.locator('#m-success')).toBeFocused();
  await backLink(page).click();
  await expect(title(page)).toHaveText('My bookings');
  await expect(rows(page, 'upcoming')).toHaveCount(1);
  await expect(page.locator('#account-unsaved')).toBeHidden();
});

test('back after the answer, before the booking could say it: the lists say it', async ({ browser, baseURL }) => {
  const { answer: look, give } = held();
  let changed = false;
  const { page, asked } = await opened(browser, baseURL, { one: () => (changed ? look : json(booking(1))), patch: () => ((changed = true), wpError(409, 'ishot_stale')) });
  await cancelling(page);
  await expect.poll(() => asked.filter((a) => 'GET 1' === a).length).toBe(2);
  await page.goBack();
  await expect(page.locator('#account-unsaved')).toContainText('your change was not saved.');
  give(json(booking(1)));
  await page.waitForTimeout(300);
  await expect(title(page)).toHaveText('My bookings');
});

test('refused after a lost cancel: nobody says that it was not saved', async ({ browser, baseURL }) => {
  const { answer: second, give } = held();
  let calls = 0;
  const { page, asked } = await opened(browser, baseURL, { patch: () => (1 === ++calls ? { status: 502, body: 'x' } : second) });
  await cancelling(page);
  await press(page, 'Try again');
  await expect.poll(() => asked.filter((a) => 'PATCH 1' === a).length).toBe(2);
  await page.goBack();
  give(wpError(409, 'ishot_stale'));
  await expect(page.locator('#account-unsaved')).toContainText("we couldn't confirm that your change was saved.");
});

test('one booking, then another before the first is there: the second is shown', async ({ browser, baseURL }) => {
  const { answer: first, give } = held();
  const { page } = await opened(browser, baseURL, { one: (id) => (1 === id ? first : json(booking(id))) });
  await rows(page, 'upcoming').getByRole('link').click();
  await page.evaluate(() => { location.hash = '#booking-2'; });
  await expect(page.getByText('Reference #2')).toBeVisible();
  give(json(booking(1)));
  await page.waitForTimeout(300);
  await expect(page.getByText('Reference #2')).toBeVisible();
});

test('lists that fail after Back are not announced as shown', async ({ browser, baseURL }) => {
  let fails = false;
  const answer = (id, more) => () => (fails ? wpError(500, 'x') : pages([booking(id, more)])(1));
  const { page } = await opened(browser, baseURL, { upcoming: answer(1), past: answer(2, GONE), patch: () => json(booking(1, GONE)) });
  await cancelling(page);
  await expect(page.locator('#m-success')).toBeFocused();
  fails = true;
  await backLink(page).click();
  await expect(page.locator('#upcoming-failed')).toBeVisible();
  await page.waitForTimeout(300);
  expect((await said(page)).join()).not.toContain('Your bookings are shown.');
});

test('an old nonce on "Load more": the focus goes to the way out', async ({ browser, baseURL }) => {
  const { page } = await opened(browser, baseURL, { upcoming: (n) => (2 === n ? EXPIRED : pages(range(1, 10), range(11, 11))(n)) });
  await press(page, 'Load more');
  await expect(page.locator('#account-outdated')).toBeFocused();
});

test('an old nonce when a new time is chosen: reload the page, and no other way that cannot work', async ({ browser, baseURL }) => {
  const { page } = await opened(browser, baseURL, { hash: '#booking-1', month: () => EXPIRED });
  await press(page, 'Reschedule');
  await expect(page.locator('#m-problem')).toBeFocused();
  await expect(page.locator('#m-problem')).toContainText('Please reload the page.');
  await expect(page.locator('#resched')).toBeHidden();
  await expect(page.locator('button:visible', { hasText: 'Try again' })).toHaveCount(0);
  await expect(page.locator('main')).not.toContainText('rest_cookie_invalid_nonce');
});

test('a lost cancel, then an old nonce: a reload, without a claim about the booking', async ({ browser, baseURL }) => {
  let ended = false;
  const { page } = await opened(browser, baseURL, { hash: '#booking-1', one: () => (ended ? EXPIRED : json(booking(1))), patch: () => ((ended = true), { status: 502, body: 'x' }) });
  await press(page, 'Cancel booking');
  await press(page, 'Yes, cancel booking');
  await press(page, 'Try again');
  await expect(page.locator('#m-problem')).toContainText("We couldn't confirm that your change was saved.");
  await expect(page.getByRole('button', { name: 'Reload page' }).and(page.locator(':visible'))).toHaveCount(1);
  await expect(page.locator('#m-problem')).not.toContainText('unchanged');
});

test('without JavaScript nothing says that it is loading', async ({ browser, baseURL }) => {
  const context = await browser.newContext({ baseURL, storageState: signedIn, javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto('/account/');
  await expect(page.locator('noscript .fo-alert p')).toBeVisible();
  await expect(page.getByText('Loading your bookings').and(page.locator(':visible'))).toHaveCount(0);
  await context.close();
});

const LONG = booking(3, { service: { id: 5, title: 'Familienfotografieversicherungsgesellschaftsangebote' } });
const SCREENS = {
  lists: { upcoming: pages([booking(1), LONG, ...range(4, 9)], range(10, 11)) },
  empty: { upcoming: pages([]), past: pages([]) },
  failed: { upcoming: () => wpError(500, 'x') },
  outdated: { upcoming: () => EXPIRED },
  booking: { hash: '#booking-1' },
  'left behind': { act: async (page) => { await cancelling(page); await page.goBack(); await expect(page.locator('#account-unsaved')).toBeVisible(); }, patch: async () => { await new Promise((resolve) => setTimeout(resolve, 1000)); return wpError(409, 'ishot_stale'); } },
  'not found': { hash: '#booking-1', one: () => wpError(404, 'ishot_not_found') },
};
for (const theme of ['light', 'dark']) {
  for (const name of ['signed out', ...Object.keys(SCREENS)]) {
    test(`axe and overflow, ${theme}: ${name}`, async ({ browser, baseURL }) => {
      let page;
      if ('signed out' === name) {
        page = await (await browser.newContext({ baseURL, reducedMotion: 'reduce' })).newPage();
        await page.addInitScript((choice) => localStorage.setItem('ishot-theme', choice), theme);
        await page.goto('/account/');
      } else {
        ({ page } = await opened(browser, baseURL, { ...SCREENS[name], theme }));
        await expect(page.getByText(/^Loading your booking/).and(page.locator(':visible'))).toHaveCount(0);
        await SCREENS[name].act?.(page);
      }
      for (const [width, height] of [[1440, 900], [768, 1024], [375, 812], [320, 640]]) {
        await page.setViewportSize({ width, height });
        const { violations } = await (await axeOn(page)).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), `${name} ${width}`).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${name} ${width}: overflow`).toBeLessThanOrEqual(0);
        if (process.env.ISHOT_EVIDENCE_DIR) await page.screenshot({ fullPage: true, path: `${process.env.ISHOT_EVIDENCE_DIR}/account-${name}-${theme}-${width}.png` });
      }
      await expectReadable(page, `${name}, ${theme}`);
      await page.context().close();
    });
  }
}
