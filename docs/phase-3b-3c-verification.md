# Phase 3b/3c verification (Stage 4)

Owner checkpoint for Stage 4 of `docs/superpowers/plans/2026-11-21-wordpress-phase-3b-3c.md`. Branch `redesign/wp-phase-3b-3c`, run 2026-12-23. Raw logs are local, in `.superpowers/sdd/2026-11-21-wordpress-phase-3b-3c/v40/`.

**Nothing is merged or deployed.** The live client-review site, `main` and PR #1 are unchanged. Phase 3e, the merge and any deployment each need the owner's approval.

> **2026-12-24: conditionally accepted by the owner** as a completed development milestone, not approved for production release. The conditions, and a stricter classification of the Firefox and WebKit failures than §5 below, are in `docs/outstanding-acceptance.md` §6. C1 and C2 have since been fixed: `docs/c1-c2-report.md`.

## 1. Result

The WordPress pages meet the acceptance criteria (plan §9), with three open points:

- **Lighthouse SEO is 92, target 95.** The pages have no meta description; the prototype has one (§6, decision 1).
- **Lighthouse performance is 56 to 78, target 90,** on this computer's development server. It has to be measured again on staging (§4).
- **Firefox and Safari are checked by automated tests only.** Real devices, screen readers and the system "Reduce motion" setting need a person: `docs/accessibility-signoff.md`.

## 2. Built before the regression (owner decisions 2026-12-23)

- **Map (Q-8):** nothing loads from Google until a visitor presses "Show map".
- **Newsletter (Q-7):** its section is not shown on a live site while the form sends nothing.

## 3. Regression

| Check | Result |
|---|---|
| Pages against the prototype, 12 gated × 6, plus `search` for review | 72 of 72. Contact is compared with its map loaded, the state the prototype shows, so it needs no exception |
| Frame, 16 states × 6 | 72 of 96. The other 24 differ only in the footer's position: the three booking shells (no content until 3e) and `search` (review only) |
| Components, 34 × 6 | 204 of 204 |
| Accessibility (axe) | pages 192 of 192, components and interactive states 216 of 216, 0 violations |
| Browser tests, Chromium | 179 of 179, then one new test (§5) |
| 16 states at 320, 375, 768, 1024, 1440 and 1920 px, light and Night | 192 states: no sideways scrolling, console errors, broken images, jQuery or requests to another site |
| PHP tests | booking 471 of 471, blocks 539 of 539, theme 398 of 398 |
| PHPCS, PHPStan level 6, tokens, script tests | clean; script tests 175 and 5, 1 skipped (POSIX only) |
| CI on `97bd4b5` (run 51445098271) | all 4 jobs passed |
| Booking pages and REST | as in Stage 3; the manage page keeps its privacy headers |
| Test content removed | all 7 marker counts 0 |

**After the runs above**, the menu fix (§5), `readme.txt` and `screenshot.png` were added. The theme suite, PHPCS, PHPStan, script tests and the header, footer and Night tests were repeated; the visual and axe runs were not, because no markup or style changed.

## 4. Lighthouse (mobile, informational)

| Page | Performance | Accessibility | Best practices | SEO | Size |
|---|---|---|---|---|---|
| Home | 56 | 100 | 100 | 92 | 970 KB |
| Portfolio | 76 | 100 | 100 | 92 | 625 KB |
| Article | 78 | 100 | 100 | 92 | 414 KB |

The development server took 1.3 to 2.3 seconds to answer, on a computer short of memory and with WordPress's debug scripts on. On Home that wait was 2.2 seconds; the hero photo itself took 0.07. Nothing shifts while loading. Two gallery photos could be compressed further.

## 5. Firefox and Safari's engine

Visitor-facing tests ran in Firefox and WebKit through `E2E_BROWSER=firefox` or `webkit`. Editor screens were not tested in them.

**Found and fixed:** in Safari, Tab skips links by default, so keyboard focus could leave the open menu. Tab now moves through every item of the menu in every browser. The new test failed in Chromium and WebKit before the fix and passes in all three.

**Tests that still fail there, and why:**

| Tests | Engine | Reason |
|---|---|---|
| Early menu open, early Night click | both | They slow the processor through a Chromium-only tool |
| Copy link with permission granted | both | The permission has another name outside Chromium |
| Skip link, journal, article and project cards, menu order | WebKit | Safari's Tab skips links; Option+Tab reaches them |
| Marquee button keeps focus after a click | WebKit | Safari does not focus a clicked button. It works |
| Focus ring after a mouse click | both | Each browser has its own rule for showing the ring. Added to the manual sheet |
| Hero timing (4) | WebKit | The test's artificial clock. With a real clock the slides change every 6 seconds, and pause and play work |
| Gallery, moving backwards | WebKit | Measured before the smooth scroll began. After it, no traced photo was covered |
| Swipe after a short drag | Firefox | A short mouse drag can select the caption, and the next swipe is then ignored. Single swipes work |
| Drag onto the caption | WebKit | The drag works. The test then waits for a cancel event this engine never sends, so its last steps did not run. On the manual sheet |
| Two project page tests | Firefox | The test tool's own element search crashes this Firefox build every time. Loading, scrolling and tabbing the page do not |

One editor test (editing the Home slides) ran out of time in WebKit and was not looked into, as editing in Safari was not part of this check.

The Stage 4 changes were reviewed by their author only, not independently. No defects found.

## 6. Needs the owner

1. **Meta descriptions.** Recommendation: use an SEO plugin at launch, so each page's text can be edited. The alternative is the prototype's one sentence on every page, built into the theme.
2. **Copyright line.** The new theme `readme.txt` names Philip Bargin Jr., as the repository's `LICENSE` does. Confirm, or name the studio. The licences also differ: the theme says GPL, the repository MIT. *(2026-12-29: explained in `LICENSING.md`. The holder is unchanged; who owns the code, L-2, is still open.)*
3. **Next step.** Recommendation: Phase 3e (booking screens and working forms), with C1 and C2 fixed first, since 3e puts that code in front of clients.

## 7. Theme Check

Added: `readme.txt` with the font and icon licences, and `screenshot.png`. Left as they are:

- The theme registers its four own blocks. WordPress.org reserves that for plugins; this theme is not published there.
- Three findings are in `tests/`, which must be left out of the package that goes to the server.
- `sanitize_url()` is reported as deprecated, but WordPress has supported it again since 5.9.

## 8. Still blocks production

- **C1:** privacy erasure can report success while personal data remains. **C2:** expired-hold cleanup has no time limit.
- **B1 to B3:** the manual accessibility checks. **D26:** lightbox data per photo, before galleries grow.
- **Phase 3e**, the business content (`docs/content-inventory.md`) and the go-live checks (D31).
