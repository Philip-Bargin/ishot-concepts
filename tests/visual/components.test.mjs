import { test } from 'node:test';
import assert from 'node:assert/strict';
import { COMPONENTS, ACTIONS, compareComponent, componentKey, regionGeometry, relativeToRoot } from './components.mjs';
import { COMPONENT_LANDMARKS, STYLE_PROPS, componentLandmarksFor } from './landmarks.mjs';
import { probeLandmarks } from './geometry.mjs';
import { filterByScope, normalizeScope, resolveScope, selectComponents } from './scope.mjs';

const box = (name, x, y, width, height, extra = {}) => ({ name, x, y, width, height, ...extra });
const style = (name, styles) => ({ name, styles });

// A raw probe as geometry.mjs returns it for a component: absolute page boxes plus the root's own box and styles.
const probe = ({ rootY = 900, rootHeight = 300, childY = 950 } = {}) => ({
  root: { x: 100, y: rootY, width: 600, height: rootHeight, styles: { color: 'rgb(0, 0, 0)' } },
  geometry: [box('image[0]', 120, childY, 200, 400), box('heading[0]', 130, rootY + 10, 300, 40, { text: true })],
  styles: [style('image[0]', { color: 'rgb(1, 1, 1)', padding: '0px 0px 0px 0px' }), style('heading[0]', { color: 'rgb(2, 2, 2)', 'font-size': '32px' })],
  counts: { image: 1, heading: 1, card: 0 },
});

test('relative geometry: root at (100, 900) puts a child at (120, 950) at (20, 50)', () => {
  const state = relativeToRoot(probe(), { root: 'main .x', url: 'u' });
  assert.deepEqual(state.geometry.find((l) => l.name === 'image[0]'), box('image[0]', 20, 50, 200, 400));
  assert.equal(state.geometry.find((l) => l.name === 'heading[0]').text, true);
});

test('relative geometry: the component-root entry keeps absolute x and width, y is 0, height kept', () => {
  const state = relativeToRoot(probe(), { root: 'main .x', url: 'u' });
  assert.deepEqual(state.geometry[0], box('component-root', 100, 0, 600, 300));
  assert.deepEqual(state.styles[0], style('component-root', { color: 'rgb(0, 0, 0)' }));
  assert.equal(state.counts['component-root'], 1);
  assert.equal(state.counts.card, 0);
});

test('relative geometry: a missing root fails the capture', () => {
  assert.throws(() => relativeToRoot({ ...probe(), root: null }, { root: 'main .ish-strip', url: 'http://x/' }), /Component root "main \.ish-strip" not found at http:\/\/x\//);
});

const strip = { name: 't', checks: ['A', 'C'] };

test('compare: the root page y is ignored (different page lengths), the root height is compared', () => {
  const ref = relativeToRoot(probe({ rootY: 900, childY: 950 }), { root: 'r', url: 'u' });
  const moved = relativeToRoot(probe({ rootY: 2400, childY: 2450 }), { root: 'r', url: 'u' });
  assert.deepEqual(compareComponent(strip, ref, moved).geometryFailures, []);
  const taller = relativeToRoot(probe({ rootY: 2400, childY: 2450, rootHeight: 310 }), { root: 'r', url: 'u' });
  assert.deepEqual(
    compareComponent(strip, ref, taller).geometryFailures.map((f) => [f.name, f.field]),
    [['component-root', 'height']]
  );
});

test('compare: a child moved inside the root fails A', () => {
  const ref = relativeToRoot(probe(), { root: 'r', url: 'u' });
  const shifted = relativeToRoot(probe({ childY: 960 }), { root: 'r', url: 'u' });
  assert.deepEqual(compareComponent(strip, ref, shifted).geometryFailures.map((f) => [f.name, f.field]), [['image[0]', 'y']]);
});

test('compare: exceptions.styles drops only the listed properties of the listed landmark', () => {
  const ref = relativeToRoot(probe(), { root: 'r', url: 'u' });
  const act = structuredClone(ref);
  act.styles.find((s) => s.name === 'image[0]').styles.color = 'rgb(9, 9, 9)';
  act.styles.find((s) => s.name === 'image[0]').styles.padding = '1px 0px 0px 0px';
  act.styles.find((s) => s.name === 'heading[0]').styles.color = 'rgb(9, 9, 9)';
  const component = { name: 't', exceptions: { styles: { image: ['color'] }, reason: 'test' } };
  assert.deepEqual(
    compareComponent(component, ref, act).styleFailures.map((f) => [f.name, f.property]),
    [['image[0]', 'padding'], ['heading[0]', 'color']]
  );
});

test('compare: exceptions.skip drops a landmark from geometry, styles and counts', () => {
  const ref = relativeToRoot(probe(), { root: 'r', url: 'u' });
  const act = relativeToRoot(probe({ childY: 990 }), { root: 'r', url: 'u' });
  act.counts.image = 2;
  const out = compareComponent({ name: 't', exceptions: { skip: ['image'], reason: 'test' } }, ref, act);
  assert.deepEqual(out.geometryFailures, []);
  assert.deepEqual(out.styleFailures, []);
});

test("compare: checks ['C'] skips A but keeps C and count mismatches", () => {
  const ref = relativeToRoot(probe(), { root: 'r', url: 'u' });
  const act = relativeToRoot(probe({ childY: 990, rootHeight: 999 }), { root: 'r', url: 'u' });
  act.styles.find((s) => s.name === 'heading[0]').styles.color = 'rgb(9, 9, 9)';
  const cOnly = compareComponent({ name: 't', checks: ['C'] }, ref, act);
  assert.deepEqual(cOnly.geometryFailures, []);
  assert.deepEqual(cOnly.styleFailures.map((f) => f.name), ['heading[0]']);
  act.counts.card = 1;
  assert.deepEqual(compareComponent({ name: 't', checks: ['C'] }, ref, act).geometryFailures.map((f) => [f.name, f.field]), [['card', 'count']]);
  // default (A and C): the moved child and the root height fail too
  assert.ok(compareComponent({ name: 't' }, ref, act).geometryFailures.length > 1);
});

test('regions: the clipped screenshot starts at the root, so the root region is cut at x 0', () => {
  const geo = [box('component-root', 100, 0, 600, 300), box('image[0]', 20, 50, 200, 400)];
  assert.deepEqual(regionGeometry(geo), [box('component-root', 0, 0, 600, 300), box('image[0]', 20, 50, 200, 400)]);
});

test('scope: "component" is a scope; VISUAL_COMPONENTS implies it and conflicts with another scope', () => {
  assert.equal(normalizeScope('component'), 'component');
  assert.equal(resolveScope(undefined, 'strip'), 'component');
  assert.equal(resolveScope('component', ''), 'component');
  assert.equal(resolveScope('frame', undefined), 'frame');
  assert.throws(() => resolveScope('frame', 'strip'), /VISUAL_COMPONENTS/);
  // page-state filtering never silently treats the component scope as frame
  assert.throws(() => filterByScope({ geometry: [], styles: [], counts: {} }, 'component'), /page states only/);
});

test('components: a list keeps table order; an unknown component name throws', () => {
  const list = [{ name: 'a' }, { name: 'b' }, { name: 'c' }];
  assert.deepEqual(selectComponents(list, 'c, a').map((c) => c.name), ['a', 'c']);
  assert.equal(selectComponents(list, undefined).length, 3);
  assert.throws(() => selectComponents(list, 'a,nope'), /VISUAL_COMPONENTS has unknown component\(s\): nope/);
  assert.throws(() => selectComponents(COMPONENTS, 'hero-that-does-not-exist'), /unknown component/);
});

test('components: every entry is complete and valid', () => {
  assert.ok(COMPONENTS.some((c) => c.name === 'strip'), 'the strip fixture proves the pipeline');
  const names = new Set();
  for (const c of COMPONENTS) {
    for (const field of ['name', 'task', 'prototypePath', 'prototypeRoot', 'wpPath', 'wpRoot', 'landmarks']) {
      assert.equal(typeof c[field], 'string', `${c.name}.${field}`);
      assert.notEqual(c[field], '', `${c.name}.${field}`);
    }
    assert.ok(!names.has(c.name), `duplicate ${c.name}`);
    names.add(c.name);
    assert.match(c.name, /^[a-z0-9-]+$/);
    assert.ok(c.wpPath.startsWith('/') && c.prototypePath.startsWith('/'));
    assert.doesNotThrow(() => componentLandmarksFor(c.landmarks), c.name);
    if (c.action !== undefined) assert.ok(Object.hasOwn(ACTIONS, c.action), `${c.name}: unknown action ${c.action}`);
    if (c.checks !== undefined) {
      assert.ok(c.checks.length > 0 && c.checks.every((k) => k === 'A' || k === 'C'), `${c.name}.checks`);
    }
    if (c.exceptions !== undefined) assert.ok(typeof c.exceptions.reason === 'string' && c.exceptions.reason.trim() !== '', `${c.name}: an exception needs a reason`);
  }
  const s = COMPONENTS.find((c) => c.name === 'strip');
  assert.deepEqual(
    { task: s.task, prototypePath: s.prototypePath, prototypeRoot: s.prototypeRoot, wpPath: s.wpPath },
    { task: '2.1b', prototypePath: '/', prototypeRoot: 'main .ish-strip', wpPath: '/ishot-fixtures/strip/' }
  );
});

test('landmarks: component specs are relative selectors for the listed kinds; unknown keys throw', () => {
  const names = COMPONENT_LANDMARKS.map((l) => l.name);
  for (const n of ['section', 'heading', 'eyebrow', 'button', 'image', 'card', 'tile', 'chip', 'feature', 'stat', 'quote', 'control']) {
    assert.ok(names.includes(n), n);
  }
  assert.ok(COMPONENT_LANDMARKS.every((l) => !/^\s*main\b/.test(l.selector)), 'resolved inside the root, never from main');
  assert.ok(!names.includes('component-root'), 'component-root is added by the capture');
  assert.deepEqual(componentLandmarksFor('component'), COMPONENT_LANDMARKS);
  assert.throws(() => componentLandmarksFor('nope'), /Unknown component landmark set "nope"/);
});

test('keys: component keys cannot collide with page-state keys and are safe file names', () => {
  assert.equal(componentKey('portfolio', 375, 'dark'), 'component.portfolio@375@dark');
});

test('actions: open-first-tile clicks the first tile and waits for the lightbox', async () => {
  const calls = [];
  const locator = (sel) => ({
    first: () => ({
      click: async () => calls.push(['click', sel]),
      waitFor: async (o) => calls.push(['waitFor', sel, o.state]),
    }),
  });
  await ACTIONS['open-first-tile']({ locator, waitForFunction: async () => calls.push(['waitForFunction']), evaluate: async () => calls.push(['evaluate']) });
  assert.deepEqual(calls.slice(0, 2), [['click', 'main .ish-tile'], ['waitFor', '.fo-lightbox', 'visible']]);
});

test("landmarks: the 'root' set probes the root only (style checks on a single element)", () => {
  assert.deepEqual(componentLandmarksFor('root'), []);
});

test('components: the block-style rows (Task 2.1b) are C-only root checks on the block-styles fixture', () => {
  const styles = COMPONENTS.filter((c) => c.name.startsWith('style-'));
  assert.deepEqual(
    styles.map((c) => c.name),
    ['style-eyebrow', 'style-statement', 'style-button-text', 'style-band', 'style-mist', 'style-image-portrait', 'style-image-landscape', 'style-image-square', 'style-post-terms-eyebrow', 'style-image-tall', 'style-image-wide']
  );
  for (const c of styles) {
    // Task 3.3a adds the About image styles: compared with the About page's own photos (About.jsx:20, 44).
    const about = c.name === 'style-image-tall' || c.name === 'style-image-wide';
    assert.equal(c.task, about ? '3.3a' : '2.1b', c.name);
    assert.deepEqual(c.checks, ['C'], c.name);
    assert.equal(c.landmarks, 'root', c.name);
    assert.equal(c.wpPath, '/ishot-fixtures/block-styles/', c.name);
    assert.ok((about ? ['/about'] : ['/', '/journal']).includes(c.prototypePath), c.name);
    assert.match(c.wpRoot, /^main .*\.is-style-/, `${c.name}: the WordPress root is the styled block`);
  }
  assert.equal(styles.find((c) => c.name === 'style-post-terms-eyebrow').prototypePath, '/journal');
  assert.equal(styles.find((c) => c.name === 'style-image-tall').prototypeRoot, 'main section:has(#story-title) .fo-img.ish-r-tall');
  assert.equal(styles.find((c) => c.name === 'style-image-wide').prototypeRoot, 'main .ish-media-band .fo-img.ish-r-wide');
});

test('components: the post-terms eyebrow row probes the term link visitors read, not only its wrapper (fix round 1, I2)', () => {
  const row = COMPONENTS.find((c) => c.name === 'style-post-terms-eyebrow');
  assert.equal(row.wpRoot, 'main .wp-block-post-terms.is-style-eyebrow a');
  // The underline is the visible defect: the row also compares text-decoration-line (STYLE_PROPS has no such prop).
  assert.deepEqual(row.styleProps, ['text-decoration-line']);
  assert.equal(COMPONENTS.filter((c) => c.styleProps).length, 1, 'only this row reads an extra property');
});

test('geometry: probeLandmarks reads the extra style properties it is given, after STYLE_PROPS', async () => {
  let seen;
  const page = { evaluate: async (_fn, arg) => { seen = arg; return { geometry: [], styles: [], counts: {} }; } };
  await probeLandmarks(page, [], { root: 'main', extraProps: ['text-decoration-line'] });
  assert.deepEqual(seen.props, [...STYLE_PROPS, 'text-decoration-line']);
  await probeLandmarks(page, [], { root: 'main' });
  assert.deepEqual(seen.props, STYLE_PROPS);
});

test('components: the marquee motion row captures the visible toggle without reduced motion (Task 2.1c fix round 1, spec I2)', () => {
  const m = COMPONENTS.find((c) => c.name === 'marquee-motion');
  assert.ok(m, 'a marquee row without reduced motion');
  assert.deepEqual(
    { task: m.task, prototypePath: m.prototypePath, prototypeRoot: m.prototypeRoot, wpPath: m.wpPath, wpRoot: m.wpRoot, landmarks: m.landmarks, motion: m.motion, action: m.action, checks: m.checks },
    { task: '2.1c', prototypePath: '/', prototypeRoot: 'main .fo-marquee', wpPath: '/ishot-fixtures/marquee/', wpRoot: 'main .fo-marquee', landmarks: 'section', motion: true, action: 'marquee-playing', checks: undefined }
  );
  assert.equal(COMPONENTS.find((c) => c.name === 'marquee').motion, undefined, 'the reduced-motion row is kept');
  for (const c of COMPONENTS) if (c.motion !== undefined) assert.equal(typeof c.motion, 'boolean', `${c.name}.motion`);
});

test('actions: marquee-playing waits until the row plays and its toggle shows, then freezes the track at its start', async () => {
  const calls = [];
  let inPage;
  const locator = (sel) => ({ waitFor: async (o) => calls.push(['waitFor', sel, o.state]) });
  await ACTIONS['marquee-playing']({ locator, evaluate: async (fn) => { inPage = fn; calls.push(['evaluate']); } });
  assert.deepEqual(calls, [['waitFor', 'main .fo-marquee:not(.is-paused) .ish-marquee__toggle[aria-label="Pause scrolling categories"]', 'visible'], ['evaluate']]);
  // The in-page step pauses every track animation at time 0 (the capture's freeze stylesheet is not relied on).
  const anim = { paused: false, currentTime: 1234, pause() { this.paused = true; } };
  globalThis.document = { querySelectorAll: (sel) => (sel === 'main .fo-marquee .fo-marquee__track' ? [{ getAnimations: () => [anim] }] : []) };
  try {
    inPage();
  } finally {
    delete globalThis.document;
  }
  assert.deepEqual({ paused: anim.paused, currentTime: anim.currentTime }, { paused: true, currentTime: 0 });
});

test('components: the hero rows (Task 2.2) compare the Home hero on / and the static Creative hero on its fixture', () => {
  const pick = (name) => {
    const c = COMPONENTS.find((x) => x.name === name);
    assert.ok(c, name);
    return { task: c.task, prototypePath: c.prototypePath, prototypeRoot: c.prototypeRoot, wpPath: c.wpPath, wpRoot: c.wpRoot, landmarks: c.landmarks, motion: c.motion, action: c.action, checks: c.checks };
  };
  const base = { task: '2.2', prototypeRoot: 'main .fo-hero', wpRoot: 'main .fo-hero', landmarks: 'hero', motion: undefined, action: undefined, checks: undefined };
  assert.deepEqual(pick('hero'), { ...base, prototypePath: '/', wpPath: '/' });
  assert.deepEqual(pick('hero-static'), { ...base, prototypePath: '/creative-direction', wpPath: '/ishot-fixtures/hero-static/' });
});

test("landmarks: the 'hero' set adds the hero's own parts to the generic component list", () => {
  const specs = componentLandmarksFor('hero');
  const byName = Object.fromEntries(specs.map((l) => [l.name, l]));
  for (const [name, selector] of [
    ['hero-media', '.fo-hero__media'],
    ['hero-body', '.fo-hero__body'],
    ['hero-inner', '.ish-hero__inner'],
    ['hero-row', '.fo-hero__row'],
    ['tagline', '.ish-hero__tagline'],
    ['slide', '.ish-slide'],
    ['cover', '.ish-cover'],
    ['hero-actions', '.ish-actions'],
    ['hero-controls', '.ish-hero__controls'],
    ['dots', '.fo-dots'],
  ]) {
    assert.ok(byName[name], name);
    assert.equal(byName[name].selector, selector, name);
  }
  assert.equal(byName.tagline.text, true);
  assert.equal(byName.slide.all, true);
  assert.equal(byName.cover.all, true);
  assert.ok(specs.slice(0, COMPONENT_LANDMARKS.length).every((l, i) => l === COMPONENT_LANDMARKS[i]), 'the generic list first');
});

test('components: the gallery rows (Task 2.3a) compare recent work on / and the portfolio sections with their fixtures', () => {
  const pick = (name) => {
    const c = COMPONENTS.find((x) => x.name === name);
    assert.ok(c, name);
    return { task: c.task, prototypePath: c.prototypePath, prototypeRoot: c.prototypeRoot, wpPath: c.wpPath, wpRoot: c.wpRoot, landmarks: c.landmarks, motion: c.motion, action: c.action, checks: c.checks };
  };
  const base = { task: '2.3a', landmarks: 'gallery', motion: undefined, action: undefined, checks: undefined };
  const recent = 'main section:has(#recent-title)';
  const gallery = 'main section:has(#gallery-title)';
  assert.deepEqual(pick('recent-work'), { ...base, prototypePath: '/', prototypeRoot: recent, wpPath: '/ishot-fixtures/recent-work/', wpRoot: recent });
  assert.deepEqual(pick('portfolio'), { ...base, prototypePath: '/portfolio', prototypeRoot: gallery, wpPath: '/ishot-fixtures/portfolio/', wpRoot: gallery });
  assert.deepEqual(pick('portfolio-portraits'), { ...base, prototypePath: '/portfolio/portraits', prototypeRoot: gallery, wpPath: '/ishot-fixtures/portfolio-portraits/', wpRoot: gallery });
});

test('components: D19 (Task 3.0a) drops only the control landmark on the two portfolio rows; recent-work keeps none', () => {
  for (const name of ['portfolio', 'portfolio-portraits']) {
    const c = COMPONENTS.find((x) => x.name === name);
    assert.deepEqual(Object.keys(c.exceptions).sort(), ['reason', 'skip'], `${name}: no styles or geometry`);
    assert.deepEqual(c.exceptions.skip, ['control'], name);
    assert.match(c.exceptions.reason, /^D19\./, name);
    assert.match(c.exceptions.reason, /2026-12-16/, name);
    assert.match(c.exceptions.reason, /R-2-11/, name);
  }
  assert.equal(COMPONENTS.find((x) => x.name === 'recent-work').exceptions, undefined);
});

test('compare: D19 passes 14 reference controls against 6 actual, and a chip count mismatch still fails', () => {
  const portfolio = COMPONENTS.find((x) => x.name === 'portfolio');
  const ref = relativeToRoot(probe(), { root: 'r', url: 'u' });
  ref.counts = { ...ref.counts, control: 14, chip: 8 };
  const act = structuredClone(ref);
  act.counts.control = 6;
  const out = compareComponent(portfolio, ref, act);
  assert.deepEqual(out.geometryFailures, []);
  assert.deepEqual(out.styleFailures, []);
  assert.deepEqual(compareComponent({ name: 't' }, ref, act).geometryFailures.map((f) => [f.name, f.field]), [['control', 'count']], 'without the exception it fails');
  act.counts.chip = 7;
  assert.deepEqual(compareComponent(portfolio, ref, act).geometryFailures.map((f) => [f.name, f.field]), [['chip', 'count']]);
});

test("landmarks: the 'gallery' set adds the gallery's own parts to the generic component list", () => {
  const specs = componentLandmarksFor('gallery');
  const byName = Object.fromEntries(specs.map((l) => [l.name, l]));
  for (const [name, selector] of [
    ['heading-row', '.fo-heading__row'],
    ['actions', '.ish-actions'],
    ['filters', '.fo-filters'],
    ['masonry', '.fo-masonry'],
    ['tile-item', '.fo-masonry > li'],
    ['caption', '.ish-tile__cap'],
    ['empty', '.ish-empty'],
    ['count', '.ish-count'],
    ['count-text', '.ish-count p'],
  ]) {
    assert.ok(byName[name], name);
    assert.equal(byName[name].selector, selector, name);
  }
  assert.equal(byName.caption.text, true);
  assert.equal(byName.caption.all, true);
  assert.equal(byName['tile-item'].all, true);
  assert.equal(byName['count-text'].text, true);
  assert.ok(specs.slice(0, COMPONENT_LANDMARKS.length).every((l, i) => l === COMPONENT_LANDMARKS[i]), 'the generic list first');
});

test('components: the lightbox row (Task 2.3b) opens the first tile of recent work on / and on its fixture', () => {
  const c = COMPONENTS.find((x) => x.name === 'lightbox');
  assert.ok(c, 'lightbox');
  assert.deepEqual(
    { task: c.task, prototypePath: c.prototypePath, prototypeRoot: c.prototypeRoot, wpPath: c.wpPath, wpRoot: c.wpRoot, landmarks: c.landmarks, action: c.action, checks: c.checks, exceptions: c.exceptions },
    { task: '2.3b', prototypePath: '/', prototypeRoot: '.fo-lightbox', wpPath: '/ishot-fixtures/recent-work/', wpRoot: '.fo-lightbox', landmarks: 'lightbox', action: 'open-first-tile', checks: undefined, exceptions: undefined }
  );
});

test("landmarks: the 'lightbox' set adds the dialog's parts to the generic component list", () => {
  const specs = componentLandmarksFor('lightbox');
  const byName = Object.fromEntries(specs.map((l) => [l.name, l]));
  for (const [name, selector] of [
    ['lightbox-bar', '.fo-lightbox__bar'],
    ['lightbox-counter', '.fo-lightbox__bar > span'],
    ['lightbox-stage', '.fo-lightbox__stage'],
    ['icon-button', '.fo-icon-btn'],
    ['lightbox-figure', '.ish-lb__figure'],
    ['lightbox-image', '.ish-lb__img'],
    ['lightbox-caption', '.ish-lb__caption'],
  ]) {
    assert.ok(byName[name], name);
    assert.equal(byName[name].selector, selector, name);
  }
  assert.equal(byName['lightbox-counter'].text, true);
  assert.equal(byName['lightbox-caption'].text, true);
  assert.equal(byName['icon-button'].all, true);
  assert.equal(byName['lightbox-image'].required, true, 'the photo must be there when the state is captured');
  assert.ok(specs.slice(0, COMPONENT_LANDMARKS.length).every((l, i) => l === COMPONENT_LANDMARKS[i]), 'the generic list first');
});

test('actions: open-first-tile then waits for the lightbox photo to load', async () => {
  const calls = [];
  const locator = (sel) => ({
    first: () => ({
      click: async () => calls.push(['click', sel]),
      waitFor: async (o) => calls.push(['waitFor', sel, o.state]),
    }),
  });
  await ACTIONS['open-first-tile']({ locator, waitForFunction: async (fn) => calls.push(['waitForFunction', String(fn)]), evaluate: async () => calls.push(['evaluate']) });
  assert.equal(calls[2]?.[0], 'waitForFunction');
  assert.match(calls[2][1], /ish-lb__img/);
  assert.match(calls[2][1], /naturalWidth/);
});

test('components: the Task 2.4a rows compare the services band and explore-the-work on /, and the service details on /services', () => {
  const pick = (name) => {
    const c = COMPONENTS.find((x) => x.name === name);
    assert.ok(c, name);
    return { task: c.task, prototypePath: c.prototypePath, prototypeRoot: c.prototypeRoot, wpPath: c.wpPath, wpRoot: c.wpRoot, landmarks: c.landmarks, motion: c.motion, action: c.action, checks: c.checks, exceptions: c.exceptions };
  };
  const base = { task: '2.4a', landmarks: 'services', motion: undefined, action: undefined, checks: undefined, exceptions: undefined };
  const band = 'main section:has(#services-title)';
  const details = 'main section:has(#details-title)';
  const explore = 'main section:has(#categories-title)';
  assert.deepEqual(pick('services-band'), { ...base, prototypePath: '/', prototypeRoot: band, wpPath: '/ishot-fixtures/services-band/', wpRoot: band });
  assert.deepEqual(pick('service-details'), { ...base, prototypePath: '/services', prototypeRoot: details, wpPath: '/ishot-fixtures/service-details/', wpRoot: details });
  assert.deepEqual(pick('explore-work'), { ...base, prototypePath: '/', prototypeRoot: explore, wpPath: '/ishot-fixtures/explore-work/', wpRoot: explore });
});

test("landmarks: the 'services' set adds the tiles', details' and cards' own parts to the generic component list", () => {
  const specs = componentLandmarksFor('services');
  const byName = Object.fromEntries(specs.map((l) => [l.name, l]));
  for (const [name, selector, text] of [
    ['heading-row', '.fo-heading__row', false],
    ['actions', '.ish-actions', false],
    ['tiles', '.fo-tiles', false],
    ['numeral', '.fo-numeral', false],
    ['tile-icon', '.fo-tile__icon', false],
    ['tile-label', '.fo-tile__label', true],
    ['detail', '.ish-detail', false],
    ['detail-text', '.ish-detail .ish-stack', false],
    ['detail-eyebrow', '.ish-detail__eyebrow', true],
    ['catbar', '.fo-catbar', false],
    ['lead', '.body-lg', true],
    ['grid', '.fo-grid', false],
    ['card-text', '.fo-card__text', true],
  ]) {
    assert.ok(byName[name], name);
    assert.equal(byName[name].selector, selector, name);
    assert.equal(byName[name].text, text, name);
  }
  for (const name of ['actions', 'numeral', 'tile-icon', 'tile-label', 'detail', 'detail-text', 'detail-eyebrow', 'catbar', 'lead', 'card-text']) assert.equal(byName[name].all, true, name);
  assert.ok(specs.slice(0, COMPONENT_LANDMARKS.length).every((l, i) => l === COMPONENT_LANDMARKS[i]), 'the generic list first');
});

test('compare: exceptions.geometry drops only the listed fields of the listed landmark from check A', () => {
  const ref = relativeToRoot(probe(), { root: 'r', url: 'u' });
  const act = relativeToRoot(probe({ rootHeight: 250, childY: 960 }), { root: 'r', url: 'u' });
  act.geometry.find((l) => l.name === 'component-root').width = 640;
  const component = { name: 't', exceptions: { geometry: { 'component-root': ['height'] }, reason: 'test' } };
  assert.deepEqual(
    compareComponent(component, ref, act).geometryFailures.map((f) => [f.name, f.field]),
    [['component-root', 'width'], ['image[0]', 'y']],
    'the root height is not compared; its width and the moved child still fail'
  );
  assert.deepEqual(
    compareComponent({ name: 't' }, ref, act).geometryFailures.map((f) => [f.name, f.field]),
    [['component-root', 'width'], ['component-root', 'height'], ['image[0]', 'y']],
    'without the exception the height fails'
  );
});

test('components: the Task 2.4b row compares the testimonials band on / with its fixture, with the listed placeholder exceptions', () => {
  const c = COMPONENTS.find((x) => x.name === 'testimonials');
  assert.ok(c);
  const root = 'main section:has(#testimonials-title)';
  assert.deepEqual(
    { task: c.task, prototypePath: c.prototypePath, prototypeRoot: c.prototypeRoot, wpPath: c.wpPath, wpRoot: c.wpRoot, landmarks: c.landmarks, motion: c.motion, action: c.action, checks: c.checks },
    { task: '2.4b', prototypePath: '/', prototypeRoot: root, wpPath: '/ishot-fixtures/testimonials/', wpRoot: root, landmarks: 'testimonials', motion: undefined, action: undefined, checks: undefined }
  );
  // Exactly the brief's exceptions (plan R-2-19): the quote colour (C; border only because its 0px none value carries
  // currentColor), the notice and the section height (A).
  assert.deepEqual(c.exceptions.skip, ['notice']);
  assert.deepEqual(c.exceptions.geometry, { 'component-root': ['height'] });
  assert.deepEqual(c.exceptions.styles, { quote: ['color', 'border'], 'quote-caption': ['color', 'border'], avatar: ['color', 'border'], 'quote-meta': ['color', 'border'] });
  assert.match(c.exceptions.reason, /placeholder/i);
  assert.match(c.exceptions.reason, /owner/i);
});

test("landmarks: the 'testimonials' set adds the heading row, nav, track and each quote's parts to the generic list", () => {
  const specs = componentLandmarksFor('testimonials');
  const byName = Object.fromEntries(specs.map((l) => [l.name, l]));
  for (const [name, selector, text, all] of [
    ['heading-row', '.fo-heading__row', false, false],
    ['actions', '.ish-actions', false, false],
    ['icon-button', '.fo-icon-btn', false, true],
    ['track', '.ish-quotes', false, false],
    ['quote-caption', '.fo-quote figcaption', false, true],
    ['avatar', '.fo-avatar', false, true],
    ['quote-meta', '.ish-quote__meta', true, true],
    ['quote-session', '.ish-quote__meta small', true, true],
    ['notice', '.ish-notice', true, false],
  ]) {
    assert.ok(byName[name], name);
    assert.equal(byName[name].selector, selector, name);
    assert.equal(byName[name].text, text, name);
    assert.equal(byName[name].all, all, name);
  }
  assert.ok(specs.slice(0, COMPONENT_LANDMARKS.length).every((l, i) => l === COMPONENT_LANDMARKS[i]), 'the generic list first');
});

test('components: the Task 2.5 rows compare the founder section on / and the Share stack on the article with their fixtures', () => {
  const founder = COMPONENTS.find((x) => x.name === 'founder');
  assert.ok(founder);
  assert.deepEqual(
    { task: founder.task, prototypePath: founder.prototypePath, prototypeRoot: founder.prototypeRoot, wpPath: founder.wpPath, wpRoot: founder.wpRoot, landmarks: founder.landmarks, motion: founder.motion, action: founder.action, checks: founder.checks },
    { task: '2.5', prototypePath: '/', prototypeRoot: 'main section:has(#founder-title)', wpPath: '/ishot-fixtures/founder/', wpRoot: 'main section:has(#founder-title)', landmarks: 'founder', motion: undefined, action: undefined, checks: undefined }
  );
  // Task 3.0a (D34 b): the fixture shows the pending-biography state, as the reference does, so the exception is gone.
  assert.equal(founder.exceptions, undefined);
  const share = COMPONENTS.find((x) => x.name === 'share');
  assert.ok(share);
  const root = 'main .ish-stack:has(> .ish-social)';
  assert.deepEqual(
    { task: share.task, prototypePath: share.prototypePath, prototypeRoot: share.prototypeRoot, wpPath: share.wpPath, wpRoot: share.wpRoot, landmarks: share.landmarks, motion: share.motion, action: share.action, checks: share.checks, exceptions: share.exceptions },
    { task: '2.5', prototypePath: '/journal/what-to-wear-for-your-portrait-session', prototypeRoot: root, wpPath: '/ishot-fixtures/share/', wpRoot: root, landmarks: 'share', motion: undefined, action: undefined, checks: undefined, exceptions: undefined }
  );
});

test("landmarks: the 'founder' and 'share' sets add the parts of each section the generic list does not reach", () => {
  for (const [key, rows] of [
    [
      'founder',
      [
        ['split', '.ish-split', false, false],
        ['text-column', '.ish-stack--lg', false, false],
        ['name-group', '.ish-stack--lg > .ish-stack', false, false],
        ['title-line', '.ish-stack--lg > .ish-stack > .small', true, false],
        ['lead', '.body-lg', true, false],
        ['notice', '.fo-alert', true, false],
      ],
    ],
    [
      'share',
      [
        ['social', '.ish-social', false, false],
        ['icon-button', '.fo-icon-btn', false, true],
        ['status', '[role="status"]', true, false],
      ],
    ],
  ]) {
    const specs = componentLandmarksFor(key);
    const byName = Object.fromEntries(specs.map((l) => [l.name, l]));
    for (const [name, selector, text, all] of rows) {
      assert.ok(byName[name], `${key}.${name}`);
      assert.equal(byName[name].selector, selector, `${key}.${name}`);
      assert.equal(byName[name].text, text, `${key}.${name}`);
      assert.equal(byName[name].all, all, `${key}.${name}`);
    }
    assert.ok(specs.slice(0, COMPONENT_LANDMARKS.length).every((l, i) => l === COMPONENT_LANDMARKS[i]), 'the generic list first');
  }
});

test('components: the Task 3.5b row compares the article text on the real post, with no exception', () => {
  const row = COMPONENTS.find((c) => c.name === 'article-body');
  assert.ok(row);
  const url = '/journal/what-to-wear-for-your-portrait-session';
  assert.deepEqual([row.prototypePath, row.prototypeRoot, row.wpPath, row.wpRoot, row.checks, row.exceptions], [url, 'main .fo-prose', `${url}/`, 'main .fo-prose', undefined, undefined]);
  const names = componentLandmarksFor(row.landmarks).map((l) => l.name);
  assert.equal(new Set(names).size, names.length, 'no landmark name twice');
  for (const name of ['heading', 'quote', 'paragraph', 'list', 'list-item']) assert.ok(names.includes(name), name);
});

test('components: the Task 3.3b row compares the featured concepts on the real Creative direction page', () => {
  const row = COMPONENTS.find((c) => c.name === 'featured-concepts');
  const root = 'main section:has(#concepts-title)';
  assert.deepEqual(
    { task: row.task, prototypePath: row.prototypePath, prototypeRoot: row.prototypeRoot, wpPath: row.wpPath, wpRoot: row.wpRoot, landmarks: row.landmarks },
    { task: '3.3b', prototypePath: '/creative-direction', prototypeRoot: root, wpPath: '/creative-direction/', wpRoot: root, landmarks: 'services' }
  );
  assert.equal(row.checks, undefined, 'geometry and styles (A and C)');
});
