// Task 3.5a (R-3-9): the ishot/form-shell submit handler stops the submit and puts the server's status in the form's
// place; the built module makes no request of any kind.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { onNewsletterSubmit } from '../../wordpress/wp-content/plugins/ishot-blocks/blocks/form-shell/shell.js';

/** A newsletter form stub: its status markup and whether the browser finds the address valid. */
function newsletter({ status = '<p role="status">x</p>', valid = true } = {}) {
  const calls = [];
  const form = {
    getAttribute: (name) => (name === 'data-ishot-status' ? status : null),
    checkValidity: () => valid,
    insertAdjacentHTML: (where, html) => calls.push([where, html]),
    remove: () => calls.push(['remove']),
  };
  return { form, calls, event: { preventDefault: () => calls.push(['prevented']) } };
}

test('newsletter: a valid submit is stopped and the status takes the form\'s place', () => {
  const s = newsletter();
  onNewsletterSubmit(s.event, s.form);
  assert.deepEqual(s.calls, [['prevented'], ['beforebegin', '<p role="status">x</p>'], ['remove']]);
});

test('newsletter: an invalid address or missing status keeps the form, and nothing is sent', () => {
  for (const opts of [{ valid: false }, { status: '' }, { status: null }]) {
    const s = newsletter(opts);
    onNewsletterSubmit(s.event, s.form);
    assert.deepEqual(s.calls, [['prevented']], JSON.stringify(opts));
  }
});

test('the built module makes no request', () => {
  const built = readFileSync(new URL('../../wordpress/wp-content/plugins/ishot-blocks/build/blocks/form-shell/view.js', import.meta.url), 'utf8');
  assert.doesNotMatch(built, /\bfetch\b|XMLHttpRequest|sendBeacon|WebSocket|EventSource|\.submit\(|requestSubmit|web3forms/i);
  assert.match(built, /preventDefault/);
});
