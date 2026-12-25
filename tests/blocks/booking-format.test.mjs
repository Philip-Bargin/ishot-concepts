// Phase 3e Task 2: blocks/shared/format.js prints the studio's date and time as written in the string, whatever the
// visitor's own zone, in the prototype's words (src/prototype/bookingMock.js).
import { afterEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import * as mock from '../../src/prototype/bookingMock.js';
import { dateLong, dateShort, duration, money, monthName, range, setFormat, time } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/format.js';

const module_ = new URL('../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/format.js', import.meta.url).href;

afterEach(() => setFormat({}));

test('the same text in Auckland, Los Angeles and Monrovia', () => {
  const code = `
    import { dateLong, dateShort, monthName, time, range } from ${JSON.stringify(module_)};
    const isos = ['2026-12-14', '2026-12-14T00:30:00+00:00', '2026-12-14T23:30:00+00:00', '2027-03-14T02:30:00-05:00'];
    console.log(JSON.stringify({ off: new Date(2026, 11, 14).getTimezoneOffset(), text: isos.map((i) => [dateLong(i), time(i), range(i, i), dateShort(i), monthName(i.slice(0, 7))]) }));`;
  const out = ['Pacific/Auckland', 'America/Los_Angeles', 'Africa/Monrovia'].map((TZ) => {
    const r = spawnSync(process.execPath, ['--input-type=module', '-e', code], { encoding: 'utf8', env: { ...process.env, TZ } });
    assert.equal(r.status, 0, r.stderr);
    return JSON.parse(r.stdout);
  });
  assert.deepEqual(out.map((o) => o.off), [-780, 480, 0], 'the zones were really in force');
  assert.deepEqual(out[0].text, out[2].text);
  assert.deepEqual(out[1].text, out[2].text);
  assert.deepEqual(out[2].text[2], ['Monday 14 December 2026', '23:30', '23:30–23:30', 'Mon 14 Dec', 'December 2026']);
  assert.deepEqual(out[2].text[3].slice(0, 2), ['Sunday 14 March 2027', '02:30']);
});

// Some engines put a comma after the weekday; dateLong never does, like the emails.
test('dateLong and duration read as the prototype\'s', () => {
  for (const iso of ['2026-12-14', '2028-02-29', '2027-01-01']) assert.equal(dateLong(iso), mock.formatDateLong(iso).replace(',', ''));
  for (const min of [30, 60, 90, 120, 480, 485]) assert.equal(duration(min), mock.formatDuration(min));
});

test('dateShort and monthName read as the prototype\'s', () => {
  for (const iso of ['2026-12-14', '2028-02-29', '2027-01-01', '2026-09-05']) {
    assert.equal(dateShort(iso), mock.formatDate(iso).replace(',', ''));
    assert.equal(monthName(iso.slice(0, 7)), mock.formatMonth(mock.fromISO(iso)));
  }
  for (const v of [null, undefined, '', 'soon', '2026-13']) assert.deepEqual([dateShort(v), monthName(v)], ['', ''], String(v));
  setFormat({ locale: 'fr-FR' });
  assert.deepEqual([dateShort('2026-12-14'), monthName('2026-12')], ['lun. 14 déc.', 'décembre 2026']);
});

test('time: from a full date, a local one, or the HH:MM of GET /availability', () => {
  assert.deepEqual(['2026-12-14T09:00:00+00:00', '2026-12-14T09:00', '09:00'].map(time), ['09:00', '09:00', '09:00']);
  assert.equal(range('2026-12-14T09:00:00+00:00', '2026-12-14T10:30:00+00:00'), '09:00–10:30');
});

test('nothing to show is an empty text, never "Invalid Date" or a half range', () => {
  for (const v of [null, undefined, '', 'soon', '2026-13-40', '2026-02-30']) assert.equal(dateLong(v), '', String(v));
  for (const v of [null, undefined, '', '2026-12-14']) assert.equal(time(v), '', String(v));
  assert.equal(range('2026-12-14T09:00:00+00:00', null), '');
  for (const v of [null, undefined, 0, NaN]) assert.equal(duration(v), '', String(v));
});

test('money: code and two decimals, as in the emails', () => {
  assert.equal(money(50, 'USD'), 'USD 50.00');
  assert.equal(money('1250.5', 'LRD'), 'LRD 1,250.50');
});

test('money: a missing or zero amount is never shown, nor an amount without its currency', () => {
  for (const v of [null, undefined, '', ' ', 0, '0', '0.00', 0.004, '0.0049', NaN, 'x', false, [], -5]) assert.equal(money(v, 'USD'), '', JSON.stringify(v));
  for (const c of [null, undefined, '']) assert.equal(money(50, c), '');
});

const UNITS = { hour: '%s Std.', hours: '%s Stdn.', minutes: '%s Min.' };

test('setFormat: dates in the site\'s language, units as translated by PHP', () => {
  setFormat({ locale: 'de-DE', units: UNITS });
  assert.equal(dateLong('2026-12-14T23:30:00+00:00'), 'Montag, 14. Dezember 2026');
  assert.deepEqual([45, 60, 150].map(duration), ['45 Min.', '1 Std.', '2 Stdn. 30 Min.']);
  setFormat({ locale: 'fr-FR' });
  assert.equal(dateLong('2026-12-14'), 'lundi 14 décembre 2026');
  assert.equal(duration(150), '2 hrs 30 min', 'units nobody translated stay English');
});

test('every English site reads as before, whatever its country', () => {
  for (const locale of ['en', 'en-US', 'en-GB', 'en-AU', undefined]) {
    setFormat({ locale });
    assert.equal(dateLong('2026-12-14'), 'Monday 14 December 2026', String(locale));
  }
});

test('the calendar and digits are the emails\', whatever the language; an odd locale falls back', () => {
  setFormat({ locale: 'fa-IR' });
  assert.match(dateLong('2026-12-14'), /2026/);
  setFormat({ locale: 'ar-EG' });
  assert.match(dateLong('2026-12-14'), /14.*2026/);
  // WordPress locales that are not valid language tags: the language alone, then English.
  setFormat({ locale: 'pt-PT-ao90' });
  assert.match(dateLong('2026-12-14'), /dezembro/);
  setFormat({ locale: '!' });
  assert.equal(dateLong('2026-12-14'), 'Monday 14 December 2026');
});
