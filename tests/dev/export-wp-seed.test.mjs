// node --test tests/dev/export-wp-seed.test.mjs
// Task 2.5: scripts/export-wp-seed.mjs. A photo the prototype keeps out of the portfolio grid (src/assets.js `founder`,
// "Not in the portfolio grid: used by the Founder block only") is exported with no category, so the iShot Booking
// importer creates it as a Media Library image without an `ishot_category` term: available to ishot/founder, never in
// the portfolio (Portfolio.php reads the category-tagged attachments, R-2-10). The committed seed is the export's output.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { buildSeed } from '../../scripts/export-wp-seed.mjs';
import { photos, portfolio } from '../../src/assets.js';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const seed = buildSeed();

test('the founder photo is exported for the Media Library with no portfolio category', () => {
  const founder = seed.photos.find((p) => p.key === 'founder');
  assert.ok(founder, 'photo:founder is exported (ishot/founder can use it)');
  assert.equal(founder.cat, null, 'no category: the importer gives it no ishot_category term');
  assert.equal(founder.image, 'founder-judah-lindah-2400.webp');
  assert.equal(founder.alt, photos.founder.alt);
  assert.equal(founder.focus, photos.founder.focus);
  assert.ok(!seed.portfolio.includes('founder'), 'not in the portfolio order');
});

test('every portfolio photo keeps its category, and the portfolio is the prototype grid of six', () => {
  assert.equal(seed.portfolio.length, 6);
  assert.equal(seed.portfolio.length, portfolio.length);
  for (const key of seed.portfolio) {
    const p = seed.photos.find((x) => x.key === key);
    assert.equal(p.cat, photos[key].cat, key);
  }
  const categorised = seed.photos.filter((p) => p.cat !== null).map((p) => p.key);
  assert.deepEqual([...categorised].sort(), [...seed.portfolio].sort(), 'only the grid photos carry a category');
});

test('a photo outside the portfolio grid gets no category, whatever its cat in assets.js', () => {
  const a = { file: 'a', alt: 'Photo A', cat: 'studio', focus: '50% 50%' };
  const b = { file: 'b', alt: 'Photo B', cat: 'portraits', focus: '50% 50%' };
  const out = buildSeed({ photos: { a, b }, portfolio: [a], services: [], projects: [] });
  assert.deepEqual(
    out.photos.map(({ key, cat }) => [key, cat]),
    [
      ['a', 'studio'],
      ['b', null],
    ]
  );
  assert.deepEqual(out.portfolio, ['a']);
});

test('the committed seed is the export output (regenerated only through the fixed export)', () => {
  const committed = JSON.parse(readFileSync(join(root, 'wordpress/seed/prototype-content.json'), 'utf8'));
  assert.deepEqual(committed, seed);
});
