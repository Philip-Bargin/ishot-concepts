// node --test tests/blocks/gallery-paging.test.mjs
// The ishot/project-gallery module's pure helpers (Task 2.3a): the same rules as ProjectGallery::shown() / ::pad2().
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { countText, moreHref, nextShown, pad2, withShown } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/project-gallery/paging.js';

test('pad2: at least two digits, as Portfolio.jsx pad2', () => {
  assert.equal(pad2(0), '00');
  assert.equal(pad2(6), '06');
  assert.equal(pad2(16), '16');
  assert.equal(pad2(120), '120');
});

test('nextShown: one more page of 16, capped at the total', () => {
  assert.equal(nextShown(16, 20, 16), 20, '20 photos: the last 4');
  assert.equal(nextShown(16, 40, 16), 32);
  assert.equal(nextShown(32, 40, 16), 40);
  assert.equal(nextShown(40, 40, 16), 40, 'nothing left');
});

test('countText: fills the translated template with two-digit numbers, whatever their order', () => {
  assert.equal(countText('Showing %1$s / %2$s', 20, 20), 'Showing 20 / 20');
  assert.equal(countText('Showing %1$s / %2$s', 6, 6), 'Showing 06 / 06');
  assert.equal(countText('%2$s : %1$s', 32, 40), '40 : 32', 'a translation may reorder the numbers');
});

test('moreHref: the no-JavaScript address of the next page, as the server prints it', () => {
  assert.equal(moreHref(16, 16), '?shown=32');
  assert.equal(moreHref(32, 16, 'shown'), '?shown=48');
});

test('withShown: sets ?shown= and keeps the rest of the address', () => {
  assert.equal(withShown('http://localhost:8888/portfolio/', 'shown', 32), 'http://localhost:8888/portfolio/?shown=32');
  assert.equal(withShown('http://localhost:8888/portfolio/?shown=16&x=1#top', 'shown', 32), 'http://localhost:8888/portfolio/?shown=32&x=1#top');
});
