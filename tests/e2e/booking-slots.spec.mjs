// Phase 3e Task 3 on the wp-env dev site: the slot picker alone, by pointer, touch and keyboard, in every state.
// Nothing is made on the site and nothing here is shipped: the test page is the site's own /book/ with the picker's real
// markup (Frontend\SlotPicker, through wp-cli) and its source modules put in by the browser's request routing. The
// picker sits in a hydrated Interactivity API region with a parent that is hidden and shown, as the blocks will have it.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-slots.spec.mjs --workers=1
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { AXE_TAGS } from '../visual/axe-config.mjs';

const SHARED = new URL('../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/', import.meta.url);
const VIEW = `
import { store, getContext, getElement, withScope } from '@wordpress/interactivity';
import { attachSlotPicker } from './slot-picker.js';
store('ishot/slots-test', {
  actions: { toggle() { const c = getContext(); c.away = !c.away; } },
  callbacks: { start() {
    window.chosen = [];
    const { ref } = getElement();
    window.picker = attachSlotPicker(ref.querySelector('#slots'), { ...window.slotOptions, onChange: withScope((date, time) => {
      window.chosen.push([date, time]);
      getContext().time = time;
    }) });
    window.picker.open();
    const other = ref.querySelector('#resched');
    if (other) attachSlotPicker(other, { serviceId: 5 }).open();
  } },
});`;

let printed;
test.beforeAll(() => {
  const php = "echo '@@' . wp_json_encode( array( 'html' => \\IShot\\Booking\\Frontend\\SlotPicker::markup( 'slots' ), 'second' => \\IShot\\Booking\\Frontend\\SlotPicker::markup( 'resched' ), 'settings' => \\IShot\\Booking\\Frontend\\Blocks::settings() ) ) . '@@';";
  const cli = execFileSync('docker', ['ps', '--format', '{{.Names}}', '--filter', 'name=-cli-1'], { encoding: 'utf8' }).split('\n').find((n) => n && !n.includes('-tests-cli-'));
  printed = JSON.parse(execFileSync('docker', ['exec', cli.trim(), 'wp', 'eval', php], { encoding: 'utf8' }).split('@@')[1]);
});

const DAYS = {
  '2026-12': ['14', '15', '18', '21', '31'],
  '2027-01': ['11', '29'],
  '2027-02': [],
};
const json = (body, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
const monthAnswer = (month) => json({ month, today: '2026-12-10', first_month: '2026-12', last_month: '2027-02', open: DAYS[month].map((d) => `${month}-${d}`) });
const timesAnswer = (date, times = ['09:00', '10:00', '11:00', '13:00', '14:00']) => json({ date, times });
const LIMITED = json({ code: 'ishot_rate_limited', message: 'Too many requests. Please wait a few minutes.', data: { status: 429 } }, 429);

/** Opens the test page. `api.month( name )` and `api.times( date )` answer the requests; `real` asks the site itself. */
async function open(page, { api = {}, options = {}, real = false, theme = 'light', second = false } = {}) {
  await page.addInitScript(([slotOptions, choice]) => {
    window.slotOptions = slotOptions;
    localStorage.setItem('ishot-theme', choice);
  }, [{ serviceId: 5, ...options }, theme]);
  await page.route('**/__slots/*.js', (route) => {
    const name = new URL(route.request().url()).pathname.split('/').pop();
    return route.fulfill({ contentType: 'text/javascript', body: 'view.js' === name ? VIEW : readFileSync(new URL(name, SHARED), 'utf8') });
  });
  await page.route('**/book/', async (route) => {
    const response = await route.fetch();
    const both = printed.html + (second ? printed.second : '');
    const html = real ? both : both.replace(/data-month="[^"]*"/g, 'data-month="2026-12"');
    const context = JSON.stringify({ away: false, time: '' });
    // The page's own booking form (Task 4) makes room: the picker is tested alone here.
    let body = (await response.text()).replace(/<div[^>]*data-wp-interactive="ishot\/booking-flow"[\s\S]*(?=<\/main>)/, '').replace(
      '</main>',
      `<section class="fo-section" aria-label="Test" data-wp-interactive="ishot/slots-test" data-wp-context='${context}' data-wp-init="callbacks.start"><div class="fo-container fo-container--content">
      <button type="button" id="toggle" class="fo-btn fo-btn--text" data-wp-on--click="actions.toggle">Toggle</button><output data-wp-text="context.time"></output><div class="ish-stack" data-wp-bind--hidden="context.away">${html}</div></div></section></main>`
    );
    const data = /(<script type="application\/json" id="wp-script-module-data-@wordpress\/interactivity">)([\s\S]*?)(<\/script>)/;
    const page_ = JSON.parse(data.exec(body)?.[2] ?? '{}');
    page_.config = { ...page_.config, 'ishot/booking': printed.settings };
    const text = JSON.stringify(page_).replaceAll('<', '\\u003C');
    body = data.test(body) ? body.replace(data, (_, a, b, c) => a + text + c) : body.replace('</body>', `<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${text}</script></body>`);
    body = body.replace('</body>', '<script type="module" src="/__slots/view.js"></script></body>');
    return route.fulfill({ response, body });
  });
  if (!real) {
    await page.route('**/ishot/v1/availability**', async (route) => {
      const url = new URL(route.request().url());
      const month = url.searchParams.get('month');
      const answer = month ? (api.month ?? monthAnswer)(month) : (api.times ?? timesAnswer)(url.searchParams.get('date'));
      return route.fulfill(await answer).catch(() => {}); // The picker may have given the request up.
    });
  }
  await page.goto('/book/');
  await expect(page.locator('#slots')).toBeVisible();
}

const day = (page, name) => page.getByRole('button', { name });
const DEC14 = 'Monday 14 December 2026';
const settled = (page) => expect(page.locator('.ish-cal__grid')).toHaveAttribute('aria-busy', 'false');
const focused = (page) => page.evaluate(() => document.activeElement.getAttribute('aria-label') || document.activeElement.textContent);
const never = () => new Promise(() => {});

/** Every text that reaches a live region from now on. */
const listen = (page) =>
  page.evaluate(() => {
    window.said = [];
    new MutationObserver((records) => records.forEach((r) => r.target.matches?.('.fo-sr[aria-live]') && r.addedNodes.forEach((n) => window.said.push(n.textContent)))).observe(document.body, { childList: true, subtree: true });
  });
const said = (page) => page.evaluate(() => window.said);

test('with the site\'s own API: a day and a time by pointer', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => 'error' === m.type() && errors.push(m.text()));
  const services = await (await page.request.get('/wp-json/ishot/v1/services')).json();
  test.skip(!services.length, 'the dev site has no bookable service');
  await open(page, { real: true, options: { serviceId: services[0].id } });
  await page.locator('.ish-cal__day:enabled').first().click();
  await expect(page.locator('#slots-label')).toHaveText(/^Start times on \w{3} \d{1,2} \w{3,4}$/);
  await expect(page.locator('#slots-zone')).toHaveText(printed.settings.timezoneLabel);
  await page.locator('.fo-slot').first().click();
  await expect(page.locator('.fo-slot').first()).toHaveAttribute('aria-pressed', 'true');
  const [date, time] = (await page.evaluate(() => window.chosen)).at(-1);
  expect(date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect(time).toBe(await page.locator('.fo-slot').first().textContent());
  await expect(page.locator('#toggle + output')).toHaveText(time); // The block's own state, through withScope().
  expect(errors).toEqual([]);
});

test('by keyboard only: one tab stop in the calendar, arrows skip closed days', async ({ page }) => {
  await open(page);
  await settled(page);
  await expect(page.locator('.ish-cal__grid button[tabindex="0"]')).toHaveCount(1);
  await page.locator('#toggle').focus();
  await page.keyboard.press('Tab'); // Previous is disabled in the first month
  expect(await focused(page)).toBe('Next month');
  await page.keyboard.press('Tab');
  expect(await focused(page)).toBe(DEC14);
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('ArrowRight');
  expect(await focused(page)).toBe('Friday 18 December 2026');
  await page.keyboard.press('Enter');
  await expect(day(page, 'Friday 18 December 2026')).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('#slots-label')).toHaveText('Start times on Fri 18 Dec');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Space');
  expect((await page.evaluate(() => window.chosen)).at(-1)).toEqual(['2026-12-18', '10:00']);
});

test('keys lead into the next month, and focus stays in the calendar while it loads', async ({ page }) => {
  let answer;
  await open(page, { api: { month: (m) => ('2027-01' === m ? new Promise((resolve) => (answer = () => resolve(monthAnswer(m)))) : monthAnswer(m)) } });
  await settled(page);
  await day(page, DEC14).focus();
  await page.keyboard.press('PageDown');
  await expect(page.locator('.ish-cal__head p')).toHaveText('January 2027');
  expect(await focused(page)).toBe('Dates in January 2027');
  answer();
  await expect(day(page, 'Friday 29 January 2027')).toBeFocused();
});

test.describe('a visitor in Auckland', () => {
  test.use({ timezoneId: 'Pacific/Auckland' });
  test('sees the studio\'s day', async ({ page }) => {
    await open(page);
    expect(await page.evaluate(() => new Date(2026, 11, 14).getTimezoneOffset())).toBe(-780);
    await day(page, DEC14).click();
    await expect(day(page, DEC14)).toHaveText('14');
    // 14 December 2026 is a Monday: first column.
    const [cell, monday] = await Promise.all([day(page, DEC14).boundingBox(), page.locator('.ish-cal__dow').first().boundingBox()]);
    expect(Math.abs(cell.x - monday.x)).toBeLessThan(1);
    await expect(page.locator('#slots-label')).toHaveText('Start times on Mon 14 Dec');
    expect((await page.evaluate(() => window.chosen)).at(-1)).toEqual(['2026-12-14', '']);
  });
});

test.describe('a visitor whose new year has begun', () => {
  test.use({ timezoneId: 'Pacific/Auckland' });
  test('still sees the studio\'s December', async ({ page }) => {
    await page.clock.setFixedTime('2026-12-31T12:00:00Z');
    await open(page);
    expect(await page.evaluate(() => [new Date().getFullYear(), new Date().getMonth(), new Date().getDate()])).toEqual([2027, 0, 1]);
    await expect(page.locator('.ish-cal__head p')).toHaveText('December 2026');
    await day(page, 'Thursday 31 December 2026').click();
    await expect(page.locator('#slots-label')).toHaveText('Start times on Thu 31 Dec');
    expect((await page.evaluate(() => window.chosen)).at(-1)).toEqual(['2026-12-31', '']);
  });
});

test.describe('by touch', () => {
  test.use({ hasTouch: true, isMobile: true, viewport: { width: 375, height: 812 } });
  test('a day and a time', async ({ page }) => {
    await open(page);
    await day(page, DEC14).tap();
    await page.getByRole('button', { name: '09:00' }).tap();
    expect((await page.evaluate(() => window.chosen)).at(-1)).toEqual(['2026-12-14', '09:00']);
    for (const box of [await day(page, DEC14).boundingBox(), await page.locator('.fo-slot').first().boundingBox()]) expect(box.height).toBeGreaterThanOrEqual(44);
  });
});

test('says when the times are there, and "Loading times" only when it takes long', async ({ page }) => {
  let wait = 0;
  await open(page, { api: { times: (date) => new Promise((resolve) => setTimeout(() => resolve(timesAnswer(date, '2026-12-21' === date ? [] : undefined)), wait)) } });
  await settled(page);
  await listen(page);
  await day(page, DEC14).click();
  await expect.poll(() => said(page)).toEqual(['Start times on Mon 14 Dec']);
  wait = 900;
  await day(page, 'Tuesday 15 December 2026').click();
  await expect(page.getByText('Loading times')).not.toHaveCount(0);
  await expect.poll(() => said(page)).toEqual(['Start times on Mon 14 Dec', 'Loading times', 'Start times on Tue 15 Dec']);
  wait = 0;
  await day(page, 'Monday 21 December 2026').click();
  await expect(page.locator('#slots > p').last()).toHaveText('No times left on this day. Try another date.');
  await expect.poll(async () => (await said(page)).at(-1)).toBe('No times left on this day. Try another date.');
});

test('after a failure the date stays, and Try again keeps the focus in the picker', async ({ page }) => {
  let fail = true;
  await open(page, { api: { times: (date) => (fail ? { status: 500, contentType: 'text/html', body: '<h1>Error</h1>' } : timesAnswer(date)) } });
  await settled(page);
  await listen(page);
  await day(page, DEC14).click();
  const alert = page.locator('#slots [role="alert"]:visible');
  await expect(alert).toHaveText(/We could not load the times\..*Try again/);
  await expect(day(page, DEC14)).toHaveAttribute('aria-pressed', 'true');
  await alert.getByRole('button').press('Enter');
  await expect(alert.getByRole('button')).toBeFocused();
  await expect(alert.getByRole('button')).not.toHaveAttribute('aria-busy', 'true');
  await expect.poll(() => said(page), 'the same error again is said once').toEqual(['We could not load the times. Please try again.']);
  fail = false;
  await alert.getByRole('button').press('Enter');
  await expect(page.locator('#slots-label')).toBeFocused();
  await expect(alert).toHaveCount(0);
  await page.waitForTimeout(300);
  expect(await said(page), 'the heading is read because it has the focus, not said as well').toHaveLength(1);
});

test('focus on "Try again" for the times goes to the calendar when that alert goes', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let days = DAYS['2026-12'];
  let answer = () => LIMITED;
  await open(page, { api: { times: () => answer(), month: (m) => json({ month: m, first_month: '2026-12', last_month: '2027-02', open: days.map((d) => `${m}-${d}`) }) } });
  const retry = page.locator('#slots [role="alert"]:visible button');

  // The day has closed: found out while the focus is on the button.
  await day(page, DEC14).click();
  await retry.focus();
  days = ['15'];
  answer = never;
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await page.evaluate(() => window.picker.showMonth(1)); // January, empty of the kept answer's December
  await page.evaluate(() => window.picker.showMonth(-1));
  await expect.poll(async () => (await page.evaluate(() => window.chosen)).at(-1)).toEqual(['', '']);
  expect(await focused(page)).toBe('Tuesday 15 December 2026');

  // open() asks for the times again without the alert.
  answer = () => LIMITED;
  await day(page, 'Tuesday 15 December 2026').click();
  await retry.focus();
  answer = never;
  await page.evaluate(() => window.picker.open());
  await expect(retry).toHaveCount(0);
  expect(await focused(page)).toBe('Tuesday 15 December 2026');
});

test('a visible error is not written again while the person moves on', async ({ page }) => {
  // By the DOM standard an equal text is a new text node, and is read again in an alert. Chromium leaves that out, so
  // the standard's way is put in its place here.
  await page.addInitScript(() => {
    const { set } = Object.getOwnPropertyDescriptor(Node.prototype, 'textContent');
    Object.defineProperty(Node.prototype, 'textContent', { ...Object.getOwnPropertyDescriptor(Node.prototype, 'textContent'), set(text) { set.call(this, ''); set.call(this, text); } });
  });
  let failMonth = false;
  await open(page, { api: { times: () => LIMITED, month: (m) => (failMonth ? LIMITED : monthAnswer(m)) } });
  await day(page, DEC14).click();
  await expect(page.locator('#slots [role="alert"]:visible')).toHaveCount(1);
  const watch = () =>
    page.evaluate(() => {
      window.written = 0;
      for (const alert of document.querySelectorAll('#slots [role="alert"]')) new MutationObserver((records) => (window.written += records.length)).observe(alert, { childList: true, characterData: true, subtree: true });
    });
  await watch();
  await day(page, DEC14).press('ArrowRight');
  await page.keyboard.press('ArrowRight');
  expect(await focused(page)).toBe('Friday 18 December 2026');
  expect(await page.evaluate(() => window.written)).toBe(0);
  failMonth = true;
  await page.getByRole('button', { name: 'Next month' }).click();
  await expect(page.locator('#slots [role="alert"]:visible')).toHaveCount(2);
  await watch();
  await page.locator('#slots [role="alert"]:visible').last().getByRole('button').click();
  await expect(page.locator('#slots [role="alert"]:visible').last().getByRole('button')).toHaveAttribute('aria-busy', 'false');
  expect(await page.evaluate(() => window.written)).toBe(0);
});

test('a redraw leaves the focus on the day it is on, and arrows start there', async ({ page }) => {
  let answer;
  await open(page, { api: { times: (date) => new Promise((resolve) => (answer = () => resolve(timesAnswer(date)))) } });
  await day(page, DEC14).click();
  await day(page, 'Tuesday 15 December 2026').focus(); // As a screen reader's cursor does.
  await expect(page.locator('#slots > p').last()).toHaveText('Loading times');
  expect(await focused(page)).toBe('Tuesday 15 December 2026');
  answer();
  await expect(page.locator('#slots-label')).toBeVisible();
  expect(await focused(page)).toBe('Tuesday 15 December 2026');
  await expect(page.locator('.ish-cal__grid button[tabindex="0"]')).toHaveText('15');
  await page.keyboard.press('ArrowRight');
  expect(await focused(page)).toBe('Friday 18 December 2026');
});

test('back later: a time or a day that is gone is cleared, and the block is told', async ({ page }) => {
  await page.clock.setFixedTime('2026-12-10T12:00:00Z');
  let free = ['09:00', '10:00'];
  let days = DAYS['2026-12'];
  await open(page, { api: { times: (date) => timesAnswer(date, free), month: (m) => json({ month: m, first_month: '2026-12', last_month: '2027-02', open: days.map((d) => `${m}-${d}`) }) } });
  await day(page, DEC14).click();
  await page.getByRole('button', { name: '09:00' }).click();
  free = ['10:00'];
  await page.clock.setFixedTime('2026-12-10T13:00:00Z');
  await page.evaluate(() => window.picker.open());
  await expect.poll(async () => (await page.evaluate(() => window.chosen)).at(-1)).toEqual(['2026-12-14', '']);
  days = ['15'];
  await page.clock.setFixedTime('2026-12-10T14:00:00Z');
  await page.evaluate(() => window.picker.open());
  await expect.poll(async () => (await page.evaluate(() => window.chosen)).at(-1)).toEqual(['', '']);
  await expect(page.locator('#slots [aria-pressed="true"]')).toHaveCount(0);
  await expect(page.locator('#slots-label')).toBeHidden();
});

test('when the start times go, the focus in them goes to the calendar', async ({ page }) => {
  await open(page);
  await day(page, DEC14).click();
  await page.getByRole('button', { name: '09:00' }).focus();
  await page.evaluate(() => window.picker.refresh());
  expect(await focused(page)).toBe('Dates in December 2026');
  await page.evaluate(() => window.picker.open());
  await expect(day(page, DEC14)).toBeFocused();
});

test('says that the days are there, after "Loading dates"', async ({ page }) => {
  await open(page, { api: { month: (m) => ('2027-01' === m ? new Promise((resolve) => setTimeout(() => resolve(monthAnswer(m)), 900)) : monthAnswer(m)) } });
  await settled(page);
  await listen(page);
  await page.getByRole('button', { name: 'Next month' }).click();
  await expect.poll(() => said(page)).toEqual(['Loading dates', 'Dates in January 2027']);
});

test('two pickers on one page do not touch each other', async ({ page }) => {
  await open(page, { second: true });
  const [first, other] = [page.locator('#slots'), page.locator('#resched')];
  await first.getByRole('button', { name: DEC14 }).click();
  await other.getByRole('button', { name: 'Tuesday 15 December 2026' }).click();
  await other.getByRole('button', { name: '10:00' }).click();
  await expect(page.locator('#slots-label')).toHaveText('Start times on Mon 14 Dec');
  await expect(page.locator('#resched-label')).toHaveText('Start times on Tue 15 Dec');
  await expect(first.locator('.fo-slot[aria-pressed="true"]')).toHaveCount(0);
  await expect(other.locator('.fo-slot[aria-pressed="true"]')).toHaveText('10:00');
  await other.getByRole('button', { name: 'Next month' }).click();
  await expect(other.locator('.ish-cal__head p')).toHaveText('January 2027');
  await expect(first.locator('.ish-cal__head p')).toHaveText('December 2026');
  expect(await page.evaluate(() => [...document.querySelectorAll('[id]')].map((e) => e.id).filter((id, i, all) => all.indexOf(id) !== i))).toEqual([]);
  const { violations } = await new AxeBuilder({ page }).withTags(AXE_TAGS).analyze();
  expect(violations.map((v) => v.id)).toEqual([]);
});

test('a month that fails says so with the server\'s sentence, and Try again leads to its days', async ({ page }) => {
  let fail = true;
  await open(page, { api: { month: (m) => (fail ? LIMITED : monthAnswer(m)) } });
  const alert = page.locator('#slots [role="alert"]:visible');
  await expect(alert).toContainText('Too many requests. Please wait a few minutes.');
  fail = false;
  await alert.getByRole('button').press('Enter');
  await expect(day(page, DEC14)).toBeFocused();
});

test('at the last month the focus goes to Previous, and an empty month says so', async ({ page }) => {
  await open(page);
  await settled(page);
  await listen(page);
  const next = page.getByRole('button', { name: 'Next month' });
  await next.press('Enter');
  await expect(page.locator('.ish-cal__head p')).toHaveText('January 2027');
  await expect(next).toBeFocused();
  await next.press('Enter');
  await expect(page.locator('.ish-cal__head p')).toHaveText('February 2027');
  await expect(next).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Previous month' })).toBeFocused();
  await expect(page.locator('#slots > p').first()).toHaveText('No open days in this month. Try another month.');
  await expect.poll(() => said(page)).toEqual(['No open days in this month. Try another month.']);
});

test('the client\'s own time is shown as theirs and cannot be chosen', async ({ page }) => {
  await open(page, { options: { exclude: '2026-12-14T12:00:00+00:00' } });
  await day(page, DEC14).click();
  await expect(page.locator('.fo-slot')).toHaveText(['09:00', '10:00', '11:00', '12:00your time', '13:00', '14:00']);
  await expect(page.locator('.fo-slot:disabled')).toHaveText(['12:00your time']);
  await day(page, 'Tuesday 15 December 2026').click();
  await expect(page.locator('#slots-label')).toHaveText('Start times on Tue 15 Dec');
  await expect(page.locator('.fo-slot:disabled')).toHaveCount(0);
});

test('hidden and shown again by its block, it keeps what was chosen', async ({ page }) => {
  await open(page);
  await day(page, DEC14).click();
  await page.getByRole('button', { name: '10:00' }).click();
  await page.locator('#toggle').click();
  await expect(page.locator('#slots')).toBeHidden();
  await page.locator('#toggle').click();
  await expect(day(page, DEC14)).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByRole('button', { name: '10:00' })).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('.ish-cal__day')).toHaveCount(31);
});

/** State => [ API, what to do, what must be on the page ]. */
const STATES = {
  'days loading': [{ month: never }, null, 'Loading dates'],
  'days ready': [{}, null, null],
  'days empty': [{ month: (m) => json({ month: m, first_month: '2026-12', last_month: '2026-12', open: [] }) }, null, 'No open days in this month'],
  'days error': [{ month: () => LIMITED }, null, 'Too many requests'],
  'times loading': [{ times: never }, DEC14, 'Loading times'],
  'times ready': [{}, DEC14, 'Start times on Mon 14 Dec'],
  'times empty': [{ times: (d) => timesAnswer(d, []) }, DEC14, 'No times left on this day'],
  'times error': [{ times: () => ({ status: 500, body: '' }) }, DEC14, 'We could not load the times.'],
};
const WIDTHS = { 320: 568, 375: 812, 768: 1024, 1440: 900 };

for (const [state, [api, choose, text]] of Object.entries(STATES)) {
  test(`axe, overflow and focus: ${state}`, async ({ browser }) => {
    for (const theme of ['light', 'dark']) {
      const context = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 1440, height: 900 } });
      const page = await context.newPage();
      await open(page, { api, theme, options: { exclude: '2026-12-14T12:00' } });
      if (choose) await day(page, choose).click();
      if (text) await expect(page.locator('#slots').getByText(text).locator('visible=true').first()).toBeVisible();
      else await expect(page.locator('.ish-cal__day:enabled')).toHaveCount(5);
      expect(await page.evaluate(() => document.documentElement.dataset.theme)).toBe(theme);
      for (const [width, height] of Object.entries(WIDTHS)) {
        const at = `${state}, ${theme}, ${width}`;
        await page.setViewportSize({ width: Number(width), height });
        if (choose && 'times ready' === state) await page.getByRole('button', { name: '09:00' }).click();
        const { violations, passes } = await new AxeBuilder({ page }).withTags(AXE_TAGS).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), at).toEqual([]);
        expect(passes.some((p) => p.nodes.some((n) => n.html.includes('ish-cal'))), 'axe saw the picker').toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${at}: overflow`).toBeLessThanOrEqual(0);
        // Every tab stop of the picker shows the design system's ring, in full.
        await page.locator('#toggle').focus();
        for (let i = 0; i < 30; i++) {
          await page.keyboard.press('Tab');
          const ring = await page.evaluate(() => {
            const el = document.activeElement;
            if (!el.closest('#slots')) return null;
            const { outlineStyle, outlineWidth, outlineColor } = getComputedStyle(el);
            const box = el.getBoundingClientRect();
            return { name: el.textContent || el.ariaLabel, shown: 'solid' === outlineStyle && parseFloat(outlineWidth) >= 2 && 'rgba(0, 0, 0, 0)' !== outlineColor, inside: box.left >= 4 && box.right <= innerWidth - 4 };
          });
          if (!ring) break;
          expect(ring, at).toEqual({ name: ring.name, shown: true, inside: true });
        }
        if (process.env.ISHOT_EVIDENCE_DIR) await page.locator('#slots').screenshot({ path: `${process.env.ISHOT_EVIDENCE_DIR}/slots-${state.replace(' ', '-')}-${theme}-${width}.png` });
      }
      await context.close();
    }
  });
}
