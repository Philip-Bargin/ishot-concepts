// L-1: the licence notices exist, agree with each other and keep their scope. See LICENSING.md.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const read = (path) => readFileSync(join(root, path), 'utf8').replace(/\r\n/g, '\n');
const sha256 = (text) => createHash('sha256').update(text).digest('hex');
const flat = (text) => text.replace(/\s+/g, ' ');
const theme = 'wordpress/wp-content/themes/ishot-concept';
const plugins = ['ishot-booking', 'ishot-blocks'].map((name) => ({ name, dir: `wordpress/wp-content/plugins/${name}` }));
const HOLDER = /Copyright (\(c\) )?2026 Philip Bargin Jr\./i;

test('the root MIT notice keeps its holder and text, and says what it does not cover', () => {
  const licence = read('LICENSE');
  assert.match(licence, /^MIT License\n\nCopyright \(c\) 2026 Philip Bargin Jr\.\n/);
  assert.equal(sha256(licence.slice(0, licence.indexOf('\n----'))), '73988a261aa8f460e9da1431acbbdac33c8a5b3cbb7c435d51adb949e6e43b40', 'the MIT text is unchanged');
  const scope = licence.split('OTHER DEALINGS IN THE\nSOFTWARE.')[1];
  for (const part of ['wordpress/', 'tools/qa/', 'design-system/', 'photographs', 'logos', 'LICENSING.md']) assert.ok(scope.includes(part), part);
  assert.match(read('README.md'), /## Licence[\s\S]*LICENSING\.md/);
  const manifest = JSON.parse(read('package.json'));
  assert.equal(manifest.license, 'SEE LICENSE IN LICENSING.md');
  assert.equal(JSON.parse(read('package-lock.json')).packages[''].license, manifest.license);
});

test('every WordPress package carries the same, complete GPL version 2 text', () => {
  const texts = [theme, ...plugins.map((p) => p.dir)].map((dir) => read(`${dir}/LICENSE`));
  // gnu.org/licenses/old-licenses/gpl-2.0.txt
  for (const text of texts) assert.equal(sha256(text), 'edaef632cbb643e4e7a221717a6c441a4c1a7c918e6e4d56debc3d8739b233f6');
});

test('headers, composer files and the theme readme all say GPL-2.0-or-later, with the holder', () => {
  for (const { name, dir } of plugins) {
    const header = read(`${dir}/${name}.php`).split('*/')[0];
    assert.match(header, /License:\s+GPL-2\.0-or-later\n/, name);
    assert.match(header, /License URI:\s+https:\/\/www\.gnu\.org\/licenses\/gpl-2\.0\.html\n/, name);
    assert.match(header, HOLDER, name);
    assert.equal(JSON.parse(read(`${dir}/composer.json`)).license, 'GPL-2.0-or-later', name);
  }
  assert.equal(JSON.parse(read('tools/qa/composer.json')).license, 'GPL-2.0-or-later');
  assert.match(read(`${theme}/style.css`), /License:\s+GPL-2\.0-or-later\n/);
  const readme = read(`${theme}/readme.txt`);
  assert.match(readme, /^License: GPL-2\.0-or-later$/m);
  assert.match(readme, HOLDER);
  assert.match(readme, /not licensed under the GPL/);
});

test('third-party licences travel with what they cover', () => {
  for (const [pkg, file] of [['oswald', 'OFL-Oswald.txt'], ['space-grotesk', 'OFL-SpaceGrotesk.txt']]) {
    assert.equal(read(`${theme}/assets/fonts/${file}`), read(`node_modules/@fontsource/${pkg}/LICENSE`), file);
  }
  const fonts = readdirSync(join(root, theme, 'assets/fonts')).filter((f) => f.endsWith('.woff2'));
  assert.deepEqual([...new Set(fonts.map((f) => f.split('-latin-')[0]))].sort(), ['oswald', 'space-grotesk'], 'a new font needs its licence here');
  const lucide = flat(read('node_modules/lucide-react/LICENSE')).trim();
  for (const file of [`${theme}/readme.txt`, ...plugins.map((p) => `${p.dir}/NOTICE.txt`)]) assert.ok(flat(read(file)).includes(lucide), file);
  const booking = read('wordpress/wp-content/plugins/ishot-booking/NOTICE.txt');
  assert.match(booking, /Action Scheduler/);
  assert.match(booking, /GPL-3\.0-or-later/);
});

test('LICENSING.md names every top-level folder, licenses no studio material and keeps L-2 and L-3 open', () => {
  assert.ok(existsSync(join(root, 'LICENSING.md')));
  const licensing = read('LICENSING.md');
  const folders = execFileSync('git', ['ls-tree', '-d', '--name-only', 'HEAD'], { cwd: root, encoding: 'utf8' }).split('\n').filter((f) => f && !f.startsWith('.'));
  for (const folder of folders) assert.ok(licensing.includes(`\`${folder}/`), folder);
  for (const path of ['public/images/', 'public/brand/', 'public/logo.svg', 'design-system/logos/', `${theme}/assets/brand/`]) assert.ok(licensing.includes(`\`${path}`), path);
  assert.match(licensing, /not licensed/i);
  for (const item of ['L-2', 'L-3']) assert.match(licensing, new RegExp(`\\*\\*${item}, open:\\*\\*`), item);
  assert.match(licensing, HOLDER);
});
