// Phase 3e Task 8: blocks/contact-form/send.js. "Message sent." only for the plugin's own 202, and one key per message
// (docs/phase-3e-integration.md §4).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { PROBLEMS, sendEnquiry } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/contact-form/send.js';

const MESSAGE = { name: 'Ada', email: 'ada@example.com', phone: '', enquiry: 'Weddings', date: '', message: 'A long enough message', consent: true, website: '' };
const answer = (kind, more = {}) => ({ kind, status: 0, code: '', data: null, fields: {}, message: '', alternatives: [], retryAfter: null, ...more });
const RECEIVED = answer('ok', { status: 202, data: { status: 'received' } });

/** Sends each message in turn, with the answer given. */
async function run(...rounds) {
  const asked = [];
  const results = [];
  let attempt = null;
  let keys = 0;
  for (const [message, reply] of rounds) {
    const after = await sendEnquiry(message, attempt, {
      newKey: () => `key-${++keys}`,
      request: async (path, options) => {
        asked.push({ path, ...options });
        return reply;
      },
    });
    attempt = after.attempt;
    results.push(after.result);
  }
  return { asked, results, attempt, keys: asked.map((a) => a.headers['Idempotency-Key']) };
}

test('it sends the message once, without a nonce, the honeypot with it', async () => {
  const { asked, results, attempt } = await run([{ ...MESSAGE, website: 'x' }, RECEIVED]);
  assert.deepEqual(asked, [{ path: '/contact', method: 'POST', headers: { 'Idempotency-Key': 'key-1' }, body: { ...MESSAGE, website: 'x' } }]);
  assert.deepEqual([results, attempt], [[{ kind: 'sent' }], null]);
});

test('each answer says no more than the server does', async () => {
  const cases = [
    [answer('limited', { status: 429 }), 'limited'],
    [answer('unknown', { status: 503, code: 'ishot_not_saved' }), 'notSaved'],
    [answer('unknown', { status: 503 }), 'unknown'],
    [answer('unknown'), 'unknown'],
    [answer('busy', { status: 503 }), 'unknown'],
    [answer('reused', { status: 409 }), 'reused'],
    [answer('signin', { status: 401 }), 'refused'],
    [answer('forbidden', { status: 403 }), 'refused'],
    [answer('reload', { status: 403 }), 'refused'],
    // Another program's 2xx is no receipt.
    [answer('ok', { status: 200, data: { status: 'received' } }), 'unknown'],
    [answer('ok', { status: 202, data: {} }), 'unknown'],
    [answer('ok', { status: 202, data: null }), 'unknown'],
  ];
  for (const [reply, kind] of cases) {
    const { results } = await run([MESSAGE, reply]);
    assert.deepEqual(results, [{ kind }], JSON.stringify(reply));
    assert.ok(PROBLEMS.includes(kind), kind);
  }
});

test('refused fields are named in the form\'s order; others are left to the general text', async () => {
  const invalid = (fields) => answer('invalid', { status: 400, fields });
  const { results } = await run([MESSAGE, invalid({ message: 'x', phone: 'x', email: 'x', date: 'x' })], [MESSAGE, invalid({ phone: 'x' })], [MESSAGE, invalid({})]);
  assert.deepEqual(results, [{ kind: 'invalid', fields: ['email', 'date', 'message'] }, { kind: 'invalid', fields: [] }, { kind: 'invalid', fields: [] }]);
});

test('the same message keeps its key until it is received; any change makes a new one', async () => {
  const lost = answer('unknown');
  const { keys } = await run([MESSAGE, lost], [MESSAGE, answer('limited')], [{ ...MESSAGE, phone: '0880' }, lost], [{ ...MESSAGE, phone: '0880' }, RECEIVED], [{ ...MESSAGE, phone: '0880' }, RECEIVED]);
  assert.deepEqual(keys, ['key-1', 'key-1', 'key-2', 'key-2', 'key-3']);
});

test('a key the server knows with other content is never used again', async () => {
  const { keys } = await run([MESSAGE, answer('reused', { status: 409 })], [MESSAGE, RECEIVED]);
  assert.deepEqual(keys, ['key-1', 'key-2']);
});
