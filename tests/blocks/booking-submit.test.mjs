// Phase 3e Task 5: blocks/booking-flow/submit.js, one case per row of the plan's table. What is said must never claim
// more than the server's answer guarantees (docs/phase-3e-integration.md).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { PROBLEMS, submitBooking } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/booking-flow/submit.js';
import { CONFIRM, DATE, DETAILS, SERVICE } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/booking-flow/state.js';

const TOKEN = 'ab'.repeat(32);
const SAVED = { reference: '#12', status: 'requested', start: '2026-12-14T09:00:00+00:00', end: '2026-12-14T10:30:00+00:00', hold_expires_at: '2026-12-12T09:00:00+00:00' };
const flow = (changes = {}, details = {}) => ({
  step: CONFIRM,
  services: [{ id: 4, title: 'Portrait', short: 'Portrait' }],
  service: 4,
  date: '2026-12-14',
  time: '09:00',
  minutes: 90,
  details: { name: 'Ada', email: 'ada@example.com', phone: '', location: '', notes: '', consent: true, account: false, ...details },
  ...changes,
});
const answer = (kind, more = {}) => ({ kind, status: 0, code: '', data: null, fields: {}, message: '', alternatives: [], retryAfter: null, ...more });

/** Sends each flow in turn, with the answers given; gives the states and what was asked. */
async function run(...rounds) {
  const asked = [];
  let keys = 0;
  let state = {};
  const states = [];
  for (const [sent, reply, deps] of rounds) {
    state = await submitBooking({ ...state, flow: sent }, {
      newKey: () => `key-${++keys}`,
      request: async (path, options) => {
        asked.push({ path, ...options });
        return reply;
      },
      ...deps,
    });
    states.push(state);
  }
  return { asked, states, result: state.result, keys: asked.map((a) => a.headers['Idempotency-Key']) };
}
const CREATED = answer('ok', { status: 201, data: { ...SAVED, token: TOKEN } });
const UNKNOWN = answer('unknown');

test('it sends the request once, as the API wants it', async () => {
  const { asked } = await run([flow({}, { phone: '0880', location: 'Sinkor', notes: 'Red dress', account: true }), CREATED, { nonce: 'n1', website: 'x' }]);
  assert.deepEqual(asked, [{
    path: '/bookings',
    method: 'POST',
    nonce: 'n1',
    headers: { 'Idempotency-Key': 'key-1' },
    body: { service: 4, start: '2026-12-14T09:00', duration_min: 90, name: 'Ada', email: 'ada@example.com', phone: '0880', location: 'Sinkor', notes: 'Red dress', consent: true, create_account: true, website: 'x' },
  }]);
});

test('without a service, a time or valid details nothing is sent', async () => {
  for (const wrong of [flow({ service: 0 }), flow({ time: '' }), flow({}, { email: 'ada' }), flow({}, { consent: false })]) {
    const { asked, result } = await run([wrong, CREATED]);
    assert.deepEqual([asked, result], [[], undefined]);
  }
});

test('201: the booking with its token', async () => {
  const { result } = await run([flow(), CREATED]);
  assert.deepEqual(result, { kind: 'done', booking: { ...SAVED, account: false }, token: TOKEN, earlier: false });
});

test('201: account answers all show the one neutral sentence; none for a linked account', async () => {
  for (const [account, shown] of [['check_email', true], ['not_created', true], ['linked', false], [undefined, false]]) {
    const { result } = await run([flow(), answer('ok', { data: { ...SAVED, token: TOKEN, account } })]);
    assert.equal(result.booking.account, shown, String(account));
  }
});

test('200 replayed: the same without a token', async () => {
  const { result } = await run([flow(), answer('ok', { status: 200, data: { ...SAVED, replayed: true } })]);
  assert.deepEqual([result.kind, result.token], ['done', '']);
});

test('a token that is not one is not used', async () => {
  const { result } = await run([flow(), answer('ok', { data: { ...SAVED, token: '"><script>' } })]);
  assert.deepEqual([result.kind, result.token], ['done', '']);
});

for (const status of ['expired', 'cancelled', 'completed', 'no_show']) {
  test(`200 replayed, but ${status}: never "we are holding this time"; the next request is a new one`, async () => {
    const { result, keys } = await run([flow(), answer('ok', { data: { ...SAVED, status, replayed: true } })], [flow(), CREATED]);
    assert.equal(result.kind, 'done');
    assert.deepEqual(keys, ['key-1', 'key-2']);
    const first = (await run([flow(), answer('ok', { data: { ...SAVED, status, replayed: true } })])).result;
    assert.deepEqual([first.kind, first.step, first.timeGone], ['lapsed', DATE, true]);
  });
}

test('a 2xx without a reference is no success (the answer to a filled-in honeypot)', async () => {
  assert.equal((await run([flow(), answer('ok', { status: 202, data: { status: 'received' } })])).result.kind, 'unknown');
});

test('409: the alternatives, at Confirm; the time is cleared', async () => {
  const alternatives = ['2026-12-14T11:00:00+00:00', '2026-12-15T09:00:00+00:00'];
  const { result } = await run([flow(), answer('conflict', { alternatives })]);
  assert.deepEqual(result, { kind: 'conflict', step: CONFIRM, timeGone: true, alternatives });
  assert.equal((await run([flow(), answer('conflict')])).result.kind, 'conflictNone');
});

test('422: the server\'s message, back at the dates; at the services when the service is the reason', async () => {
  const late = (await run([flow(), answer('refused', { code: 'ishot_too_soon', message: 'Too soon.' })])).result;
  assert.deepEqual(late, { kind: 'refused', step: DATE, timeGone: true, title: 'Too soon.' });
  assert.equal((await run([flow(), answer('refused', { code: 'ishot_unknown_service', message: 'Gone.' })])).result.step, SERVICE);
});

test('400: the fields of the form, back at the details; the others are said at Confirm', async () => {
  const mixed = (await run([flow(), answer('invalid', { fields: { email: 'email is invalid', start: 'x' } })])).result;
  assert.deepEqual(mixed, { kind: 'invalid', step: DETAILS, fields: ['email'] });
  for (const fields of [{ start: 'x' }, { phone: 'x' }, {}]) {
    assert.deepEqual((await run([flow(), answer('invalid', { fields })])).result, { kind: 'invalid', step: CONFIRM, fields: [] });
  }
});

test('429: 30 seconds; 503 busy: what the server says', async () => {
  assert.deepEqual((await run([flow(), answer('limited')])).result, { kind: 'limited', step: CONFIRM, wait: 30 });
  assert.deepEqual((await run([flow(), answer('busy', { retryAfter: 2 })])).result, { kind: 'busy', step: CONFIRM, wait: 2, retry: true });
  assert.equal((await run([flow(), answer('busy')])).result.wait, 2);
});

test('unknown, and every answer this form does not expect: it may have arrived', async () => {
  for (const kind of ['unknown', 'gone', 'stale', 'reused']) {
    assert.deepEqual((await run([flow(), answer(kind, { message: 'x' })])).result, { kind: 'unknown', step: CONFIRM, wait: 0, retry: true }, kind);
  }
  assert.equal((await run([flow(), answer('unknown', { retryAfter: 2 })])).result.wait, 2);
});

test('a refusal no other time can change names the studio, and keeps the time', async () => {
  for (const code of ['ishot_too_many_open', 'ishot_too_many_today']) {
    assert.deepEqual((await run([flow(), answer('refused', { code, message: 'Too many.' })])).result, { kind: 'closed', step: CONFIRM, title: 'Too many.' });
  }
  for (const kind of ['signin', 'forbidden']) {
    assert.deepEqual((await run([flow(), answer(kind)])).result, { kind: 'closed', step: CONFIRM });
    assert.equal((await run([flow(), UNKNOWN], [flow(), answer(kind)])).result.kind, 'unknown', 'the first one may have been saved');
    assert.equal((await run([flow(), UNKNOWN], [flow({ time: '11:00' }), answer(kind)])).result.kind, 'closed', 'this other one was not');
  }
});

test('an out-of-date page is said as such', async () => {
  assert.deepEqual((await run([flow(), answer('reload')])).result, { kind: 'reload', step: CONFIRM });
});

test('busy after an unknown answer does not say that nothing was changed', async () => {
  assert.equal((await run([flow(), UNKNOWN], [flow(), answer('busy', { retryAfter: 2 })])).result.kind, 'unknown');
});

test('same_key_on_retry: whatever the answer was, while nothing changes', async () => {
  const { keys } = await run([flow(), UNKNOWN], [flow(), answer('busy')], [flow(), answer('limited')], [flow(), answer('reload')], [flow({ step: DETAILS }), CREATED]);
  assert.deepEqual(new Set(keys), new Set(['key-1']));
});

test('new_key_after_a_change: of the service, the time, the length or any detail', async () => {
  const changes = [
    flow({ time: '10:00' }), flow({ minutes: 120 }), flow({ date: '2026-12-15' }),
    flow({ service: 5, services: [{ id: 5, title: 'Wedding', short: 'Wedding' }] }),
    ...[{ name: 'Bea' }, { email: 'bea@example.com' }, { phone: '1' }, { location: 'x' }, { notes: 'x' }, { account: true }].map((d) => flow({}, d)),
  ];
  for (const changed of changes) {
    const { keys } = await run([flow(), UNKNOWN], [changed, UNKNOWN], [changed, CREATED]);
    assert.deepEqual(keys, ['key-1', 'key-2', 'key-2'], JSON.stringify(changed));
  }
});

test('a clash after an unconfirmed request with other details may be with that request', async () => {
  const clash = answer('conflict', { alternatives: ['2026-12-14T11:00:00+00:00'] });
  assert.equal((await run([flow(), UNKNOWN], [flow({}, { phone: '1' }), clash])).result.kind, 'conflictOwn');
  assert.equal((await run([flow(), UNKNOWN], [flow(), clash])).result.kind, 'conflict', 'the same key: it was not saved');
  assert.equal((await run([flow(), UNKNOWN], [flow(), clash], [flow({ time: '11:00' }), clash])).result.kind, 'conflict', 'cleared up');
});

test('a booking saved after an unconfirmed request with other details says that there may be two', async () => {
  assert.equal((await run([flow(), UNKNOWN], [flow({ time: '11:00' }), CREATED])).result.earlier, true);
  assert.equal((await run([flow(), UNKNOWN], [flow(), CREATED])).result.earlier, false, 'the same key: it is that one');
  const lapsed = answer('ok', { data: { ...SAVED, status: 'expired', replayed: true } });
  assert.equal((await run([flow(), UNKNOWN], [flow({ time: '11:00' }), lapsed], [flow({ time: '13:00' }), CREATED])).result.earlier, true, 'the first is still open');
});

test('two lost answers for two different requests: no promise that nothing is booked twice', async () => {
  const other = flow({ time: '11:00' });
  const { states, keys } = await run([flow(), UNKNOWN], [other, UNKNOWN], [other, answer('busy')], [other, CREATED]);
  assert.deepEqual(states.map((s) => s.result.kind), ['unknown', 'unknownOwn', 'unknownOwn', 'done']);
  assert.deepEqual(keys, ['key-1', 'key-2', 'key-2', 'key-2']);
  assert.equal(states[3].result.earlier, true);
});

test('a clash settles its own key only: the earlier request stays open', async () => {
  const other = flow({}, { phone: '1' });
  assert.equal((await run([flow(), UNKNOWN], [other, answer('conflict')], [other, answer('conflict')])).result.kind, 'conflictOwnNone');
});

test('a repeated request says the account sentence when an account was asked for', async () => {
  const again = answer('ok', { data: { ...SAVED, replayed: true } });
  assert.equal((await run([flow({}, { account: true }), again])).result.booking.account, true);
  assert.equal((await run([flow(), again])).result.booking.account, false);
});

test('no wait is longer than 30 seconds, whatever a proxy says', async () => {
  for (const kind of ['busy', 'unknown']) assert.equal((await run([flow(), answer(kind, { retryAfter: 600 })])).result.wait, 30);
});

test('every kind that is not done is in PROBLEMS', async () => {
  const clash = answer('conflict', { alternatives: ['2026-12-14T11:00:00+00:00'] });
  const kinds = [];
  for (const reply of [clash, ...['conflict', 'refused', 'invalid', 'limited', 'busy', 'unknown', 'reload', 'forbidden'].map((kind) => answer(kind)), answer('ok', { data: { ...SAVED, status: 'expired' } })]) {
    kinds.push((await run([flow(), reply])).result.kind, (await run([flow(), UNKNOWN], [flow({ time: '11:00' }), reply])).result.kind);
  }
  assert.deepEqual([...new Set(kinds)].sort(), [...PROBLEMS].sort());
});

test('the token is only in the result', async () => {
  const { states } = await run([flow(), CREATED]);
  const { result, ...rest } = states[0];
  assert.equal(result.token, TOKEN);
  assert.ok(!JSON.stringify([rest, result.booking]).includes(TOKEN));
});
