// Phase 3e Task 6: the manage page without a page. takeToken() (blocks/manage-booking/token.js) and what each answer means
// for a cancel or a reschedule (blocks/shared/manage-panel.js, managePanel()). load() and change() are scripted here.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { readFileSync } from 'node:fs';

const stand_in = 'export const getConfig = () => ({ rest: "https://studio.test/wp-json/ishot/v1/" }); export const store = (name, parts) => parts; export const getContext = () => ({});';
registerHooks({
  resolve: (specifier, context, next) =>
    specifier === '@wordpress/interactivity' ? { url: `data:text/javascript,${encodeURIComponent(stand_in)}`, shortCircuit: true } : next(specifier, context),
});
const PLUGIN = '../../wordpress/wp-content/plugins/ishot-booking';
const { takeToken } = await import(`${PLUGIN}/blocks/manage-booking/token.js`);
const { NOTICES, managePanel } = await import(`${PLUGIN}/blocks/shared/manage-panel.js`);

const TOKEN = '0a1b2c3d'.repeat(8);

for (const [name, hash, token, cleared] of [
  ['a token', `#token=${TOKEN}`, TOKEN, true],
  ['no hash', '', null, false],
  ['too short', '#token=abc', null, true],
  ['too long', `#token=${TOKEN}0`, null, true],
  ['capitals', `#token=${TOKEN.toUpperCase()}`, null, true],
  ['something after it', `#token=${TOKEN}&x=1`, null, true],
  ['another hash', '#main', null, true],
]) {
  test(`takeToken: ${name}`, () => {
    const calls = [];
    const got = takeToken({ hash, pathname: '/manage-booking/', search: '?utm=1' }, { replaceState: (...args) => calls.push(args) });
    assert.equal(got, token);
    assert.deepEqual(calls, cleared ? [[null, '', '/manage-booking/?utm=1']] : []);
  });
}

const BOOKING = { reference: '#12', status: 'confirmed', start: '2026-12-14T10:00:00+00:00', end: '2026-12-14T11:00:00+00:00', can_cancel: true, can_reschedule: true };
const MOVED = { ...BOOKING, start: '2026-12-15T09:00:00+00:00' };
const CANCELLED = { ...BOOKING, status: 'cancelled', can_cancel: false, can_reschedule: false };
const ok = (data) => ({ kind: 'ok', status: 200, code: '', data, message: '', alternatives: [], retryAfter: null });
const no = (kind, code = '', more = {}) => ({ kind, status: 0, code, data: null, message: '', alternatives: [], retryAfter: null, ...more });
const CANCEL = { action: 'cancel' };
const MOVE = { action: 'reschedule', start: '2026-12-15T09:00' };

/** An open panel. `loads` and `changes` are the answers in turn; what was asked is in `log`. */
async function opened({ loads = [], changes = [] } = {}) {
  const log = [];
  const next = (list, what) => {
    assert.ok(list.length, `no ${what} was expected`);
    return list.shift();
  };
  const answers = [ok(BOOKING), ...loads];
  const panel = managePanel({
    load: async () => (log.push('load'), next(answers, 'load')),
    change: async (body) => (log.push(body), next(changes, 'change')),
  });
  await panel.open();
  log.length = 0;
  return { panel, log, state: panel.state };
}

test('open: the booking, or why there is none', async () => {
  for (const [outcome, status, limited] of [
    [ok(BOOKING), 'ready', false],
    [no('gone', 'ishot_not_found'), 'gone', false],
    [{ kind: 'none' }, 'none', false],
    [no('unknown'), 'failed', false],
    [no('limited', 'ishot_rate_limited'), 'failed', true],
    [ok({}), 'failed', false],
  ]) {
    const panel = managePanel({ load: async () => outcome, change: assert.fail });
    await panel.open();
    assert.deepEqual([panel.state.status, panel.state.limited, panel.state.busy, Boolean(panel.state.booking)], [status, limited, false, status === 'ready']);
  }
});

test('open again while the first answer is on its way: only the second counts', async () => {
  const waiting = [];
  const panel = managePanel({ load: () => new Promise((resolve) => waiting.push(resolve)), change: assert.fail });
  const [first, second] = [panel.open(), panel.open()];
  waiting[1](ok(MOVED));
  await second;
  waiting[0](ok(BOOKING));
  await first;
  assert.equal(panel.state.booking.start, MOVED.start);
});

test('nothing is sent before the person confirms, and only what the API allows is asked', async () => {
  const { panel, state, log } = await opened();
  panel.ask('cancel');
  assert.equal(state.mode, 'cancel');
  await panel.keep();
  assert.equal(state.mode, 'view');
  const closed = managePanel({ load: async () => ok({ ...BOOKING, can_cancel: false, can_reschedule: false }), change: assert.fail });
  await closed.open();
  closed.ask('cancel');
  closed.ask('reschedule');
  assert.equal(closed.state.mode, 'view');
  assert.deepEqual(log, []);
});

for (const [name, mode, body, saved, notice] of [
  ['cancel', 'cancel', CANCEL, CANCELLED, 'cancelled'],
  ['reschedule', 'reschedule', MOVE, MOVED, 'rescheduled'],
]) {
  const start = async (options) => {
    const made = await opened(options);
    made.panel.ask(mode);
    return made;
  };

  test(`${name}: saved`, async () => {
    const { panel, state, log } = await start({ changes: [ok(saved)] });
    await panel.apply(body);
    assert.deepEqual([state.mode, state.notice.kind, state.booking, state.busy], ['view', notice, saved, false]);
    assert.deepEqual(log, [body]);
  });

  test(`${name}: a 200 that does not show the change is no success`, async () => {
    const { panel, state } = await start({ changes: [ok(BOOKING)] });
    await panel.apply(body);
    assert.equal(state.notice.kind, 'unknown');
  });

  test(`${name}: a second press while the first is on its way sends nothing`, async () => {
    const { panel, log } = await start({ changes: [ok(saved)] });
    await Promise.all([panel.apply(body), panel.apply(body)]);
    assert.deepEqual(log, [body]);
  });

  test(`${name}: stale (two tabs) loads and shows the booking as it is`, async () => {
    const other = { ...BOOKING, start: '2026-12-18T09:00:00+00:00' };
    const { panel, state, log } = await start({ changes: [no('stale', 'ishot_stale')], loads: [ok(other)] });
    await panel.apply(body);
    assert.deepEqual([state.mode, state.notice.kind, state.booking.start], ['view', 'updated', other.start]);
    assert.deepEqual(log, [body, 'load']);
  });

  test(`${name}: refused because the booking is closed`, async () => {
    for (const code of ['ishot_not_changeable', 'ishot_past_cutoff']) {
      const { panel, state } = await start({ changes: [no('refused', code, { message: 'Closed.' })], loads: [ok(CANCELLED)] });
      await panel.apply(body);
      assert.deepEqual([state.mode, state.notice, state.booking.status], ['view', { kind: 'closed', title: 'Closed.' }, 'cancelled']);
    }
  });

  test(`${name}: when the current state cannot be loaded, none is shown`, async () => {
    const { panel, state } = await start({ changes: [no('stale', 'ishot_stale')], loads: [no('unknown')] });
    await panel.apply(body);
    assert.deepEqual([state.status, state.booking], ['failed', null]);
  });

  test(`${name}: lost answer, saved: Try again looks first and sends nothing`, async () => {
    const { panel, state, log } = await start({ changes: [no('unknown')], loads: [ok(saved)] });
    await panel.apply(body);
    assert.deepEqual([state.mode, state.notice, state.booking], [mode, { kind: 'unknown', retry: true }, BOOKING]);
    await panel.retry();
    assert.deepEqual([state.mode, state.notice.kind], ['view', notice]);
    assert.deepEqual(log, [body, 'load']);
  });

  test(`${name}: lost answer, not saved: Try again looks and then sends it`, async () => {
    const { panel, state, log } = await start({ changes: [no('unknown'), ok(saved)], loads: [ok(BOOKING)] });
    await panel.apply(body);
    await panel.retry();
    assert.equal(state.notice.kind, notice);
    assert.deepEqual(log, [body, 'load', body]);
  });

  test(`${name}: lost answer, still offline: nothing is sent, and it can be tried again`, async () => {
    const { panel, state, log } = await start({ changes: [no('unknown')], loads: [no('unknown'), ok(saved)] });
    await panel.apply(body);
    await panel.retry();
    assert.deepEqual([state.notice.kind, state.mode], ['unknown', mode]);
    await panel.retry();
    assert.equal(state.notice.kind, notice);
    assert.deepEqual(log, [body, 'load', 'load']);
  });

  test(`${name}: lost answer, then the person keeps the booking: it is looked at again, never sent`, async () => {
    const lost = await start({ changes: [no('unknown')], loads: [ok(saved)] });
    await lost.panel.apply(body);
    await lost.panel.keep();
    assert.deepEqual([lost.state.mode, lost.state.notice.kind, lost.log], ['view', notice, [body, 'load']]);

    const kept = await start({ changes: [no('unknown')], loads: [no('unknown'), ok(BOOKING)] });
    await kept.panel.apply(body);
    await kept.panel.keep();
    assert.deepEqual([kept.state.mode, kept.state.notice.kind], ['view', 'unknown']);
    await kept.panel.retry();
    assert.deepEqual([kept.state.mode, kept.state.notice, kept.log], ['view', null, [body, 'load', 'load']]);
  });

  test(`${name}: unconfirmed means saved: it is looked at, never sent again`, async () => {
    const shown = await start({ changes: [no('unknown', 'ishot_unconfirmed', { retryAfter: 0 })], loads: [ok(saved)] });
    await shown.panel.apply(body);
    assert.deepEqual([shown.state.notice.kind, shown.state.waiting, shown.log], [notice, false, [body, 'load']]);

    const unread = await start({ changes: [no('unknown', 'ishot_unconfirmed', { retryAfter: 0 })], loads: [no('unknown'), ok(saved)] });
    await unread.panel.apply(body);
    assert.deepEqual(unread.state.notice, { kind: 'unconfirmed', retry: true });
    await unread.panel.retry();
    assert.deepEqual([unread.state.notice.kind, unread.log], [notice, [body, 'load', 'load']]);
  });

  test(`${name}: after a lost answer somebody else closed the booking`, async () => {
    const { panel, state, log } = await start({ changes: [no('unknown')], loads: [ok({ ...BOOKING, status: 'completed', can_cancel: false, can_reschedule: false })] });
    await panel.apply(body);
    await panel.retry();
    assert.deepEqual([state.mode, state.notice.kind, log], ['view', 'check', [body, 'load']]);
  });

  test(`${name}: the link has ended meanwhile`, async () => {
    const { panel, state } = await start({ changes: [no('gone', 'ishot_not_found')] });
    await panel.apply(body);
    assert.deepEqual([state.status, state.booking, state.notice], ['gone', null, null]);
  });

  test(`${name}: busy changed nothing, and waits as long as the server says`, async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const { panel, state, log } = await start({ changes: [no('busy', 'ishot_busy', { retryAfter: 2 }), ok(saved)] });
    await panel.apply(body);
    assert.deepEqual([state.notice, state.mode, state.waiting], [{ kind: 'busy', retry: true }, mode, true]);
    await panel.retry();
    assert.deepEqual(log, [body], 'too early');
    t.mock.timers.tick(2000);
    await panel.retry();
    assert.deepEqual([state.notice.kind, log], [notice, [body, body]]);
  });

  test(`${name}: too many requests, and a page that is out of date`, async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const limited = await start({ changes: [no('limited', 'ishot_rate_limited')] });
    await limited.panel.apply(body);
    assert.deepEqual([limited.state.notice, limited.state.waiting, limited.state.mode], [{ kind: 'limited' }, true, mode]);
    for (const kind of ['reload', 'signin', 'forbidden']) {
      const { panel, state } = await start({ changes: [no(kind)] });
      await panel.apply(body);
      assert.equal(state.notice.kind, 'reload' === kind ? 'reload' : 'forbidden');
    }
  });
}

test('reschedule: taken by somebody else keeps the question and names the nearest times', async () => {
  const alternatives = ['2026-12-15T11:00:00+00:00'];
  const { panel, state } = await opened({ changes: [no('conflict', 'ishot_slot_taken', { alternatives }), no('conflict', 'ishot_slot_taken')] });
  panel.ask('reschedule');
  await panel.apply(MOVE);
  assert.deepEqual([state.mode, state.notice, state.timeGone, state.booking], ['reschedule', { kind: 'conflict', alternatives }, 1, BOOKING]);
  panel.dismiss();
  assert.equal(state.notice, null);
  await panel.apply(MOVE);
  assert.deepEqual([state.notice.kind, state.timeGone], ['conflictNone', 2]);
});

test('reschedule: a time the rules refuse', async () => {
  const { panel, state, log } = await opened({ changes: [no('refused', 'ishot_too_soon', { message: 'Too soon.' }), no('invalid', 'rest_invalid_param')] });
  panel.ask('reschedule');
  await panel.apply(MOVE);
  assert.deepEqual([state.mode, state.notice, state.timeGone], ['reschedule', { kind: 'refused', title: 'Too soon.' }, 1]);
  await panel.apply(MOVE);
  assert.deepEqual([state.notice.kind, state.timeGone, log], ['refused', 2, [MOVE, MOVE]]);
});

const OTHER = { action: 'reschedule', start: '2026-12-16T09:00' };
const ELSEWHERE = { ...BOOKING, start: '2026-12-18T09:00:00+00:00' };

test('a lost move that was saved: another time is not sent over it, the person is told first', async () => {
  const { panel, state, log } = await opened({ changes: [no('unknown')], loads: [ok(MOVED)] });
  panel.ask('reschedule');
  await panel.apply(MOVE);
  await panel.apply(OTHER);
  assert.deepEqual([state.mode, state.notice.kind, state.booking.start, log], ['view', 'rescheduled', MOVED.start, [MOVE, 'load']]);
});

test('a lost move that was not saved: another time is sent', async () => {
  const { panel, state, log } = await opened({ changes: [no('unknown'), ok({ ...BOOKING, start: '2026-12-16T09:00:00+00:00' })], loads: [ok(BOOKING)] });
  panel.ask('reschedule');
  await panel.apply(MOVE);
  await panel.apply(OTHER);
  assert.deepEqual([state.notice.kind, log], ['rescheduled', [MOVE, 'load', OTHER]]);
});

for (const [name, answer, kept] of [
  ['stale', no('stale', 'ishot_stale'), 'updated'],
  ['conflict', no('conflict', 'ishot_slot_taken'), 'conflictNone'],
  ['refused', no('refused', 'ishot_too_soon', { message: 'Too soon.' }), 'refused'],
  ['closed', no('refused', 'ishot_not_changeable', { message: 'Closed.' }), 'closed'],
  ['busy', no('busy', 'ishot_busy', { retryAfter: 0 }), 'busy'],
  ['limited', no('limited', 'ishot_rate_limited'), 'limited'],
  ['forbidden', no('forbidden', 'rest_forbidden'), 'forbidden'],
]) {
  test(`a lost move is saved only while the next request is on its way (${name}): it is not called unchanged`, async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const { panel, state } = await opened({ changes: [no('unknown'), answer], loads: [ok(BOOKING), ok(MOVED)] });
    panel.ask('reschedule');
    await panel.apply(MOVE);
    await panel.apply(OTHER);
    assert.deepEqual([state.mode, state.notice.kind, state.booking.start], ['view', 'rescheduled', MOVED.start]);

    const same = await opened({ changes: [no('unknown'), answer], loads: [ok(BOOKING), ok(BOOKING), ok(BOOKING)] });
    same.panel.ask('reschedule');
    await same.panel.apply(MOVE);
    await same.panel.apply(OTHER);
    assert.equal(same.state.notice.kind, kept, 'looked at, and it is unchanged');

    const blind = await opened({ changes: [no('unknown'), answer], loads: [ok(BOOKING), no('unknown')] });
    blind.panel.ask('reschedule');
    await blind.panel.apply(MOVE);
    await blind.panel.apply(OTHER);
    assert.equal(blind.state.notice.kind, 'unknown', 'not known, so not said');
  });
}

for (const [name, answer] of [
  ['stale', no('stale', 'ishot_stale')],
  ['conflict', no('conflict', 'ishot_slot_taken')],
  ['refused', no('refused', 'ishot_too_soon', { message: 'Too soon.' })],
  ['closed', no('refused', 'ishot_not_changeable', { message: 'Closed.' })],
  ['busy', no('busy', 'ishot_busy', { retryAfter: 0 })],
  ['limited', no('limited', 'ishot_rate_limited')],
  ['forbidden', no('forbidden', 'rest_forbidden')],
]) {
  test(`a lost cancel the person gave up is never sent by "Try again" of a later move (${name})`, async () => {
    const { panel, log } = await opened({ changes: [no('unknown'), answer, ok({ ...BOOKING, start: '2026-12-16T09:00:00+00:00' })], loads: [no('unknown'), ok(BOOKING), no('unknown'), ok(BOOKING)] });
    panel.ask('cancel');
    await panel.apply(CANCEL);
    await panel.keep();
    panel.ask('reschedule');
    await panel.apply(OTHER);
    await panel.retry();
    assert.deepEqual(log, [CANCEL, 'load', 'load', OTHER, 'load', 'load', OTHER]);
  });
}

test('a late answer about the first link leaves "Try again" of the second one alone', async () => {
  let answerFirst;
  const loads = [ok(BOOKING), new Promise((resolve) => { answerFirst = resolve; }), ok(BOOKING), ok(BOOKING)];
  const sent = [];
  const panel = managePanel({ load: async () => loads.shift(), change: async (body) => { sent.push(body); return no('unknown'); } });
  await panel.open();
  await panel.apply(CANCEL);
  const late = panel.retry();
  await panel.open(); // The second link.
  await panel.apply(MOVE);
  answerFirst(no('unknown'));
  await late;
  await panel.retry();
  assert.deepEqual(sent, [CANCEL, MOVE, MOVE]);
});

test('a timed-out cancel that commits before it is sent again is a success', async () => {
  const { panel, state } = await opened({ changes: [no('unknown'), no('stale', 'ishot_stale')], loads: [ok(BOOKING), ok(CANCELLED)] });
  panel.ask('cancel');
  await panel.apply(CANCEL);
  await panel.retry();
  assert.equal(state.notice.kind, 'cancelled');
});

test('after a lost move the booking was changed by somebody else: nothing is sent over it, and nothing is claimed', async () => {
  for (const now of [ELSEWHERE, CANCELLED, { ...MOVED, status: 'expired', can_cancel: false, can_reschedule: false }]) {
    const { panel, state, log } = await opened({ changes: [no('unknown')], loads: [ok(now)] });
    panel.ask('reschedule');
    await panel.apply(MOVE);
    await panel.retry();
    assert.deepEqual([state.mode, state.notice, state.booking, log], ['view', { kind: 'check' }, now, [MOVE, 'load']]);
  }
});

test('unconfirmed: Try again only looks, also when the booking has moved on, and never says it may not be saved', async () => {
  const { panel, state, log } = await opened({ changes: [no('unknown', 'ishot_unconfirmed', { retryAfter: 0 })], loads: [no('unknown'), no('unknown'), no('unknown'), ok(BOOKING)] });
  panel.ask('reschedule');
  await panel.apply(MOVE);
  await panel.retry();
  assert.deepEqual(state.notice, { kind: 'unconfirmed', retry: true });
  await panel.keep();
  assert.deepEqual([state.mode, state.notice], ['view', { kind: 'unconfirmed', retry: true }]);
  await panel.retry();
  assert.deepEqual([state.notice, log], [{ kind: 'check' }, [MOVE, 'load', 'load', 'load', 'load']]);
});

test('unconfirmed: the booking is looked at when the server said, not before', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  const { panel, state, log } = await opened({ changes: [no('unknown', 'ishot_unconfirmed', { retryAfter: 2 })], loads: [ok(CANCELLED)] });
  panel.ask('cancel');
  const done = panel.apply(CANCEL);
  await new Promise(setImmediate);
  assert.deepEqual([log, state.busy], [[CANCEL], true]);
  t.mock.timers.tick(2000);
  await done;
  assert.deepEqual([log, state.notice.kind], [[CANCEL, 'load'], 'cancelled']);
});

test('"Keep" leaves the question at once, also while the server asked to wait; the doubt stays', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  const { panel, state, log } = await opened({ changes: [no('unknown', '', { retryAfter: 30 })], loads: [ok(CANCELLED)] });
  panel.ask('cancel');
  await panel.apply(CANCEL);
  await panel.keep();
  assert.deepEqual([state.mode, state.notice, log], ['view', { kind: 'unknown', retry: true }, [CANCEL]]);
  t.mock.timers.tick(30_000);
  await panel.retry();
  assert.deepEqual([state.notice.kind, log], ['cancelled', [CANCEL, 'load']]);
});

test('every notice of the script has its texts, in the same order', () => {
  const php = readFileSync(new URL(`${PLUGIN}/src/Frontend/ManagePanel.php`, import.meta.url), 'utf8');
  const body = php.slice(php.indexOf('function notices()'));
  assert.deepEqual([...body.matchAll(/^\t\t\t'(\w+)'\s*=> array\(/gm)].map(([, kind]) => kind), NOTICES);
});

// Phase 3e Task 7, fix round 1: the panel on the account page.
test('open: an ended sign-in asks for a reload of the page', async () => {
  const panel = managePanel({ load: async () => no('reload'), change: async () => assert.fail() });
  await panel.open();
  assert.deepEqual([panel.state.status, panel.state.busy], ['reload', false]);
});

test('a lost change, then an ended sign-in: only a reload helps, and nothing says that the booking is unchanged', async () => {
  const { panel, log, state } = await opened({ loads: [no('reload'), no('reload')], changes: [no('unknown')] });
  await panel.apply(CANCEL);
  await panel.retry();
  assert.deepEqual(state.notice, { kind: 'lostReload' });
  await panel.apply(CANCEL); // Still not sent over what is not known.
  assert.deepEqual([state.notice, log], [{ kind: 'lostReload' }, [CANCEL, 'load', 'load']]);
});

for (const [name, answer] of [['saved, answer missing', no('unknown', 'ishot_unconfirmed', { retryAfter: 0 })], ['stale', no('stale')], ['closed', no('refused', 'ishot_past_cutoff')], ['lost', no('unknown')], ['saved', ok(CANCELLED)]]) {
  test(`close during a change (${name}): nothing is asked or shown any more`, async () => {
    let settle;
    const log = [];
    const panel = managePanel({ load: async () => (log.push('load'), ok(BOOKING)), change: () => new Promise((resolve) => { settle = resolve; }) });
    await panel.open();
    const done = panel.apply(CANCEL);
    panel.close();
    settle(answer);
    await done;
    await new Promise((resolve) => setTimeout(resolve, 5));
    assert.deepEqual(log, ['load']);
    assert.deepEqual([panel.state.status, panel.state.booking, panel.state.notice, panel.state.busy], ['loading', null, null, false]);
  });
}

test('close during the look before "Try again": the change is not sent', async () => {
  let look;
  const loads = [async () => ok(BOOKING), () => new Promise((resolve) => { look = resolve; })];
  const sent = [];
  const panel = managePanel({ load: () => loads.shift()(), change: async (body) => (sent.push(body), no('unknown')) });
  await panel.open();
  await panel.apply(CANCEL);
  const done = panel.retry();
  panel.close();
  look(ok(BOOKING));
  await done;
  assert.equal(sent.length, 1);
});

test('expire: leaves the question and says why; not during a change, nor without a booking', async () => {
  const { panel, state } = await opened({ changes: [no('unknown')] });
  panel.ask('reschedule');
  assert.equal(panel.expire(), true);
  assert.deepEqual([state.mode, state.notice], ['view', { kind: 'reload' }]);
  await panel.apply(CANCEL);
  assert.equal(panel.expire(), true);
  assert.deepEqual(state.notice, { kind: 'lostReload' });
  panel.close();
  assert.equal(panel.expire(), false);
});

test('expire: false while a change is on its way, and nothing is said for it', async () => {
  let answer;
  const panel = managePanel({ load: async () => ok(BOOKING), change: () => new Promise((resolve) => { answer = resolve; }) });
  await panel.open();
  panel.ask('cancel');
  const sent = panel.apply(CANCEL);
  assert.equal(panel.expire(), false);
  assert.deepEqual([panel.state.mode, panel.state.notice], ['cancel', null]);
  answer(ok(CANCELLED));
  await sent;
  assert.equal(panel.state.notice.kind, 'cancelled');
});

test('expire: after a change was answered with an old nonce, the question goes and the notice stays', async () => {
  const { panel, state } = await opened({ changes: [no('reload')] });
  panel.ask('reschedule');
  await panel.apply(MOVE);
  assert.deepEqual([state.mode, state.notice], ['reschedule', { kind: 'reload' }]);
  assert.equal(panel.expire(), true);
  assert.deepEqual([state.mode, state.notice], ['view', { kind: 'reload' }]);
});
