# Phase 3e: verification report

Booking front end: Book, Manage booking, My bookings and the Contact form. Tested on 26 December 2026 on the development computer, branch `redesign/wp-phase-3b-3c`. **Nothing has been deployed, and nothing here approves production.**

Next: `docs/phase-3e-staging-acceptance.md`. Open items: `docs/outstanding-acceptance.md`, sections 6 to 8. For developers: `docs/phase-3e-integration.md`.

## 1. Result

| Check | Result |
|---|---|
| Booking plugin, PHP | 822 of 822 on the final code |
| Blocks plugin 532, theme 390, PHP | All passed on `0ed0a1d`; one spacing rule in the theme's style sheet changed after that |
| JavaScript unit tests | 410 passed and 1 skipped on `f2258b8`; the 235 booking tests again on the final code |
| Code style, static analysis, design tokens, builds | Clean |
| WordPress screens against the prototype | 17 of 17 states; differences in section 4 |
| Accessibility rules (axe), 320 to 1440 px, light and dark | 192 of 192 for all pages before the final fixes; 48 of 48 for the booking and contact pages after them |
| Booking and contact tests, Chromium, Firefox, WebKit | All pass |
| Other site tests | Chromium: all pass. Firefox and WebKit: only failures of the kinds in the register (S4-2) |
| Independent reviews | Technical and security: no Critical or Important finding open |

The browser tests ran over several hours while fixes were made. Files touched by a fix were run again; there was no single uninterrupted run of everything on the last commit.

## 2. What the final checks found, and what was fixed

| Found by | Problem | Now |
|---|---|---|
| Security review | One person could fill the calendar with requests | 3 unanswered requests per email address, 30 bookings a day per connection |
| Security review | A typed name could become a link in an email to somebody else; moving a booking sent email without end | Emails before the studio's answer contain nothing typed and say "Hi there"; 3 moves until the studio answers |
| Technical review | Nearest times left out some free ones; an enquiry sent again after midnight was refused; "try again" where only the studio can help | Fixed |
| Firefox | Links in the error summary could count as closer than 24 px at 320 px | More space |
| WebKit | After "Load more" and "Try again" in My bookings the keyboard focus was lost, because Safari does not focus a clicked button | Fixed |

## 3. Failures that are not the site's, with evidence

| Failure | Evidence |
|---|---|
| Firefox "Page crashed" during accessibility checks | Happens on a page without site code: `docs/phase-3e-evidence/firefox-axe-crash.mjs`. The site never reads the property involved |
| WebKit "due to access control checks" | A bare page gives the same line when a request starts while the page is being left: `webkit-cut-request.mjs` |
| Lost-time tests in WebKit | The test pressed Back 20 to 90 ms after Continue, inside the guard against double presses |
| Editor tests in WebKit | The tests began before WordPress had loaded the post. They pass when they wait |

One About page editor test ran out of time once in Chromium. In WebKit the cause was WordPress's welcome window opening late; the test now waits for it. That this was also the cause in Chromium is likely, not proven.

## 4. Differences from the prototype, for the owner

Pictures side by side: `docs/phase-3e-evidence/states/`. Signed-out My bookings has no prototype screen: `account-signed-out-*.webp`.

**New texts to approve:** prices and deposits not entered ("To be confirmed by the studio. Instructions by email."), a time or day lost meanwhile, late changes, the limits, "Hi there" emails, the arrow-key help for screen readers.

**Kept from the prototype, but worth a decision:**
- The chosen service and the finished steps are shown almost by colour alone (WCAG 1.4.1).
- Month buttons that cannot be used look active.
- At 768 px "My bookings" wraps to two lines in the header.
- The "Back to home" button is stretched.

**Different on purpose:**
- The studio's time zone is shown beside the times.
- Emails write 9:00 am, pages 09:00.
- In the page editor the four blocks are labelled placeholders, not sample forms.
- Contact has a privacy link and an error line under the date.

**Limits of accounts:** clients cannot change their own email address.

## 5. Speed

Lighthouse, mobile, middle of 3 runs, development computer. For information only; the target is measured on staging.

| Page | Performance | Accessibility | Best practices | SEO |
|---|---|---|---|---|
| Book | 81 | 100 | 100 | 92 |
| My bookings (signed out) | 84 | 100 | 100 | 92 |
| Manage booking | 99 | 100 | 100 | 54, hidden from search engines on purpose |
| Contact | 93 | 100 | 100 | 92 |

- **Weight:** 179 to 193 KB a page. Booking scripts are 4 to 10 KB of that, and pages without a booking block load none (checked on About).
- **SEO 92:** no meta description yet; planned with the SEO plugin.
- **Slow part:** the server took 1.2 to 2.7 seconds to answer. Most pages also show one long task of 0.5 to 1.2 seconds. About (75) and Services (84) have it too, so the booking scripts are not its cause. The cause is not known.
- **Before and after:** no measurement was made of these pages before the phase. The weight of the booking scripts is the difference known.

## 6. Not tested

- Real phones, real Safari and Firefox, screen readers with a person.
- Real email delivery, spam folders, calendar apps.
- The host: cache, CDN, security plugins, the scheduler, the visitor's real address.
- Behaviour under load, beyond simultaneous requests for one time.
