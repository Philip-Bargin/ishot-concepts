// Phase 3e Task 2: blocks/shared/validation.js says exactly what src/lib/validation.js says, plus the message rule (Q-3).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as prototype from '../../src/lib/validation.js';
import { MAX, validate } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/validation.js';

const FIELDS = ['name', 'email', 'enquiry', 'consent'];
const FILLED = { name: 'Ama', email: 'ama@example.com', enquiry: 'Weddings', consent: true };

test('the prototype\'s messages, field by field', () => {
  const cases = [
    { name: '', email: '', enquiry: '', consent: false },
    { name: '   ', email: '  ', enquiry: 'x', consent: true },
    ...['ama', 'ama@', 'ama@example', 'a b@example.com', ' ama@example.com ', 'ama@example.com'].map((email) => ({ ...FILLED, email })),
  ];
  for (const values of cases) assert.deepEqual(validate(values, FIELDS), prototype.validate(values, FIELDS), JSON.stringify(values));
  assert.deepEqual(validate(cases[0], FIELDS), {
    name: 'Enter your name.',
    email: 'Enter your email address.',
    enquiry: 'Choose what your enquiry is about.',
    consent: 'Tick the box so we can reply to you.',
  });
  assert.deepEqual(MAX, prototype.MAX);
});

test('only the asked fields are checked; a missing value counts as empty', () => {
  assert.deepEqual(validate({}, ['name']), { name: 'Enter your name.' });
  assert.deepEqual(validate(FILLED, FIELDS), {});
});

test('message: at least 10 characters, counted without the blanks at either end and as the server counts them', () => {
  const says = (message) => validate({ message }, ['message']).message;
  const text = 'Write at least 10 characters.';
  for (const short of [undefined, '', ' '.repeat(12), '  123456789  ', '😀😀😀😀😀']) assert.equal(says(short), text, JSON.stringify(short));
  for (const long of ['1234567890', '  1234567890  ', '😀'.repeat(10)]) assert.equal(says(long), undefined, JSON.stringify(long));
});

test('translated messages from the page replace the English ones', () => {
  const errors = validate({ name: '', email: 'x', message: '' }, ['name', 'email', 'message'], { name: 'Nom ?', email_format: 'Adresse ?' });
  assert.deepEqual(errors, { name: 'Nom ?', email: 'Adresse ?', message: 'Write at least 10 characters.' });
});

test('a field without a rule is skipped', () => {
  assert.deepEqual(validate({ phone: '', name: '' }, ['phone', 'location', 'constructor', 'name']), { name: 'Enter your name.' });
});
