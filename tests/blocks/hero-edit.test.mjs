// node --test tests/blocks/hero-edit.test.mjs
// The ishot/hero-slideshow editor's pure helpers (Task 2.2 fix round 1: quality M4, spec M2; round 2: r1 spec M1, quality M2).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { focusOf, removeSlides, replaceFirstSlide } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/hero-slideshow/edit-helpers.js';

test("replaceFirstSlide: the chosen image takes slide 1's place; the other slides are kept, in order, never twice", () => {
  assert.deepEqual(replaceFirstSlide([7, 8, 9], 12), [12, 8, 9], 'slide 1 is replaced, not pushed back');
  assert.deepEqual(replaceFirstSlide([7, 8, 9], 9), [9, 8], 'a later slide moves to the front and is not listed twice');
  assert.deepEqual(replaceFirstSlide([7, 8, 9], 7), [7, 8, 9], 'the same image: unchanged');
  assert.deepEqual(replaceFirstSlide([], 5), [5]);
  assert.deepEqual(replaceFirstSlide([7, 8], 0), [7, 8], 'no id: unchanged');
  assert.deepEqual(replaceFirstSlide([7, 8], undefined), [7, 8]);
});

test('removeSlides: Remove image (static) and Remove all slides leave no slide, so the image never silently changes', () => {
  assert.deepEqual(removeSlides(), []);
});

test("focusOf: the attachment's focus meta as object-position, validated as on the server (Media::focus)", () => {
  assert.equal(focusOf({ meta: { focus: '60% 22%' } }), '60% 22%');
  assert.equal(focusOf({ meta: { focus: '50.5% 45%' } }), '50.5% 45%');
  for (const bad of ['', 'center; color:red', 'url(x)', '60% 22%\n', undefined]) {
    assert.equal(focusOf({ meta: { focus: bad } }), undefined, String(bad));
  }
  assert.equal(focusOf(undefined), undefined);
  assert.equal(focusOf({}), undefined);
});
