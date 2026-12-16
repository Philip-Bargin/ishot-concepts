// node --test tests/blocks/gallery-lightbox.test.mjs
// The ishot/project-gallery lightbox's pure helpers (Task 2.3b; Lightbox.jsx and hooks.js useFocusTrap at eafae59).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { announceText, counterText, format, inertTargets, isArrowNavigation, isLateSibling, isDrag, nameText, swipeStep, trapTarget, visibleItems, wrap } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/project-gallery/lightbox.js';

test('format: numbered placeholders from the server’s translated templates, each used as often as it appears', () => {
  assert.equal(format('%1$s / %2$s · %3$s', '01', '06', 'Portraits'), '01 / 06 · Portraits');
  assert.equal(format('%2$s then %1$s, %2$s', 'a', 'b'), 'b then a, b');
  assert.equal(format('no placeholder'), 'no placeholder');
  assert.equal(format('%1$s', '$&'), '$&', 'a value is inserted literally');
});

test('counterText: "NN / NN · label" with two-digit numbers, as Lightbox.jsx', () => {
  assert.equal(counterText('%1$s / %2$s · %3$s', 0, 6, 'Portraits'), '01 / 06 · Portraits');
  assert.equal(counterText('%1$s / %2$s · %3$s', 16, 17, 'Studio'), '17 / 17 · Studio');
  assert.equal(counterText('%1$s / %2$s · %3$s', 99, 120, 'Studio'), '100 / 120 · Studio');
});

test('nameText: the dialog name "{label} photograph, N of M", numbers not padded', () => {
  assert.equal(nameText('%1$s photograph, %2$s of %3$s', 'Portraits', 0, 6), 'Portraits photograph, 1 of 6');
  assert.equal(nameText('%1$s photograph, %2$s of %3$s', 'Reels & films', 5, 6), 'Reels & films photograph, 6 of 6');
});

test('wrap: navigation wraps both ways; a single photo stays put', () => {
  assert.equal(wrap(0, 1, 6), 1);
  assert.equal(wrap(5, 1, 6), 0, 'next after the last is the first');
  assert.equal(wrap(0, -1, 6), 5, 'previous before the first is the last');
  assert.equal(wrap(0, 1, 1), 0);
  assert.equal(wrap(0, -1, 1), 0);
  assert.equal(wrap(0, 1, 0), 0, 'nothing to show: no NaN');
});

test('swipeStep: 50 px or more navigates (left = next, right = previous), less does nothing', () => {
  assert.equal(swipeStep(-50), 1);
  assert.equal(swipeStep(-200), 1);
  assert.equal(swipeStep(50), -1);
  assert.equal(swipeStep(49), 0);
  assert.equal(swipeStep(-49.9), 0);
  assert.equal(swipeStep(0), 0);
  assert.equal(swipeStep(Number.NaN), 0);
});

test('visibleItems: only the tiles currently shown take part (the prototype passes `visible`), in order', () => {
  const items = ['a', 'b', 'c', 'd'];
  assert.deepEqual(visibleItems(items, [false, false, true, true]), { items: ['a', 'b'], positions: [0, 1] });
  assert.deepEqual(visibleItems(items, [false, false, false, false]), { items, positions: [0, 1, 2, 3] });
  assert.deepEqual(visibleItems(items, [true, false, true, false]), { items: ['b', 'd'], positions: [1, 3] });
  assert.deepEqual(visibleItems(['a'], [false, false]), { items: ['a'], positions: [0] }, 'a tile without an item is left out');
});

test('trapTarget: Tab from the last goes to the first, Shift+Tab from the first to the last, otherwise the browser moves', () => {
  const [close, prev, next] = ['close', 'prev', 'next'];
  const list = [close, prev, next];
  assert.equal(trapTarget(list, next, false), close);
  assert.equal(trapTarget(list, close, true), next);
  assert.equal(trapTarget(list, prev, false), null);
  assert.equal(trapTarget(list, prev, true), null);
  assert.equal(trapTarget([close], close, false), close, 'one control: focus stays on it');
  assert.equal(trapTarget([close], close, true), close);
  assert.equal(trapTarget([], close, false), null);
  // D23 (kept in fix round 1 on e2e evidence: a click on the photo focuses <main>, and Tab would leave the dialog).
  assert.equal(trapTarget(list, 'outside', false), close, 'focus outside the dialog is brought back in (forward)');
  assert.equal(trapTarget(list, 'outside', true), next, '(backward)');
});

test('isDrag (fix round 1): a pointer that moved 5 px or more either way was dragged, not clicked', () => {
  assert.equal(isDrag(0, 0), false);
  assert.equal(isDrag(4, -4), false);
  assert.equal(isDrag(5, 0), true);
  assert.equal(isDrag(0, -5), true);
  assert.equal(isDrag(-60, 2), true);
  assert.equal(isDrag(Number.NaN, 0), false);
});

test('isArrowNavigation (fix round 1): ←/→ alone navigate; with Alt, Ctrl or Meta they are the browser’s (Alt+← is Back)', () => {
  assert.equal(isArrowNavigation({ key: 'ArrowRight' }), 1);
  assert.equal(isArrowNavigation({ key: 'ArrowLeft' }), -1);
  assert.equal(isArrowNavigation({ key: 'ArrowLeft', shiftKey: true }), -1);
  for (const mod of ['altKey', 'ctrlKey', 'metaKey']) {
    assert.equal(isArrowNavigation({ key: 'ArrowLeft', [mod]: true }), 0, mod);
    assert.equal(isArrowNavigation({ key: 'ArrowRight', [mod]: true }), 0, mod);
  }
  assert.equal(isArrowNavigation({ key: 'ArrowUp' }), 0);
  assert.equal(isArrowNavigation({ key: 'Tab' }), 0);
});

test('announceText (fix round 1): the live region reads the new name, then the alt text', () => {
  assert.equal(announceText('%1$s photograph, %2$s of %3$s', { label: 'Studio', alt: 'Graduate smiling' }, 1, 6), 'Studio photograph, 2 of 6. Graduate smiling');
  assert.equal(announceText('%1$s photograph, %2$s of %3$s', { label: 'Studio', alt: '' }, 0, 1), 'Studio photograph, 1 of 1');
});

/** A minimal element: a name, element children, a parent and an `inert` attribute (what inertTargets reads). */
function el(name, children = [], inert = false) {
  const node = { name, children, parentElement: null, nodeType: 1, hasAttribute: (a) => a === 'inert' && inert };
  // Node.contains is inclusive: a node contains itself.
  node.contains = (other) => {
    for (let n = other; n; n = n.parentElement) if (n === node) return true;
    return false;
  };
  children.forEach((c) => {
    c.parentElement = node;
  });
  return node;
}

test('inertTargets (Task 2.3c, D27): every sibling of the dialog and of each ancestor up to the root, not the chain itself', () => {
  const dialog = el('dialog');
  const list = el('ul');
  const count = el('count');
  const container = el('container', [list, dialog, count]);
  const heading = el('h2');
  const section = el('section', [heading, container]);
  const main = el('main', [el('other-section'), section]);
  const header = el('header');
  const footer = el('footer');
  const bar = el('wpadminbar');
  const site = el('wp-site-blocks', [header, main, footer]);
  const body = el('body', [el('skip-link'), site, bar]);
  const names = inertTargets(dialog, body).map((n) => n.name);
  assert.deepEqual(names, ['ul', 'count', 'h2', 'other-section', 'header', 'footer', 'skip-link', 'wpadminbar']);
  for (const chain of ['dialog', 'container', 'section', 'main', 'wp-site-blocks', 'body']) {
    assert.ok(!names.includes(chain), `${chain} (the dialog or an ancestor) stays live`);
  }
});

test('inertTargets: an element that is already inert is left alone, so closing never removes the page’s own inert', () => {
  const dialog = el('dialog');
  const already = el('already', [], true);
  const body = el('body', [el('header'), el('main', [dialog, already])]);
  assert.deepEqual(inertTargets(dialog, body).map((n) => n.name), ['header']);
});

test('inertTargets: a dialog outside the root, or no dialog, gives nothing (never inert the whole document)', () => {
  const dialog = el('dialog');
  el('detached', [dialog, el('sibling')]);
  const body = el('body', [el('header')]);
  assert.deepEqual(inertTargets(dialog, body), []);
  assert.deepEqual(inertTargets(null, body), []);
});

test('trapTarget (Task 2.3c, D23): with the dialog itself focused (a click on the photo), Tab goes to the first control, Shift+Tab to the last', () => {
  const list = ['close', 'prev', 'next'];
  assert.equal(trapTarget(list, 'dialog', false), 'close');
  assert.equal(trapTarget(list, 'dialog', true), 'next');
});

test('isLateSibling (Task 2.3c review r1 M1): an element added beside the dialog chain is inerted, never one inside the dialog', () => {
  const dialog = el('dialog', [el('bar'), el('figure', [el('img')])]);
  const main = el('main', [el('section', [dialog])]);
  const body = el('body', [el('header'), main]);
  const add = (parent, node) => {
    parent.children.push(node);
    node.parentElement = parent;
    return node;
  };
  assert.equal(isLateSibling(add(body, el('banner')), dialog, body), true, 'a new body child');
  assert.equal(isLateSibling(add(main, el('late-section')), dialog, body), true, 'a new child of an ancestor');
  assert.equal(isLateSibling(add(dialog, el('dialog-child')), dialog, body), false, 'a direct child of the dialog stays live');
  assert.equal(isLateSibling(add(dialog.children[1], el('new-img')), dialog, body), false, 'a node deeper in the dialog stays live');
  assert.equal(isLateSibling(add(body.children[0], el('header-link')), dialog, body), false, 'inside an already inert sibling: nothing to do');
  assert.equal(isLateSibling(add(body, el('own', [], true)), dialog, body), false, 'already inert');
  assert.equal(isLateSibling({ nodeType: 3, parentElement: body }, dialog, body), false, 'a text node');
  const detached = el('detached');
  assert.equal(isLateSibling(add(el('elsewhere', [el('x')]), detached), dialog, body), false, 'outside the root');
});
