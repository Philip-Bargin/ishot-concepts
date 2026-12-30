// Every difference between the prototype and WordPress in booking-states.spec.mjs, with its reason, for the owner to
// agree to (docs/phase-3e-verification.md). A key is a part and what of it differs; it covers every width and theme.
const NOTICE = 'The prototype\'s own "Prototype." or "Sample content." notice is never printed on the site (Phase 3e plan, Global Constraints).';
const TITLE = `${NOTICE} The title block is shorter by its height.`;
const PRICE = 'Owner decision Q-4: where the studio has entered no price or deposit, the page says that they are to be confirmed.';
const ZONE = 'Times are studio time and say so: a visitor may be in another time zone (Phase 3e plan, Global Constraints).';
const OPEN_TIMES = 'Only free times are shown. The site does not tell visitors which times other people have booked.';
const ACCOUNT = 'The optional "Create an account" box with its help line: the client account of the owner\'s brief (section 7, decision Q-2). The prototype has none.';

const LENGTH = 'Owner decision of 2026-12-30: the client chooses the finish time as well as the start. The prototype\'s sessions have a fixed length.';

const notice = { 'alert: count': NOTICE, 'title-block.height': TITLE };
const aside = { 'term: count': `${PRICE} One more line, "Price".`, 'summary.height': `${PRICE} One more line, "Price", and a longer deposit line.` };
const manage = { ...notice, 'term.height': `${ZONE} "Time" is as tall as its two lines.`, 'summary.height': `${ZONE} One more line under the time.` };
const CANCELLED = 'A cancelled booking has no progress to show: a sentence says that its time is no longer held. The prototype shows the steps, as if they were still to come.';
const cancelled = { ...manage, 'h2: count': CANCELLED, 'timeline: count': CANCELLED };

export const EXPECTED = {
  'book-service': { ...notice, ...aside, 'option.height': `${PRICE} The sentence makes the line under a service longer.` },
  'book-date': { ...notice, ...aside, 'slot: count': OPEN_TIMES, 'help: count': ZONE, 'label: count': LENGTH, 'slots: count': `${LENGTH} A second list, of finish times.`, 'small.width': `${LENGTH} The bar at the bottom shows both times.` },
  'book-details': { ...notice, ...aside, 'small.width': `${LENGTH} The bar at the bottom shows both times.`, 'field: count': ACCOUNT, 'help: count': ACCOUNT },
  'book-details-errors': { ...notice, ...aside, 'small.width': `${LENGTH} The bar at the bottom shows both times.`, 'field: count': ACCOUNT, 'help: count': ACCOUNT },
  'book-confirm': { ...notice, 'term: count': `${PRICE} Lines for both.`, 'summary.height': `${PRICE} ${ZONE}` },
  'book-conflict': { ...notice, 'term: count': `${PRICE} Lines for both.`, 'summary.height': `${PRICE} ${ZONE}` },
  'book-done': {
    'alert.height': 'The ways to pay (bank transfer, mobile money, cash) are left out: the studio has not confirmed them (owner decision Q-5).',
    'button: count': 'One more button, "Change or cancel": it leads to the page that manages this booking.',
    'title-block.height': 'Follows from the two differences above.',
  },
  'manage-awaiting': manage,
  'manage-confirmed': manage,
  'manage-soon': { ...manage, 'help.height': 'The sentence names the day on which online changes closed, and lists every way to reach the studio. The prototype writes "72 hours", which is a setting on the site.' },
  'manage-completed': manage,
  'manage-cancelled': cancelled,
  'manage-reschedule': { ...manage, 'slot: count': OPEN_TIMES, 'help: count': ZONE },
  'manage-cancel': manage,
  'manage-cancelled-now': cancelled,
  'manage-no-link': Object.fromEntries(['h1.height', 'lead.height', 'title-block.height'].map((kind) => [kind, 'Another text: the page takes the private link out of the address, so after a reload it asks for the link in the email again. The prototype has only "This link isn\'t valid", which the site shows for a link that is wrong or has expired.'])),
  account: {
    ...notice,
    'title-block.height': 'One more line, "Sign out": the prototype has no real sign-in (owner decision Q-2).',
    'button: count': '"Sign out", and "Set your password by email" while the address is not verified (owner decision Q-2: guest bookings are shown only after the ownership check).',
    'small: count': ZONE,
  },
};
