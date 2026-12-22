// DEV ONLY. Writes wordpress/dev/lib/sample-posts.json (Task 3.5a, R-3-20): the prototype's sample journal posts
// (src/prototype/sampleContent.js) as data for wordpress/dev/lib/PageFixtures.php, so their copy is never typed twice.
// tests/dev/sample-posts.test.mjs fails when the two differ. Run: node scripts/export-sample-posts.mjs
import { writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { photos } from '../src/assets.js';
import { journalCategories, posts } from '../src/prototype/sampleContent.js';

/** The sample posts with each photo as its key in src/assets.js, and without the prototype's hand-set read time (R-3-10). */
export function samplePosts() {
  const key = (photo) => Object.keys(photos).find((k) => photos[k] === photo);
  return {
    categories: journalCategories,
    posts: posts.map(({ slug, title, category, date, photo, excerpt, body }) => ({ slug, title, category, date, photo: key(photo), excerpt, body })),
  };
}

export const FILE = new URL('../wordpress/dev/lib/sample-posts.json', import.meta.url);

if (process.argv[1] === fileURLToPath(import.meta.url)) writeFileSync(FILE, `${JSON.stringify(samplePosts(), null, '\t')}\n`);
