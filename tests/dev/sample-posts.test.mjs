// Task 3.5a (R-3-20): the dev sample posts are the prototype's, word for word.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { FILE, samplePosts } from '../../scripts/export-sample-posts.mjs';

test('wordpress/dev/lib/sample-posts.json equals src/prototype/sampleContent.js', () => {
  const expected = samplePosts();
  assert.equal(expected.posts.length, 4);
  assert.ok(expected.posts.every((p) => p.photo), 'every photo has a key');
  assert.deepEqual(JSON.parse(readFileSync(FILE, 'utf8')), expected, 'run: node scripts/export-sample-posts.mjs');
});
