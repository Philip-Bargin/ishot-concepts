// Task 3.3c (R-3-9): the ishot/form-shell submit handler stops the submit and places the server's alert before the
// actions, once; the built module makes no request of any kind.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { onSubmit } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/form-shell/shell.js';

const ALERT = '<div class="fo-alert fo-alert--danger" role="alert"><p>Online enquiries aren\'t switched on yet.</p></div>';

/** A form stub: `data-ishot-failure`, its direct `.ish-actions`, and whether an alert is already its child. */
function stub({ failure = ALERT, actions = true, alert = false } = {}) {
  const inserted = [];
  const actionsEl = { insertAdjacentHTML: (where, html) => inserted.push([where, html]) };
  const form = {
    getAttribute: (name) => (name === 'data-ishot-failure' ? failure : null),
    querySelector: (sel) => {
      if (sel === ':scope > .fo-alert--danger') return alert || inserted.length ? {} : null;
      if (sel === ':scope > .ish-actions') return actions ? actionsEl : null;
      return null;
    },
  };
  let prevented = 0;
  const event = { preventDefault: () => (prevented += 1) };
  return { form, event, inserted, prevented: () => prevented };
}

test('a submit is stopped and the alert goes before the actions', () => {
  const s = stub();
  onSubmit(s.event, s.form);
  assert.equal(s.prevented(), 1);
  assert.deepEqual(s.inserted, [['beforebegin', ALERT]]);
});

test('a second submit keeps the one alert and is still stopped', () => {
  const s = stub();
  onSubmit(s.event, s.form);
  onSubmit(s.event, s.form);
  assert.equal(s.prevented(), 2);
  assert.equal(s.inserted.length, 1);
});

test('no alert markup or no actions row: the submit is still stopped, nothing inserted', () => {
  for (const opts of [{ failure: '' }, { failure: null }, { actions: false }]) {
    const s = stub(opts);
    onSubmit(s.event, s.form);
    assert.equal(s.prevented(), 1, JSON.stringify(opts));
    assert.equal(s.inserted.length, 0, JSON.stringify(opts));
  }
});

test('the built module makes no request', () => {
  const built = readFileSync(new URL('../../wordpress/wp-content/plugins/ishot-blocks/build/blocks/form-shell/view.js', import.meta.url), 'utf8');
  assert.doesNotMatch(built, /\bfetch\b|XMLHttpRequest|sendBeacon|WebSocket|EventSource|\.submit\(|requestSubmit|web3forms/i);
  assert.match(built, /preventDefault/);
});
