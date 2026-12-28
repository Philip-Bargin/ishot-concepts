// Q-8 (owner decision 2026-12-21): the ishot/map block loads nothing from Google until "Show map" is pressed; then the
// prototype's embed takes the notice's place and gets the focus. Everything else is printed by the server (Map.php).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { showMap } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/map/map.js';

const SRC = 'https://www.google.com/maps?q=Monrovia%2C+Liberia&z=12&output=embed';

/** A map frame stub with its button: what was put in the frame and focused. */
function stub({ src = SRC, frame = true } = {}) {
  const log = { children: null, focused: 0, created: 0 };
  const el = {
    ownerDocument: {
      createElement: (tag) => {
        log.created += 1;
        return { tag, focus: () => (log.focused += 1) };
      },
    },
    dataset: { ishotMap: src, ishotMapTitle: 'Map of Monrovia, Liberia' },
    replaceChildren: (...nodes) => (log.children = nodes),
  };
  return { log, button: { closest: (sel) => (sel === '[data-ishot-map]' && frame ? el : null) } };
}

test('Show map puts the prototype embed in the frame and focuses it', () => {
  const { log, button } = stub();
  showMap(button);
  assert.equal(log.created, 1, 'the map and nothing else');
  assert.equal(log.children.length, 1);
  const { tag, src, title, referrerPolicy } = log.children[0];
  assert.deepEqual({ tag, src, title, referrerPolicy }, {
    tag: 'iframe',
    src: SRC,
    title: 'Map of Monrovia, Liberia',
    referrerPolicy: 'strict-origin-when-cross-origin',
  });
  assert.equal(log.focused, 1, 'the pressed button is gone, so focus moves to the map');
});

test('without an address to embed nothing changes', () => {
  for (const opts of [{ src: '' }, { frame: false }]) {
    const { log, button } = stub(opts);
    showMap(button);
    assert.deepEqual([log.created, log.children], [0, null], JSON.stringify(opts));
  }
});
