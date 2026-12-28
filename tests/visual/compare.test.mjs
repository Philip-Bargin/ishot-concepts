import { test } from 'node:test';
import assert from 'node:assert/strict';
import { PNG } from 'pngjs';
import { compareStates, evaluateGate, flaggedRegions, regionsGate, renderReport, resolveRebase } from './compare.mjs';
import { ROUTES, exceptionsFor } from './routes.mjs';

const lm = (over = {}) => ({ name: 'card[0]', x: 20, y: 100, width: 100, height: 60, ...over });
const st = (over = {}) => ({
  name: 'card[0]',
  styles: { 'font-size': '16px', color: 'rgb(10, 10, 10)', padding: '8px 8px 8px 8px' },
  ...over,
});

function makePng(width, height, paint) {
  const png = new PNG({ width, height });
  for (let y = 0; y < height; y += 1) {
    for (let x = 0; x < width; x += 1) {
      const [r, g, b] = paint(x, y);
      const i = (width * y + x) * 4;
      png.data[i] = r;
      png.data[i + 1] = g;
      png.data[i + 2] = b;
      png.data[i + 3] = 255;
    }
  }
  return PNG.sync.write(png);
}

const state = (over = {}) => ({ png: null, geometry: [lm()], styles: [st()], ...over });

test('identical inputs produce no failures', () => {
  const png = makePng(200, 200, (x, y) => [x % 256, y % 256, 90]);
  const a = state({ png });
  const b = state({ png });
  const r = compareStates(a, b);
  assert.deepEqual(r.geometryFailures, []);
  assert.deepEqual(r.styleFailures, []);
  assert.equal(r.regionDiffs.length, 1);
  assert.equal(r.regionDiffs[0].ratio, 0);
  assert.equal(r.regionDiffs[0].flagged, false);
});

test('a 3 px shift is a geometry failure, a 2 px shift is not', () => {
  const shifted = compareStates(state(), state({ geometry: [lm({ x: 23 })] }));
  assert.equal(shifted.geometryFailures.length, 1);
  assert.equal(shifted.geometryFailures[0].name, 'card[0]');
  assert.equal(shifted.geometryFailures[0].field, 'x');
  const within = compareStates(state(), state({ geometry: [lm({ x: 22, y: 98, width: 102 })] }));
  assert.deepEqual(within.geometryFailures, []);
});

test('text blocks allow 4 px in height, other boxes only 2 px', () => {
  const text = compareStates(state({ geometry: [lm({ text: true })] }), state({ geometry: [lm({ text: true, height: 64 })] }));
  assert.deepEqual(text.geometryFailures, []);
  const textTooFar = compareStates(state({ geometry: [lm({ text: true })] }), state({ geometry: [lm({ text: true, height: 65 })] }));
  assert.equal(textTooFar.geometryFailures.length, 1);
  const box = compareStates(state(), state({ geometry: [lm({ height: 64 })] }));
  assert.equal(box.geometryFailures.length, 1);
});

test('a landmark missing from the actual page is a geometry failure', () => {
  const r = compareStates(state(), state({ geometry: [] }));
  assert.equal(r.geometryFailures.length, 1);
  assert.equal(r.geometryFailures[0].field, 'count');
  assert.equal(r.geometryFailures[0].expected, 1);
  assert.equal(r.geometryFailures[0].actual, 0);
});

test('a changed colour is a style failure', () => {
  const changed = state({ styles: [st({ styles: { 'font-size': '16px', color: 'rgb(10, 10, 11)', padding: '8px 8px 8px 8px' } })] });
  const r = compareStates(state(), changed);
  assert.equal(r.styleFailures.length, 1);
  assert.equal(r.styleFailures[0].property, 'color');
  assert.equal(r.styleFailures[0].expected, 'rgb(10, 10, 10)');
  assert.equal(r.styleFailures[0].actual, 'rgb(10, 10, 11)');
});

test('anti-aliasing-only noise stays under 1 % of the region', () => {
  const base = (x, y) => (x > 40 && x < 160 && y > 40 && y < 160 ? [30, 60, 120] : [240, 240, 240]);
  const a = makePng(200, 200, base);
  // sub-threshold colour noise on a sparse set of pixels: what resampling and hinting produce
  const b = makePng(200, 200, (x, y) => {
    const [r, g, bl] = base(x, y);
    return (x * 7 + y * 13) % 5 === 0 ? [r + 3, g - 3, bl + 3] : [r, g, bl];
  });
  const geometry = [lm({ x: 0, y: 0, width: 200, height: 200 })];
  const r = compareStates(state({ png: a, geometry }), state({ png: b, geometry }));
  assert.ok(r.regionDiffs[0].ratio < 0.01, `ratio ${r.regionDiffs[0].ratio}`);
  assert.equal(r.regionDiffs[0].flagged, false);
});

test('a real visual change flags the region', () => {
  const a = makePng(200, 200, () => [240, 240, 240]);
  const b = makePng(200, 200, (x) => (x < 100 ? [240, 240, 240] : [10, 10, 10]));
  const geometry = [lm({ x: 0, y: 0, width: 200, height: 200 })];
  const r = compareStates(state({ png: a, geometry }), state({ png: b, geometry }));
  assert.equal(r.regionDiffs[0].flagged, true);
  assert.ok(r.regionDiffs[0].ratio > 0.4);
});

test('a region outside the page image on both sides is skipped, not flagged', () => {
  const png = makePng(100, 100, () => [200, 200, 200]);
  const geometry = [lm({ x: 150, y: 10, width: 50, height: 50 })];
  const r = compareStates(state({ png, geometry }), state({ png, geometry }));
  assert.deepEqual(r.regionDiffs, []);
});

const cards = (n) => Array.from({ length: n }, (_, i) => lm({ name: `card[${i}]`, y: 100 + i * 80 }));
const cardStyles = (n, color = 'rgb(1, 1, 1)') => Array.from({ length: n }, (_, i) => st({ name: `card[${i}]`, styles: { color } }));

test('an extra landmark that exists only in the actual page is reported', () => {
  const r = compareStates(
    { png: null, geometry: cards(3), styles: cardStyles(3), counts: { card: 3 } },
    { png: null, geometry: cards(4), styles: cardStyles(4), counts: { card: 4 } }
  );
  assert.equal(r.geometryFailures.length, 1);
  assert.deepEqual([r.geometryFailures[0].name, r.geometryFailures[0].field, r.geometryFailures[0].expected, r.geometryFailures[0].actual], ['card', 'count', 3, 4]);
});

test('a missing middle item is one count failure, with no index-shifted cascade', () => {
  const actual = cards(4).filter((_, i) => i !== 1).map((l, i) => ({ ...l, name: `card[${i}]` })); // 3 left, shifted up
  const r = compareStates(
    { png: null, geometry: cards(4), styles: cardStyles(4), counts: { card: 4 } },
    { png: null, geometry: actual, styles: cardStyles(3, 'rgb(9, 9, 9)'), counts: { card: 3 } }
  );
  assert.equal(r.geometryFailures.length, 1);
  assert.equal(r.geometryFailures[0].field, 'count');
  assert.deepEqual(r.styleFailures, []); // styles are not compared past a count mismatch either
});

test('a spec that matched nothing on both sides is recorded as 0 and is not a failure', () => {
  const r = compareStates(
    { png: null, geometry: [], styles: [], counts: { form: 0 } },
    { png: null, geometry: [], styles: [], counts: { form: 0 } }
  );
  assert.deepEqual(r.geometryFailures, []);
  const appeared = compareStates(
    { png: null, geometry: [], styles: [], counts: { form: 0 } },
    { png: null, geometry: [lm({ name: 'form' })], styles: [st({ name: 'form' })], counts: { form: 1 } }
  );
  assert.equal(appeared.geometryFailures.length, 1);
  assert.equal(appeared.geometryFailures[0].field, 'count');
});

test('region status says not-run when a PNG is missing, with a note', () => {
  const none = compareStates(state(), state());
  assert.equal(none.regionStatus, 'not-run');
  assert.ok(none.regionNote);
  const stale = compareStates({ ...state(), regionNote: 'reference PNGs are stale' }, state());
  assert.equal(stale.regionStatus, 'not-run');
  assert.match(stale.regionNote, /stale/);
  const png = makePng(50, 50, () => [1, 2, 3]);
  assert.equal(compareStates(state({ png }), state({ png })).regionStatus, 'compared');
});

test('gate: false makes geometry and style failures review-only', () => {
  const failing = { geometryFailures: [{ name: 'x' }], styleFailures: [{ name: 'y' }], regionDiffs: [] };
  assert.deepEqual(evaluateGate(failing), { pass: false, reviewOnly: false, failures: { geometry: 1, style: 1, alignment: 0 } });
  assert.deepEqual(evaluateGate(failing, { gate: false }), { pass: true, reviewOnly: true, failures: { geometry: 1, style: 1, alignment: 0 } });
  assert.equal(evaluateGate({ geometryFailures: [], styleFailures: [], regionDiffs: [] }).pass, true);
});

test('flaggedRegions: review-only (gate: false) states are exempt from the region assertion', () => {
  const result = { regionDiffs: [{ name: 'a', ratio: 0.5, flagged: true }, { name: 'b', ratio: 0, flagged: false }] };
  assert.deepEqual(flaggedRegions(result, { gate: true }).map((r) => r.name), ['a']);
  assert.deepEqual(flaggedRegions(result), flaggedRegions(result, { gate: true }));
  assert.deepEqual(flaggedRegions(result, { gate: false }), []);
});

test('evaluateGate: alignment failures fail a gated state and are counted separately', () => {
  const result = { geometryFailures: [], styleFailures: [], alignmentFailures: [{ name: 'header-container' }] };
  const gate = evaluateGate(result, { gate: true });
  assert.equal(gate.pass, false);
  assert.deepEqual(gate.failures, { geometry: 0, style: 0, alignment: 1 });
  assert.equal(evaluateGate(result, { gate: false }).pass, true);
  assert.equal(evaluateGate({ geometryFailures: [], styleFailures: [] }).failures.alignment, 0);
});

test('regions wholly above the page (the off-screen skip link) are not pixel-compared', () => {
  const png = makePng(200, 200, (x, y) => [x % 256, y % 256, 90]);
  const skip = lm({ name: 'skip-link', x: 16, y: -80, width: 100, height: 44 });
  const r = compareStates(state({ png, geometry: [skip], styles: [st({ name: 'skip-link' })] }), state({ png, geometry: [{ ...skip, y: -60 }], styles: [st({ name: 'skip-link' })] }));
  assert.deepEqual(r.regionDiffs, []);
});

test('regionsGate: only gated prototype states fail on flagged regions; the wp target never does', () => {
  assert.equal(regionsGate(), true);
  assert.equal(regionsGate({ gate: true, target: 'prototype' }), true);
  assert.equal(regionsGate({ gate: false, target: 'prototype' }), false);
  assert.equal(regionsGate({ gate: true, target: 'wp' }), false);
  assert.equal(regionsGate({ gate: false, target: 'wp' }), false);
});

// ---- Task 3.0b: page-level exceptions (R-3-7): the component exception fields plus rebase ----

// A page: a section that WordPress renders 40 px taller, a heading inside it, and a later landmark below it.
const page = (sectionHeight, laterY, extra = {}) => ({
  png: null,
  geometry: [
    lm({ name: 'section[0]', x: 0, y: 200, width: 400, height: 300 + sectionHeight }),
    lm({ name: 'heading[0]', x: 20, y: 220, width: 200, height: 40, text: true }),
    lm({ name: 'footer', x: 0, y: laterY, width: 400, height: 120 }),
  ],
  styles: [st({ name: 'section[0]' }), st({ name: 'heading[0]' }), st({ name: 'footer' })],
  counts: { section: 1, heading: 1, footer: 1 },
  ...extra,
});
const REBASE = { skip: [], reason: 'test: the testimonials notice', rebase: { landmark: 'section[0]', contains: '#t-title' } };

test('rebase: a section 40 px taller moves a later landmark to y + 40, which passes; y + 43 fails', () => {
  const ref = page(0, 500);
  const pass = compareStates(ref, page(40, 540), { exceptions: REBASE });
  assert.deepEqual(pass.geometryFailures, [], 'the later landmark is compared at y + 40 and the section height is excluded');
  assert.deepEqual(pass.rebase, { landmark: 'section[0]', contains: '#t-title', top: 200, bottom: 500, delta: 40, ancestors: [] });
  const fail = compareStates(ref, page(40, 543), { exceptions: REBASE });
  assert.deepEqual(fail.geometryFailures.map((f) => [f.name, f.field, f.expected, f.actual]), [['footer', 'y', 540, 543]]);
  // without the exception the same pair fails on the section height and the footer y
  const plain = compareStates(ref, page(40, 540));
  assert.deepEqual(plain.geometryFailures.map((f) => [f.name, f.field]), [['section[0]', 'height'], ['footer', 'y']]);
});

test('rebase: landmarks above the bottom of the rebased landmark are not shifted, and only its height is excluded', () => {
  const ref = page(0, 500);
  const moved = page(40, 540);
  moved.geometry[0] = { ...moved.geometry[0], y: 203 }; // the section itself moved: still a failure
  moved.geometry[1] = { ...moved.geometry[1], y: 260 }; // inside the section, above its bottom: compared unshifted
  const r = compareStates(ref, moved, { exceptions: REBASE });
  assert.deepEqual(r.geometryFailures.map((f) => [f.name, f.field]), [['section[0]', 'y'], ['heading[0]', 'y']]);
});

test('rebase: a landmark that does not contain the `contains` selector on either side throws', () => {
  const ok = { landmark: 'section[0]', contains: '#t-title', contained: true };
  const bad = { ...ok, contained: false };
  assert.throws(() => compareStates(page(0, 500, { rebaseCheck: bad }), page(40, 540, { rebaseCheck: ok }), { exceptions: REBASE }), /does not contain "#t-title"/);
  assert.throws(() => compareStates(page(0, 500, { rebaseCheck: ok }), page(40, 540, { rebaseCheck: bad }), { exceptions: REBASE }), /does not contain "#t-title"/);
  // a check recorded for another landmark is a mismatch too
  assert.throws(() => compareStates(page(0, 500), page(40, 540, { rebaseCheck: { ...ok, landmark: 'section[1]' } }), { exceptions: REBASE }), /section\[1\]/);
  // the landmark itself missing on one side
  const noSection = page(40, 540);
  noSection.geometry = noSection.geometry.slice(1);
  assert.throws(() => compareStates(page(0, 500), noSection, { exceptions: REBASE }), /rebase landmark "section\[0\]" not found/i);
  assert.doesNotThrow(() => compareStates(page(0, 500, { rebaseCheck: ok }), page(40, 540, { rebaseCheck: ok }), { exceptions: REBASE }));
});

test('rebase: a shift resolved on the full states is used as given (frame scope filters the section out)', () => {
  const ref = page(0, 500);
  const act = page(40, 540);
  const shift = resolveRebase(ref, act, REBASE.rebase);
  assert.deepEqual(shift, { landmark: 'section[0]', contains: '#t-title', top: 200, bottom: 500, delta: 40 });
  const onlyFooter = (s) => ({ ...s, geometry: s.geometry.filter((l) => l.name === 'footer'), styles: s.styles.filter((x) => x.name === 'footer'), counts: { footer: 1 } });
  const r = compareStates(onlyFooter(ref), onlyFooter(act), { exceptions: REBASE, rebaseShift: shift });
  assert.deepEqual(r.geometryFailures, []);
});

// Coordinator ruling (Task 3.2): a landmark that contains the rebased one (judged on the prototype side) has its
// height compared after taking off the same delta; its y is not shifted and the normal tolerance still applies.
const withMain = (sectionHeight, mainExtra, laterY) => {
  const p = page(sectionHeight, laterY);
  p.geometry = [lm({ name: 'main', x: 0, y: 0, width: 400, height: 640 + mainExtra }), ...p.geometry];
  p.styles = [st({ name: 'main' }), ...p.styles];
  p.counts = { main: 1, ...p.counts };
  return p;
};

test('rebase: an ancestor 40 px taller with the section +40 passes; +43 fails on its height', () => {
  const ref = withMain(0, 0, 500);
  const pass = compareStates(ref, withMain(40, 40, 540), { exceptions: REBASE });
  assert.deepEqual(pass.geometryFailures, []);
  assert.deepEqual(pass.rebase.ancestors, ['main']);
  const fail = compareStates(ref, withMain(40, 43, 540), { exceptions: REBASE });
  assert.deepEqual(fail.geometryFailures.map((f) => [f.name, f.field, f.expected, f.actual]), [['main', 'height', 680, 683]]);
  // the ancestor's y is not shifted: a moved main still fails on y
  const moved = withMain(40, 40, 540);
  moved.geometry[0] = { ...moved.geometry[0], y: 5 };
  assert.deepEqual(compareStates(ref, moved, { exceptions: REBASE }).geometryFailures.map((f) => [f.name, f.field]), [['main', 'y']]);
});

test('rebase: a landmark that does not contain the rebased one keeps its height comparison', () => {
  const ref = page(0, 500);
  const act = page(40, 540);
  // heading[0] lies inside the section and the footer lies below it: neither contains it
  act.geometry[1] = { ...act.geometry[1], height: 80 };
  act.geometry[2] = { ...act.geometry[2], height: 160 };
  const r = compareStates(ref, act, { exceptions: REBASE });
  assert.deepEqual(r.rebase.ancestors, []);
  assert.deepEqual(r.geometryFailures.map((f) => [f.name, f.field]), [['heading[0]', 'height'], ['footer', 'height']]);
});

test('report: the ancestors whose height was rebased are listed under the rebase', () => {
  const result = compareStates(withMain(0, 0, 500), withMain(40, 40, 540), { exceptions: REBASE });
  const html = renderReport([{ key: 'home@1440@dark', refImage: 'r.png', actualImage: 'a.png', gate: true, ...result }]);
  assert.match(html, /height rebased on ancestors: main/);
});

test('page exceptions: skip, styles and geometry behave as on components', () => {
  const ref = page(0, 500);
  const act = page(0, 500);
  act.geometry[1] = { ...act.geometry[1], width: 260 };
  act.styles[2] = st({ name: 'footer', styles: { 'font-size': '16px', color: 'rgb(9, 9, 9)', padding: '8px 8px 8px 8px' } });
  act.geometry[0] = { ...act.geometry[0], height: 330 };
  const failing = compareStates(ref, act);
  assert.equal(failing.geometryFailures.length, 2);
  assert.equal(failing.styleFailures.length, 1);
  const r = compareStates(ref, act, { exceptions: { skip: ['heading'], styles: { footer: ['color'] }, geometry: { section: ['height'] }, reason: 'test' } });
  assert.deepEqual(r.geometryFailures, []);
  assert.deepEqual(r.styleFailures, []);
  assert.equal(r.exceptions.reason, 'test');
  assert.equal(r.rebase, null);
});

test('page exceptions: with no exceptions the output is identical to before', () => {
  const png = makePng(400, 700, (x, y) => [x % 256, y % 256, 90]);
  const ref = page(0, 500, { png });
  const act = page(40, 543, { png });
  const before = compareStates(ref, act);
  assert.deepEqual(Object.keys(before), ['geometryFailures', 'styleFailures', 'regionDiffs', 'regionStatus', 'regionNote']);
  assert.deepEqual(compareStates(ref, act, {}), before);
  assert.deepEqual(compareStates(ref, act, { exceptions: undefined }), before);
  assert.deepEqual(compareStates(ref, act, { exceptions: null }), before);
});

test('report: every applied exception is listed with its reason', () => {
  const result = compareStates(page(0, 500), page(40, 540), { exceptions: { ...REBASE, skip: ['notice'], styles: { quote: ['color'] }, geometry: { main: ['height'] } } });
  const html = renderReport([{ key: 'home@1440@dark', refImage: 'r.png', actualImage: 'a.png', gate: true, ...result }]);
  assert.match(html, /Exceptions applied/);
  assert.match(html, /test: the testimonials notice/);
  assert.match(html, /skip: notice/);
  assert.match(html, /styles \(C\) quote: color/);
  assert.match(html, /geometry \(A\) main: height/);
  assert.match(html, /rebase below section\[0\] \(contains #t-title\): y at or below 500 shifted by 40 px/);
  // a state without exceptions has no such list
  assert.doesNotMatch(renderReport([{ key: 'k', refImage: 'r', actualImage: 'a', ...compareStates(page(0, 500), page(0, 500)) }]), /Exceptions applied/);
});

// Owner decision 2026-12-28 (R-4): an exception for one part of one known height, never for whatever the difference is.
test('rebase with an agreed delta: only that height, and only when the named part alone takes it up', () => {
  const agreed = { reason: 'test', rebase: { landmark: 'section[0]', contains: '#x', delta: 36 } };
  const act = (extra, extent = 36) => page(extra, 500 + extra, { rebaseCheck: { landmark: 'section[0]', contains: '#x', contained: true, extent } });
  const names = (r) => r.geometryFailures.map((f) => [f.name, f.field]);
  const pass = compareStates(page(0, 500), act(36), { exceptions: agreed });
  assert.deepEqual(names(pass), []);
  assert.deepEqual(pass.rebase.ancestors, [], 'the section is not its own ancestor');
  assert.deepEqual(names(compareStates(page(0, 500), act(40), { exceptions: agreed })), [['section[0]', 'height'], ['footer', 'y']], 'something else grew');
  assert.throws(() => compareStates(page(0, 500), act(40, 40), { exceptions: agreed }), /takes up 40 px, not the agreed 36 px/, 'the part itself grew');
  assert.deepEqual(names(compareStates(page(0, 500), act(0), { exceptions: agreed })), [['section[0]', 'height'], ['footer', 'y']], 'the part is gone');
  assert.throws(() => compareStates(page(0, 500), act(36, 20), { exceptions: agreed }), /takes up 20 px, not the agreed 36 px/);
  assert.throws(() => compareStates(page(0, 500), page(36, 536), { exceptions: agreed }), /not measured/);
});

test('ROUTES: contact carries only the 36 px of the Google Maps link, and only for WordPress', () => {
  const contact = ROUTES.find((r) => r.name === 'contact');
  assert.deepEqual(Object.keys(contact.exceptions).sort(), ['reason', 'rebase']);
  assert.deepEqual(contact.exceptions.rebase, { landmark: 'section[1]', contains: '.ish-map__link', delta: 36 });
  assert.match(contact.exceptions.reason, /R-4/);
  assert.equal(exceptionsFor(contact, true), contact.exceptions);
  assert.equal(exceptionsFor(contact, false), null, 'the prototype has no such link: compared with itself, nothing is excused');
  assert.deepEqual(ROUTES.filter((r) => r.exceptions?.rebase?.delta !== undefined).map((r) => r.name), ['contact']);
});

// Task 3.2: home's only exception is the testimonials rebase (D33 cause); the live stats (Q-3 b) need none.
test('ROUTES: home carries only the testimonials rebase', () => {
  const home = ROUTES.find((r) => r.name === 'home');
  assert.deepEqual(Object.keys(home.exceptions).sort(), ['reason', 'rebase']);
  assert.deepEqual(home.exceptions.rebase, { landmark: 'section[6]', contains: '#testimonials-title' });
  assert.match(home.exceptions.reason, /D33/);
});

test('ROUTES: the booking pages leave out only the inside of main, never the frame', () => {
  for (const name of ['book', 'account', 'manage-booking']) {
    const { skip, rebase, reason, geometry, ...rest } = ROUTES.find((r) => r.name === name).exceptions;
    assert.deepEqual(rest, {});
    assert.deepEqual(geometry, { 'container-edge': ['height'] });
    assert.deepEqual(rebase, { landmark: 'main', contains: 'h1' });
    assert.match(reason, /booking-states\.spec\.mjs/);
    assert.deepEqual(skip.filter((part) => /^(main|skip-link|header|logo|footer)/.test(part)), []);
  }
});

test('ROUTES: every route exception has a reason, known fields and a complete rebase', () => {
  const fields = ['skip', 'styles', 'geometry', 'reason', 'rebase'];
  for (const route of ROUTES) {
    if (route.exceptions === undefined) continue;
    const ex = route.exceptions;
    assert.ok(typeof ex.reason === 'string' && ex.reason.trim() !== '', `${route.name}: an exception needs a reason`);
    assert.deepEqual(Object.keys(ex).filter((k) => !fields.includes(k)), [], `${route.name}: unknown exception fields`);
    if (ex.rebase) {
      assert.match(ex.rebase.landmark, /^[a-z-]+(\[\d+\])?$/, `${route.name}: rebase.landmark is a landmark name`);
      assert.ok(typeof ex.rebase.contains === 'string' && ex.rebase.contains !== '', `${route.name}: rebase.contains is a selector`);
    }
  }
});
