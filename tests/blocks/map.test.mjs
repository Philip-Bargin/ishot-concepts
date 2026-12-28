// Q-8 (owner decision 2026-12-21): the ishot/map block loads nothing from Google until "Show map" is pressed; then the
// prototype's embed takes the placeholder's place and gets the focus.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { showMap } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/map/map.js';

const SRC = 'https://www.google.com/maps?q=Monrovia%2C+Liberia&z=12&output=embed';
const PLACE = 'https://www.google.com/maps/search/?api=1&query=Monrovia%2C+Liberia';

/** A map frame stub with its link: what was created, put in the frame and focused. */
function stub({ src = SRC, title = 'Map of Monrovia, Liberia', frame = true, click = {} } = {}) {
  const log = { prevented: 0, children: null, after: null, focused: 0, created: 0 };
  const ownerDocument = {
    createElement: (tag) => {
      log.created += 1;
      return { tag, append(...nodes) { this.children = nodes; }, focus: () => (log.focused += 1) };
    },
  };
  const el = {
    ownerDocument,
    dataset: { ishotMap: src, ishotMapTitle: title, ishotMapLink: 'Open in Google Maps' },
    replaceChildren: (...nodes) => (log.children = nodes),
    after: (...nodes) => (log.after = nodes),
  };
  const link = { href: PLACE, closest: (sel) => (sel === '[data-ishot-map]' && frame ? el : null) };
  const event = { button: 0, preventDefault: () => (log.prevented += 1), ...click };
  return { log, link, event };
}

test('Show map puts the prototype embed in the frame and focuses it', () => {
  const { log, link, event } = stub();
  showMap(event, link);
  assert.equal(log.prevented, 1);
  assert.equal(log.children.length, 1);
  const { tag, src, title, referrerPolicy } = log.children[0];
  assert.deepEqual({ tag, src, title, referrerPolicy }, {
    tag: 'iframe',
    src: SRC,
    title: 'Map of Monrovia, Liberia',
    referrerPolicy: 'strict-origin-when-cross-origin',
  });
  assert.equal(log.focused, 1, 'the pressed link is gone, so focus moves to the map');
});

// Stage 4 review, R-4: a page cannot see that a frame from another site failed to load, so the way to Google Maps stays.
test('after Show map, a link to Google Maps stands below the frame', () => {
  const { log, link, event } = stub();
  showMap(event, link);
  assert.equal(log.after?.length, 1);
  const [line] = log.after;
  assert.deepEqual([line.tag, line.className], ['p', 'small ish-map__link']);
  const [{ tag, href, textContent }] = line.children;
  assert.deepEqual({ tag, href, textContent }, { tag: 'a', href: PLACE, textContent: 'Open in Google Maps' });
});

test('a click meant for a new tab or window follows the link', () => {
  for (const click of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
    const { log, link, event } = stub({ click });
    showMap(event, link);
    assert.deepEqual([log.prevented, log.created], [0, 0], JSON.stringify(click));
  }
});

test('without an address to embed the link is followed', () => {
  for (const opts of [{ src: '' }, { src: undefined, frame: false }]) {
    const { log, link, event } = stub(opts);
    showMap(event, link);
    assert.deepEqual([log.prevented, log.created], [0, 0], JSON.stringify(opts));
  }
});
