// node --test tests/blocks/gallery-lightbox.test.mjs
// The ishot/project-gallery lightbox's pure helpers (Task 2.3b; Lightbox.jsx and hooks.js useFocusTrap at eafae59).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { counterText, format, nameText, swipeStep, trapTarget, visibleItems, wrap } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/project-gallery/lightbox.js';

test('format: numbered placeholders from the server’s translated templates, each used as often as it appears', () => {
  assert.equal(format('%1$s / %2$s · %3$s', '01', '06', 'Portraits'), '01 / 06 · Portraits');
  assert.equal(format('%2$s then %1$s, %2$s', 'a', 'b'), 'b then a, b');
  assert.equal(format('no placeholder'), 'no placeholder');
  assert.equal(format('%1$s', '$&'), '$&', 'a value is inserted literally');
});

test('counterText: "NN / NN · label" with two-digit numbers, as Lightbox.jsx', () => {
  assert.equal(counterText('%1$s / %2$s · %3$s', 0, 6, 'Portraits'), '01 / 06 · Portraits');
  assert.equal(counterText('%1$s / %2$s · %3$s', 16, 17, 'Studio'), '17 / 17 · Studio');
  assert.equal(counterText('%1$s / %2$s · %3$s', 99, 120, 'Studio'), '100 / 120 · Studio');
});

test('nameText: the dialog name "{label} photograph, N of M", numbers not padded', () => {
  assert.equal(nameText('%1$s photograph, %2$s of %3$s', 'Portraits', 0, 6), 'Portraits photograph, 1 of 6');
  assert.equal(nameText('%1$s photograph, %2$s of %3$s', 'Reels & films', 5, 6), 'Reels & films photograph, 6 of 6');
});

test('wrap: navigation wraps both ways; a single photo stays put', () => {
  assert.equal(wrap(0, 1, 6), 1);
  assert.equal(wrap(5, 1, 6), 0, 'next after the last is the first');
  assert.equal(wrap(0, -1, 6), 5, 'previous before the first is the last');
  assert.equal(wrap(0, 1, 1), 0);
  assert.equal(wrap(0, -1, 1), 0);
  assert.equal(wrap(0, 1, 0), 0, 'nothing to show: no NaN');
});

test('swipeStep: 50 px or more navigates (left = next, right = previous), less does nothing', () => {
  assert.equal(swipeStep(-50), 1);
  assert.equal(swipeStep(-200), 1);
  assert.equal(swipeStep(50), -1);
  assert.equal(swipeStep(49), 0);
  assert.equal(swipeStep(-49.9), 0);
  assert.equal(swipeStep(0), 0);
  assert.equal(swipeStep(Number.NaN), 0);
});

test('visibleItems: only the tiles currently shown take part (the prototype passes `visible`), in order', () => {
  const items = ['a', 'b', 'c', 'd'];
  assert.deepEqual(visibleItems(items, [false, false, true, true]), { items: ['a', 'b'], positions: [0, 1] });
  assert.deepEqual(visibleItems(items, [false, false, false, false]), { items, positions: [0, 1, 2, 3] });
  assert.deepEqual(visibleItems(items, [true, false, true, false]), { items: ['b', 'd'], positions: [1, 3] });
  assert.deepEqual(visibleItems(['a'], [false, false]), { items: ['a'], positions: [0] }, 'a tile without an item is left out');
});

test('trapTarget: Tab from the last goes to the first, Shift+Tab from the first to the last, otherwise the browser moves', () => {
  const [close, prev, next] = ['close', 'prev', 'next'];
  const list = [close, prev, next];
  assert.equal(trapTarget(list, next, false), close);
  assert.equal(trapTarget(list, close, true), next);
  assert.equal(trapTarget(list, prev, false), null);
  assert.equal(trapTarget(list, prev, true), null);
  assert.equal(trapTarget([close], close, false), close, 'one control: focus stays on it');
  assert.equal(trapTarget([close], close, true), close);
  assert.equal(trapTarget([], close, false), null);
  assert.equal(trapTarget(list, 'outside', false), close, 'focus outside the dialog is brought back in (forward)');
  assert.equal(trapTarget(list, 'outside', true), next, '(backward)');
});
