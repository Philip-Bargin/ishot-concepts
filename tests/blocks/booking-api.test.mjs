// Phase 3e Task 2: blocks/shared/api.js against a real HTTP server on localhost, one case per outcome kind of
// docs/phase-3e-integration.md. A `kind` must never claim more than the server guaranteed.
import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { newKey, request, setRest } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/api.js';

let server;
let origin;
let reply; // (req, res) => void, set by each test
let seen; // the last request the server got

before(async () => {
  server = createServer((req, res) => {
    const chunks = [];
    req.on('data', (c) => chunks.push(c));
    req.on('end', () => {
      seen = { method: req.method, url: req.url, headers: req.headers, body: Buffer.concat(chunks).toString() };
      reply(req, res);
    });
  });
  await new Promise((done) => server.listen(0, '127.0.0.1', done));
  origin = `http://127.0.0.1:${server.address().port}`;
  setRest(`${origin}/wp-json/ishot/v1/`);
});
after(() => {
  server.closeAllConnections();
  server.close();
});

const json = (status, body, headers = {}) => (req, res) => {
  res.writeHead(status, { 'Content-Type': 'application/json; charset=UTF-8', ...headers });
  res.end(JSON.stringify(body));
};
const html = (status, headers = {}) => (req, res) => {
  res.writeHead(status, { 'Content-Type': 'text/html', ...headers });
  res.end('<!doctype html><title>Error</title><h1>Error</h1>');
};
/** A WordPress REST error body. */
const wpError = (status, code, data = {}, headers = {}) => json(status, { code, message: `Text of ${code}.`, data: { status, ...data } }, headers);

async function ask(answer, path = '/bookings', options) {
  reply = answer;
  return request(path, options);
}

test('ok: a 2xx JSON answer, with its body in data', async () => {
  for (const status of [200, 201, 202]) {
    const o = await ask(json(status, { reference: '#12' }));
    assert.deepEqual([o.kind, o.status, o.data, o.message], ['ok', status, { reference: '#12' }, '']);
  }
  assert.deepEqual((await ask(json(200, []))).data, []);
});

test('ok carries the list totals of GET /me/bookings; null when there are none', async () => {
  const list = await ask(json(200, [], { 'X-WP-Total': '12', 'X-WP-TotalPages': '2' }));
  assert.deepEqual([list.total, list.totalPages], [12, 2]);
  const other = await ask(json(200, {}));
  assert.deepEqual([other.total, other.totalPages], [null, null]);
});

const KINDS = [
  ['invalid', 400, 'rest_invalid_param'],
  ['signin', 401, 'rest_not_logged_in'],
  ['forbidden', 403, 'rest_forbidden'],
  ['reload', 403, 'rest_cookie_invalid_nonce'],
  ['gone', 404, 'ishot_not_found'],
  ['conflict', 409, 'ishot_slot_taken'],
  ['stale', 409, 'ishot_stale'],
  ['reused', 409, 'ishot_key_reused'],
  ['refused', 422, 'ishot_too_soon'],
  ['limited', 429, 'ishot_rate_limited'],
  ['busy', 503, 'ishot_busy'],
  ['unknown', 503, 'ishot_unconfirmed'],
  // The database may have stored the message (a lost COMMIT reply; an earlier request with the same key).
  ['unknown', 503, 'ishot_not_saved'],
];
for (const [kind, status, code] of KINDS) {
  test(`${kind}: ${status} ${code}, with the server's own sentence`, async () => {
    const o = await ask(wpError(status, code));
    assert.deepEqual([o.kind, o.status, o.code, o.message], [kind, status, code, `Text of ${code}.`]);
  });
}

test('invalid: the field errors are in data.params', async () => {
  const o = await ask(wpError(400, 'rest_invalid_param', { params: { email: 'Invalid parameter.' } }));
  assert.deepEqual(o.data.params, { email: 'Invalid parameter.' });
});

test('conflict: the alternatives, and an empty list when the server has none', async () => {
  const times = ['2026-12-14T10:00:00+00:00', '2026-12-14T11:00:00+00:00'];
  assert.deepEqual((await ask(wpError(409, 'ishot_slot_taken', { alternatives: times }))).alternatives, times);
  assert.deepEqual((await ask(wpError(409, 'ishot_slot_taken'))).alternatives, []);
  assert.deepEqual((await ask(wpError(409, 'ishot_stale'))).alternatives, []);
});

test('an HTML page is unknown whatever its status, and its text is not shown', async () => {
  for (const status of [200, 201, 400, 401, 403, 404, 409, 422, 429, 500, 502, 503, 504]) {
    const o = await ask(html(status));
    assert.deepEqual([o.kind, o.status, o.data, o.message], ['unknown', status, null, ''], String(status));
  }
});

test('an empty or scalar 200 is unknown, never ok', async () => {
  for (const body of ['', 'null', 'true', '"ok"', '0']) {
    const o = await ask((req, res) => {
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(body);
    });
    assert.equal(o.kind, 'unknown', JSON.stringify(body));
  }
});

test('JSON that is not a WordPress error is unknown', async () => {
  for (const status of [400, 403, 404, 409, 429, 503]) {
    assert.equal((await ask(json(status, { error: 'blocked' }))).kind, 'unknown', String(status));
  }
});

test('a code the contract does not name is not given its meaning', async () => {
  // REST blocked by a plugin: the booking is not gone.
  assert.equal((await ask(wpError(404, 'rest_no_route'))).kind, 'unknown');
  assert.equal((await ask(wpError(409, 'other_conflict'))).kind, 'unknown');
  assert.equal((await ask(wpError(503, 'maintenance'))).kind, 'unknown');
  const fatal = await ask(wpError(500, 'internal_server_error'));
  assert.deepEqual([fatal.kind, fatal.message], ['unknown', ''], 'another program\'s sentence is not shown');
});

test('a code is only believed with its own status', async () => {
  assert.equal((await ask(wpError(500, 'ishot_busy'))).kind, 'unknown');
  assert.equal((await ask(wpError(503, 'ishot_slot_taken'))).kind, 'unknown');
});

test('retryAfter: from the body, else the header in seconds or as a date, else null; unknown keeps it', async () => {
  assert.equal((await ask(wpError(503, 'ishot_busy', { retry_after: 2 }))).retryAfter, 2);
  const unconfirmed = await ask(wpError(503, 'ishot_unconfirmed', { retry_after: 2 }));
  assert.deepEqual([unconfirmed.kind, unconfirmed.retryAfter], ['unknown', 2]);
  assert.equal((await ask(wpError(503, 'ishot_busy', {}, { 'Retry-After': '7' }))).retryAfter, 7);
  const page = await ask(html(503, { 'Retry-After': '30' }));
  assert.deepEqual([page.kind, page.retryAfter], ['unknown', 30]);
  const date = (await ask(html(503, { 'Retry-After': new Date(Date.now() + 60000).toUTCString() }))).retryAfter;
  assert.ok(date > 50 && date <= 61, String(date));
  assert.equal((await ask(html(503, { 'Retry-After': 'soon' }))).retryAfter, null);
  assert.equal((await ask(wpError(429, 'ishot_rate_limited'))).retryAfter, null);
});

test('unknown: no answer in time, also when the body stalls after the headers', { timeout: 10000 }, async () => {
  const none = await ask(() => {}, '/bookings', { timeoutMs: 100 });
  assert.deepEqual([none.kind, none.status, none.data, none.retryAfter], ['unknown', 0, null, null]);
  const stalled = await ask((req, res) => {
    res.writeHead(201, { 'Content-Type': 'application/json' });
    res.write('{"reference":');
  }, '/bookings', { timeoutMs: 300 });
  assert.equal(stalled.kind, 'unknown');
});

test('unknown: the connection drops', async () => {
  assert.equal((await ask((req) => req.socket.destroy())).kind, 'unknown');
});

test('never throws, whatever it is given', async () => {
  const loop = {};
  loop.self = loop;
  assert.equal((await ask(json(200, {}), '/bookings', { method: 'POST', body: loop })).kind, 'unknown');
  assert.equal((await ask(json(200, {}), '/bookings', { headers: { 'bad header': 'x' } })).kind, 'unknown');
});

test('a redirect is not followed, so no header (the token) reaches another address', async () => {
  const paths = [];
  const o = await ask((req, res) => {
    paths.push(req.url);
    res.writeHead(302, { Location: `${origin}/elsewhere` });
    res.end();
  }, '/manage', { headers: { 'X-Ishot-Manage-Token': 'a'.repeat(64) } });
  assert.equal(o.kind, 'unknown');
  assert.deepEqual(paths, ['/wp-json/ishot/v1/manage']);
});

test('sends the method, the JSON body, the caller\'s headers and the nonce', async () => {
  await ask(json(201, {}), '/bookings', { method: 'POST', body: { service: 4 }, headers: { 'Idempotency-Key': 'k'.repeat(32) }, nonce: 'abc123' });
  assert.deepEqual([seen.method, seen.url, seen.body], ['POST', '/wp-json/ishot/v1/bookings', '{"service":4}']);
  assert.match(seen.headers['content-type'], /^application\/json/);
  assert.equal(seen.headers['idempotency-key'], 'k'.repeat(32));
  assert.equal(seen.headers['x-wp-nonce'], 'abc123');
});

test('a plain read is a GET with no body, no nonce and no content type', async () => {
  await ask(json(200, []), '/services');
  assert.deepEqual([seen.method, seen.body, seen.headers['x-wp-nonce'], seen.headers['content-type']], ['GET', '', undefined, undefined]);
});

test('the address follows the site\'s permalinks, plain ones included', async () => {
  try {
    await ask(json(200, {}), '/availability?service=4&date=2026-12-14');
    assert.equal(seen.url, '/wp-json/ishot/v1/availability?service=4&date=2026-12-14');
    setRest(`${origin}/index.php?rest_route=/ishot/v1/`);
    await ask(json(200, {}), '/availability?service=4&date=2026-12-14');
    assert.equal(seen.url, '/index.php?rest_route=/ishot/v1/availability&service=4&date=2026-12-14');
  } finally {
    setRest(`${origin}/wp-json/ishot/v1/`);
  }
});

test('a token in a header is in no URL and no console line', async (t) => {
  const token = 'c0ffee'.padEnd(64, '0');
  const lines = [];
  for (const level of ['log', 'info', 'warn', 'error', 'debug']) t.mock.method(console, level, (...a) => lines.push(a));
  for (const answer of [json(200, {}), html(500), (req) => req.socket.destroy()]) {
    const o = await ask(answer, '/manage', { headers: { 'X-Ishot-Manage-Token': token } });
    assert.equal(seen.headers['x-ishot-manage-token'], token);
    assert.ok(!seen.url.includes(token));
    assert.ok(!JSON.stringify(o).includes(token));
  }
  assert.deepEqual(lines, []);
});

test('newKey: 32 hex characters, new each time, accepted by the API\'s pattern', () => {
  const keys = new Set(Array.from({ length: 200 }, newKey));
  assert.equal(keys.size, 200);
  for (const key of keys) assert.match(key, /^[0-9a-f]{32}$/);
});
