// node --test tests/blocks/gallery-paging.test.mjs
// The ishot/project-gallery module's pure helpers (Task 2.3a): the same rules as ProjectGallery::shown() / ::pad2().
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { countText, isModifiedClick, nextPage, pad2, shownFor, withShown } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/project-gallery/paging.js';

test('pad2: at least two digits, as Portfolio.jsx pad2', () => {
  assert.equal(pad2(0), '00');
  assert.equal(pad2(6), '06');
  assert.equal(pad2(16), '16');
  assert.equal(pad2(120), '120');
});

test('shownFor: ?shown= rounded up to a whole page of 16, at least one page, capped at the total (fix round 1)', () => {
  assert.equal(shownFor('20', 20, 16), 20, '20 → 32, capped at 20');
  assert.equal(shownFor('20', 40, 16), 32);
  assert.equal(shownFor('17', 100, 16), 32);
  assert.equal(shownFor('33', 100, 16), 48);
  assert.equal(shownFor('32', 100, 16), 32, 'a whole page stays');
  assert.equal(shownFor('5', 100, 16), 16, 'below a page: one page');
  assert.equal(shownFor('999', 20, 16), 20);
  for (const bad of [undefined, null, '', 'abc', '-5', '0', '16.5', '1e3', ' 32', '32\n', '9999999999', ['32']]) {
    assert.equal(shownFor(bad, 100, 16), 16, JSON.stringify(bad));
  }
  assert.equal(shownFor('0', 6, 16), 6, 'never more than the total');
});

test('nextPage: one more page, the address gets the next whole page and the shown count is capped', () => {
  assert.deepEqual(nextPage(16, 20, 16), { target: 32, next: 20 }, '20 photos: the last 4, address ?shown=32');
  assert.deepEqual(nextPage(16, 40, 16), { target: 32, next: 32 });
  assert.deepEqual(nextPage(32, 40, 16), { target: 48, next: 40 });
  assert.deepEqual(nextPage(16, 17, 16), { target: 32, next: 17 });
});

test('countText: fills the translated template with two-digit numbers, whatever their order', () => {
  assert.equal(countText('Showing %1$s / %2$s', 20, 20), 'Showing 20 / 20');
  assert.equal(countText('Showing %1$s / %2$s', 6, 6), 'Showing 06 / 06');
  assert.equal(countText('%2$s : %1$s', 32, 40), '40 : 32', 'a translation may reorder the numbers');
});

test('withShown: sets ?shown= and keeps the rest of the address (fix round 1)', () => {
  assert.equal(withShown('http://localhost:8888/portfolio/', 'shown', 32), 'http://localhost:8888/portfolio/?shown=32');
  assert.equal(withShown('http://localhost:8888/portfolio/?shown=16&x=1#top', 'shown', 32), 'http://localhost:8888/portfolio/?shown=32&x=1#top');
  assert.equal(withShown('http://localhost:8888/?ishot_category=portraits', 'shown', 48), 'http://localhost:8888/?ishot_category=portraits&shown=48', 'plain permalinks keep the category');
});

test('isModifiedClick: new-tab, new-window and middle clicks are left to the browser (fix round 1)', () => {
  assert.equal(isModifiedClick({ button: 0 }), false);
  assert.equal(isModifiedClick({}), false, 'a keyboard activation has button 0');
  for (const e of [{ button: 1 }, { button: 0, ctrlKey: true }, { button: 0, metaKey: true }, { button: 0, shiftKey: true }, { button: 0, altKey: true }]) {
    assert.equal(isModifiedClick(e), true, JSON.stringify(e));
  }
});
