import { test } from 'node:test';
import assert from 'node:assert/strict';
import { assertFixturesPresent } from './target.mjs';
import { ROUTES } from './routes.mjs';

// Task 3.0b preflight: a full-scope WordPress run on a gated state needs the fixture data on the dev site.
const answering = (status) => {
  const calls = [];
  const fetchImpl = async (url, init) => {
    calls.push([url, init]);
    return { status };
  };
  return { calls, fetchImpl };
};
const gated = ROUTES.filter((r) => r.name === '404');
const reviewOnly = ROUTES.filter((r) => r.name === 'search');

test('preflight: a full-scope wp run on a gated state fails fast when /ishot-fixtures/ answers 404', async () => {
  const { calls, fetchImpl } = answering(404);
  await assert.rejects(
    assertFixturesPresent({ isWp: true, scope: 'full', routes: gated, baseUrl: 'http://localhost:8888', fetchImpl }),
    /run component-fixtures-dev\.php and page-fixtures-dev\.php first/
  );
  assert.equal(calls.length, 1);
  assert.equal(calls[0][0], 'http://localhost:8888/ishot-fixtures/');
});

test('preflight: passes when /ishot-fixtures/ is there', async () => {
  const { fetchImpl } = answering(200);
  assert.deepEqual(await assertFixturesPresent({ isWp: true, scope: 'full', routes: gated, baseUrl: 'http://wp', fetchImpl }), { checked: true, status: 200 });
});

test('preflight: frame and component scope, review-only states and the prototype target are not checked', async () => {
  const { calls, fetchImpl } = answering(404);
  for (const opts of [
    { isWp: true, scope: 'frame', routes: gated },
    { isWp: true, scope: 'component', routes: gated },
    { isWp: true, scope: 'full', routes: reviewOnly },
    { isWp: true, scope: 'full', routes: [] },
    { isWp: false, scope: 'full', routes: gated },
  ]) {
    assert.deepEqual(await assertFixturesPresent({ ...opts, baseUrl: 'http://wp', fetchImpl }), { checked: false });
  }
  assert.equal(calls.length, 0);
});
