# Stage 3 review pack: pages and templates

Owner checkpoint for Stage 3 of `docs/superpowers/plans/2026-11-21-wordpress-phase-3b-3c.md` (Task 3.7). Branch `redesign/wp-phase-3b-3c`, gate run 2026-12-22. Raw logs are local, in `.superpowers/sdd/2026-11-21-wordpress-phase-3b-3c/v37/`.

**Stage 4 needs the owner's approval.** Nothing has been deployed: the live client-review site (ishot-concepts.vercel.app) is unchanged, PR #1 is an unmerged draft, and `main` is untouched.

## 1. Summary

- **Every page is built** and matches the prototype in position, size and computed style at 3 widths in light and Night: 72 of 72 gated page comparisons, two of the pages with a listed exception (§3).
- **E-1 is cleared** on every page with a body: the footer now sits where the prototype's does, with no artificial spacing. Only the three booking shells still differ, until Phase 3e gives them content (R-3-14).
- **Accessibility:** 0 axe violations in 408 runs.
- **Needs you:** §7.1 (four decisions) and §8 (business content).

## 2. Build, static checks and unit tests

| Check | Result |
|---|---|
| Prototype unchanged since `eafae59` | identical |
| `npm run build`, `lint:tokens`, `build:blocks:check` | OK (theme 4 blocks, `ishot-blocks` 19) |
| `npm run qa` (PHPCS, PHPStan level 6) | clean |
| `test:scripts` | 172 pass, 1 skipped (POSIX-only), and 5 of 5 capture tests |
| Booking plugin tests | 471 of 471 |
| `ishot-blocks` tests | 537 of 537 |
| Theme tests | 396 of 396 |

The PHP suites ran one class per process, several at a time, each with its own database; the number of tests run was checked against PHPUnit's own list. The booking suite ran at `6bdae6b`; neither the booking plugin nor `wordpress/dev` has changed since. The blocks suite ran at `b172283`; the plugin has not changed since. The first CI run (`622bbf4`) then failed one theme test: a test written in the 3.6 fixes left WordPress's script list empty for the next class, which one process per class cannot show. The test now puts it back, and the whole theme suite passes in a single process, as CI runs it. No site code was affected. Stage 2 ended at 467, 386 and 234.

## 3. Pages against the prototype (full scope)

A = position and size, C = computed styles; both are gates. The six right-hand columns are the share of differing pixels over the whole page (reviewed, not a gate); * = the two images differ in height.

| Page | A + C | 375 light | 375 Night | 768 light | 768 Night | 1440 light | 1440 Night | Note |
|---|---|---|---|---|---|---|---|---|
| 404 | 6/6 | 0.00 % | 0.00 % | 0.00 % | 0.00 % | 0.00 % | 0.00 % |  |
| about | 6/6 | 0.03 % | 0.03 % | 0.01 % | 0.01 % | 0.01 % | 0.01 % |  |
| contact | 6/6 | 0.00 % | 0.00 % | 0.00 % | 0.00 % | 0.00 % | 0.00 % |  |
| creative-direction | 6/6 | 0.03 % | 0.03 % | 0.02 % | 0.02 % | 0.02 % | 0.02 % |  |
| home | 6/6 | 9.98 %* | 11.00 %* | 8.20 %* | 9.29 %* | 6.91 %* | 7.61 %* | exception D33 (agreed): the testimonials band |
| journal-article | 6/6 | 0.12 % | 0.12 % | 0.07 % | 0.07 % | 0.14 % | 0.14 % |  |
| journal | 6/6 | 15.61 %* | 16.62 %* | 11.99 %* | 12.83 %* | 10.69 %* | 11.31 %* | exception R-3-11 (**to agree**): shorter notice |
| portfolio-category | 6/6 | 0.21 % | 0.21 % | 0.13 % | 0.13 % | 0.07 % | 0.07 % |  |
| portfolio | 6/6 | 0.22 % | 0.21 % | 0.14 % | 0.13 % | 0.10 % | 0.10 % |  |
| sample-notice | 6/6 | 0.30 % | 0.30 % | 0.09 % | 0.09 % | 0.08 % | 0.08 % | second project |
| search | review-only | 27.08 %* | 27.45 %* | 28.86 %* | 29.04 %* | 27.11 %* | 27.22 %* | review-only: the prototype has no matching content |
| services | 6/6 | 0.06 % | 0.06 % | 0.04 % | 0.04 % | 0.02 % | 0.02 % |  |
| work | 6/6 | 0.13 % | 0.13 % | 0.21 % | 0.21 % | 0.21 % | 0.21 % |  |

- Home and Journal are high only because everything below the excepted band is shifted by its height difference.
- What else differs by more than 1 % within an element: filter chips (up to 6 %, text smoothing) and a few photos (up to 9 %, WordPress's own image sizes).
- **Fault found and fixed in the capture tool.** Some photos were blank in the WordPress captures (up to 3 on a page), always the same ones. The pages were right: every photo loads. Images are marked `decoding="async"`, and a full-page screenshot was taken before the browser had drawn them (0 blank in 8 captures with synchronous drawing, 2–3 in each of 8 without). `settleImages` now sets it, with a test, and all 78 captures were repeated. This is very likely also what remained of N-2 from Stage 2. Positions and styles were never affected.

## 4. Frame, components, accessibility, browser tests

| Check | Result |
|---|---|
| Frame scope, 16 states × 6 | 72 of 96 pass. The other 24 differ only in the footer's `y`, moved as one block (0.00 px within the footer): `book`, `account`, `manage-booking` (R-3-14) and `search` (review-only) |
| Alignment | 24 of 24 |
| Components, 34 × 6 | 204 of 204, 0 position or style failures |
| axe, 16 states, menu closed and open | 192 of 192, 0 violations |
| axe, every component and interactive state | 216 of 216, 0 violations |
| Browser tests | 176 tests in 23 files, all passed (see below) |

**Browser tests:** 169 of the first 170 passed. One (`sections.spec`, patterns used twice) timed out while WordPress's login page was loading, before its own steps; it then passed 3 of 3 alone and 10 of 10 with its file. Six new Site Editor tests were then added and pass, so every template is opened in the editor by a test.

**How it ran:** the frame scope and page axe runs were stopped near the end when the computer ran short of memory; the unfinished states were run again and all states are covered. The frame, page axe and PHP suite runs came before the last three small edits (the capture fix, one new theme test, the `index` and `search` query attributes). The theme suite, lint, script tests, template browser tests and editor tests were repeated after them; the rest was not, as those edits do not touch what it covers.

## 5. Booking checks

| Check | Result |
|---|---|
| `content-smoke.php`, `privacy-smoke.php`, `me-bookings-probe.php` (2 clients) | as in Stage 2 |
| `notification-smoke.php` | skipped by design: it changes dev settings and sends mail |
| REST services / availability / unknown service / bad date / guest bookings | 200 / 200 / 422 / 400 / 401 |
| `/book/`, `/account/`, `/manage-booking/` | 200. The manage page sends no-referrer, no-store, noindex and its Content-Security-Policy, and prints no emoji script |

## 6. Evidence

- `docs/phase-3b-3c-evidence/stage-3/pages/<page>/`: prototype, WordPress, overlay and diff for 13 pages at 6 combinations (312 images, 720 px wide, 31 MB).
- `docs/phase-3b-3c-evidence/stage-3/editor/`: 91 screenshots from the browser tests, including every template and part in the Site Editor and the locked pages as an Editor user sees them.

## 7. Exceptions, decisions and rulings

### 7.1 Needs the owner's agreement

| # | Item | Recommendation |
|---|---|---|
| **R-3-11** | The Journal's sample notice drops the prototype's second sentence ("Real posts are written in WordPress in Phase 3."), which is untrue on WordPress. Its height is the only exception on that page | Agree |
| **Q-7** | Newsletter section on the Journal. It is a shell: it sends and stores nothing | Leave it out at launch unless a sign-up service is ready |
| **Q-1 / D32** | A new category gets the generic brand blue until a colour is added in code; a service with no category shows no colour bar | Keep |
| **D29** | Service tiles use the prototype's six icons; any other choice shows the camera | Keep, or allow all ten (small change) |

### 7.2 Decided, for the record

- **D33, D19:** exceptions agreed 2026-12-16. **D34:** the pending-biography state is built.
- **Q-3:** the figures on Home and About are counted live. **D4:** "Section heading (no link)" is built.
- **D18:** a tile reached by keyboard scrolls clear of the sticky bars. **D22:** accepted with no condition. **D6, D10:** closed.
- **Q-8:** the Google map will load only after a click. **Not built yet; due before production.**

### 7.3 Rulings to know about (R-3-1 to R-3-26 are listed in the plan)

- Home, About, Services, Creative direction and Contact are page content that managers edit within locked sections. Portfolio, projects, journal and booking pages are templates, edited by administrators (R-3-2, R-3-3).
- Page patterns are not offered in the inserter (the plan said they would be): a second copy would give a page two main headings. To restore a page, empty it and run `wp ishot-theme setup`.
- The article is `single-post.html`, not `single.html` as planned, so service pages do not print a byline or related posts.
- Sample journal posts are hidden from every list on a live site until released (D31 has the command and the go-live checks).
- Read time is computed (R-3-10), so sample posts show other figures than the prototype.
- The Journal has no paging: it shows the newest 13 posts, and a category page 10 (R-3-15).

## 8. Business content still needed (never invented)

- Contact form: Web3Forms key and enquiry email. Booking notifications: the address to use.
- Founder: biography (60–100 words) and title.
- Testimonials: at least 3, with recorded consent; the section is hidden until then.
- Photos for every category, with consent; the about and why-us photos; a vector logo.
- Real projects and journal posts; services, prices, deposits, session lengths, opening hours and policies (`docs/content-inventory.md`).

## 9. Blocks production (not part of Stage 3)

- **C1:** privacy erasure can report success while personal data remains. **C2:** expired-hold cleanup has no time budget.
- **Q-8** (map after a click) and **D26** (lightbox data per photo, before galleries grow).
- **B1–B3, now due:** real devices, screen readers and the system "Reduce motion" setting. They need a person with the devices.

## 10. Reviews and deferred minor items

Every Stage 3 build task (3.0a to 3.6) had an independent review. This gate's own small edits (§4) have not. No Critical or Important finding is open. The last review, Task 3.6 with the 3.5b fixes, found 0 Critical, 0 Important and 4 Minor; all four are fixed.

**Closed in this gate:** the `index` and `search` templates' endless spinner in the Site Editor; 3.4b m-4 (sample projects on a live site: tested, and added to D31).

| Item | Decision |
|---|---|
| A photo that was never imported leaves an empty band on About (3.3a m-1) | Backlog; replaced when the owner picks photos |
| Section locks are an editor control, not a security boundary: the code editor can still change them (3.3a m-3) | Accept; put in the owner guide |
| Renaming a section in List View names it for screen readers (3.3a m-5) | Accept; put in the owner guide |
| Deleting a gallery photo moves the later ones into other frames (3.4b m-3) | Accept (documented, tested) |
| Load more focus edge case; extra scroll with two galleries on one page (3.4a m-2, m-3) | Backlog; no real page is affected |
| Array marker warning in the form shell; line breaks in the map title (3.3c m-1, m-2) | Backlog; do with Q-8 and 3e, which replace that code |
| Capture tool: images that fail to load are recorded, not raised (3.0b M5) | Backlog |
| Other test and documentation notes in the review files for 3.0a to 3.3c | Backlog |

## 11. Fixtures removed

Both fixture scripts were run with `remove` after capture. All six marker counts are 0 and `hello-world` is published again. The dev site still has its published placeholder service `portrait-session`, as imported.

## 12. Next: Stage 4 (not authorised)

Full regression, Lighthouse mobile (informational), Theme Check, `docs/phase-3b-3c-verification.md`, the content checklist with each item's place in WordPress, and the B1–B3 sign-off sheet. Phase 3e (booking screens and working forms), merging PR #1 and any deployment each need their own approval.
