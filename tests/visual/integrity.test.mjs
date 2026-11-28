import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  APPROVED_BASELINE_COMMIT,
  assertPrototypeIntegrity,
  checkPrototypeIntegrity,
  PROTOTYPE_COMMIT,
  RECONCILED_CHANGES,
} from './integrity.mjs';

const isReconcileDiff = (args) => args[0] === 'diff' && args.includes('--name-only');
const allowListed = () => ({ status: 0, stdout: `${RECONCILED_CHANGES.join('\n')}\n` });
// a healthy repo: clean working tree, no untracked files, and the baseline-to-pin diff is exactly the allow-list
const clean = (args) => (isReconcileDiff(args) ? allowListed() : { status: 0, stdout: '' });

test('pins the current approved prototype and keeps the Phase 1 baseline for the allow-list', () => {
  assert.equal(PROTOTYPE_COMMIT, 'eafae59');
  assert.equal(APPROVED_BASELINE_COMMIT, '50e60f4');
  assert.ok(Object.isFrozen(RECONCILED_CHANGES));
  assert.deepEqual(RECONCILED_CHANGES, [
    'public/images/founder-judah-lindah.jpeg',
    'public/images/opt/founder-judah-lindah-1600.webp',
    'public/images/opt/founder-judah-lindah-2400.webp',
    'public/images/opt/founder-judah-lindah-480.webp',
    'public/images/opt/founder-judah-lindah-960.webp',
    'src/assets.js',
    'src/components/Founder.jsx',
    'src/data.js',
    'src/pages/Home.jsx',
  ]);
});

test('passes when the diff is clean and there are no untracked files', () => {
  const calls = [];
  const run = (args) => (calls.push(args), clean(args));
  assert.equal(checkPrototypeIntegrity(run).ok, true);
  assert.deepEqual(calls[0].slice(0, 3), ['diff', '--quiet', PROTOTYPE_COMMIT]);
  assert.ok(calls[0].includes('src') && calls[0].includes('design-system'));
  assert.deepEqual(calls[1].slice(0, 3), ['ls-files', '--others', '--exclude-standard']);
});

test('checks that the baseline-to-pin diff is exactly the reconciled allow-list', () => {
  const calls = [];
  const run = (args) => (calls.push(args), clean(args));
  const res = checkPrototypeIntegrity(run);
  assert.equal(res.ok, true);
  const reconcile = calls.find(isReconcileDiff);
  assert.ok(reconcile, 'runs git diff --name-only');
  assert.deepEqual(reconcile.slice(0, 4), ['diff', '--name-only', APPROVED_BASELINE_COMMIT, PROTOTYPE_COMMIT]);
  assert.ok(reconcile.includes('--') && reconcile.includes('src') && reconcile.includes('design-system'));
});

test('fails closed when the baseline-to-pin diff has a path outside the allow-list', () => {
  const run = (args) =>
    isReconcileDiff(args) ? { status: 0, stdout: `${RECONCILED_CHANGES.join('\n')}\nsrc/styles/ds/tokens.css\n` } : clean(args);
  const res = checkPrototypeIntegrity(run);
  assert.equal(res.ok, false);
  assert.match(res.message, /src\/styles\/ds\/tokens\.css/);
  assert.match(res.message, /allow-list/i);
  assert.throws(() => assertPrototypeIntegrity(run), /src\/styles\/ds\/tokens\.css/);
});

test('fails closed when an allow-listed path is missing from the baseline-to-pin diff', () => {
  const run = (args) => (isReconcileDiff(args) ? { status: 0, stdout: `${RECONCILED_CHANGES.slice(1).join('\n')}\n` } : clean(args));
  const res = checkPrototypeIntegrity(run);
  assert.equal(res.ok, false);
  assert.match(res.message, /founder-judah-lindah\.jpeg/);
});

test('fails closed when the allow-list diff itself errors', () => {
  const run = (args) => (isReconcileDiff(args) ? { status: 128, stdout: '' } : clean(args));
  const res = checkPrototypeIntegrity(run);
  assert.equal(res.ok, false);
  assert.match(res.message, /exited with 128/);
});

test('fails with a clear message when a prototype file differs', () => {
  const run = (args) =>
    args.includes('--quiet') ? { status: 1 } : args.includes('--stat') ? { status: 0, stdout: ' src/App.jsx | 2 +-\n' } : clean(args);
  const res = checkPrototypeIntegrity(run);
  assert.equal(res.ok, false);
  assert.match(res.message, /integrity check failed/);
  assert.match(res.message, /src\/App\.jsx/);
  assert.throws(() => assertPrototypeIntegrity(run), /integrity check failed/);
});

test('fails closed on an untracked file under a prototype path', () => {
  const run = (args) => (args[0] === 'ls-files' ? { status: 0, stdout: 'public/new-image.png\n' } : clean(args));
  const res = checkPrototypeIntegrity(run);
  assert.equal(res.ok, false);
  assert.match(res.message, /untracked/i);
  assert.match(res.message, /public\/new-image\.png/);
});

test('fails closed when git itself fails', () => {
  assert.equal(checkPrototypeIntegrity(() => ({ status: 128, stdout: '' })).ok, false);
  const run = (args) => (args[0] === 'ls-files' ? { status: 128, stdout: '' } : clean(args));
  assert.equal(checkPrototypeIntegrity(run).ok, false);
});

test('the 50e60f4 reference is archived unchanged and no harness source reads the archive', async () => {
  const fs = await import('node:fs');
  const path = await import('node:path');
  const { execFileSync } = await import('node:child_process');
  const root = path.resolve(import.meta.dirname, '../..');
  const archive = path.join(root, 'tests/visual/reference/archive', APPROVED_BASELINE_COMMIT);
  assert.ok(fs.existsSync(path.join(archive, 'README.md')), 'archive README exists');
  for (const name of ['geometry.json', 'styles.json', 'components.json']) {
    const committed = execFileSync('git', ['show', `c39cea7:tests/visual/reference/${name}`], { cwd: root, maxBuffer: 1 << 28 });
    assert.ok(fs.readFileSync(path.join(archive, name)).equals(committed), `${name} is byte-identical to the 50e60f4 reference`);
  }
  const sources = [
    ...fs.readdirSync(path.join(root, 'tests/visual')).filter((f) => f.endsWith('.mjs') && !f.endsWith('.test.mjs')).map((f) => path.join(root, 'tests/visual', f)),
    ...fs.readdirSync(path.join(root, 'scripts')).filter((f) => f.endsWith('.mjs')).map((f) => path.join(root, 'scripts', f)),
  ];
  for (const file of sources) assert.doesNotMatch(fs.readFileSync(file, 'utf8'), /reference[\/]archive|['"]archive['"]/, `${path.basename(file)} must not read the archive`);
});
