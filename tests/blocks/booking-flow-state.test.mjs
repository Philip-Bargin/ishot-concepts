// Phase 3e Task 4: the booking flow's steps without a page (blocks/booking-flow/state.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  CONFIRM, DATE, DETAILS, HINTS, SERVICE, STEPS,
  blockedReason, canContinue, chooseService, chooseSlot, chosenService, detailErrors, nextStep, previousStep, timeRange,
} from '../../wordpress/wp-content/plugins/ishot-booking/blocks/booking-flow/state.js';

const services = [{ id: 5, title: 'Portrait session' }, { id: 8, title: 'Wedding' }];
const details = { name: 'Ada', email: 'ada@example.com', phone: '', location: '', notes: '', consent: true, account: false };
const start = { step: SERVICE, services, service: 0, date: '', time: '', minutes: 0, details: { ...details, name: '', email: '', consent: false } };
const at = (step, changes = {}) => ({ ...start, step, service: 5, date: '2026-12-14', time: '09:00', minutes: 60, details, ...changes });

test('the steps and hints are the prototype\'s', () => {
  assert.deepEqual(STEPS, ['Service', 'Date & time', 'Your details', 'Confirm']);
  assert.deepEqual(HINTS, ['Choose a service to continue.', 'Choose a date, a start time and a finish time to continue.', '', '']);
  assert.deepEqual([SERVICE, DATE, DETAILS, CONFIRM], [0, 1, 2, 3]);
});

test('step 1 needs a service that is offered', () => {
  assert.equal(canContinue(start), false);
  assert.equal(nextStep(start), start);
  assert.equal(blockedReason(start), HINTS[0]);
  assert.equal(canContinue({ ...start, service: 99 }), false);
  const chosen = { ...start, service: 5 };
  assert.equal(blockedReason(chosen), '');
  assert.equal(nextStep(chosen).step, DATE);
});

test('step 2 needs a date, a start and a finish', () => {
  for (const missing of [{ date: '', time: '', minutes: 0 }, { time: '', minutes: 0 }, { minutes: 0 }]) {
    assert.equal(canContinue(at(DATE, missing)), false);
    assert.equal(nextStep(at(DATE, missing)).step, DATE);
    assert.equal(blockedReason(at(DATE, missing)), HINTS[1]);
  }
  assert.equal(nextStep(at(DATE)).step, DETAILS);
});

test('step 3 needs a name, an email address and consent, and gives no hint: the error summary says what is missing', () => {
  for (const [field, value] of [['name', ' '], ['email', 'ada'], ['consent', false]]) {
    const state = at(DETAILS, { details: { ...details, [field]: value } });
    assert.deepEqual(Object.keys(detailErrors(state)), [field]);
    assert.equal(canContinue(state), false);
    assert.equal(nextStep(state), state);
    assert.equal(blockedReason(state), '');
  }
  assert.equal(nextStep(at(DETAILS)).step, CONFIRM);
});

test('the errors are in the given language', () => {
  assert.deepEqual(detailErrors(at(DETAILS, { details: { ...details, name: '' } }), { name: 'Name fehlt.' }), { name: 'Name fehlt.' });
});

test('the hints are in the given language', () => {
  assert.equal(blockedReason(start, ['Bitte wählen.', '', '', '']), 'Bitte wählen.');
});

test('a time lost while the details were filled in: Continue and Back both lead to the dates', () => {
  assert.equal(nextStep(at(DETAILS, { time: '' })).step, DATE);
  assert.equal(previousStep(at(CONFIRM, { time: '' })).step, DATE);
  assert.equal(canContinue(at(CONFIRM, { time: '' })), false);
});

test('Confirm is the last step', () => {
  assert.equal(canContinue(at(CONFIRM)), true);
  assert.equal(nextStep(at(CONFIRM)).step, CONFIRM);
});

test('Back keeps everything, and stops at the first step', () => {
  assert.deepEqual(previousStep(at(CONFIRM)), at(DETAILS));
  assert.deepEqual(previousStep(at(DATE)), at(SERVICE));
  assert.equal(previousStep(start).step, SERVICE);
});

test('another service clears the time and keeps the date; the same one changes nothing', () => {
  assert.deepEqual(chooseService(at(SERVICE), 8), at(SERVICE, { service: 8, time: '', minutes: 0 }));
  const state = at(SERVICE);
  assert.equal(chooseService(state, 5), state);
  assert.equal(chooseService(state, 99), state, 'not offered');
});

test('the picker\'s choice', () => {
  assert.deepEqual(chooseSlot(at(DATE), '2026-12-15', '10:00', 150), at(DATE, { date: '2026-12-15', time: '10:00', minutes: 150 }));
  assert.equal(chosenService(at(DATE)).title, 'Portrait session');
  assert.equal(chosenService(start), undefined);
});

test('the time shown runs to the finish that was chosen', () => {
  assert.equal(timeRange(at(DATE)), '09:00–10:00');
  assert.equal(timeRange(at(DATE, { time: '09:30', minutes: 480 })), '09:30–17:30');
  assert.equal(timeRange(at(DATE, { time: '18:00', minutes: 480 })), '18:00–02:00');
  assert.equal(timeRange(at(DATE, { minutes: 0 })), '09:00', 'no finish yet');
  assert.equal(timeRange(at(DATE, { time: '' })), '');
});

test('nothing is changed in place', () => {
  const state = Object.freeze({ ...at(DATE), details: Object.freeze({ ...details }) });
  for (const change of [nextStep, previousStep, (s) => chooseService(s, 8), (s) => chooseSlot(s, '', '', 0)]) assert.notEqual(change(state), state);
});
