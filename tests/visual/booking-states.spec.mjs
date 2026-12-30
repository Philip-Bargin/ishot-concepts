// Phase 3e Task 9: every main state of the booking screens, the prototype and the WordPress site side by side.
// The committed reference (reference.spec.mjs) holds a page as it loads; most of these states come after a few presses, so
// both sites are opened live, at the same fixed clock, and WordPress's API answers with the prototype's own sample data
// (src/prototype). The services are the prototype's too: this spec makes them on the dev site, marked, and deletes them.
//
//   npm run build && npx playwright test tests/visual/booking-states.spec.mjs      (starts the prototype itself)
//   Needs the dev site with component-fixtures-dev.php loaded. ISHOT_EVIDENCE_DIR=<folder> keeps the side-by-side pictures.
//
// Compared: how many of each part there are, their x, width, height and styles. Not their y: a sentence that only one side
// has moves everything below it. EXPECTED holds every other difference, with its reason, for the owner to agree to; a
// difference that is not in it fails, and so does an entry that no longer occurs at any width.
import fs from 'node:fs';
import path from 'node:path';
import { mock } from 'node:test';
import { test, expect } from '@playwright/test';
import { attemptBooking, bookingServices, endTime, isDayOpen, slotsFor, toISO } from '../../src/prototype/bookingMock.js';
import { compareGeometry, compareStyles, countMismatches } from './compare.mjs';
import { contextOptions, openState, THEMES, VIEWPORTS, waitForAnimations } from './capture.mjs';
import { probeLandmarks } from './geometry.mjs';
import { FIXED_TIME } from './masks.mjs';
import { MARKER, clearMarked, onDevSite } from '../e2e/dev-site.mjs';
import { EXPECTED } from './booking-states.mjs';

const WP = 'http://localhost:8888';
const MINE = 'booking-states';
const LOGIN = 'e2e-booking-states';
const PASSWORD = 'e2e only: Correct-horse 9';
const TOKEN = '0a1b2c3d'.repeat(8);
const OUT = process.env.ISHOT_EVIDENCE_DIR;

test.skip(process.env.VISUAL_TARGET === 'wp', 'both sites are opened here: run it without VISUAL_TARGET');
test.describe.configure({ mode: 'default' });

/** The prototype's mock reads the clock: it runs here at the time both browsers show. */
function atFixedTime(work) {
  mock.timers.enable({ apis: ['Date'], now: new Date(FIXED_TIME) });
  try {
    return work();
  } finally {
    mock.timers.reset();
  }
}

const byId = Object.fromEntries(bookingServices.map((s) => [s.id, s]));
let ids; // Prototype service id => WordPress id.
let signedIn;
test.beforeAll(async ({ browser }) => {
  const wanted = JSON.stringify(bookingServices.map((s) => [s.id, s.title, s.blurb, s.durationMin, s.short])).replace(/'/g, "\\'");
  ids = onDevSite(`${clearMarked(MINE)} $ids = array();
    foreach ( json_decode( '${wanted}', true ) as $i => list( $key, $title, $about, $minutes, $short ) ) {
      $ids[ $key ] = wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => $title, 'post_excerpt' => $about, 'menu_order' => 900 + $i, 'meta_input' => array( 'bookable' => '1', 'duration_min' => $minutes, 'short_title' => $short, '${MARKER}' => '${MINE}' ) ) );
    }
    wp_insert_user( array( 'user_login' => '${LOGIN}', 'user_pass' => '${PASSWORD}', 'user_email' => '${LOGIN}@client.test', 'display_name' => 'Test Client', 'role' => 'ishot_client', 'meta_input' => array( '${MARKER}' => '${MINE}' ) ) );
    return $ids;`, WP);
  const context = await browser.newContext({ baseURL: WP });
  const page = await context.newPage();
  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(LOGIN);
  await page.locator('#user_pass').fill(PASSWORD);
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/account/');
  signedIn = await context.storageState();
  await context.close();
});
test.afterAll(() => onDevSite(`${clearMarked(MINE)} return true;`, WP));

const json = (body, status = 200, headers = {}) => ({ status, headers, contentType: 'application/json', body: JSON.stringify(body) });
const at = (date, time) => `${date}T${time}:00+00:00`;
const CLOSED = { can_cancel: false, can_reschedule: false };
/** The prototype's sample bookings (sampleContent.js) at FIXED_TIME, as the API gives them. */
const sample = (id, reference, service, date, time, status, more = {}) => ({
  id, reference, status, name: 'Test Client', service: { id: ids[service], title: byId[service].title }, start: at(date, time), end: at(date, endTime(time, byId[service].durationMin)),
  location: 'Monrovia, Liberia', deposit: { amount: null, currency: 'USD', status: { pending_deposit: 'awaiting', confirmed: 'received', completed: 'received' }[status] ?? 'none', instructions: null }, hold_expires_at: null, change_deadline: at('2026-12-11', '14:00'), can_cancel: true, can_reschedule: true, ...more,
});
const BOOKINGS = {
  awaiting: () => sample(1, 'ISC-7K2Q', 's1', '2026-11-30', '10:00', 'pending_deposit', { hold_expires_at: at('2026-11-25', '09:00') }),
  confirmed: () => sample(2, 'ISC-4M9T', 's6', '2026-12-14', '14:00', 'confirmed'),
  soon: () => sample(3, 'ISC-2B6H', 's3', '2026-11-25', '09:00', 'confirmed', { ...CLOSED, change_deadline: at('2026-11-22', '09:00') }),
  completed: () => sample(4, 'ISC-9P1D', 's4', '2026-09-12', '11:00', 'completed', CLOSED),
  cancelled: () => sample(5, 'ISC-5X8R', 's1', '2026-08-03', '15:00', 'cancelled', CLOSED),
};

/** WordPress's API with the prototype's calendar. */
async function answer(page, { booking, conflict = false, times = 's1' } = {}) {
  await page.route(/\/(book|manage-booking|account)\/(\?.*)?$/, async (route) => {
    const response = await route.fetch();
    return route.fulfill({ response, body: (await response.text()).replace(/data-month="[^"]*"/g, 'data-month="2026-11"') });
  });
  const calendar = (route) => {
    const url = new URL(route.request().url());
    const params = url.searchParams;
    const month = params.get('month');
    if (!month) {
      const free = atFixedTime(() => slotsFor(params.get('date'), byId[times].durationMin)).filter((s) => !s.booked).map((s) => s.time);
      // The prototype's sessions have a fixed length: with only that one on offer, choosing the start chooses it too.
      const min = byId[times].durationMin;
      const lengths = url.pathname.endsWith('/ishot/v1/availability') ? { min, step: 30, longest: Object.fromEntries(free.map((t) => [t, min])) } : {};
      return route.fulfill(json({ date: params.get('date'), times: free, ...lengths }));
    }
    const [y, m] = month.split('-').map(Number);
    const days = Array.from({ length: new Date(y, m, 0).getDate() }, (_, i) => toISO(new Date(y, m - 1, i + 1)));
    return route.fulfill(json({ month, today: '2026-11-23', first_month: '2026-11', last_month: '2027-05', open: atFixedTime(() => days.filter(isDayOpen)) }));
  };
  await page.route('**/ishot/v1/**', async (route) => {
    const url = new URL(route.request().url());
    const method = route.request().method();
    if (url.pathname.includes('/availability')) return calendar(route);
    if (url.pathname.endsWith('/bookings') && method === 'POST') {
      const { start } = route.request().postDataJSON();
      const [date, time] = start.split('T');
      if (!conflict) return route.fulfill(json({ ...sample(9, 'ISC-7K2Q', times, date, time.slice(0, 5), 'requested'), token: TOKEN, account: false }, 201));
      const { alternatives } = atFixedTime(() => attemptBooking({ date, time: time.slice(0, 5), durationMin: byId[times].durationMin, taken: [] }));
      return route.fulfill(json({ code: 'ishot_slot_taken', message: 'Taken.', data: { status: 409, alternatives: alternatives.map((a) => at(a.date, a.time)) } }, 409));
    }
    if (url.pathname.endsWith('/me/bookings')) {
      const list = 'past' === url.searchParams.get('when') ? ['completed', 'cancelled'] : ['soon', 'awaiting', 'confirmed'];
      return route.fulfill(json(list.map((name) => BOOKINGS[name]()), 200, { 'X-WP-Total': String(list.length), 'X-WP-TotalPages': '1' }));
    }
    if (url.pathname.endsWith('/manage')) {
      if (!booking) return route.fulfill(json({ code: 'ishot_not_found', message: 'Not found.', data: { status: 404 } }, 404));
      return route.fulfill(json('PATCH' === method ? { ...BOOKINGS[booking](), status: 'cancelled', ...CLOSED } : BOOKINGS[booking]()));
    }
    return route.fallback();
  });
}

const press = (page, name) => page.getByRole('button', { name, exact: true }).and(page.locator(':visible')).first().click();
const step = (page, name) => expect(page.locator('main h2.ish-step-title:visible').first()).toHaveText(name);
const DAY = /^Monday,? 30 November 2026$/;
async function toDate(page) {
  await page.locator('.ish-option', { hasText: byId.s1.title }).click();
}
async function toDetails(page, { nth = 0 } = {}) {
  await toDate(page);
  await press(page, 'Continue');
  await step(page, '02 · Date & time');
  await page.getByRole('button', { name: DAY }).click();
  await page.locator('.fo-slot:enabled').nth(nth).click();
}
async function fillIn(page) {
  await press(page, 'Continue');
  await step(page, '03 · Your details');
  await page.locator('#b-name').fill('Test Client');
  await page.locator('#b-email').fill('test@example.com');
  await page.locator('#b-consent').check();
}
async function toConfirm(page, options) {
  await toDetails(page, options);
  await fillIn(page);
  await press(page, 'Continue');
  await step(page, '04 · Confirm');
}
const manage = (name, act) => ({ prototype: `/manage/demo-${name}`, wp: `/manage-booking/#token=${TOKEN}`, api: { booking: name, times: { awaiting: 's1', confirmed: 's6', soon: 's3', completed: 's4', cancelled: 's1' }[name] }, act });
const BOOK = { prototype: '/book', wp: '/book/' };

const STATES = {
  'book-service': { ...BOOK, act: toDate },
  'book-date': { ...BOOK, act: toDetails },
  'book-details': { ...BOOK, act: async (page) => { await toDetails(page); await fillIn(page); } },
  'book-details-errors': { ...BOOK, act: async (page) => { await toDetails(page); await press(page, 'Continue'); await step(page, '03 · Your details'); await press(page, 'Continue'); await expect(page.locator('#b-name-error')).toBeVisible(); } },
  'book-confirm': { ...BOOK, act: toConfirm },
  'book-conflict': { ...BOOK, api: { conflict: true }, act: async (page) => { await toConfirm(page, { nth: 1 }); await press(page, 'Send request'); await expect(page.locator('main .fo-alert--danger:visible')).toBeVisible(); } },
  'book-done': { ...BOOK, act: async (page) => { await toConfirm(page); await press(page, 'Send request'); await expect(page.locator('main h1:visible')).toHaveText('Request received'); } },
  'manage-awaiting': manage('awaiting'),
  'manage-confirmed': manage('confirmed'),
  'manage-soon': manage('soon'),
  'manage-completed': manage('completed'),
  'manage-cancelled': manage('cancelled'),
  'manage-reschedule': manage('confirmed', async (page) => { await press(page, 'Reschedule'); await page.getByRole('button', { name: 'Next month' }).click(); await page.getByRole('button', { name: /^Tuesday,? 15 December 2026$/ }).click(); await page.locator('.fo-slot:enabled').first().click(); }),
  'manage-cancel': manage('confirmed', async (page) => { await press(page, 'Cancel booking'); await expect(page.getByRole('button', { name: 'Yes, cancel booking' })).toBeVisible(); }),
  'manage-cancelled-now': manage('confirmed', async (page) => { await press(page, 'Cancel booking'); await press(page, 'Yes, cancel booking'); await expect(page.locator('main .fo-alert--success:visible')).toBeVisible(); }),
  'manage-no-link': { prototype: '/manage/none', wp: '/manage-booking/' },
  account: { prototype: '/account', wp: '/account/', client: true, act: async (page) => expect(page.locator('.ish-booking:visible')).toHaveCount(5) },
};

const L = (name, selector, text = false) => ({ name, selector, all: true, text });
const PARTS = [
  L('title-block', 'main .ish-title'), L('h1', 'main h1', true), L('h2', 'main h2', true), L('h3', 'main h3', true), L('eyebrow', 'main .fo-eyebrow:not(.ish-cal__dow)', true), L('lead', 'main .lead', true),
  L('step', 'main .fo-steps > li'), L('option', 'main .ish-option'), L('calendar', 'main .ish-cal'), L('day', 'main .ish-cal__day'), L('month-button', 'main .ish-cal__head .fo-icon-btn'),
  L('slots', 'main .fo-slots'), L('slot', 'main .fo-slot'), L('field', 'main .fo-field'), L('input', 'main .fo-input, main .fo-textarea'), L('label', 'main .fo-label', true), L('error', 'main .fo-error', true),
  L('alert', 'main .fo-alert'), L('button', 'main .fo-btn'), L('badge', 'main .fo-badge'), L('summary', 'main .fo-summary'), L('term', 'main .fo-summary dt', true), L('stepnav', 'main .ish-stepnav'), L('bar', '.ish-bookbar'),
  L('timeline', 'main .ish-timeline > li'), L('booking', 'main .ish-booking'), L('help', 'main .fo-help', true), L('small', 'main p.small', true),
];

async function shoot(browser, side, state, width, theme, name) {
  const wp = 'wp' === side;
  const context = await browser.newContext({ ...contextOptions(width), ...(wp && state.client ? { storageState: signedIn } : {}) });
  try {
    const page = await context.newPage();
    if (wp) await answer(page, state.api);
    const base = wp ? WP : test.info().project.use.baseURL;
    await openState(page, { url: `${base}${state[side]}`, width, theme });
    if (wp) await expect(page.locator('main .ish-book__wait:visible')).toHaveCount(0);
    await state.act?.(page);
    // The last press may leave the pointer or the focus on a control: both go first, then their transitions end.
    await page.evaluate(async () => { await document.fonts.ready; document.activeElement?.blur?.(); window.scrollTo(0, 0); });
    await page.mouse.move(0, 0);
    await waitForAnimations(page);
    const probe = await probeLandmarks(page, PARTS);
    if (OUT) {
      fs.mkdirSync(OUT, { recursive: true });
      await page.locator('main').screenshot({ path: path.join(OUT, `${name}-${side}.png`), animations: 'disabled' });
    }
    return probe;
  } finally {
    await context.close();
  }
}

/** 'button: 3, not 4', 'alert.height', 'badge.color': a part, and what of it differs, each once. */
function differences(prototype, wp) {
  const counts = countMismatches(prototype, wp);
  const skip = new Set(counts.map(({ name }) => name));
  const boxes = compareGeometry(prototype.geometry, wp.geometry, { position: 2, size: 2, textHeight: 4 }, skip).filter(({ field }) => 'y' !== field);
  const styles = compareStyles(prototype.styles, wp.styles, skip);
  const part = (name) => name.replace(/\[\d+\]$/, '');
  return {
    kinds: [...new Set([...counts.map(({ name }) => `${name}: count`), ...boxes.map(({ name, field }) => `${part(name)}.${field}`), ...styles.map(({ name, property }) => `${part(name)}.${property}`)])].sort(),
    detail: [...counts.map((c) => `${c.name}: ${c.expected} -> ${c.actual}`), ...boxes.map((b) => `${b.name}.${b.field}: ${b.expected} -> ${b.actual}`), ...styles.map((s) => `${s.name}.${s.property}: ${s.expected} -> ${s.actual}`)],
  };
}

for (const [name, state] of Object.entries(STATES)) {
  test(name, async ({ browser }) => {
    test.setTimeout(240_000);
    const seen = {}; // Kind of difference => where, and what exactly.
    // Every width and theme has its own browser contexts and mocked answers, so they run side by side.
    const views = Object.keys(VIEWPORTS).map(Number).flatMap((width) => THEMES.map((theme) => ({ width, theme })));
    const found = await Promise.all(views.map(async ({ width, theme }) => {
      const at = `${name}-${width}-${theme}`;
      return differences(await shoot(browser, 'prototype', state, width, theme, at), await shoot(browser, 'wp', state, width, theme, at));
    }));
    found.forEach(({ kinds, detail }, i) => {
      const { width, theme } = views[i];
      for (const kind of kinds) (seen[kind] ??= []).push(`${width} ${theme}: ${detail.filter((line) => line.replace(/\[\d+\]/, '').startsWith(kind.replace(' count', ''))).join('; ')}`);
    });
    const agreed = EXPECTED[name] ?? {};
    expect(Object.fromEntries(Object.entries(seen).filter(([kind]) => !Object.hasOwn(agreed, kind))), 'differences without a reason').toEqual({});
    expect(Object.keys(agreed).filter((kind) => !Object.hasOwn(seen, kind)), 'reasons for a difference that is gone').toEqual([]);
  });
}
