// Phase 3e Task 2: blocks/shared/calendar.js (the month grid of SlotPicker.jsx, Monday first).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { monthCells, moveDay } from '../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/calendar.js';

const blanks = (cells) => cells.filter((c) => c === null).length;

test('February 2028: a leap month that starts on a Tuesday', () => {
  const cells = monthCells('2028-02', ['2028-02-01', '2028-02-29']);
  assert.equal(cells[0], null);
  assert.deepEqual(cells[1], { iso: '2028-02-01', day: 1, open: true });
  assert.deepEqual(cells[2], { iso: '2028-02-02', day: 2, open: false });
  assert.deepEqual(cells.at(-1), { iso: '2028-02-29', day: 29, open: true });
  assert.deepEqual([cells.length, blanks(cells)], [30, 1]);
});

test('a month that starts on a Sunday has six blanks before it', () => {
  const cells = monthCells('2026-11', []);
  assert.deepEqual([cells.length, blanks(cells), cells[6].iso], [36, 6, '2026-11-01']);
});

test('a month that starts on a Monday has none', () => {
  assert.equal(monthCells('2027-02', [])[0].iso, '2027-02-01');
});

test('only the days the API answered are open', () => {
  assert.deepEqual(monthCells('2026-12', ['2026-12-14', '2027-01-05']).filter((c) => c?.open).map((c) => c.iso), ['2026-12-14']);
});

test('moveDay: arrows by day and week, across months and years', () => {
  assert.equal(moveDay('2026-12-31', 'ArrowRight'), '2027-01-01');
  assert.equal(moveDay('2027-01-01', 'ArrowLeft'), '2026-12-31');
  assert.equal(moveDay('2028-02-25', 'ArrowDown'), '2028-03-03');
  assert.equal(moveDay('2028-03-03', 'ArrowUp'), '2028-02-25');
});

test('moveDay: Home and End are the Monday and the Sunday of the week', () => {
  assert.equal(moveDay('2026-12-16', 'Home'), '2026-12-14');
  assert.equal(moveDay('2026-12-16', 'End'), '2026-12-20');
  assert.equal(moveDay('2026-12-20', 'Home'), '2026-12-14');
  assert.equal(moveDay('2026-12-20', 'End'), '2026-12-20');
  assert.equal(moveDay('2026-12-14', 'Home'), '2026-12-14');
});

test('moveDay: PageUp and PageDown keep the day, or the month\'s last one', () => {
  assert.equal(moveDay('2026-12-14', 'PageDown'), '2027-01-14');
  assert.equal(moveDay('2027-01-31', 'PageDown'), '2027-02-28');
  assert.equal(moveDay('2028-03-31', 'PageUp'), '2028-02-29');
  assert.equal(moveDay('2027-01-14', 'PageUp'), '2026-12-14');
});

test('moveDay: any other key stays', () => {
  assert.equal(moveDay('2026-12-14', 'Enter'), '2026-12-14');
});
