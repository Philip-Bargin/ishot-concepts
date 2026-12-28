# Phase 3e: Booking Front End Implementation Plan

> **Status: APPROVED by the owner on 2026-12-24,** all 10 tasks, with Q-1 to Q-6 answered as recommended. Work stops after Task 10. Merging PR #1, staging, production and Stage 5 still need their own approval.

> **Progress, 2026-12-28: all 10 tasks are built and reviewed** (`682c42d` to `58feb5d`). The checkboxes below were not ticked while working; the record is `docs/phase-3e-verification.md`.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Clients can book, manage and review sessions, and send enquiries, on the WordPress site, using the existing `ishot-booking` backend.

**Architecture:** Four dynamic blocks live in the `ishot-booking` plugin: `booking-flow`, `my-bookings`, `manage-booking`, `contact-form`. PHP prints the first state and settings; an Interactivity API script module does the rest over `/wp-json/ishot/v1`. Every booking rule stays on the server; the theme only places the blocks. Decision logic sits in small pure modules tested with `node --test`.

**Tech stack:** PHP 8.1+, WordPress 6.7+, Interactivity API, `@wordpress/scripts` through `scripts/build-blocks.mjs`, PHPUnit in wp-env, Playwright, axe. No new runtime dependency.

**Spec:** the owner's brief of 2026-12-24 (sections 7 and 8), `docs/phase-3e-integration.md` (REST contract), and the prototype at `eafae59`: `src/pages/{Book,Account,ManageBooking,Contact}.jsx`, `src/components/SlotPicker.jsx`, `src/lib/validation.js`.

## Global Constraints

- Work and push only on `redesign/wp-phase-3b-3c`. No merge of PR #1, no deployment, no Stage 5.
- No online payment. Deposits are offline: written instructions and a status.
- No booking rule in the theme or in JavaScript: no opening hours, lead time, buffers, cut-offs or price arithmetic. The browser shows what the API answers.
- Look, copy and element ids follow the prototype. Its "Prototype." notices and sample data are never printed. A difference needs a recorded reason and the owner's agreement.
- The manage token is never in a URL path, query, log line, `localStorage`, `sessionStorage`, cookie, analytics call or DOM attribute.
- All text is translatable (`ishot-booking`). Times are studio time (`wp_timezone()`), whatever the visitor's own zone, and labelled as such.
- PHPCS and PHPStan level 6 stay clean; `build:blocks:check` stays clean; every existing test stays green, `ConcurrencyTest`, `HoldSweepConcurrencyTest` and `RealLockWaitTest` included.
- WCAG 2.2 AA. Every screen at 375, 768 and 1440 px, light and Night.
- One commit per task, with its tests. Each task gets a specification review and a code-quality review by fresh reviewers before the next starts.

## Review Focus

| Condition | What a person should see | Test in |
|---|---|---|
| The reply to "Send request" is lost on a weak mobile connection and the client presses again | One booking. The retry gets 200 `replayed`, which carries no token, so the screen says the request was received and the email has the link | Task 5 |
| The visitor's phone is in another time zone, or the studio day has already changed | The studio's date and time everywhere; no off-by-one day | Tasks 2, 4 |
| The page stays open for hours: the nonce is old, or the chosen time has gone | A clear message, the details kept, focus on the message | Tasks 5, 7 |
| Two tabs: the booking is cancelled in one and rescheduled in the other | "This booking was just updated", then the current state | Task 6 |
| A host or security plugin answers 403, 429 or 503 with an HTML page | "This may not have been saved", never success, no script error | Task 2 |

## What the backend lacks today

Found by reading the code against the prototype. All are small additions to existing classes, in Task 1.

| # | Gap | Why the screens need it |
|---|---|---|
| G-1 | No way to know which days are open. `/availability` answers one day at a time | The month calendar disables closed days (up to 31 requests per month otherwise) |
| G-2 | No reference in any client response; emails show `#123` | The success, manage and list screens show the reference |
| G-3 | `/manage` returns the deposit amount and status, not the instructions or currency | The "Deposit needed" box |
| G-4 | `/me/bookings` items have no way to open a booking: only the token's hash is stored | The "Manage" button in My bookings |
| G-5 | `Enquiries::store()` ignores a failed insert, so the form would say "sent" when nothing was saved | Honest contact form |
| G-6 | `POST /contact` needs a message of 10+ characters and has no preferred date; the prototype's message is optional and it asks for a date | Contact form parity |
| G-7 | `POST /contact` has no duplicate protection | Safe "Try again" |
| G-8 | `/me/bookings` counts a session as past from its start time, and lists cancelled ones as upcoming | The prototype's two lists |
| G-9 | `/me/bookings` and a replayed `POST /bookings` show a lapsed request as `requested` until the clean-up runs (found by the C2 review) | The status shown must be true |

## Decisions (all approved by the owner, 2026-12-24)

| # | Question | Recommendation |
|---|---|---|
| Q-1 | Let signed-in clients cancel and reschedule from My bookings (G-4)? | **Yes**, through `/me/bookings/{id}`, using the same `ClientBookings` rules as the emailed link |
| Q-2 | Sign-in screen | **WordPress's own** `wp-login.php` with a return to My bookings. A custom login form adds security risk for little gain |
| Q-3 | Contact message | **Required, 10+ characters**, as the API has it: an enquiry with no message helps nobody. A small change from the prototype |
| Q-4 | Show price and deposit in the booking flow? | **Only when the studio has entered them** ("From US$…", "Deposit US$…"); otherwise the prototype's "Instructions by email" |
| Q-5 | Deposit instructions on the manage page as well as in the email? | **Yes**, to the link's holder only, while the deposit is due |
| Q-6 | Newsletter form on the Journal | **Leave as it is** ("not switched on"). It needs a mailing service and its own consent text |

Business content the studio must supply before staging acceptance: session lengths, buffers, prices and deposits per service, opening hours, deposit instructions, cancellation policy, privacy notice.

## File Structure

```
wordpress/wp-content/plugins/ishot-booking/
  blocks/{booking-flow,my-bookings,manage-booking,contact-form}/
      block.json  index.js (editor preview)  render.php  view.js (store)
  blocks/shared/          no block.json; imported by the four view.js files
      api.js              fetch wrapper: every answer becomes one of the outcomes below
      calendar.js         month cells, moving by keyboard
      format.js           studio dates, times, durations, money
      validation.js       the prototype's rules and messages
      focus.js            move focus, announce
  build/blocks/           committed build
  src/Frontend/Blocks.php        registers the blocks and their settings
  src/Frontend/FormMarkup.php    field, error summary and alert markup shared by the forms
  src/Rest/ClientBookingPresenter.php   the client's view of a booking, one shape for all routes
wordpress/wp-content/themes/ishot-concept/templates/page-{book,account,manage-booking}.html, patterns/contact.php
tests/blocks/booking-*.test.mjs   tests/e2e/booking-*.spec.mjs
```

Dependencies: 1 → 2 → 3 → 4 → 5; 6 needs 3 and 5's alert patterns; 7 needs 6; 8 needs 2 only; 9 needs all; 10 needs 9.

---

### Task 1: Backend additions (G-1 to G-9) *(M)*

**Depends on:** C1 and C2 accepted; Q-1, Q-3 and Q-5 answered.

**Files:** Create `src/Rest/ClientBookingPresenter.php`. Modify `src/Rest/{PublicController,ClientController,MyBookingsController,ContactController}.php`, `src/Application/{BookingRequests,ClientBookings}.php`, `src/Contact/Enquiries.php`, `src/Persistence/{BookingRepository,Schema}.php` (version 6), `src/Privacy/PersonalData.php`, `README.md`, `docs/phase-3e-integration.md`. Test: `tests/Integration/{OpenDaysTest,MyBookingChangeTest}.php`, additions to `RestBookingsTest`, `RestClientTest`, `ContactTest`, `PrivacyTest`.

**Interfaces (produced):**
- `GET /availability/month?service=ID&month=YYYY-MM` → `{month, today, first_month, last_month, open: ["YYYY-MM-DD", …]}`. `open` lists the days with at least one free start. It uses `Availability::startTimes()` with **one** `lockedUnits()` read for the month. `Cache-Control: no-store`. 400 for a bad month, 422 `ishot_unknown_service`.
- `BookingRequests::openDays( Service $service, string $month, DateTimeImmutable $now ): array`
- `ClientBookingPresenter::present( array $row, ClientBookings $bookings, DateTimeImmutable $now ): array`: today's `/manage` fields plus `reference` (`"#123"`, as `Renderer` prints it) and `deposit: {amount, currency, status, instructions}`. `instructions` is a string only while the status is `pending_deposit`, else null.
- `POST /bookings` 200 and 201 add `reference`.
- `GET /me/bookings/{id}` and `PATCH /me/bookings/{id}` (same body as `/manage`): permission `MyBookingsController::canRead`; another person's booking gives 404, never 403.
- `ClientBookings::findOwned( int $id, int $user_id, ?string $verified_email, DateTimeImmutable $now ): ?array`: the ownership rule of `search()`, moved into one shared method.
- `POST /contact` accepts `date` (`YYYY-MM-DD`, optional) and an `Idempotency-Key`; 503 `ishot_not_saved` when the insert fails. Schema 6 adds `preferred_date date NULL` and `idempotency_key varchar(64) NULL UNIQUE` to enquiries.
- Every client answer passes the row through `HoldExpiry::current()`, so a lapsed request reads `expired`, and `when` treats it as past.
- `when=upcoming`: `end_utc >= now` and status `requested`, `pending_deposit` or `confirmed`. `when=past`: everything else.

**Steps:**
- [ ] Write the failing tests:
  - `test_open_days_match_startTimes_for_every_day_of_the_month`: compares each day with `startTimes()`; covers a closed weekday, an exception, a fully booked day, lead time and horizon.
  - `test_a_month_reads_the_locks_once`: counts queries on the lock table; expects 1.
  - `test_reference_matches_the_email`; `test_instructions_only_while_the_deposit_is_due`; `test_a_forwarded_link_shows_no_email_or_phone`.
  - `test_client_reschedules_own_booking` and `test_client_cancels_own_booking`; the cut-off gives 422; a clash gives 409 with alternatives.
  - `test_another_clients_booking_is_404`; `test_unverified_email_owns_nothing`; `test_staff_account_is_403`; `test_cookie_without_nonce_is_401`.
  - `test_contact_failed_insert_is_503`, `test_contact_same_key_is_stored_once`, `test_preferred_date_is_exported_and_erased`.
  - `test_lapsed_request_reads_expired_before_the_sweep`, in the list and in a replayed request.
  - `test_cancelled_future_booking_is_past`; `test_session_in_progress_is_upcoming`.
- [ ] Run them; each fails because the route, field or check is missing.
- [ ] Implement. Give `/availability` and `/availability/month` a shared read limit (`RateLimiter( 'read', 120, 10 * MINUTE_IN_SECONDS )`, filter `ishot_booking_read_rate_limit`).
- [ ] Full booking suite, PHPCS, PHPStan. Expected: green.
- [ ] Commit `Booking API: open days, reference, deposit instructions, own-booking changes, checked enquiries`.

**Review:** specification, code quality, and a security review of ownership and information leakage.
**Done when:** the tests pass, the old route tests are unchanged except for added fields, and the contract document matches the code.

### Task 2: Block scaffolding and shared modules *(M)*

**Depends on:** Task 1.

**Files:** Create `blocks/shared/*.js`, `src/Frontend/{Blocks,FormMarkup}.php`. Modify `scripts/build-blocks.mjs:44` (third default package), `src/Plugin.php`, `.github/workflows/ci.yml` (covered by the existing check step), `tools/qa` paths. Test: `tests/blocks/booking-{api,calendar,format,validation}.test.mjs`, `tests/Integration/BookingBlocksTest.php`.

**Interfaces (produced):**
- `request( path, { method, body, headers, nonce, timeoutMs = 20000 } ): Promise<Outcome>`, never throws. `Outcome.kind`: `ok | invalid (400) | signin (401) | forbidden (403) | gone (404) | conflict (409 with alternatives) | stale (409 ishot_stale) | refused (422) | limited (429) | busy (503 ishot_busy) | unknown`. `unknown` covers network loss, timeout, any non-JSON body and any other 5xx: "may or may not be saved". Fields: `data, message, alternatives, retryAfter, status`.
- `newKey(): string`: 32 hex characters from `crypto.getRandomValues`.
- `monthCells( 'YYYY-MM', open: string[] ): Cell[]`; `moveDay( iso, key ): iso` for arrows, Home, End, PageUp and PageDown.
- `dateLong( iso )`, `time( iso )`, `range( start, end )`, `duration( min )`, `money( amount, currency )`: read the date and offset in the string itself, never the browser's zone.
- `validate( values, fields ): Record<string,string>`: the messages of `src/lib/validation.js`, plus `message: "Write at least 10 characters."`
- `Blocks::register(): void`; `Blocks::settings(): array` with `rest`, `nonce` (signed-in only), `timezoneLabel`, `whatsapp`, `email`, `phone`, `privacyUrl`, `loginUrl`.

**Steps:**
- [ ] Failing node tests: one case per outcome kind, including an HTML 503, an HTML 403, an empty 200 and a timeout; `monthCells` for February 2028 and for a month that starts on Sunday; formatting under `TZ=Pacific/Auckland` and `TZ=America/Los_Angeles` gives the same text; validation parity with the prototype's messages.
- [ ] Failing PHP tests: four blocks registered; `apiVersion` 3; view modules only on pages that contain the block; no nonce printed for guests.
- [ ] Implement, build, run. Expected: green, `build:blocks:check` clean.
- [ ] Commit `Booking blocks: build, registration and shared modules`.

**Review:** specification; code quality.
**Done when:** four empty blocks can be inserted in the editor and the shared modules are fully tested.

### Task 3: Slot picker (calendar and times) *(M)*

**Depends on:** Tasks 1 and 2.

**Files:** Create `blocks/shared/slot-picker.js`, `src/Frontend/SlotPicker.php`. Test: `tests/Integration/SlotPickerTest.php`, `tests/blocks/booking-slot-picker.test.mjs`, `tests/e2e/booking-slots.spec.mjs`.

**Interfaces:**
- Consumes `request`, `monthCells`, `moveDay`, `dateLong`.
- Produces `SlotPicker::markup( string $id_prefix ): string` with the `SlotPicker.jsx` structure and classes, and `slotPicker( { serviceId, exclude } )` with the state `{ month, open, date, times, time, status }`; `status` is `idle | loading | ready | empty | error`. `exclude` is the client's current start when rescheduling.

**Requirements:**
- A month loads when shown and is kept for 60 s. A late answer for an earlier choice is ignored (request counter).
- Previous and Next stop at `first_month` and `last_month`. Closed days are `disabled`.
- One tab stop for the calendar grid; arrow keys move between open days.
- "Start times on {date}" is announced politely when times arrive; "Loading times" only after 400 ms.
- No free times: "No times left on this day. Try another date." Failure: a message and "Try again"; the chosen date stays.
- Booked times: the API lists only free ones, so none is shown struck through. This differs from the prototype on purpose: showing booked times would tell visitors how busy the studio is. *(Recorded exception.)*

**Steps:**
- [ ] Failing tests: `ignores_a_late_answer`, `keeps_the_date_after_an_error`, `arrow_keys_skip_closed_days`; e2e: choose a day by keyboard only; the visitor's zone set to `Pacific/Auckland` still shows the studio's day.
- [ ] Implement; run; axe with 0 violations in the loading, ready, empty and error states.
- [ ] Commit `Booking: slot picker`.

**Review:** specification; code quality; accessibility.
**Done when:** the picker works alone on a test page with pointer, touch and keyboard.

### Task 4: Booking flow, steps 1 to 3 *(M)*

**Depends on:** Task 3; Q-4.

**Files:** Create `blocks/booking-flow/*`. Modify `templates/page-book.html` (block in place of the notice). Test: `tests/Integration/BookingFlowBlockTest.php`, `tests/blocks/booking-flow-state.test.mjs`, `tests/e2e/booking-flow.spec.mjs`.

**Interfaces (produced):** `nextStep( state ): state`, `canContinue( state ): boolean`, `blockedReason( state ): string` in `blocks/booking-flow/state.js`; the step names and hints of `Book.jsx`.

**Requirements:**
- PHP prints the services from `ServiceCatalog::allBookable()`, so step 1 is readable without a request.
- `?service=ID` starts at step 2. An unknown or non-bookable id starts at step 1 with "That service can't be booked online. Choose another, or contact us." (R-2-16).
- No bookable service: a contact message in place of the steps.
- Changing the service clears the time and keeps the date.
- Each step change moves focus to the step's heading. The error summary takes focus on Continue and links to the fields. Errors appear on blur and on Continue, never while typing.
- Signed-in client: name and email filled in and editable. Guest: "Create an account" checkbox, unticked; consent links to the privacy page when there is one.
- Summary at the side, sticky bar on phones: neither covers the focused field.
- Without JavaScript: a message with phone, WhatsApp and email.
- Nothing typed is stored in the browser.

**Steps:**
- [ ] Failing tests: state functions; PHP markup against the prototype's ids and classes; `test_unbookable_service_id`; `test_no_services`; e2e for the keyboard path, the error summary, Back keeping values, and 375 px with the bar.
- [ ] Implement; run; axe on every step.
- [ ] Commit `Booking flow: service, time and details`.

**Review:** specification; code quality; accessibility.
**Done when:** a visitor reaches Confirm with valid details in all three engines.

### Task 5: Send, hold, conflict, retry and success *(M)*

**Depends on:** Task 4.

**Files:** Create `blocks/booking-flow/submit.js`, `src/Frontend/BookingIcs.php`. Modify `blocks/booking-flow/{state,view}.js`, `render.php`, `src/Rest/ClientController.php`. Test: `tests/blocks/booking-submit.test.mjs`, `tests/Integration/ManageIcsTest.php`, `tests/e2e/booking-submit.spec.mjs`.

**Interfaces (produced):**
- `GET /manage/calendar.ics`: token in the header, body from the existing `Calendar\Ics`; downloaded through a Blob URL. No second ICS writer in JavaScript.
- `submitBooking( state, deps ): Promise<state>`.

**Behaviour:**

| Answer | Screen |
|---|---|
| 201 | "Request received", reference, date and time, how long the time is held, what happens next, calendar file, WhatsApp, manage link |
| 200 `replayed` | The same without the manage link: "Your link is in the email we sent you" |
| 409 `ishot_slot_taken` | The prototype's alert with the alternatives as buttons; details kept; focus on the alert, then on the step heading after a choice |
| 422 | The server's message, back on the date step |
| 400 | The field errors from `data.params` |
| 429 | "Too many requests. Please wait a few minutes", button enabled again after 30 s |
| 503 `ishot_busy` | "The calendar is busy right now. Nothing was changed.", "Try again" after `retry_after` seconds |
| `unknown` | "We couldn't confirm that your request arrived. Try again: you won't be booked twice." |

- The same `Idempotency-Key` is used until the service, time or any detail changes; then a new one. No automatic retry.
- The button ignores a second press while sending (`aria-busy`).
- `account` set to `check_email` or `not_created` shows the one neutral sentence of the contract.
- The hold's end is shown from `hold_expires_at`, added to the 201 and 200 answers.
- The token stays in the module's memory, only to build the link's `href` and to fetch the calendar file.

**Steps:**
- [ ] Failing tests: one per row; `same_key_on_retry`, `new_key_after_a_change`; e2e with a dropped reply (Playwright `route.abort` after the server has answered) leaves exactly one booking; two browser contexts racing for one time: one success, one conflict that then books an alternative; the token is in no request URL, storage or console line.
- [ ] Implement; run; `ConcurrencyTest` and `HoldSweepConcurrencyTest` still pass.
- [ ] Commit `Booking flow: send, conflict, retry and success`.

**Review:** specification; code quality; security (token and duplicates).
**Done when:** every row is shown by a test, and the email in Mailpit has the same reference, time and link.

### Task 6: Manage booking page *(M)*

**Depends on:** Tasks 3 and 5; Q-5.

**Files:** Create `blocks/manage-booking/*`, `blocks/shared/manage-panel.js`, `src/Frontend/ManagePanel.php`. Modify `templates/page-manage-booking.html`. Test: `tests/Integration/ManageBookingBlockTest.php`, `tests/blocks/booking-manage.test.mjs`, `tests/e2e/booking-manage.spec.mjs` (replaces the manage part of `booking-shells.spec.mjs`).

**Interfaces (produced):** `managePanel( { load, change } )`: `load(): Promise<Outcome>`, `change( body ): Promise<Outcome>`; the panel knows nothing about tokens. `takeToken( location, history ): string | null`, matching `/^#token=([0-9a-f]{64})$/`.

**Requirements:**
- `takeToken` runs before the first request and clears the hash at once, also when the token is malformed. A reload then shows "Open the link in your email again".
- **Status display:**

| Status | Shown |
|---|---|
| `requested` | Request received; held until … |
| `pending_deposit` | "Deposit needed to confirm": amount, instructions, reference, held until … |
| `confirmed` | Confirmed; deposit received or not required |
| `completed`, `cancelled`, `expired`, `no_show` | Closed, no buttons; `expired` offers "Book again" |

- Buttons follow `can_cancel` and `can_reschedule`; when false, the reason uses `change_deadline` and the studio's phone.
- Cancelling asks first, with focus on the question. Rescheduling reuses the slot picker with the current time excluded.
- 404: the prototype's "This link isn't valid", the same for unknown and expired. `stale` and a 422 after `unknown`: reload and show the current state.
- Deposit instructions are printed as text with line breaks, never as HTML.
- Existing emails and calendar updates are sent by the backend; the page sends none.
- The page loads nothing from another origin.

**Steps:**
- [ ] Failing tests: each status; each answer for cancel and reschedule; `takeToken` cases; two tabs; e2e: the hash is gone after load, the token is in no URL, storage or `Referer`, Back does not bring it back, an injected third-party script is blocked with one CSP violation; Mailpit has one email per change.
- [ ] Implement; run; axe on every state.
- [ ] Commit `Manage booking page`.

**Review:** specification; code quality; a separate security review of the token's path.
**Done when:** the guest journey of the contract §6 passes from the emailed link.

### Task 7: My bookings and client account *(M)*

**Depends on:** Task 6; Q-1, Q-2.

**Files:** Create `blocks/my-bookings/*`, `src/Frontend/AccountPage.php`. Modify `templates/page-account.html`, `src/Accounts/ClientAccounts.php`, `src/Plugin.php`. Test: `tests/Integration/{MyBookingsBlockTest,AccountPageTest}.php`, `tests/e2e/booking-account.spec.mjs`.

**Interfaces:** consumes `managePanel` with `/me/bookings/{id}` and the nonce. Produces `AccountPage::redirectAfterLogin( string $to, string $requested, WP_User|WP_Error $user ): string` (filter `login_redirect`, clients only) and `AccountPage::noStore(): void` (private, no-store headers on the page).

**Requirements:**
- Signed out: what an account gives, "Sign in" (returns here), "Set or reset your password", "Book a session". Signed in as staff: a link to the dashboard.
- Signed in: "Signed in as {name} ({email})", Upcoming and Past & cancelled, 10 per page with "Load more" (focus on the first new item), "Sign out".
- `#booking-{id}` opens that booking in the panel. An id is not a secret; the server checks the owner.
- The guest rule is explained in one sentence: earlier guest bookings appear once the password has been set from an emailed link.
- Clients who open `wp-admin` are sent to My bookings and see no admin bar. `admin-ajax.php` and `admin-post.php` are left alone.
- An expired nonce (403 `rest_cookie_invalid_nonce`): "Please reload the page", with a button.
- The page must never be cached; the README lists the cache exclusions.

**Steps:**
- [ ] Failing tests: signed out, client, staff, unverified client; client A cannot read or change client B's booking through any parameter; sign-out leaves nothing readable with Back; e2e: a guest books with "Create an account", sets the password from Mailpit, signs in, sees the booking, reschedules it.
- [ ] Implement; run; axe.
- [ ] Commit `My bookings`.

**Review:** specification; code quality; security (ownership, redirects, caching).
**Done when:** the account journey of the contract §6 passes.

### Task 8: Contact and enquiry form *(S)*

**Depends on:** Tasks 1 and 2 (can run beside Tasks 3 to 7); Q-3.

**Files:** Create `blocks/contact-form/*`. Modify `patterns/contact.php` and the dev Contact page through `wp ishot-theme setup`; keep `ishot/form-shell` for the newsletter only. Test: `tests/Integration/ContactFormBlockTest.php`, `tests/e2e/contact.spec.mjs`.

**Requirements:**
- The prototype's fields, ids, help texts and order. Enquiry types come from the published services, then "General question", moved from `FormShell::options()`.
- 202: "Message sent." and "Send another message". 400: field errors. 429 and 503: the message, with the studio's email; the text stays.
- Honeypot `website`; the same key until the content changes.
- Without JavaScript: phone, WhatsApp and email. No unprotected POST handler is added.
- If iShot Booking is off, the block is absent and the page still shows the contact details.

**Steps:**
- [ ] Failing tests for each answer, the honeypot and no-JS; e2e: the enquiry reaches Mailpit with the right `Reply-To`; a failed insert never shows "Message sent."
- [ ] Implement; run; visual comparison of the Contact page.
- [ ] Commit `Contact form`.

**Review:** specification; code quality.
**Done when:** an enquiry shows in wp-admin and in the studio's inbox (Mailpit).

### Task 9: Editor, visual and accessibility gate *(M)*

**Depends on:** Tasks 4 to 8.

**Files:** Modify `tests/visual/{routes,landmarks,scope}.mjs` (full scope for `book`, `account`, `manage-booking`), `tests/visual/a11y.spec.mjs`, `tests/e2e/site-editor.spec.mjs`. Create `src/Dev/BookingScreenFixtures.php` (guarded by `DevGuard`), `docs/phase-3e-evidence/`.

**Requirements:**
- **Fixtures:** one booking per status, a full day, a client account; never on production.
- **Visual:** the four pages and each main state against the prototype at 375, 768 and 1440 px, light and Night. States: steps 1 to 4, conflict, success, each manage status, reschedule, cancel, signed out, empty list. The footer exception for the shells is removed. Every remaining difference has a reason for the owner to agree to.
- **Site Editor:** the four blocks insert, move and save without a validation error; the preview shows sample states and never calls a client route; an editor-role user cannot break the locked sections.
- **Accessibility:** axe on every state with 0 violations; keyboard-only run of the whole journey; focus never lost to `body`; status messages announced once; 200% text and 320 px reflow; reduced motion.
- **Browsers:** Chromium, Firefox and WebKit. A failure counts as a site defect until a trace or a minimal page shows otherwise; that evidence goes in the report.
- **Performance:** the booking scripts load only on their own pages; page weight and Lighthouse before and after are recorded.

**Steps:**
- [ ] Add fixtures and routes; run `test:visual:wp`, `test:a11y:wp`, `test:e2e` in three engines, `test:php`, `test:blocks`, `test:theme`, `test:scripts`, `build`, `build:blocks:check`, `qa`.
- [ ] Fix defects in the task that owns them, each with a test.
- [ ] Commit `Phase 3e gate: visual, accessibility and browser evidence`.

**Review:** an independent whole-phase technical review and a security review (OWASP ASVS level 1 headings: authentication, session, access control, validation, data protection).
**Done when:** all suites and CI are green, with no open Critical or Important finding.

### Task 10: Staging acceptance pack and review checkpoint *(S)*

**Depends on:** Task 9.

**Files:** Create `docs/phase-3e-verification.md`, `docs/phase-3e-staging-acceptance.md`. Modify `docs/outstanding-acceptance.md`, `docs/accessibility-signoff.md`, `docs/phase-3e-integration.md`.

**Staging script (run by people, after a separately approved staging deployment):**
1. Guest books; staff confirm the deposit; client reschedules by link, then cancels. Each email arrives in a real inbox with a working calendar file.
2. Two phones request the same time.
3. A hold is left to lapse: the time is free at once, the email arrives within about six minutes.
4. Account journey; enquiry journey.
5. Real cache and security plugins on: `/book/`, `/account/`, `/manage-booking/` and `/wp-json/ishot/` are not cached and not blocked.
6. System cron runs every minute; `wp cron event list` is healthy.
7. Rate limits see the visitor's real address behind the host's proxy (`ishot_booking_client_ip`).
8. Real devices, screen readers and reduced motion (B1 to B3), including the on-screen keyboard over the booking bar.
9. Lighthouse: performance 90+, SEO 95+ on staging.

**Steps:**
- [ ] Write both documents from the evidence; update the register.
- [ ] Push; confirm CI is green.
- [ ] Commit `Phase 3e: verification report and staging acceptance script`.

**Review checkpoint: stop here.** The owner reviews the report, the visual comparison and the running site. Staging deployment, Stage 5, merging PR #1 and production each need their own approval.

---

## Security summary

| Risk | Answer | Task |
|---|---|---|
| Changing someone else's booking | The token (256 bits, hash stored) or the signed-in owner; the server checks on every request | 1, 6, 7 |
| Cross-site request forgery | Signed-in routes need the REST nonce. Token routes need a header another site cannot send without a CORS preflight; no cookie authorises them. A guest booking or enquiry carries no authority to abuse | 1, 2 |
| Token leaks | Fragment only, cleared at once, memory only, `no-referrer`, `no-store`, CSP | 5, 6 |
| Learning who is a client | One neutral account sentence; one 404 text; no email or phone on the manage page | 1, 5, 6 |
| Script injection | Text output only (`data-wp-text`, `esc_html`); no HTML from the API | all |
| Spam and floods | Honeypot, rate limits, consent, bounded hold clean-up (C2) | 1, 5, 8 |
| Shared computers and caches | `no-store` on private pages, no browser storage, sign-out | 7 |

## Coverage of the brief (section 7)

| Asked for | Task |
|---|---|
| Availability selection; holds and expiry; confirmation | 3, 4; 5, 6; 5 |
| Management links; My bookings and account; contact forms | 6; 7; 8 |
| Offline deposit instructions and status | 1, 6 |
| Loading, validation, error, retry, conflict, busy states | 2, 3, 4, 5, 6 |
| Reuse of the API; no logic in the theme; ownership and tokens | 1, 6, 7 |
| Sessions and personal data; notifications and calendar | 7; 5, 6 |
| CSRF, token protection, leakage | Security summary |
| Keyboard, focus, announcements, screen readers, responsive, Night | 3 to 9 |
| Unit, integration, end-to-end, concurrency tests | every task; 5 |
| Visual comparison, Site Editor | 9 |
| Staging acceptance and checkpoint | 10 |
