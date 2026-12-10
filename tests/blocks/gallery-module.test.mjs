// D15: the built ishot/project-gallery module must load on WordPress 6.7 (no withSyncEvent export) and wrap its
// preventDefault() action in withSyncEvent() on 6.8+. A named import of a missing export stops an ES module from
// linking, so the build must import the Interactivity API as a namespace and never name withSyncEvent.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const built = readFileSync(new URL('../../wordpress/wp-content/plugins/ishot-blocks/build/blocks/project-gallery/view.js', import.meta.url), 'utf8');

test('the built gallery module imports @wordpress/interactivity as a namespace only', () => {
  const imports = built.match(/import[^;]*?from\s*"@wordpress\/interactivity"/g) ?? [];
  assert.equal(imports.length, 1, imports.join('\n'));
  assert.match(imports[0], /^import\s*\*\s*as\s+\w+\s*from/);
  assert.doesNotMatch(built, /withSyncEvent/, 'no static reference the bundler could turn into a named import');
});
