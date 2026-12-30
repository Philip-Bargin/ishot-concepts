// Phase 3e Task 3: the slot picker's behaviour without a page (blocks/shared/slot-picker.js, slotPicker()). The API is
// played by a fetch that answers when the test says so; request(), the calendar and the formats are the real ones.
import { beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { setImmediate as tick } from 'node:timers/promises';

const stand_in = 'export const getConfig = () => ({ rest: "https://studio.test/wp-json/ishot/v1/" });';
registerHooks({
  resolve: (specifier, context, next) =>
    specifier === '@wordpress/interactivity' ? { url: `data:text/javascript,${encodeURIComponent(stand_in)}`, shortCircuit: true } : next(specifier, context),
});
const { slotPicker } = await import('../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/slot-picker.js');

/** Requests that wait for an answer, oldest first: { path, query, signal, answer( body, status ) }. */
let asked;

beforeEach((t) => {
  asked = [];
  t.mock.method(globalThis, 'fetch', (url, { signal }) => {
    const { pathname, searchParams } = new URL(url);
    return new Promise((resolve, reject) => {
      signal.addEventListener('abort', () => reject(signal.reason));
      asked.push({
        path: pathname.replace('/wp-json/ishot/v1', ''),
        query: Object.fromEntries(searchParams),
        signal,
        async answer(body, status = 200) {
          resolve(new Response(JSON.stringify(body), { status }));
          await tick();
          await tick();
        },
      });
    });
  });
});

const month = (name, days, limits = {}) => ({ month: name, today: '2026-12-10', first_month: '2026-12', last_month: '2027-02', open: days.map((d) => `${name}-${d}`), ...limits });
const DECEMBER = month('2026-12', ['14', '15', '18', '21', '31']);
const failure = [{ code: 'ishot_rate_limited', message: 'Please wait.', data: { status: 429 } }, 429];

/** A picker whose December is there. */
async function opened(options = {}) {
  const picker = slotPicker({ serviceId: 5, month: '2026-12', ...options });
  picker.open();
  await asked.shift().answer(DECEMBER);
  return picker;
}

test('nothing is asked before the picker is shown; then its month', async () => {
  const picker = slotPicker({ serviceId: 5, month: '2026-12' });
  assert.equal(asked.length, 0);
  assert.deepEqual([picker.state.status, picker.state.date, picker.state.time], ['idle', '', '']);
  picker.open();
  assert.equal(picker.state.monthStatus, 'loading');
  assert.deepEqual([asked[0].path, asked[0].query], ['/availability/month', { service: '5', month: '2026-12' }]);
  await asked[0].answer(DECEMBER);
  assert.equal(picker.state.monthStatus, 'ready');
  assert.deepEqual(picker.state.open, DECEMBER.open);
});

test('choosing a day asks for its times; choosing a time keeps both', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  assert.deepEqual([picker.state.status, asked[0].path, asked[0].query], ['loading', '/availability', { service: '5', date: '2026-12-14' }]);
  await asked[0].answer({ date: '2026-12-14', times: ['09:00', '10:00'] });
  assert.deepEqual([picker.state.status, picker.state.times], ['ready', ['09:00', '10:00']]);
  picker.chooseTime('10:00');
  assert.deepEqual([picker.state.date, picker.state.time], ['2026-12-14', '10:00']);
  picker.chooseDate('2026-12-14');
  assert.deepEqual([picker.state.time, asked.length], ['10:00', 1], 'the chosen day again changes nothing');
});

test('a closed day or a time that is not offered cannot be chosen', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-16');
  assert.deepEqual([picker.state.date, asked.length], ['', 0]);
  picker.chooseDate('2026-12-14');
  await asked[0].answer({ times: ['09:00'] });
  picker.chooseTime('11:00');
  assert.equal(picker.state.time, '');
});

test('ignores_a_late_answer', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  picker.chooseDate('2026-12-15');
  assert.equal(asked[0].signal.aborted, true, 'the earlier request is given up');
  await tick();
  await tick();
  assert.equal(picker.state.status, 'loading', 'giving it up is not an error of the new day');
  await asked[1].answer({ times: ['12:00'] });
  await asked[0].answer({ times: ['09:00'] });
  assert.deepEqual([picker.state.date, picker.state.times, picker.state.status], ['2026-12-15', ['12:00'], 'ready']);
  // Months, too: January's answer arrives after the person went back.
  picker.showMonth(1);
  picker.showMonth(1);
  await asked[3].answer(month('2027-02', ['01']));
  await asked[2].answer(month('2027-01', ['11']));
  assert.deepEqual([picker.state.month, picker.state.open], ['2027-02', ['2027-02-01']]);
});

test('a late answer for an earlier service is ignored', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  picker.showMonth(1);
  picker.setService(7);
  await asked[0].answer({ times: ['09:00'] });
  await asked[1].answer(month('2027-01', ['11']));
  const { status, times, monthStatus, open } = picker.state;
  assert.deepEqual([status, times, monthStatus, open], ['idle', [], 'idle', []]);
});

test('setStart() during a month\'s request: its answer is not taken for the new month', async () => {
  const picker = slotPicker({ serviceId: 5, month: '2026-12' });
  picker.open();
  picker.setStart('2027-01-11T12:00');
  await asked[0].answer(DECEMBER);
  const { month: shown, monthStatus, open, cursor } = picker.state;
  assert.deepEqual([shown, monthStatus, open, cursor], ['2027-01', 'idle', [], '2027-01-11']);
});

test('setStart() trusts the server over the days it already had', async () => {
  const picker = await opened();
  picker.setStart('2026-12-16T12:00');
  picker.open();
  await asked[0].answer(month('2026-12', ['14', '16']));
  await asked[1].answer({ times: ['12:00'] });
  assert.deepEqual([picker.state.date, picker.state.time], ['2026-12-16', '12:00']);
});

test('a month is kept for 60 seconds, a request under way included', async (t) => {
  t.mock.timers.enable({ apis: ['Date'], now: 0 });
  const picker = await opened();
  picker.showMonth(1);
  picker.showMonth(-1);
  picker.showMonth(1);
  assert.equal(asked.length, 1, 'January is asked for once');
  await asked[0].answer(month('2027-01', ['11']));
  assert.deepEqual(picker.state.open, ['2027-01-11']);
  t.mock.timers.tick(59_999);
  picker.showMonth(-1);
  assert.deepEqual([asked.length, picker.state.monthStatus, picker.state.open], [1, 'ready', DECEMBER.open]);
  t.mock.timers.tick(1);
  picker.showMonth(1);
  assert.equal(asked.length, 2);
});

test('a month that failed is not kept', async () => {
  const picker = await opened();
  picker.showMonth(1);
  await asked[0].answer(...failure);
  assert.deepEqual([picker.state.monthStatus, picker.state.monthMessage, picker.state.month], ['error', 'Please wait.', '2027-01']);
  picker.retryMonth();
  assert.equal(picker.state.monthRetry, true);
  await asked[1].answer(month('2027-01', ['11']));
  assert.deepEqual([picker.state.monthStatus, picker.state.monthRetry], ['ready', false]);
});

test('Previous and Next stop at the limits the API names', async () => {
  const picker = await opened();
  picker.showMonth(-1);
  assert.deepEqual([picker.state.month, asked.length], ['2026-12', 0]);
  picker.showMonth(1);
  picker.showMonth(1);
  picker.showMonth(1);
  assert.deepEqual([picker.state.month, asked.length], ['2027-02', 2]);
});

test('a page left open over the turn of the month goes to the first one', async () => {
  const picker = slotPicker({ serviceId: 5, month: '2026-11' });
  picker.open();
  await asked[0].answer(month('2026-11', []));
  assert.deepEqual([picker.state.month, asked[1].query.month], ['2026-12', '2026-12']);
});

test('opens on the first month with an open day, one month ahead at most', async () => {
  const picker = slotPicker({ serviceId: 5, month: '2026-12' });
  picker.open();
  await asked[0].answer(month('2026-12', []));
  assert.equal(picker.state.month, '2027-01');
  await asked[1].answer(month('2027-01', []));
  assert.deepEqual([picker.state.month, asked.length], ['2027-01', 2]);
  picker.showMonth(-1);
  assert.deepEqual([picker.state.month, picker.state.monthStatus], ['2026-12', 'ready'], 'going back shows it, closed as it is');
});

test('keeps_the_date_after_an_error', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked[0].answer(...failure);
  assert.deepEqual([picker.state.status, picker.state.date, picker.state.message], ['error', '2026-12-14', 'Please wait.']);
  picker.retryTimes();
  assert.deepEqual([picker.state.status, picker.state.retry, asked[1].query.date], ['loading', true, '2026-12-14']);
  await asked[1].answer({ times: ['09:00'] });
  assert.deepEqual([picker.state.status, picker.state.date], ['ready', '2026-12-14']);
});

test('an answer without the list it should have is an error, not a closed studio', async () => {
  const picker = slotPicker({ serviceId: 5, month: '2026-12' });
  picker.open();
  await asked[0].answer({ hello: 1 });
  assert.equal(picker.state.monthStatus, 'error');
  asked = [];
  const other = await opened();
  other.chooseDate('2026-12-14');
  await asked[0].answer({ hello: 1 });
  assert.equal(other.state.status, 'error');
});

test('a day without free times is empty', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked[0].answer({ times: [] });
  assert.equal(picker.state.status, 'empty');
});

test('the client\'s own time is never offered, whatever the API says', async () => {
  const picker = await opened({ exclude: '2026-12-14T10:00:00+00:00' });
  picker.chooseDate('2026-12-14');
  await asked[0].answer({ times: ['09:00', '10:00'] });
  assert.deepEqual([picker.state.times, picker.own], [['09:00'], { date: '2026-12-14', time: '10:00' }]);
  picker.chooseTime('10:00');
  assert.equal(picker.state.time, '');
  picker.chooseDate('2026-12-15');
  await asked[1].answer({ times: ['10:00'] });
  assert.deepEqual(picker.state.times, ['10:00'], 'the same hour on another day is free');
});

test('"slow" only after 400 ms, and not once the answer is there', async (t) => {
  const picker = await opened();
  t.mock.timers.enable({ apis: ['setTimeout'] });
  picker.chooseDate('2026-12-14');
  t.mock.timers.tick(399);
  assert.equal(picker.state.slow, false);
  t.mock.timers.tick(1);
  assert.equal(picker.state.slow, true);
  await asked[0].answer({ times: ['09:00'] });
  assert.equal(picker.state.slow, false);
  picker.chooseDate('2026-12-15');
  await asked[1].answer({ times: ['09:00'] });
  t.mock.timers.tick(1000);
  assert.equal(picker.state.slow, false);
});

test('another service: the time goes, the date stays, and both lists are asked for again when shown', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked.shift().answer({ times: ['09:00'] });
  picker.chooseTime('09:00');
  picker.setService(7);
  assert.deepEqual([picker.state.date, picker.state.time, picker.state.status, asked.length], ['2026-12-14', '', 'idle', 0]);
  picker.open();
  assert.deepEqual(asked.map((a) => a.query), [{ service: '7', month: '2026-12' }, { service: '7', date: '2026-12-14' }]);
});

test('showing it again asks for nothing that is still good', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked.shift().answer({ times: ['09:00'] });
  picker.chooseTime('09:00');
  picker.open();
  assert.deepEqual([asked.length, picker.state.time], [0, '09:00']);
});

/** 09:00 on 14 December is chosen; then the picker comes into view again, `later` ms after. */
async function returned(t, later, options) {
  t.mock.timers.enable({ apis: ['Date'], now: 0 });
  const picker = await opened(options);
  picker.chooseDate('2026-12-14');
  await asked.shift().answer({ times: ['09:00', '10:00'] });
  picker.chooseTime('09:00');
  t.mock.timers.tick(later);
  picker.open();
  return picker;
}

test('back after 60 seconds: the times are asked for again, and a time still free stays chosen', async (t) => {
  const picker = await returned(t, 60_000);
  assert.deepEqual(asked.map((a) => a.path), ['/availability/month', '/availability']);
  assert.equal(picker.state.time, '09:00', 'also while they load');
  await asked[0].answer(DECEMBER);
  await asked[1].answer({ times: ['09:00'] });
  assert.deepEqual([picker.state.date, picker.state.time, picker.state.status], ['2026-12-14', '09:00', 'ready']);
});

test('back before that: nothing is asked for', async (t) => {
  await returned(t, 59_999);
  assert.equal(asked.length, 0);
});

test('back to a time that is gone: it is cleared, the day stays', async (t) => {
  const picker = await returned(t, 60_000);
  await asked[0].answer(DECEMBER);
  await asked[1].answer({ times: ['10:00'] });
  assert.deepEqual([picker.state.date, picker.state.time, picker.state.times], ['2026-12-14', '', ['10:00']]);
});

for (const [first, order] of [['the days', [0, 1]], ['the times', [1, 0]]]) {
  test(`back to a day that has closed: day and time are cleared, also when ${first} come first`, async (t) => {
    const picker = await returned(t, 60_000);
    const answers = [month('2026-12', ['15']), { times: ['09:00'] }];
    for (const i of order) await asked[i].answer(answers[i]);
    const { date, time, times, status, cursor, lost } = picker.state;
    assert.deepEqual([date, time, times, status, cursor, lost], ['', '', [], 'idle', '2026-12-15', 'date']);
  });
}

for (const [what, answer, said] of [
  ['has closed: only that is said', [month('2026-12', ['15'])], ['date']],
  ['is still open: that the time is gone', [DECEMBER], ['time']],
  ['cannot be asked for: that the time is gone', failure, ['time']],
]) {
  test(`no times left, answered before the days; the day ${what}`, async (t) => {
    const lost = [];
    const picker = await returned(t, 60_000, { onChange: (state) => state.lost && lost.push(state.lost) });
    await asked[1].answer({ times: [] });
    assert.deepEqual([lost, picker.state.status], [[], 'loading'], 'it waits for the days');
    await asked[0].answer(...answer);
    assert.deepEqual(lost, said);
    assert.equal(picker.state.time, '');
  });
}

test('times that are no list are an error with "Try again", also with a time chosen', async (t) => {
  const picker = await returned(t, 60_000);
  await asked[1].answer({ times: { 1: '09:00' } });
  await asked[0].answer(DECEMBER);
  assert.equal(picker.state.status, 'error');
});

test('says what it cleared itself, and nothing for a choice of the person', async (t) => {
  const picker = await returned(t, 60_000);
  assert.equal(picker.state.lost, '');
  await asked[0].answer(DECEMBER);
  await asked[1].answer({ times: ['10:00'] });
  assert.equal(picker.state.lost, 'time');
  picker.chooseTime('10:00');
  assert.equal(picker.state.lost, '');
  picker.chooseDate('2026-12-15');
  assert.deepEqual([picker.state.time, picker.state.lost], ['', '']);
  await asked[2].answer({ times: ['10:00'] });
  assert.equal(picker.state.lost, '', 'no time was chosen on this day');
  picker.chooseTime('10:00');
  picker.setService(8);
  assert.deepEqual([picker.state.date, picker.state.time, picker.state.lost], ['2026-12-15', '', '']);
});

test('the same day pressed again after its times failed is the person\'s own change', async (t) => {
  const picker = await returned(t, 60_000);
  await asked[1].answer(...failure);
  assert.deepEqual([picker.state.status, picker.state.time], ['error', '09:00']);
  await asked[0].answer(DECEMBER);
  picker.chooseDate('2026-12-14');
  assert.deepEqual([picker.state.time, picker.state.lost], ['', '']);
});

test('a chosen day that has closed is also noticed by Previous and Next', async (t) => {
  const picker = await returned(t, 60_000);
  await asked[0].answer(DECEMBER);
  await asked[1].answer({ times: ['09:00'] });
  picker.showMonth(1);
  await asked[2].answer(month('2027-01', ['11']));
  t.mock.timers.tick(60_000);
  picker.showMonth(-1);
  await asked[3].answer(month('2026-12', ['15']));
  assert.deepEqual([picker.state.date, picker.state.time, picker.state.lost], ['', '', 'date']);
});

test('back to a day of a month that is over: cleared too', async (t) => {
  const picker = await returned(t, 60_000);
  const limits = { first_month: '2027-01', last_month: '2027-02' };
  await asked[0].answer(month('2026-12', [], limits));
  await asked[2].answer(month('2027-01', ['11'], limits));
  assert.deepEqual([picker.state.month, picker.state.date, picker.state.time], ['2027-01', '', '']);
});

test('back after the times failed: they are asked for again', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked[0].answer(...failure);
  picker.open();
  assert.deepEqual([picker.state.status, asked[1].query.date], ['loading', '2026-12-14']);
});

test('back after looking at another month: the chosen day\'s month', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-18');
  await asked[0].answer({ times: ['09:00'] });
  picker.showMonth(1);
  await asked[1].answer(month('2027-01', ['11']));
  picker.open();
  assert.deepEqual([picker.state.month, picker.state.cursor, asked.length], ['2026-12', '2026-12-18', 2]);
});

test('after a clash: refresh() forgets what was loaded, setStart() takes an alternative', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked.shift().answer({ times: ['09:00'] });
  picker.chooseTime('09:00');
  picker.refresh();
  assert.deepEqual([picker.state.date, picker.state.time, asked.length], ['2026-12-14', '', 0]);
  picker.setStart('2027-01-11T12:00:00+00:00');
  assert.deepEqual([picker.state.month, picker.state.date, picker.state.time, asked.length], ['2027-01', '2027-01-11', '12:00', 0]);
  picker.open();
  await asked[0].answer(month('2027-01', ['11']));
  await asked[1].answer({ times: ['12:00'] });
  assert.deepEqual([picker.state.time, picker.state.status], ['12:00', 'ready']);
  picker.refresh();
  picker.setStart('2027-01-11T12:00');
  picker.open();
  await asked[2].answer(month('2027-01', ['11']));
  await asked[3].answer({ times: ['13:00'] });
  assert.equal(picker.state.time, '', 'a time that is gone does not stay chosen');
});

test('arrow_keys_skip_closed_days', async () => {
  const picker = await opened();
  const press = (...keys) => keys.map((key) => (picker.move(key), picker.state.cursor.slice(8)));
  assert.equal(picker.state.cursor, '2026-12-14', 'the first open day is the tab stop');
  assert.deepEqual(press('ArrowRight', 'ArrowRight', 'ArrowRight', 'ArrowLeft'), ['15', '18', '21', '18']);
  // Monday 14 and 21, Thursday 31: up and down keep the weekday, Home and End stay in the week.
  assert.deepEqual(press('Home', 'ArrowDown', 'ArrowUp', 'End', 'End'), ['14', '21', '14', '18', '18']);
  assert.equal(asked.length, 0);
  assert.equal(picker.move('Enter'), false, 'any other key is the browser\'s');
  assert.equal(picker.move('Tab'), false);
});

test('keys start from the open day that has the focus, however it got there', async () => {
  const picker = await opened();
  picker.focusDay('2026-12-18');
  picker.move('ArrowRight');
  assert.equal(picker.state.cursor, '2026-12-21');
  picker.focusDay('2026-12-16');
  assert.equal(picker.state.cursor, '2026-12-21', 'a closed day is no tab stop');
});

test('keys go on into the next and the previous month, within the limits', async () => {
  const picker = await opened();
  assert.equal(picker.move('ArrowLeft'), true);
  assert.deepEqual([picker.state.month, picker.state.cursor], ['2026-12', '2026-12-14'], 'no month before the first');
  for (let i = 0; i < 5; i++) picker.move('ArrowRight');
  assert.equal(picker.state.month, '2027-01');
  picker.move('ArrowRight');
  assert.equal(picker.state.month, '2027-01', 'no further while its days are unknown');
  await asked[0].answer(month('2027-01', ['11', '29']));
  assert.equal(picker.state.cursor, '2027-01-11');
  picker.move('ArrowLeft');
  assert.deepEqual([picker.state.month, picker.state.cursor], ['2026-12', '2026-12-31']);
  picker.move('PageDown');
  assert.equal(picker.state.cursor, '2027-01-29', 'the nearest open day');
  picker.move('PageDown');
  await asked[1].answer(month('2027-02', ['01']));
  assert.equal(picker.state.cursor, '2027-02-01');
  picker.move('PageDown');
  assert.equal(picker.state.month, '2027-02');
});

test('the tab stop is the chosen day when it is in the month shown', async () => {
  const picker = await opened();
  picker.chooseDate('2026-12-18');
  assert.equal(picker.state.cursor, '2026-12-18');
  picker.showMonth(1);
  await asked[1].answer(month('2027-01', ['11']));
  assert.equal(picker.state.cursor, '2027-01-11');
  picker.showMonth(-1);
  assert.equal(picker.state.cursor, '2026-12-18');
});

test('ask: free times come from another place than the service; restart() begins again for a booking that has moved', async () => {
  const queries = [];
  const answers = { '/availability/month': DECEMBER, '/availability': { times: ['09:00', '10:00'] } };
  const ask = async (path, query, options) => (queries.push([path, query, Boolean(options?.signal)]), { kind: 'ok', data: answers[path], message: '' });
  const picker = slotPicker({ month: '2026-12', exclude: '2026-12-14T10:00:00+00:00', ask });
  picker.open();
  await tick();
  picker.chooseDate('2026-12-14');
  await tick();
  assert.deepEqual(queries, [['/availability/month', 'month=2026-12', false], ['/availability', 'date=2026-12-14', true]]);
  assert.equal(asked.length, 0, 'the service is not asked about');
  assert.deepEqual(picker.state.times, ['09:00']);
  picker.chooseTime('09:00');
  picker.restart('2026-12-14T09:00:00+00:00');
  assert.deepEqual([picker.state.date, picker.state.time, picker.state.open, picker.own], ['', '', [], { date: '2026-12-14', time: '09:00' }]);
  picker.open();
  await tick();
  picker.chooseDate('2026-12-14');
  await tick();
  assert.deepEqual(picker.state.times, ['10:00']);
});

/** A picker on 14 December with these lengths: from an hour, in half hours, to `longest`. */
async function withLengths(longest) {
  const picker = await opened();
  picker.chooseDate('2026-12-14');
  await asked.shift().answer({ date: '2026-12-14', times: Object.keys(longest), min: 60, step: 30, longest });
  return picker;
}

test('the client chooses the finish: from the shortest session to the longest that fits', async () => {
  const picker = await withLengths({ '09:00': 180, '10:00': 120 });
  picker.chooseMinutes(60);
  assert.equal(picker.state.minutes, 0, 'not before a start');
  picker.chooseTime('09:00');
  assert.equal(picker.state.minutes, 0, 'nothing is chosen for them');
  for (const wrong of [30, 75, 210]) {
    picker.chooseMinutes(wrong);
    assert.equal(picker.state.minutes, 0, String(wrong));
  }
  picker.chooseMinutes(150);
  assert.deepEqual([picker.state.time, picker.state.minutes], ['09:00', 150]);
  picker.chooseTime('09:00');
  assert.equal(picker.state.minutes, 150, 'the same start again changes nothing');
  picker.chooseTime('10:00');
  assert.equal(picker.state.minutes, 0, 'another start, another finish');
});

test('the only finish there is needs no choice', async () => {
  const picker = await withLengths({ '09:00': 60 });
  picker.chooseTime('09:00');
  assert.equal(picker.state.minutes, 60);
});

test('another day or service clears the finish', async () => {
  for (const change of [(p) => p.chooseDate('2026-12-15'), (p) => p.setService(6), (p) => p.refresh()]) {
    const picker = await withLengths({ '09:00': 180 });
    picker.chooseTime('09:00');
    picker.chooseMinutes(120);
    change(picker);
    assert.deepEqual([picker.state.time, picker.state.minutes], ['', 0]);
    asked = [];
  }
});

test('a start that is free but no longer for as long is lost; a named free time keeps its length', async () => {
  for (const [until, expected] of [[120, ['11:00', 120, '']], [90, ['', 0, 'time']]]) {
    const picker = await opened();
    picker.setStart('2026-12-14T11:00:00+00:00', 120);
    assert.deepEqual([picker.state.time, picker.state.minutes], ['11:00', 120]);
    picker.open();
    await asked.shift().answer(DECEMBER);
    await asked.shift().answer({ date: '2026-12-14', times: ['11:00'], min: 60, step: 30, longest: { '11:00': until } });
    await new Promise((resolve) => setTimeout(resolve));
    assert.deepEqual([picker.state.time, picker.state.minutes, picker.state.lost], expected);
    asked = [];
  }
});
