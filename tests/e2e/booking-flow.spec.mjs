// Phase 3e Task 4 on the wp-env dev site: the booking flow on /book/ up to the Confirm step, as built and as a visitor
// has it. Makes three services and a client account through wp-cli (dev-site.mjs), marked, and deletes them, also those a
// killed run has left; it stores no booking.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-flow.spec.mjs --workers=1
// The tests named "main path" are the ones to run in Firefox and WebKit too (E2E_BROWSER, --grep "main path").
import { test, expect } from '@playwright/test';
import { axeOn } from '../visual/axe-page.mjs';
import { DEV_SITE, MARKER, clearMarked, onDevSite } from './dev-site.mjs';
import { expectReadable } from './readable.mjs';

const MINE = 'booking-flow';
const LONG = 'E2E corporate and executive headshots, team portraits and event coverage';

let made;
test.beforeAll(({ baseURL }) => {
  made = onDevSite(`${clearMarked(MINE)}
    $checked = static function ( $id ) { if ( is_wp_error( $id ) ) { throw new Exception( $id->get_error_message() ); } return $id; };
    $service = static fn( $title, $meta ) => $checked( wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => $title, 'post_excerpt' => 'A test service.', 'menu_order' => 900, 'meta_input' => $meta + array( 'bookable' => '1', '${MARKER}' => '${MINE}' ) ), true ) );
    $login = 'e2e-flow-' . wp_rand();
    return array(
      'cleared' => $cleared,
      'user'    => $checked( wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'e2e-flow-pass', 'user_email' => $login . '@client.test', 'display_name' => 'Efua Flow', 'role' => 'ishot_client', 'meta_input' => array( '${MARKER}' => '${MINE}' ) ) ) ),
      'login'   => $login,
      'priced'  => $service( 'E2E portrait', array( 'duration_min' => 90, 'price_from' => '150', 'deposit_amount' => '50', 'short_title' => 'E2E short' ) ),
      'plain'   => $service( 'E2E wedding', array( 'duration_min' => 480 ) ),
      'long'    => $service( '${LONG}', array( 'duration_min' => 60 ) ),
    );`, baseURL);
  if (made.cleared.services.length || made.cleared.users.length) console.log(`Removed what an earlier run left: ${JSON.stringify(made.cleared)}`);
});
test.afterAll(({ baseURL }) => onDevSite(`${clearMarked(MINE)} return $cleared;`, baseURL));

const DAYS = { '2026-12': ['14', '15', '18', '21', '31'], '2027-01': ['11', '29'], '2027-02': [] };
const json = (body, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
const monthAnswer = (month, days = DAYS[month]) => json({ month, today: '2026-12-10', first_month: '2026-12', last_month: '2027-02', open: days.map((d) => `${month}-${d}`) });
/** Sessions of an hour and a half only, so that the finish needs no choice; or up to `longest` minutes. */
const timesAnswer = (date, times = ['09:00', '10:00', '11:00', '13:00'], longest = 90) => json({ date, times, min: 90, step: 30, longest: Object.fromEntries(times.map((t) => [t, longest])) });

/** Opens /book/ with fixed days and times; `api` can be changed while the test runs. `real` asks the site itself. */
async function open(page, { query = '', api = {}, theme = 'light', real = false } = {}) {
  await page.addInitScript((choice) => localStorage.setItem('ishot-theme', choice), theme);
  if (!real) {
    await page.route('**/book/**', async (route) => {
      const response = await route.fetch();
      return route.fulfill({ response, body: (await response.text()).replace(/data-month="[^"]*"/, 'data-month="2026-12"') });
    });
    await page.route('**/ishot/v1/availability**', async (route) => {
      const params = new URL(route.request().url()).searchParams;
      const answer = params.get('month') ? (api.month ?? monthAnswer)(params.get('month')) : (api.times ?? timesAnswer)(params.get('date'));
      return route.fulfill(await answer).catch(() => {});
    });
  }
  await page.goto(`/book/${query}`);
  await expect(page.locator('.ish-stepnav')).toBeVisible();
}

const heading = (page) => page.locator('main h2.ish-step-title');
const option = (page, name) => page.locator('.ish-option', { hasText: name });
/** The heading takes the focus just after it changes: a field filled in between would lose it, and its text, in WebKit. */
const arrived = (page) => expect(heading(page)).toBeFocused();
const next = (page) => page.getByRole('button', { name: 'Continue' }).and(page.locator(':visible'));
const back = (page) => page.getByRole('button', { name: 'Back', exact: true });
const day = (page, name) => page.getByRole('button', { name });
const time = (page, name) => page.locator('.fo-slot[data-time]', { hasText: name });
const finish = (page) => page.locator('.fo-slot[data-minutes]');
const DEC14 = 'Monday 14 December 2026';
const DEC15 = 'Tuesday 15 December 2026';
const aside = (page, term) => page.locator('.ish-book__aside dt', { hasText: term }).locator('xpath=following-sibling::dd[1]');
const review = (page, term) => page.locator('.fo-summary:not(.ish-book__aside) dt', { hasText: term }).locator('xpath=following-sibling::dd[1]');
const LOST_TIME = 'The time you chose is no longer free. Please choose another.';
const LOST_DAY = 'The day you chose is no longer available. Please choose another.';

async function choose(page, { service = 'E2E portrait', on = DEC14, at = '09:00' } = {}) {
  await option(page, service).click();
  await next(page).click();
  await day(page, on).click();
  await time(page, at).click();
}
/** Fills in the details; right after arriving at them, wait for `arrived` first. */
async function fill(page, { name = 'Ada Test', email = 'ada@example.com' } = {}) {
  await page.getByLabel('Full name').fill(name);
  await page.getByLabel('Email address').fill(email);
  await page.locator('#b-consent').check();
}

const listen = (page) =>
  page.evaluate(() => {
    window.said = [];
    new MutationObserver((records) => records.forEach((r) => r.target.matches?.('.fo-sr[aria-live]') && r.addedNodes.forEach((n) => window.said.push(n.textContent)))).observe(document.body, { childList: true, subtree: true });
  });
const said = (page) => page.evaluate(() => window.said);

function problems(page) {
  const found = [];
  page.on('pageerror', (e) => found.push(e.message));
  page.on('console', (m) => ['error', 'warning'].includes(m.type()) && found.push(m.text()));
  return found;
}

test.use({ viewport: { width: 1440, height: 900 } });

test('main path with the site\'s own API: from a service to Confirm', async ({ page }) => {
  const errors = problems(page);
  const asked = [];
  page.on('request', (r) => asked.push([r.method(), r.url()]));
  await open(page, { real: true });
  await expect(heading(page)).toHaveText('01 · Service');
  await option(page, 'E2E portrait').click();
  await expect(option(page, 'E2E portrait')).toHaveAttribute('aria-pressed', 'true');
  await next(page).click();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await expect(heading(page)).toBeFocused();
  await page.locator('.ish-cal__day:enabled').first().click();
  await page.locator('.fo-slot').first().click();
  const start = await page.locator('.fo-slot').first().textContent();
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
  await finish(page).nth(1).click();
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await expect(heading(page)).toHaveText('03 · Your details');
  await fill(page);
  await next(page).click();
  await expect(heading(page)).toHaveText('04 · Confirm');
  await expect(heading(page)).toBeFocused();
  await expect(review(page, 'Service')).toHaveText('E2E portrait');
  await expect(review(page, 'When')).toHaveText(new RegExp(`^\\w+day \\d{1,2} \\w+ \\d{4}, ${start}–\\d{2}:\\d{2}Studio time \\(.+\\)$`));
  await expect(review(page, 'Name')).toHaveText('Ada Test');
  await expect(review(page, 'Email')).toHaveText('ada@example.com');
  await expect(next(page)).toHaveCount(0);
  expect(asked.filter(([method]) => 'GET' !== method), 'nothing is sent').toEqual([]);
  expect(asked.filter(([, url]) => /ada(\W|%20|_)*test|ada(@|%40)|example\.com/i.test(url))).toEqual([]);
  expect(errors).toEqual([]);
});

test('main path: the client chooses from when to when', async ({ page }) => {
  const errors = problems(page);
  await open(page, { api: { times: (date) => timesAnswer(date, ['09:00', '10:00'], 180) } });
  await option(page, 'E2E portrait').click();
  await next(page).click();
  await day(page, DEC14).click();
  await expect(finish(page)).toHaveCount(0);
  await time(page, '09:00').click();
  await expect(page.getByRole('group', { name: 'Finish time, starting at 09:00' })).toBeVisible();
  await expect(finish(page)).toHaveText(['10:30 1 hr 30 min', '11:00 2 hrs', '11:30 2 hrs 30 min', '12:00 3 hrs']);
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
  await expect(aside(page, 'Time')).toHaveText('09:00');
  await finish(page).nth(1).click();
  await expect(finish(page).nth(1)).toHaveAttribute('aria-pressed', 'true');
  await expect(aside(page, 'Time')).toHaveText('09:00–11:00');
  await expect(aside(page, 'Duration')).toHaveText('2 hrs');
  await time(page, '10:00').click();
  await expect(aside(page, 'Duration')).toHaveText('–');
  await expect(finish(page).first()).toHaveText('11:30 1 hr 30 min');
  await finish(page).last().click();
  await next(page).click();
  await arrived(page);
  await fill(page);
  await next(page).click();
  await expect(review(page, 'When')).toContainText('Monday 14 December 2026, 10:00–13:00');
  expect(errors).toEqual([]);
});

test('main path by keyboard only', async ({ page }) => {
  await open(page);
  const tabTo = async (locator) => {
    for (let i = 0; i < 40; i++) {
      if (await locator.evaluate((el) => el === document.activeElement)) return;
      await page.keyboard.press('Tab');
    }
    throw new Error(`no tab stop: ${locator}`);
  };
  await option(page, 'E2E portrait').focus();
  await page.keyboard.press('Space');
  await tabTo(next(page));
  await page.keyboard.press('Enter');
  await expect(heading(page)).toBeFocused();
  await expect(day(page, DEC14)).toBeEnabled();
  await tabTo(day(page, DEC14));
  await page.keyboard.press('ArrowRight');
  await expect(day(page, DEC15)).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(time(page, '10:00')).toBeVisible();
  await tabTo(time(page, '10:00'));
  await page.keyboard.press('Space');
  await tabTo(next(page));
  await page.keyboard.press('Enter');
  await expect(heading(page)).toBeFocused();
  await tabTo(page.locator('#b-name'));
  await page.keyboard.type('Ada Test');
  await page.keyboard.press('Tab');
  await expect(page.locator('#b-email')).toBeFocused();
  await page.keyboard.type('ada@example.com');
  await tabTo(page.locator('#b-consent'));
  await page.keyboard.press('Space');
  await tabTo(next(page));
  await page.keyboard.press('Enter');
  await expect(heading(page)).toHaveText('04 · Confirm');
  await expect(heading(page)).toBeFocused();
  await expect(review(page, 'When')).toContainText('Tuesday 15 December 2026, 10:00–11:30');
});

/** Through the fields and back with Tab: the focused one is never under the bar or the header. */
async function fieldsStayClear(page) {
  await page.locator('#b-name').focus();
  for (const key of [...Array(7).fill('Tab'), ...Array(7).fill('Shift+Tab')]) {
    // Polled: WebKit scrolls to the focused element one frame later.
    await expect.poll(() => page.evaluate(() => {
      const el = document.activeElement;
      if (!el.closest('.ish-form')) return '';
      const box = el.getBoundingClientRect();
      const top = document.querySelector('.fo-header').getBoundingClientRect().bottom;
      const bar = document.querySelector('.ish-bookbar');
      const bottom = 'sticky' === getComputedStyle(bar).position ? bar.getBoundingClientRect().top : innerHeight;
      return box.top >= top && box.bottom <= bottom ? '' : `${el.id || el.textContent}: ${box.top} to ${box.bottom}, free: ${top} to ${bottom}`;
    })).toBe('');
    await page.keyboard.press(key);
  }
}

for (const [device, width, height] of [['phone', 375, 667], ['tablet', 768, 1024]]) {
  test(`main path on a ${device}: the bar, and no field under it`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await open(page);
    const bar = page.locator('.ish-bookbar');
    await expect(page.locator('.ish-book__aside')).toBeHidden();
    await expect(page.locator('.ish-stepnav__continue')).toBeHidden();
    await expect(bar.locator('p')).toHaveText('No service yetPick a date');
    await choose(page);
    await expect(bar.locator('p')).toHaveText('E2E shortMon 14 Dec · 09:00–10:30');
    await next(page).click();
    await expect(heading(page)).toHaveText('03 · Your details');
    await arrived(page);
    await fill(page);
    await fieldsStayClear(page);
    await next(page).click();
    await expect(heading(page)).toHaveText('04 · Confirm');
    await expect(bar).toBeHidden();
    await expect(review(page, 'Price')).toHaveText('From USD 150.00');
  });
}

test('a long service title at 320 px: the bar is taller, and still over no field', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 640 });
  await open(page);
  await choose(page, { service: LONG });
  await next(page).click();
  await arrived(page);
  expect((await page.locator('.ish-bookbar').boundingBox()).height).toBeGreaterThan(96);
  await fieldsStayClear(page);
});

test('on a very low screen (400% zoom) the bar does not stay over the page', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 256 });
  await open(page);
  await expect(page.locator('.ish-bookbar')).toHaveCSS('position', 'static');
  await choose(page);
  await next(page).click();
  await arrived(page);
  await fieldsStayClear(page);
});

test('Continue without a choice stays and says why', async ({ page }) => {
  await open(page);
  await expect(next(page)).toHaveAccessibleDescription('Choose a service to continue.');
  await next(page).press('Enter'); // The theme takes the pointer away from an aria-disabled button; the keyboard reaches it.
  await expect(heading(page)).toHaveText('01 · Service');
  await option(page, 'E2E portrait').click();
  await expect(next(page)).not.toHaveAttribute('aria-disabled');
  await expect(page.locator('#step-hint')).toBeHidden();
  await next(page).click();
  await expect(next(page)).toHaveAccessibleDescription('Choose a date, a start time and a finish time to continue.');
  await day(page, DEC14).click();
  await time(page, '09:00').click();
  await day(page, DEC15).click();
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
});

test('the summary at the side follows, with prices only where the studio entered them', async ({ page }) => {
  await open(page);
  await choose(page);
  for (const [term, text] of [['Service', 'E2E short'], ['Date', 'Mon 14 Dec'], ['Time', '09:00–10:30'], ['Duration', '1 hr 30 min'], ['Price', 'From USD 150.00'], ['Deposit', 'USD 50.00']]) await expect(aside(page, term)).toHaveText(text);
  await expect(page.locator('.ish-book__aside .fo-badge')).toHaveText('Available');
  await expect(page.locator('.ish-book__aside .fo-badge')).toBeVisible();
  await back(page).click();
  await option(page, 'E2E wedding').click();
  for (const [term, text] of [['Service', 'E2E wedding'], ['Date', 'Mon 14 Dec'], ['Time', 'Not chosen'], ['Duration', '–'], ['Price', 'To be confirmed by the studio'], ['Deposit', 'To be confirmed by the studio. Instructions by email.']]) await expect(aside(page, term)).toHaveText(text);
  await expect(option(page, 'E2E wedding')).toContainText('8 hrs · Price to be confirmed by the studio · A test service.');
  await expect(page.locator('.ish-book__aside .fo-badge')).toBeHidden();
  expect(await page.locator('main').innerText()).not.toMatch(/USD 0/);
});

test('another service keeps the date and asks for its times again, without a message', async ({ page }) => {
  const services = [];
  page.on('request', (r) => /availability\?/.test(r.url()) && services.push(new URL(r.url()).searchParams.get('service')));
  await open(page);
  await choose(page);
  await back(page).click();
  await expect(heading(page)).toBeFocused();
  await listen(page);
  await option(page, 'E2E wedding').click();
  await next(page).click();
  await expect(day(page, DEC14)).toHaveAttribute('aria-pressed', 'true');
  await expect(time(page, '09:00')).toHaveAttribute('aria-pressed', 'false');
  expect(services).toEqual([String(made.priced), String(made.plain)]);
  await expect(page.getByText(/no longer/)).toHaveCount(0);
  await page.waitForTimeout(300);
  expect((await said(page)).join()).not.toMatch(/no longer/);
});

test('Back keeps everything that was entered', async ({ page }) => {
  await open(page);
  await choose(page);
  await next(page).click();
  await arrived(page);
  await fill(page);
  await page.getByLabel('Ideas & notes').fill('Outdoors\nplease');
  await page.locator('#b-account').check();
  await next(page).click();
  for (const step of ['03 · Your details', '02 · Date & time', '01 · Service']) {
    await back(page).click();
    await expect(heading(page)).toHaveText(step);
    await expect(heading(page)).toBeFocused();
  }
  await expect(back(page)).toHaveCount(0);
  await expect(option(page, 'E2E portrait')).toHaveAttribute('aria-pressed', 'true');
  await next(page).click();
  await expect(time(page, '09:00')).toHaveAttribute('aria-pressed', 'true');
  await next(page).click();
  await expect(page.locator('#b-name')).toHaveValue('Ada Test');
  await expect(page.locator('#b-notes')).toHaveValue('Outdoors\nplease');
  await expect(page.locator('#b-consent')).toBeChecked();
  await expect(page.locator('#b-account')).toBeChecked();
});

test('the error summary takes the focus and leads to the fields; errors come on blur, not while typing', async ({ page }) => {
  await open(page);
  await choose(page);
  await next(page).click();
  await expect(heading(page)).toBeFocused();
  await expect(page.locator('.fo-error:visible')).toHaveCount(0);
  await page.locator('#b-email').pressSequentially('ada');
  await expect(page.locator('.fo-error:visible')).toHaveCount(0);
  await page.locator('#b-email').press('Tab');
  await expect(page.locator('#b-email')).toHaveAccessibleDescription('We send your confirmation here. Enter an email address like name@example.com.');
  await expect(page.locator('#b-errors')).toBeHidden();
  await next(page).click();
  await expect(heading(page)).toHaveText('03 · Your details');
  await expect(page.locator('#b-errors')).toBeFocused();
  await expect(page.locator('#b-errors strong')).toHaveText('There are 3 problems to fix.');
  await expect(page.locator('#b-errors li:visible')).toHaveText(['Full name: Enter your name.', 'Email address: Enter an email address like name@example.com.', 'Consent: Tick the box so we can reply to you.']);
  await page.locator('#b-errors').getByRole('link', { name: /^Consent/ }).click();
  await expect(page.locator('#b-consent')).toBeFocused();
  await fill(page);
  await next(page).click();
  await expect(heading(page)).toHaveText('04 · Confirm');
});

test('a time that is gone on return: said politely and shown, and Continue waits', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let free = ['09:00', '10:00'];
  await open(page, { api: { times: (date) => timesAnswer(date, free) } });
  await choose(page);
  await next(page).click();
  await arrived(page); // A press before that counts as a double press.
  await listen(page);
  free = ['10:00'];
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await back(page).click();
  const notice = page.locator('main .ish-alert--info', { hasText: LOST_TIME });
  await expect(notice).toBeVisible();
  await expect(notice).not.toHaveAttribute('role');
  await expect.poll(() => said(page)).toContain(LOST_TIME);
  expect((await said(page)).filter((t) => t === LOST_TIME)).toHaveLength(1);
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
  await expect(heading(page)).toBeFocused();
  await time(page, '10:00').click();
  await expect(notice).toBeHidden();
  await expect(next(page)).not.toHaveAttribute('aria-disabled');
});

test('a day that has closed, found by Previous: said politely and shown', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let days = DAYS['2026-12'];
  await open(page, { api: { month: (m) => monthAnswer(m, '2026-12' === m ? days : undefined) } });
  await choose(page);
  await listen(page);
  await page.getByRole('button', { name: 'Next month' }).click();
  await expect(day(page, 'Monday 11 January 2027')).toBeEnabled();
  days = ['15'];
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await page.getByRole('button', { name: 'Previous month' }).click();
  await expect(page.locator('main .ish-alert--info', { hasText: LOST_DAY })).toBeVisible();
  await expect.poll(() => said(page)).toContain(LOST_DAY);
  await expect(aside(page, 'Date')).toHaveText('Not chosen');
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
});

test('a time lost while the details are filled in: Continue leads back to the dates, with everything kept', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let answer = (date) => timesAnswer(date);
  await open(page, { api: { times: (date) => answer(date) } });
  await choose(page);
  await next(page).click();
  await arrived(page); // A press before that counts as a double press.
  let release;
  answer = (date) => new Promise((resolve) => (release = () => resolve(timesAnswer(date, ['10:00']))));
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await back(page).click();
  await expect.poll(() => Boolean(release)).toBe(true);
  await next(page).click(); // The time still counts while it is being checked.
  await expect(heading(page)).toHaveText('03 · Your details');
  await arrived(page);
  await fill(page);
  release();
  await expect(aside(page, 'Time')).toHaveText('Not chosen');
  await expect(page.getByText(LOST_TIME).locator('visible=true').first()).toBeVisible();
  await next(page).click();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await time(page, '10:00').click();
  await next(page).click();
  await expect(page.locator('#b-name')).toHaveValue('Ada Test');
  await next(page).click();
  await expect(review(page, 'When')).toContainText('10:00–11:30');
});

test('the notice of a lost time does not follow to the services', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let free = ['09:00', '10:00'];
  await open(page, { api: { times: (date) => timesAnswer(date, free) } });
  await choose(page);
  await next(page).click();
  await arrived(page); // A press before that counts as a double press.
  free = ['10:00'];
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await back(page).click();
  await expect(page.getByText(LOST_TIME).locator('visible=true').first()).toBeVisible();
  await arrived(page);
  await back(page).click();
  await expect(heading(page)).toHaveText('01 · Service');
  await arrived(page);
  const notice = page.locator('main .ish-alert--info', { hasText: 'no longer' });
  await expect(notice).toHaveCount(0);
  await next(page).click();
  await expect(time(page, '10:00')).toBeVisible();
  await expect(notice).toHaveCount(0);
});

test('a time lost while the services are shown is told on the return to the dates', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let answer = (date) => timesAnswer(date);
  await open(page, { api: { times: (date) => answer(date) } });
  await choose(page);
  await next(page).click();
  await arrived(page); // A press before that counts as a double press.
  let release;
  answer = (date) => new Promise((resolve) => (release = () => resolve(timesAnswer(date, ['10:00']))));
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await back(page).click();
  await expect.poll(() => Boolean(release)).toBe(true);
  await arrived(page);
  await back(page).click();
  await arrived(page);
  await listen(page);
  release();
  await expect(aside(page, 'Time')).toHaveText('Not chosen');
  await expect(page.locator('main .ish-alert--info', { hasText: 'no longer' })).toHaveCount(0);
  expect(await said(page)).not.toContain(LOST_TIME);
  await next(page).click();
  await expect(page.locator('main .ish-alert--info', { hasText: LOST_TIME })).toBeVisible();
  await expect.poll(async () => (await said(page)).filter((t) => t === LOST_TIME).length).toBe(1);
});

test('a double press of Continue or Back is one step, and shows no errors', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 667 });
  await open(page);
  await choose(page);
  await next(page).dblclick();
  await arrived(page);
  await expect(heading(page)).toHaveText('03 · Your details');
  await expect(page.locator('#b-errors')).toBeHidden();
  await fill(page);
  await back(page).dblclick();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await arrived(page);
  // Two presses before the page has changed, as an Enter key held down gives.
  await next(page).evaluate((button) => {
    button.click();
    button.click();
  });
  await arrived(page);
  await expect(heading(page)).toHaveText('03 · Your details');
});

/** Answers Send with an error of the API: nothing is sent to the site. */
const refuse = (page, status, code, data) => page.route('**/ishot/v1/bookings', (route) => route.fulfill(json({ code, message: 'No.', data: { status, ...data } }, status)));
const send = (page) => page.getByRole('button', { name: 'Send request' });
async function toConfirm(page) {
  await choose(page);
  await next(page).click();
  await arrived(page);
  await fill(page);
  await next(page).click();
  await arrived(page);
}

test('after a clash the picker and the summary agree, and the same time can be chosen again', async ({ page }) => {
  await open(page);
  await refuse(page, 409, 'ishot_slot_taken', { alternatives: ['2026-12-15T10:00:00+00:00'] });
  await toConfirm(page);
  await listen(page);

  await send(page).click();
  await expect(page.locator('#b-problem')).toBeFocused();
  await expect(heading(page)).toHaveText('04 · Confirm');
  await expect(review(page, 'When')).toContainText('Choose a new time');
  await expect(aside(page, 'Date')).toHaveText('Mon 14 Dec');
  await page.getByRole('button', { name: 'Pick another date' }).click();
  await expect(heading(page)).toHaveText('02 · Date & time');
  await arrived(page);
  await expect(time(page, '09:00')).toHaveAttribute('aria-pressed', 'false');
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
  await time(page, '09:00').click();
  await expect(aside(page, 'Time')).toHaveText('09:00–10:30');
  await next(page).click();
  await arrived(page);
  await next(page).click();
  await arrived(page);

  await send(page).click();
  await page.getByRole('button', { name: 'Tue 15 Dec, 10:00' }).click();
  await expect(review(page, 'When')).toContainText('Tuesday 15 December 2026, 10:00–11:30');
  await arrived(page);
  await back(page).click();
  await arrived(page);
  await back(page).click();
  await expect(day(page, DEC15)).toHaveAttribute('aria-pressed', 'true');
  await expect(time(page, '10:00')).toHaveAttribute('aria-pressed', 'true');
  expect((await said(page)).join()).not.toMatch(/no longer/);
});

for (const [name, step, target, ...answer] of [
  ['the error summary', '03 · Your details', 'b-errors', 400, 'rest_invalid_param', { params: { email: 'x' } }],
  ['the alert', '02 · Date & time', 'b-problem', 422, 'ishot_too_soon'],
]) {
  test(`what a step is shown for takes the focus instead of the heading: ${name}`, async ({ page }) => {
    await open(page);
    await refuse(page, ...answer);
    await toConfirm(page);
    await send(page).focus();
    await page.evaluate(() => {
      window.focused = [];
      document.addEventListener('focusin', (e) => window.focused.push(e.target.id || e.target.className));
    });
    await page.keyboard.press('Enter');
    await expect(heading(page)).toHaveText(step);
    await expect(page.locator(`#${target}`)).toBeFocused();
    expect(await page.evaluate(() => window.focused), 'the heading had it at no time').toEqual([target]);
    await back(page).click();
    await arrived(page);
  });
}

test('?service=ID starts at the dates; the page takes no focus', async ({ page }) => {
  await open(page, { query: `?service=${made.plain}` });
  await expect(heading(page)).toHaveText('02 · Date & time');
  await expect(day(page, DEC14)).toBeEnabled();
  expect(await page.evaluate(() => document.activeElement.tagName)).toBe('BODY');
  await expect(aside(page, 'Service')).toHaveText('E2E wedding');
  await back(page).click();
  await expect(option(page, 'E2E wedding')).toHaveAttribute('aria-pressed', 'true');
});

test('an unknown service says so until another is chosen', async ({ page }) => {
  await open(page, { query: '?service=999999' });
  const note = page.getByText("That service can't be booked online. Choose another, or contact us.");
  await expect(note).toBeVisible();
  await expect(note.getByRole('link', { name: 'contact us' })).toHaveAttribute('href', /\/contact\/$/);
  await expect(heading(page)).toHaveText('01 · Service');
  await option(page, 'E2E portrait').click();
  await expect(note).toBeHidden();
});

test('a signed-in client: name and email are there and can be changed, no account offer', async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', made.login);
  await page.fill('#user_pass', 'e2e-flow-pass');
  await page.click('#wp-submit');
  await page.waitForURL((url) => !url.pathname.includes('wp-login'));
  await open(page);
  await choose(page);
  await next(page).click();
  await expect(page.locator('#b-name')).toHaveValue('Efua Flow');
  await expect(page.locator('#b-email')).toHaveValue(`${made.login}@client.test`);
  await expect(page.locator('#b-account')).toHaveCount(0);
  await page.locator('#b-name').fill('Efua F.');
  await page.locator('#b-consent').check();
  await next(page).click();
  await expect(review(page, 'Name')).toHaveText('Efua F.');
  await expect(review(page, 'Email')).toHaveText(`${made.login}@client.test`);
});

test('nothing that is typed is stored in the browser', async ({ page, context }) => {
  await open(page);
  await choose(page);
  await next(page).click();
  await arrived(page);
  await fill(page);
  await next(page).click();
  await expect(heading(page)).toHaveText('04 · Confirm');
  const kept = await page.evaluate(async () => JSON.stringify([{ ...localStorage }, { ...sessionStorage }, history.state, location.href, (await indexedDB.databases()).map((d) => d.name)]));
  expect(kept + JSON.stringify(await context.cookies())).not.toMatch(/ada|2026-12-14/i);
  // The theme's own setting, and WordPress's note on emoji support.
  expect(await page.evaluate(() => [...Object.keys(localStorage), ...Object.keys(sessionStorage)])).toEqual(['ishot-theme', 'wpEmojiSettingsSupports']);
});

test.describe('without JavaScript', () => {
  test.use({ javaScriptEnabled: false });
  test('the services can be read, and a message says how to reach the studio', async ({ page }) => {
    await page.goto('/book/');
    await expect(option(page, 'E2E portrait')).toBeVisible();
    await expect(page.locator('noscript .fo-alert p')).toBeVisible();
    await expect(page.locator('noscript .fo-alert p')).toHaveText('Online booking needs JavaScript. To book without it, contact us:');
    await expect(page.locator('noscript a[href^="tel:"], noscript a[href^="https://wa.me/"], noscript a[href^="mailto:"]')).toHaveCount(3);
    await expect(page.locator('.ish-stepnav, .ish-bookbar').locator('visible=true')).toHaveCount(0);
    await expect(page.locator('main .fo-alert > div > p').locator('visible=true'), 'said once').toHaveCount(1);
  });
  test('also at the address of one service', async ({ page }) => {
    await page.goto(`/book/?service=${made.plain}`);
    await expect(option(page, 'E2E portrait')).toBeVisible();
    await expect(page.locator('noscript .fo-alert p')).toBeVisible();
    await expect(heading(page), 'no heading of a step that cannot be shown').toBeHidden();
  });
});

test('when the script does not load, the page says how to reach the studio', async ({ page }) => {
  await page.route('**/booking-flow/view.js**', (route) => route.abort());
  await page.goto('/book/');
  await expect(option(page, 'E2E portrait')).toBeVisible();
  const message = page.locator('main .fo-alert', { hasText: 'Online booking needs JavaScript.' }).locator('visible=true');
  await expect(message).toHaveCount(1);
  await expect(message.locator('a')).toHaveCount(3);
  await page.unroute('**/booking-flow/view.js**');
  await open(page);
  await expect(message).toHaveCount(0);
});

test.describe('the test rows on the dev site', () => {
  test('clearing takes marked services and clients only', async ({ baseURL }) => {
    const result = onDevSite(`
      $marked = array( '${MARKER}' => 'proof' );
      $post = static fn( $type, $meta ) => wp_insert_post( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => 'E2E portrait', 'meta_input' => $meta ) );
      $user = static fn( $role, $meta ) => wp_insert_user( array( 'user_login' => 'e2e-proof-' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'e2e-proof-' . wp_rand() . '@client.test', 'role' => $role, 'meta_input' => $meta ) );
      $go   = array( $post( 'ishot_service', $marked ), $user( 'ishot_client', $marked ) );
      $stay = array( 'same title, no marker' => $post( 'ishot_service', array() ), 'marker of another spec' => $post( 'ishot_service', array( '${MARKER}' => 'other' ) ), 'marker, not a service' => $post( 'page', $marked ) );
      $keep = array( 'client, no marker' => $user( 'ishot_client', array() ), 'marker, not a client' => $user( 'subscriber', $marked ) );
      try {
        ${clearMarked('proof')}
        return array( 'cleared' => array( $cleared['services'], $cleared['users'] ), 'expected' => array( array( $go[0] ), array( $go[1] ) ), 'gone' => ! get_post( $go[0] ) && ! get_userdata( $go[1] ), 'stay' => array_map( static fn( $id ) => (bool) get_post( $id ), $stay ) + array_map( static fn( $id ) => (bool) get_userdata( $id ), $keep ) );
      } finally {
        foreach ( array( $go[0], ...array_values( $stay ) ) as $id ) { wp_delete_post( $id, true ); }
        foreach ( array( $go[1], ...array_values( $keep ) ) as $id ) { wp_delete_user( $id ); }
      }`, baseURL);
    expect(result.cleared).toEqual(result.expected);
    expect(result.gone).toBe(true);
    expect(result.stay).toEqual({ 'same title, no marker': true, 'marker of another spec': true, 'marker, not a service': true, 'client, no marker': true, 'marker, not a client': true });
  });
  test('nothing is run on another site', () => {
    expect(() => onDevSite('return 1;', 'https://example.com')).toThrow(/Refused/);
    expect(() => onDevSite('return 1;', DEV_SITE, 'tests-cli'), 'wp-env\'s other site').toThrow(/Refused/);
  });
});

/** Steps for axe: name => what leads there. */
const SCREENS = {
  'service, unknown one asked for': ['?service=999999', async () => {}],
  service: ['', async (page) => option(page, 'E2E portrait').click()],
  'date and time': ['', async (page) => choose(page)],
  details: ['', async (page) => {
    await choose(page);
    await next(page).click();
    await page.locator('#b-phone').fill('0880000000');
  }],
  'details with errors': ['', async (page) => {
    await choose(page);
    await next(page).click();
    await next(page).click();
    await expect(page.locator('#b-errors')).toBeFocused();
  }],
  confirm: ['', async (page) => {
    await choose(page);
    await next(page).click();
    await arrived(page);
    await fill(page, { name: 'Wolfeschlegelsteinhausenbergerdorff', email: 'firstname.middlename.lastname@example-studio.com' });
    await page.locator('#b-phone').fill('0880000000');
    await page.locator('#b-location').fill('https://maps.example.com/place/Sinkor+Old+Road+Monrovia');
    await next(page).click();
    await expect(heading(page)).toHaveText('04 · Confirm');
  }],
};
for (const [name, [query, lead]] of Object.entries(SCREENS)) {
  test(`axe and overflow: ${name}`, async ({ browser }) => {
    test.setTimeout(90_000);
    for (const theme of ['light', 'dark']) {
      const context = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 1440, height: 900 } });
      const page = await context.newPage();
      await open(page, { query, theme });
      await lead(page);
      expect(await page.evaluate(() => document.documentElement.dataset.theme)).toBe(theme);
      for (const [width, height] of [[320, 640], [375, 812], [768, 1024], [1440, 900]]) {
        const at = `${name}, ${theme}, ${width}`;
        await page.setViewportSize({ width, height });
        const { violations, passes } = await (await axeOn(page)).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), at).toEqual([]);
        expect(passes.some((p) => p.nodes.some((n) => n.html.includes('ish-step-title'))), 'axe saw the flow').toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${at}: overflow`).toBeLessThanOrEqual(0);
        for (const summary of await page.locator('.fo-summary:visible').all()) expect(await summary.evaluate((el) => el.scrollWidth - el.clientWidth), `${at}: summary`).toBeLessThanOrEqual(0);
        if (process.env.ISHOT_EVIDENCE_DIR) await page.screenshot({ fullPage: true, path: `${process.env.ISHOT_EVIDENCE_DIR}/flow-${name.replace(/\W+/g, '-')}-${theme}-${width}.png` });
      }
      await expectReadable(page, `${name}, ${theme}`);
      await context.close();
    }
  });
}
