// Phase 3e Task 7: the lists of My bookings without a page (blocks/my-bookings/lists.js). The API's answers are scripted.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { bookingIn, bookingList } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/my-bookings/lists.js';

test('bookingIn: only #booking-{id}', () => {
  for (const [hash, id] of [['#booking-12', 12], ['', 0], ['#bookings', 0], ['#main', 0], ['#booking-0', 0], ['#booking-012', 0], ['#booking--1', 0], ['#booking-1/../2', 0], ['#booking-9999999999999999', 0], ['#xbooking-1', 0]]) {
    assert.equal(bookingIn(hash), id, hash);
  }
});

const items = (...ids) => ids.map((id) => ({ id }));
const page = (ids, totalPages) => ({ kind: 'ok', data: items(...ids), totalPages });
function list(...answers) {
  const asked = [];
  let state;
  const made = bookingList({ ask: async (n) => (asked.push(n), answers.shift()), onChange: (next) => { state = next; } });
  return { list: made, asked, get state() { return state; } };
}

test('pages are added until the last one; the first new booking is named', async () => {
  const t = list(page([1, 2], 2), page([3, 4], 2));
  await t.list.load();
  assert.deepEqual([t.state.status, t.state.items, t.state.hasMore, t.state.busy], ['ready', items(1, 2), true, false]);
  assert.equal(await t.list.more(), 3);
  assert.deepEqual([t.state.items, t.state.hasMore, t.asked], [items(1, 2, 3, 4), false, [1, 2]]);
});

test('no bookings', async () => {
  const t = list(page([], 0));
  assert.equal(await t.list.load(), 0);
  assert.deepEqual([t.state.status, t.state.items, t.state.hasMore], ['ready', [], false]);
});

test('a booking that moved to the next page is shown once', async () => {
  const t = list(page([1, 2], 2), page([2, 3], 2));
  await t.list.load();
  assert.equal(await t.list.more(), 3);
  assert.deepEqual(t.state.items, items(1, 2, 3));
});

test('a failed page keeps the bookings, and the same page is asked for again', async () => {
  const t = list(page([1], 2), { kind: 'unknown', data: null }, page([2], 2));
  await t.list.load();
  assert.equal(await t.list.more(), null);
  assert.deepEqual([t.state.status, t.state.items, t.state.isOutdated], ['failed', items(1), false]);
  assert.equal(await t.list.more(), 2);
  assert.deepEqual([t.state.status, t.state.items, t.asked], ['ready', items(1, 2), [1, 2, 2]]);
});

test('an old nonce asks for a reload; any other refusal does not', async () => {
  for (const [kind, isOutdated] of [['reload', true], ['forbidden', false], ['limited', false], ['ok', false]]) {
    const t = list({ kind, data: { code: 'x' } });
    await t.list.load();
    assert.deepEqual([t.state.status, t.state.isOutdated, t.state.limited], ['failed', isOutdated, 'limited' === kind], kind);
  }
});

test('a page with nothing new asks for the next one', async () => {
  const t = list(page([1, 2], 3), page([1, 2], 3), page([3], 3));
  await t.list.load();
  assert.equal(await t.list.more(), 3);
  assert.deepEqual([t.state.items, t.state.hasMore, t.asked], [items(1, 2, 3), false, [1, 2, 3]]);
});

test('loaded again while it is read: the bookings stay until the answer, and go when it fails', async () => {
  const t = list(page([1, 2], 2), page([2], 1), { kind: 'unknown', data: null });
  await t.list.load();
  const again = t.list.load(true);
  assert.deepEqual([t.state.status, t.state.items], ['ready', items(1, 2)]);
  await again;
  assert.deepEqual([t.state.items, t.state.hasMore], [items(2), false]);
  await t.list.load(true);
  assert.deepEqual([t.state.status, t.state.items, t.state.hasMore], ['failed', [], false]);
});

test('a second press while a page is on its way asks nothing', async () => {
  const t = list(page([1], 3), page([2], 3));
  await t.list.load();
  await Promise.all([t.list.more(), t.list.more()]);
  assert.deepEqual(t.asked, [1, 2]);
});

test('loading again ignores the answer that is still on its way', async () => {
  const waiting = [];
  let state;
  const made = bookingList({ ask: () => new Promise((resolve) => waiting.push(resolve)), onChange: (next) => { state = next; } });
  const [first, second] = [made.load(), made.load()];
  waiting[1](page([2], 1));
  await second;
  waiting[0](page([1], 1));
  await first;
  assert.deepEqual([state.items, state.busy], [items(2), false]);
});
