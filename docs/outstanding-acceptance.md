# Outstanding acceptance items

This list was recorded on 2026-11-20 after Phase 1 interaction and accessibility verification. None of these items is authorised for implementation yet. Each needs the owner's go-ahead.

## 1. Small accessibility refinements (optional, for a future refinement)

Neither of these is a defect: both pass automated checks and are understandable as they are. Both would make screen-reader output cleaner. Visual design must not change.

| # | Where | Now | Proposed refinement |
|---|---|---|---|
| A1 | Full-screen menu links (`src/components/MenuSheet.jsx`; later the WordPress menu-sheet part) | Accessible names read "01Home", "02About": the decorative index number is part of the link text. | Hide the number from assistive technology (`aria-hidden="true"` on the numeral span), so names read "Home", "About". |
| A2 | Mobile booking bar (`.ish-bookbar` in `src/pages/Book.jsx`; later the booking block) | An unlabelled container with the current selection text and a Continue button, read as "Birthday & portrait, Mon 23 Nov · 09:00, Continue". | Give it a name, for example `role="group"` + `aria-label="Booking summary"`, so screen-reader users know what the text is. Keep it non-landmark, to avoid the nested-landmark issue fixed in `1c85797`. |

## 2. Acceptance checks for the WordPress front end (Phase 3e and later)

The React prototype was verified in headless Chrome only. These checks remain open and must pass on the WordPress front end before launch.

| # | Check | Scope |
|---|---|---|
| B1 | **Real devices** | iOS Safari (current and current − 1) and Android Chrome on a phone; iPad Safari at tablet width. Real touch: menu, lightbox swipe, booking calendar and time slots, the sticky mobile booking bar with the on-screen keyboard open, form auto-fill. |
| B2 | **Screen readers** | VoiceOver (iOS and macOS Safari) and NVDA (Windows, Firefox or Chrome). Check: the menu dialog; carousel announcements and the pause control; lightbox announcements; the booking steps (heading focus on each step, the error summary, the conflict alert and alternatives, the confirmation status); contact form errors and the "not switched on" / sent messages; manage-booking cancel and reschedule notices; the skip link. |
| B3 | **Reduced motion** | With the operating-system "Reduce motion" setting turned on (macOS/iOS/Windows/Android), not just emulated: the hero slideshow starts paused, scroll reveals and image zooms are off, and the menu opens without animation. The prototype was verified through its code path and CSS rules only, because the test browser couldn't emulate the setting. |
| B4 | Keyboard and focus (repeat on WordPress) | The same checks that passed on the prototype: focus trap and return in the menu and lightbox, a visible focus indicator on every stop, the skip link, booking-step heading focus, and focus kept after choosing a conflict alternative (`033f682`). |
| B5 | Automated accessibility (repeat on WordPress) | axe on every template at 375, 768 and 1440, in light and Night: zero violations, as the prototype achieved. |

These belong in the Phase 3e Playwright and axe suite where they can be automated (B4, B5), plus a manual sign-off sheet for B1-B3. See also `docs/phase-3e-integration.md` §6.

## 3. Booking engine: high-priority fixes required before production acceptance

These were found in the independent reviews of the booking "calendar busy" fix (`ea45707`, 2026-11-26) and deferred, by owner decision on 2026-11-28, as separate tasks. Each one blocks production acceptance. An item is marked done only when it has a fix, regression tests that fail on the old code and pass on the new, and a green CI run, all recorded here with commit and run IDs. The recovery checkpoint `refs/checkpoints/booking-busy-part2` (patch in the SDD workspace) is kept until the busy-fix changes have been verified in production use and the checkpoint is no longer needed for recovery.

| # | Priority | Issue | Required outcome | Evidence required | Status |
|---|---|---|---|---|---|
| C1 | **High** | **Privacy erasure can report success while personal data remains.** `src/Privacy/Anonymiser.php` uses the same unchecked-write pattern that `BookingRepository` had before `ea45707`. A deadlock (1213), lock-wait timeout (1205) or lost connection part-way through an erasure can leave personal data in place, while the WordPress eraser still reports the request as done. | Every erasure write is checked. The erasure runs in one checked, all-or-nothing transaction, with reconnect off mid-change, like `BookingRepository`. On a transient failure the eraser reports "not done" (`items_retained` plus a message, so WordPress keeps the request pending) and leaves no partial result. It never reports success with personal data left behind. | Tests that fail on the current code: deadlock, lock-wait and lost connection at each write step (booking rows, events, outbox, links), using the `DeadlockingWpdb` double; one real two-connection lock-wait test; and a test that erasure reports success only after every write commits. Full booking suite and CI green. | Open |
| C2 | **High** | **Public availability requests can trigger unbounded cleanup work.** Every availability read and booking change first runs the lazy expired-hold release (`HoldExpiry::run`) inside the public request. `lapsedHolds()` caps one run at 200 holds, but there is no time budget. Each hold is its own transaction with a lock wait of up to 5 s, plus retries, so 200 contended holds can keep a public request doing database work for minutes. | The cleanup that runs inside a request has a small per-request hold limit and a wall-clock time budget, both filterable, with sensible defaults. The cron sweep keeps the larger batch. Whatever is left goes to the five-minute sweep. Availability stays correct when the budget is used up: expired holds never block a slot, whether or not they have been released yet. | Tests: a backlog larger than the limit is only partly processed in one request, and the rest is processed by the sweep; the time budget stops processing; availability is correct with unreleased expired holds; the response time stays within the budget under lock waits. Full booking suite, ConcurrencyTest and CI green. | Open |

## 4. Business content (separate requirement, owner-supplied)

Tracked in `docs/content-inventory.md`, separately from design and engineering work:
- services, prices, deposits and session lengths;
- opening hours and booking or cancellation policies;
- testimonials, with consent;
- founder bio and photo; the about-page photo;
- vector logo;
- real photography for every category, and **consent from the people shown**;
- hosting, domain and the notification email.

The prototype marks every gap: placeholder frames where photos are missing, "Sample content" notices, a "Prototype" notice on booking, and a contact form that isn't switched on. None of these gaps is a defect.

## 5. Stage 2 section patterns: items for acceptance (recorded 2026-11-29)

From Task 2.1c and its reviews. None of these invents business content.

| # | Item | Current state | What acceptance needs | Status |
|---|---|---|---|---|
| D1 | **Why us photo** | The why-us pattern ships without a photograph. The prototype shows one of the portfolio photos (`redFurSofa`), but the theme cannot bundle studio photos, so the owner picks one from the Media Library after inserting the pattern. Until then the image prints nothing and the split shows only the text column. | An owner-approved photograph, with consent from anyone shown (§4). | Waiting on owner |
| D2 | **Marquee five-minute stop** | Each play stops itself after 5 minutes (WCAG 2.2.2), which is stricter than the prototype. After the stop the button reads "Play" (label and icon), so the visitor can start it again. "Pause" works at any time and cancels the timer. With reduced motion the row stays paused and the button stays hidden, as in the prototype. Without JavaScript the row is paused and the button stays hidden, because it could do nothing. | Keep the pause and play control working before, during and after the stop. Covered by the marquee tests, including pause and replay, and the motion-on visual row. Real screen-reader check: §2 B2. | Done (verify on devices, B2) |
| D3 | **Stats pattern** | Available in the inserter only, with confirmed figures; it isn't placed on any page (decision Q-3). | Stays optional. The owner adds it only with figures they confirm. | Accepted as optional |
| D4 | **Section heading "View all" link** | Ships with the prototype's "View all" text link to the portfolio (Home.jsx). It is already optional: deleting the link text leaves an empty paragraph and an empty action row, and neither is printed. The drawback is that it's on by default. | Planned within the existing scope: a second pattern, "Section heading (no link)", with the same markup and no action row, so the owner picks the variant instead of deleting a link. To be built and tested with the Stage 2 wrap-up, which needs the WordPress test environment. | Planned |
| D5 | **Translatability** | The patterns' default copy (headings, eyebrows and leads taken from the prototype) is written into the block markup, not wrapped in translation functions. Placeholders, the marquee label default and other PHP strings use the `ishot-concept` text domain. | **Implication:** the site is English-only, so visitors see no difference. The owner edits all of this copy in the editor once a pattern is inserted, and inserted text is stored in the page, not the theme, so a translation file would not reach it anyway. Translating the pattern defaults would only matter for a multilingual site or a theme sold to others. **If needed later:** wrap the default strings in `esc_html_e()` in the pattern PHP. This is a mechanical change with no effect on layout. | Documented; no action for an English-only site |
| D6 | **Contact "Notes" control** | In WordPress 6.7, contentOnly hides a child block's sidebar settings, so the contact-details notes are edited from a "Notes" toolbar dropdown. | Check it on the real Contact page in Stage 3. | Carried to Stage 3 |
