# Stage 2 review pack: content blocks, block styles and section patterns

Owner checkpoint for Stage 2 of `docs/superpowers/plans/2026-11-21-wordpress-phase-3b-3c.md` (Task 2.6). Branch `redesign/wp-phase-3b-3c`. Every result below comes from a command run for this gate on 2026-12-16 at `e18a6d3` (the Task 2.5 head; CI run 49913643371 on it green, 4/4 jobs), one suite at a time, Playwright with one worker. The raw logs are in the SDD workspace (`.superpowers/sdd/2026-11-21-wordpress-phase-3b-3c/v26/`, local), and the commands and counts are repeated in `docs/phase-3b-3c-progress.md` ("Task 2.6").

**Stage 3 needs the owner's approval.** Nothing has been deployed. The live React client-review site (`dpl_RDf8zBE7`, ishot-concepts.vercel.app) is unchanged, and Vercel Git deploys are disabled for this branch (`vercel.json`). PR #1 is not merged; `main` is untouched.

## 1. Summary

- **Gates met, apart from the known items below:**
  - prototype integrity (files identical to `eafae59`);
  - build, token lint, block-build check, PHPCS and PHPStan level 6;
  - all PHPUnit suites, and the script tests;
  - booking smokes, public REST and the `/book/`, `/account/`, `/manage-booking/` routes;
  - the component gate: 168 of 180 rows pass checks A and C;
  - frame scope: header 0 failures in 96 states; 404 full scope 6/6; alignment 24/24;
  - axe: 0 violations on `home`, `about` and `404` (menu closed and open, 36 runs) and on every fixture page and interactive state (192 runs);
  - end-to-end tests (keyboard, behaviour, editor checks): see §6.
- **Known results, not new defects:**
  - **D19:** the 12 failing component rows are `portfolio` and `portfolio-portraits` at all 6 combinations, each failing only on the `control` landmark count (prototype 14 / 10, WordPress 6 / 2: the 8 filter chips are links in WordPress, ruling R-2-11). No exception has been added; **owner agreement needed** (§9.1).
  - **E-1:** footer `y` on frame scope in 84 of 96 states (every state except `404`), because WordPress page bodies are still shorter or longer than the prototype's. The footer-relative offset is 0.00 px in every state.
  - **D33 (testimonials) and D34 (founder)** pass only with their recorded gate exceptions; **owner agreement needed** (§9.1).
- **New findings in this gate (reported, not excepted; see §9.2):**
  - **N-1, dev-site data drift (no code defect):** the dev site's Studio details still hold the older Instagram address and no Facebook address, so the WordPress header shows Facebook as the inactive (dashed) icon, while the prototype at `eafae59` shows it active. This shows only in the reviewed region check (B): `header-nav` 1.25–1.37 % at 768 and 1440 in every frame state, plus about 60–70 px in the footer social column. Geometry and styles pass. Re-running the dev fixture `studio-details-dev.php` would restore the owner-supplied values; it was not run here so that the gate measured the site as it stood.
  - **N-2, capture timing in the reviewed region check (harness, no product defect):** some lazily loaded photos were not yet painted when the component crop was taken on the WordPress side (for example `explore-work` 1440 Night, `portfolio` 768, `service-details` 1440). The same rows, re-run, painted different photos (for example `portfolio` 768 went from 35 % to 0.33 %), and a separate probe found every photo loaded with no failed request. Checks A and C are not affected. This is a harness hardening item for the region review.

## 2. What was built in Stage 2

| Task | Part | Main files |
|---|---|---|
| 2.0 | Proof that no dev fixture runs or writes on staging or production (E-5) | `ishot-booking` `tests/Integration/DevFixtureEnvironmentTest.php`, `wordpress/dev/lib/guard.php`, `tests/dev/*.test.mjs` |
| 2.1a | Component comparison harness and dev-only component fixtures | `tests/visual/components.mjs`, `components.spec.mjs`, `wordpress/dev/lib/ComponentFixtures.php`, `wordpress/dev/component-fixtures-dev.php` |
| 2.1b | Block styles (eyebrow, statement, band, mist, image ratios, text button, post-terms eyebrow), gallery strip, scroll reveal | theme `inc/BlockStyles.php`, `assets/css/theme.css`; `ishot-blocks` reveal module |
| 2.1b-C1 | Visual reference re-pinned to the approved prototype `eafae59` | `tests/visual/integrity.mjs`, `tests/visual/reference/*` |
| 2.1c | Section patterns (`section-heading`, `stats`, `feature-list`, `why-us`, `cta-band`), `ishot/marquee`, contact variant of `ishot/contact-details` | theme `patterns/*`, `ishot-blocks/blocks/marquee/`, `contact-details/` |
| 2.2 | `ishot/hero-slideshow` (slideshow and static), `Media::cover`, minimal `front-page.html` (home h1, E-2) | `ishot-blocks/blocks/hero-slideshow/`, theme `templates/front-page.html`, `patterns/home-hero.php` |
| 2.3a | `ishot/project-gallery` (recent and portfolio modes, filter chips, Load more), `ishot/studio` bindings source | `ishot-blocks/blocks/project-gallery/`, `src/Portfolio.php` |
| 2.3b, 2.3c | Gallery lightbox, then its accessibility corrections (focus stays in the dialog, page behind it inert) | `ishot-blocks/blocks/project-gallery/view.js` |
| 2.4a | `ishot/service-tiles`, `ishot/service-list`, `ishot/category-cards` | `ishot-blocks/blocks/service-*`, `category-cards/`, `src/Services.php` |
| 2.4b | `ishot/testimonials` (hidden below 3 consented, approved entries) | `ishot-blocks/blocks/testimonials/`, `src/Testimonials.php` |
| 2.5 | `ishot/founder`, `ishot/share-links`; seed export keeps the founder photo out of the portfolio | `ishot-blocks/blocks/founder/`, `share-links/`, `scripts/export-wp-seed.mjs` |

Booking `src/` changed in Stage 2 only through the separately reviewed booking "calendar busy" fix (`ea45707`, owner-authorised 2026-11-26) and the test-only date fixes (D20). The dev-only component fixtures live in `wordpress/dev/lib`, never in a plugin's autoloaded code (R-2-1).

## 3. Results: build, static checks and unit tests

| Command | Result |
|---|---|
| Prototype integrity (`assertPrototypeIntegrity`) | "Prototype matches eafae59 (9 reconciled changes from 50e60f4)." |
| `git diff --quiet eafae59 HEAD -- src public index.html vite.config.js design-system` | exit 0 (identical) |
| `npm run build` | exit 0; 1626 modules transformed |
| `npm run lint:tokens` | "OK, no raw colours or durations outside tokens." |
| `npm run build:blocks:check` | up to date: theme 4 blocks, `ishot-blocks` 12 blocks |
| `npm run qa` | PHPCS 143/143 files clean; PHPStan level 6 "No errors" |
| `npm run test:scripts` | 145 tests: 144 pass, 0 fail, 1 skipped (POSIX-only signal test on Windows) |
| `npm run test:php` (booking) | OK (467 tests, 2076 assertions) |
| `npm run test:blocks` (`ishot-blocks` unit + integration) | OK (386 tests, 1953 assertions) |
| `npm run test:theme` | OK (234 tests, 1205 assertions) |

For comparison, Stage 1 ended with booking 406, blocks 76 and theme 110 tests.

## 4. Results: component visual gate (R-2-C)

Command: `VISUAL_WORKERS=1 node scripts/visual-reference.mjs --check --target wp --scope component`. 30 components × 375/768/1440 × light/Night = 180 rows (plus the prototype-only determinism test, skipped on the WordPress target). Geometry (A, ±2 px; ±4 px height for text) and computed styles (C, exact) are gates; the `style-*` rows are C only. Regions (B) were compared in all 180 rows and are reviewed, not gated.

**Totals: 168 passed, 12 failed, 1 skipped.** Every failure is D19 (below). Style failures: 0 in 180 rows.

| Component | Task | Checks | A+C pass | Failures | Exception | Largest region difference (B, reviewed) |
|---|---|---|---|---|---|---|
| `strip` | 2.1b | A, C | 6/6 | 0 | none | image 7.8 % (1440) |
| `style-eyebrow`, `style-statement`, `style-button-text` | 2.1b | C | 18/18 | 0 | none | 0 % |
| `style-band`, `style-mist`, `style-image-portrait`, `style-image-landscape`, `style-image-square`, `style-post-terms-eyebrow` | 2.1b | C | 36/36 | 0 | none | up to 100 % (C-only rows: the fixture content differs in size from the prototype element, by design) |
| `statement` | 2.1c | A, C | 6/6 | 0 | none | image 7.8 %, stat labels 3.0 % (1440) |
| `why-us` | 2.1c | A, C | 6/6 | 0 | none | 0.8 % |
| `process` | 2.1c | A, C | 6/6 | 0 | none | 0 % |
| `cta-band` | 2.1c | A, C | 6/6 | 0 | none | 0 % |
| `cta-band-no-text` | 2.1c | A, C | 6/6 | 0 | none | 0 % |
| `marquee` | 2.1c | A, C | 6/6 | 0 | none | 0 % |
| `marquee-motion` (playing, without reduced motion) | 2.1c | A, C | 6/6 | 0 | none | 0 % |
| `contact-list` | 2.1c | A, C | 6/6 | 0 | none | 0.07 % |
| `hero` (front page `/`) | 2.2 | A, C | 6/6 | 0 | none | 0.3 % |
| `hero-static` | 2.2 | A, C | 6/6 | 0 | none | 0 % |
| `recent-work` | 2.3a | A, C | 6/6 | 0 | none | captions about 10 % (375), one photo 12 % (768) |
| `portfolio` | 2.3a | A, C | **0/6** | `control` count 14 → 6 (D19) | none (D19 pending) | chips about 6 %; 768: unpainted photos (N-2) |
| `portfolio-portraits` | 2.3a | A, C | **0/6** | `control` count 10 → 2 (D19) | none (D19 pending) | chips about 6 %; 768: unpainted photos (N-2) |
| `lightbox` (first tile opened) | 2.3b | A, C | 6/6 | 0 | none | counter 1.1 % (375 Night) |
| `services-band` | 2.4a | A, C | 6/6 | 0 | none | one tile icon 6.5 % |
| `service-details` | 2.4a | A, C | 6/6 | 0 | none | 1440: unpainted photos (N-2); the visually hidden `h2.fo-sr` (1 px) |
| `explore-work` | 2.4a | A, C | 6/6 | 0 | none | 1440 Night: two unpainted photos (N-2); category bars 25 % = one pixel row (375) |
| `testimonials` | 2.4b | A, C | 6/6 | 0 | **D33** | 100 % root (heights differ: the excepted placeholder state) |
| `founder` | 2.5 | A, C | 6/6 | 0 | **D34** | 100 % root at 768 (the excepted name wrap); photo 85–90 % (real photo against the placeholder frame) |
| `share` | 2.5 | A, C | 6/6 | 0 | none | 0 % |

Notes on the reviewed region differences:
- Photo regions of a few per cent (strip, statement, recent-work, why-us) are resampling differences: WordPress serves its own image sizes (`srcset` from the Media Library), the prototype its build sizes. They were recorded at the same values in earlier tasks.
- Text regions of 3–10 % (captions, stat labels, chips) are anti-aliasing at the same geometry and computed styles.
- The large values in `portfolio` and `portfolio-portraits` at 768, `service-details` at 1440 and `explore-work` at 1440 Night are N-2 (photos not yet painted at capture time, §9.2). A re-run of those five components (`--components portfolio,portfolio-portraits,explore-work,service-details,recent-work`, 18 passed and the same 12 D19 rows failed) moved the unpainted photos to other rows, which confirms a timing effect.

**Evidence images** (§8) show each component at the 6 combinations.

## 5. Results: frame scope, full scope and alignment

Command: `VISUAL_WORKERS=1 node scripts/visual-reference.mjs --check --target wp --scope frame` (16 states × 6 = 96), then `node tests/visual/summarise-frame.mjs`.

| State | WP URL | States | A+C pass | Footer `y` only | Other failures | Style fails | Alignment fails | Max footer Δy (px) | Footer-relative Δ (px) |
|---|---|---|---|---|---|---|---|---|---|
| 404 | `/this-page-does-not-exist/` | 6 | **6** | 0 | 0 | 0 | 0 | 0.00 | 0.00 |
| about | `/about/` | 6 | 0 | 6 | 0 | 0 | 0 | 2641.56 | 0.00 |
| account | `/account/` | 6 | 0 | 6 | 0 | 0 | — | 1690.00 | 0.00 |
| book | `/book/` | 6 | 0 | 6 | 0 | 0 | — | 1168.00 | 0.00 |
| contact | `/contact/` | 6 | 0 | 6 | 0 | 0 | — | 2144.14 | 0.00 |
| creative-direction | `/creative-direction/` | 6 | 0 | 6 | 0 | 0 | 0 | 3079.25 | 0.00 |
| home | `/` | 6 | 0 | 6 | 0 | 0 | 0 | 8041.41 | 0.00 |
| journal | `/journal/` | 6 | 0 | 6 | 0 | 0 | — | 2565.00 | 0.00 |
| journal-article | `/journal/what-to-wear-for-your-portrait-session/` | 6 | 0 | 6 | 0 | 0 | — | 3637.14 | 0.00 |
| manage-booking | `/manage-booking/` | 6 | 0 | 6 | 0 | 0 | — | 664.00 | 0.00 |
| portfolio | `/portfolio/` | 6 | 0 | 6 | 0 | 0 | — | 1275.50 | 0.00 |
| portfolio-category | `/portfolio/portraits/` | 6 | 0 | 6 | 0 | 0 | — | 1093.38 | 0.00 |
| sample-notice | `/work/studio-portrait-series/` | 6 | 0 | 6 | 0 | 0 | — | 4342.33 | 0.00 |
| search (review-only) | `/?s=portrait` | 6 | 0 | 6 | 0 | 0 | — | 376.00 | 0.00 |
| services | `/services/` | 6 | 0 | 6 | 0 | 0 | — | 7591.50 | 0.00 |
| work | `/work/birthday-call-concept/` | 6 | 0 | 6 | 0 | 0 | — | 4342.33 | 0.00 |

- **Totals:** 12 passed, 84 failed, 1 skipped (prototype determinism). Header failures 0/96; style failures 0/96; every failure is the footer `y` class (48 footer-landmark `y` values per state row, each shifted by the same amount as the `footer` box). This is E-1, accepted temporarily by the owner; no spacing was added.
- **Change since Stage 1:** `home` now carries the Stage 2 hero, so its footer offset dropped from 8572.41 px to 8041.41 px. `search` moved from 24 px to 376 px (review-only state; the search results template shows different dev content). The other offsets are unchanged.
- **Regions (B):** 4 per state over 1 %: `header-nav` 1.25 % (light) and 1.37 % (Night) at 768 and 1440, in every state. Cause: N-1 (Facebook icon inactive on the dev site).
- **Alignment (R-S1-1):** 24/24 (`home`, `about`, `creative-direction`, `404` × 3 widths × 2 themes), 0 failures.
- **404, full scope** (`--scope full --states 404`): 6/6, 0 geometry, 0 style and 0 alignment failures. Region pixels: header about 57–63 px and `header-nav` 76–83 px at 768/1440 (N-1); footer 61–64 px (the footer social column, same cause). Stage 1 recorded 0 px here, before the reference moved to `eafae59` with the active Facebook icon.

## 6. Results: accessibility, keyboard and editor

**axe** (WCAG 2.0, 2.1 and 2.2 A/AA plus best practice):

| Command | Runs | Result |
|---|---|---|
| `node scripts/run-visual-spec.mjs a11y --target wp --states home,about,404` (menu closed and open, 3 widths × 2 themes) | 36 | **36 passed, 0 violations.** `home` now passes with the menu closed (E-2 resolved by the Task 2.2 hero). |
| `node scripts/run-visual-spec.mjs a11y --target wp --scope component` (every fixture page at rest, plus the lightbox opened and the marquee playing) | 192 | **192 passed, 0 violations** (180 at rest, 6 `open-first-tile`, 6 `marquee-playing`). |

**End-to-end** (`ISHOT_EVIDENCE_DIR=docs/phase-3b-3c-evidence/stage-2/editor npx playwright test --config playwright.e2e.config.mjs --workers=1`): **112 tests in 14 specs, all passed**, in two runs:
- The full run: 96 passed, 1 failed, 15 did not run. The failure was not a test assertion: the lightbox spec's `beforeAll` cleanup (`wp-env run cli wp eval-file … e2e-gallery-dev.php remove`) stopped with a network `ETIMEDOUT` inside the wp-env client before WordPress ran, so the rest of that spec was skipped.
- The lightbox spec re-run on its own: 16/16 passed. Every one of the 112 tests has therefore passed on this head.
- Covered: skip link, menu sheet focus trap and scroll lock, sticky header, Night toggle, footer layouts, templates (no core block gap), block styles in the editor and on the front end, section patterns (contentOnly editing, marquee pause/play and 5-minute stop), hero slideshow (keyboard, 5-minute stop, timer count, variant switch), project gallery (filters, Load more with and without JavaScript, focus after Load more at 1440 and 390 px), lightbox (focus trap, inert page, Escape, swipe, live region), service blocks, testimonials (previous/next, keyboard, a 600-character quote, no JavaScript, the editor's empty-state message), founder (placeholder and approved editing), share links (copy, refused, no JavaScript), Site Editor parts and templates.
- The specs clean up their own temporary posts (marker-based); none was left.

## 7. Results: booking regression

Run after the fixtures were removed (§10), so the services are back to their imported state, as in Stage 1.

| Check | Result |
|---|---|
| `npm run test:php` | OK (467 tests, 2076 assertions) |
| `wp eval-file wp-content/ishot-dev/content-smoke.php` | exit 0. REST testimonial rating 7 → **400** (the field allows 1–5). Project: draft, placeholder, 3 gallery images, cover alt present, 2048×2560 with 6 sizes. Category URL `/portfolio/portraits/`. 7 services: `portrait-session` published and bookable at 150; the other 6 drafts, not bookable. |
| `wp eval-file wp-content/ishot-dev/privacy-smoke.php` | exit 0: schema 5; columns `deposit_gateway, deposit_reference, anonymised_at`; 1 export item for the seeded client; retention scheduled yes |
| `… me-bookings-probe.php efua@client.test` | verified=efua@client.test, status 200, 2 bookings |
| `… me-bookings-probe.php verify-flow@client.test` | verified=no, status 200, 1 booking (the user's own) |
| `notification-smoke.php` | **Skipped by design** (not repeatable: it overwrites the dev email and deposit settings, adds 5 bookings per run and sends mail; the booking PHPUnit suite covers notifications) |
| `GET /wp-json/ishot/v1/services` | 200: `[{"id":5,"title":"Portrait session","duration_min":60,"price_from":150,"deposit_amount":50}]` |
| `GET …/availability?service=5&date=…` | 200 for 9 dates: 2026-12-17 and 12-18 no times (lead time); 12-20 (Sunday) no times; 12-19, 12-21, 12-22, 12-23, 12-28 and 2027-01-05 have 17 slots each from 09:00 |
| `GET …/availability?service=999&date=2026-12-22` | 422 `ishot_unknown_service` |
| `GET …/availability?service=5&date=bad` | 400 `rest_invalid_param` |
| `GET /wp-json/ishot/v1/me/bookings` (guest) | 401 `rest_not_logged_in` |
| `/book/` | 200, "Book a session · iShot Concept", one `<main id="main" tabindex="-1">`, skip link `a.ish-skip[href=#main]` |
| `/account/` | 200, "My bookings · iShot Concept", `main#main`, skip link |
| `/manage-booking/` (also with `#token=…`) | 404 through the 404 template, as expected (the page arrives in Task 3.6); `main#main` and the skip link present |

## 8. Evidence images

All images are in `docs/phase-3b-3c-evidence/stage-2/`.

**Components** (`components/<component>/`): for each of the 30 components and each of the 6 combinations, four images derived from the gate's own crops of the component root (§4, the full run):
- `<component>-<width>-<theme>-prototype.png`: the prototype at `eafae59`;
- `<component>-<width>-<theme>-wordpress.png`: the WordPress fixture page;
- `<component>-<width>-<theme>-overlay.png`: a 50 % blend of the two;
- `<component>-<width>-<theme>-diff.png`: a pixelmatch diff at the harness threshold (0.1); red pixels differ.

720 PNGs, 16.0 MB in total (largest file 149 KB); with the editor shots the Stage 2 evidence folder is 17.9 MB. They are 64-colour palette PNGs, and crops wider than 720 px are scaled down to 720 px wide to keep the repository small (the 1440 crops are at half size). The differing-pixel figures in this pack were measured at full size. Where the two crops differ in size (founder, testimonials and the C-only `style-*` rows), the overlay and diff pad the smaller one with magenta at the bottom or right.

Full-size differing-pixel ratios per combination (* = the two crops differ in size):

| Component | 375 light | 375 Night | 768 light | 768 Night | 1440 light | 1440 Night |
|---|---|---|---|---|---|---|
| contact-list | 0.00% | 0.01% | 0.01% | 0.01% | 0.00% | 0.00% |
| cta-band-no-text | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| cta-band | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| explore-work | 1.54% | 1.59% | 0.42% | 0.42% | 0.56% | 26.32% (N-2) |
| founder (D34) | 33.56%* | 36.32%* | 23.71%* | 28.57%* | 25.82% | 27.88% |
| hero-static | 0.00% | 0.00% | 0.00% | 0.00% | 0.01% | 0.00% |
| hero | 0.01% | 0.01% | 0.00% | 0.00% | 0.04% | 0.04% |
| lightbox | 0.09% | 0.09% | 0.03% | 0.03% | 0.00% | 0.00% |
| marquee-motion | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| marquee | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| portfolio-portraits (D19) | 0.71% | 0.69% | 21.30% (N-2) | 19.66% (N-2) | 0.20% | 0.20% |
| portfolio (D19) | 0.53% | 0.51% | 34.67% (N-2) | 35.42% (N-2) | 0.23% | 0.22% |
| process | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| recent-work | 1.62% | 1.63% | 1.31% | 1.31% | 0.63% | 0.64% |
| service-details | 0.09% | 0.09% | 0.07% | 0.07% | 8.95% (N-2) | 3.96% (N-2) |
| services-band | 0.05% | 0.05% | 0.04% | 0.04% | 0.00% | 0.00% |
| share | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| statement | 0.15% | 0.15% | 0.07% | 0.07% | 1.03% | 1.04% |
| strip | 0.63% | 0.63% | 0.38% | 0.38% | 2.27% | 2.28% |
| style-band (C only) | 73.64%* | 73.66%* | 56.25%* | 56.25%* | 54.79%* | 54.79%* |
| style-button-text (C only) | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| style-eyebrow (C only) | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| style-image-landscape (C only) | 0.42% | 0.42% | 1.16%* | 1.16%* | 0.32%* | 0.32%* |
| style-image-portrait (C only) | 0.83% | 0.83% | 0.29%* | 0.29%* | 1.05%* | 1.05%* |
| style-image-square (C only) | 88.68%* | 88.88%* | 85.57%* | 85.76%* | 81.33%* | 81.61%* |
| style-mist (C only) | 74.72%* | 74.80%* | 72.73%* | 72.70%* | 80.40%* | 80.44%* |
| style-post-terms-eyebrow (C only) | 50.75%* | 53.99%* | 50.75%* | 53.99%* | 53.13%* | 56.83%* |
| style-statement (C only) | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% | 0.00% |
| testimonials (D33) | 24.71%* | 24.97%* | 20.43%* | 20.82%* | 21.07%* | 21.29%* |
| why-us | 0.24% | 0.24% | 0.00% | 0.00% | 0.07% | 0.07% |

The C-only rows compare a design-system class on different content (the prototype's own element against a fixture block of another size), so their pixel figures are not meaningful; their computed styles pass in 54/54.

**Editor and front end** (`editor/`, 46 screenshots written by the e2e run, re-saved as 128-colour palette PNGs, 1.9 MB):
- Site Editor: `site-editor-part-header.png`, `site-editor-part-footer.png`, `site-editor-template-{front-page,index,page,single,404,search}.png`. The front-page template shows the hero in the canvas; the white strip above it is D10 (editor only, Stage 3), and the dashed Facebook icon is N-1.
- Post editor: `post-editor-block-styles*.png`, `task-2.1c-post-editor-{section-patterns,marquee,contact-variant}.png`, `task-2.2-post-editor-hero-{slideshow,static}.png`, `task-2.2-fix1-post-editor-static-switch.png`, `task-2.3a-post-editor-{project-gallery,recent-work-actions}.png`, `task-2.4a-editor-{services-band,service-details,explore-work}.png`, `task-2.4b-editor-testimonials{,-empty}.png`, `task-2.5-editor-founder-{placeholder,approved}.png`, `task-2.5-editor-share-links.png`.
- Front-end behaviour: Load more and keyboard focus (`task-2.3a-*`), the lightbox open, single photo, no-JavaScript tiles and inert page (`task-2.3b-*`, `task-2.3c-*`), testimonials at 375/768/1440 (`task-2.4b-*`), founder and share (`task-2.5-*`).

Earlier per-task screenshots stay in `docs/phase-3b-3c-evidence/task-2.3a/` to `task-2.5/`.

## 9. Exceptions, rulings and decisions

### 9.1 Decisions that need the owner's agreement

| # | Item | Options | Status |
|---|---|---|---|
| **D33** | Testimonials gate exception. The prototype reference shows its placeholder state (muted text, "Placeholder testimonials." notice), which WordPress never renders. Excluded: `color` and `border` (0px none, differs only by currentColor) on quote, caption, avatar and name from C; the notice and the section height from A. Nothing else. | (a) agree the exception; (b) make the row review-only (Q-2). | Waiting on owner<br>**2026-12-16, owner: (a) agreed as it stands, `border` included; the `testimonials` entry is unchanged (recorded in Task 3.0a).** |
| **D34** | Founder gate exception. The reference is the owner's name and photo with the biography pending, a state the block cannot render (approved with an empty biography prints nothing). Only the y/height fields moved by the name wrap (768) and the notice copy (375, 1440) are excluded from A, and the name `color`/`border` from C. **Known limit while it stands:** the vertical spacing inside the founder's text column is not gated. | (a) agree the exception and its known limit; (b) allow the prototype's pending-biography state in the block (approved name and photo, biography to come, labelled "Placeholder biography."), after which most of the exception goes. Under (a) the owner's real profile cannot appear until a biography exists. | Waiting on owner<br>**2026-12-16, owner: option (b). The pending-biography state was built in Task 3.0a and the founder exception removed (gate result in `docs/phase-3b-3c-progress.md`, Task 3.0a).** |
| **D19** | `portfolio` and `portfolio-portraits` fail on the `control` count only (the 8 filter chips are links, R-2-11). The proposal is an exception dropping only the `control` landmark on those two rows; the `chip` and `tile` landmarks keep comparing every chip and photo. | Agree the exception, or keep the 12 rows failing as a recorded known result. | Needs owner agreement (12 rows still failing; no exception added)<br>**2026-12-16, owner: agreed. The exception (`skip: ['control']`, reason R-2-11) was added in Task 3.0a.** |
| **Q-1 / D32** | Category colours. (i) New categories get the design system's generic brand blue until a CSS rule names them; the alternative is keying colours by the term's `aperture` (a design change). (ii) A service with no category shows a transparent bar (current) or brand blue. | (i) slug keys (current) or `aperture` keys; (ii) transparent (current) or brand blue. | Needs business approval |
| **D29** | Service tile icons. Interim: the prototype's six icons; image, users, film and star show the camera, as the prototype does. | Keep the six (current), or allow all ten (a one-line change and its test). | Needs business approval |
| **D18** | Shift+Tab through the gallery leaves a tile partly under the sticky filter row (up to 84 % at 390 px; WCAG 2.4.11 AA passes, 2.4.12 AAA does not). | Extend the D11 scroll-into-view to every tile, or a CSS `scroll-margin-top`; or keep as is. | Needs owner decision |
| D4 | The section heading ships with the prototype's "View all" link on by default. A "Section heading (no link)" pattern was planned for the Stage 2 wrap-up and **was not built** (Task 2.6 adds no features). | Build it in Stage 3, or keep deleting the link per use. | Planned, not built |
| D22 | Lightbox: a swipe from the photo that ends on the bar or caption now navigates (prototype: it closed the dialog). | Conditionally accepted by the owner 2026-12-16; the condition is to be confirmed here. | Owner to confirm the condition |
| D26 | Lightbox context size: about 0.5–0.8 KB of markup per photo. | Must be made small before galleries grow beyond six photos, before production. | Tracked performance requirement |
| Q-2 | Testimonials compared with an exception or as review-only (R-2-19). | See D33. | With D33 |
| Q-3 | Are "06 Signature services" and "07 Portfolio categories" acceptable sourced figures for the `stats` pattern (D3)? | Owner confirms figures before using the pattern. | Waiting on owner |
| Q-4 | `/book/?service={post ID}` for 3e (R-2-16, D28). | Recorded as a 3e requirement. | Owner acknowledges |
| Q-5 | The dropped §4.3 styles: list `features` and quote `fo-quote` (R-2-2). | Covered by the `feature-list` pattern and `ishot/testimonials`. | Owner acknowledges |
| Q-6 | No prices on the service blocks (R-2-15). | The booking flow (3e) shows prices; adding them is a design change. | Owner acknowledges |

Other items in `docs/outstanding-acceptance.md` §5, with their status on 2026-12-16:

| # | Item | Status |
|---|---|---|
| D1 | Why-us photo: the owner picks an approved photo after inserting the pattern | Waiting on owner |
| D2 | Marquee five-minute stop per play | Done (verify on devices, B2) |
| D3 | Stats pattern inserter-only, confirmed figures | Accepted as optional |
| D5 | Pattern default copy not wrapped for translation (English-only site) | Documented; no action |
| D6 | Contact "Notes" toolbar dropdown (contentOnly in WordPress 6.7) | Carried to Stage 3 |
| D7 | Hero five-minute stop per play | Accepted by owner 2026-11-29 (condition met 2026-11-30) |
| D8 | Hero hold on focus (prototype parity) | Accepted by owner 2026-11-29 |
| D9 | Hero focus ring over photos; editor title colour | Verified 2026-11-29 |
| D10 | Site Editor 24 px top margin on `main` (editor only) | Deferred to Stage 3 by owner |
| D11 | Focus after Load more | Approved and verified 2026-12-10 |
| D12 | Gallery tiles before the lightbox | Resolved by Task 2.3b (D21) |
| D13 | `aria-current` on filter chips | Resolved (owner ruling 2026-12-10) |
| D14 | Two galleries on one page share `?shown=` | Resolved (one gallery per page) |
| D15 | Interactivity `withSyncEvent` | Resolved; verified on WordPress 6.7 and 7.2 |
| D16 | Gallery module idle loading | Closed by Task 2.3b |
| D17 | "Showing 06 / 06" copy | Resolved (prototype copy) |
| D20 | Fixed dates in booking tests | Audit done 2026-12-16; booking suite green locally in this gate (467/2076) and in CI |
| D21 | Gallery tiles without JavaScript | Accepted by owner 2026-12-16 |
| D23 | Lightbox focus trap | Corrected in Task 2.3c; real assistive-technology check pending B1–B3 |
| D24 | Lightbox photo source | Resolved |
| D25 | Lightbox photo changes announced (live region) | Accepted by owner 2026-12-16 |
| D27 | Page behind the lightbox inert | Corrected in Task 2.3c; real assistive-technology check pending B1–B3 |

### 9.2 Found in this gate (not fixed, not excepted)

| # | Item | Evidence | Suggested route |
|---|---|---|---|
| N-1 | **Dev-site Studio details are stale.** `Studio::details()` on the dev site returns `instagram_url` `https://www.instagram.com/ishotconcept/` and `facebook_url` null; the dev fixture `StudioDevFixtures::VALUES` and the prototype (`src/data.js`) have `ishot_concept` and the owner-supplied Facebook page (2026-11-25). So the WordPress header and footer show Facebook as the inactive icon. Only the region review (B) sees it; geometry and styles pass. Not a code defect. | §5 regions; `v26/frame-summary.txt`, `v26/full-404-regions.txt` | Re-run `wp eval-file wp-content/ishot-dev/studio-details-dev.php` on the dev site (dev data only), then re-run frame scope to confirm the `header-nav` regions drop to the Stage 1 level. On production the owner enters the real values in Booking → Settings → Studio details. |
| N-2 | **Region review: photos not yet painted at capture time** on some WordPress component rows. The rows and photos change from run to run; a probe (`openState` + `waitForAnimations`) found every `main img` complete with no failed image request; A and C are unaffected. | §4; `v26/gate-components-regions.txt`, `v26/gate-rerun-images-regions.txt` | Harness hardening (backlog): wait for `img.decode()` on every image inside the component root before the crop. Not a product defect, so not blocking. |

### 9.3 Rulings (`R-2-*`)

| # | Ruling | Status |
|---|---|---|
| R-2-C | Components are compared section by section on dev-only fixture pages, geometry relative to the component root. | In force; §4 |
| R-2-1 | Fixture code lives in `wordpress/dev/lib`, not in a plugin's autoloaded `src` (E-5 not widened). | In force |
| R-2-2 | Block styles add the design-system class themselves; text button is a token-only alias; list `features` and quote `fo-quote` dropped. | In force (Q-5) |
| R-2-3 | Reveal is a progressive-enhancement Interactivity module; server markup never hides content. | In force |
| R-2-4 | Feature-list and stats use core Group `ol`/`li` and `dl`/`div`/`dt`/`dd` where the editor validates them. | In force |
| R-2-5 | `cta-band` is an unsynced pattern (every page has its own CTA copy). | In force |
| R-2-6 | `ishot/marquee` is interactive (pause/play, 5-minute stop, WCAG 2.2.2). | In force (D2) |
| R-2-7 | Contact-variant notes are editable attributes with the prototype's defaults. | In force |
| R-2-8 | `ishot/hero-slideshow` has a `static` variant for the Creative hero. | In force |
| R-2-9 | Prose spacing for post content and the `blog-card` pattern move to Task 3.5. | Stage 3 |
| R-2-10 | The portfolio is the category-tagged attachments by `menu_order`. | In force |
| R-2-11 | Filter chips are links with `aria-current`, styled by a token-only alias. | In force (cause of D19) |
| R-2-12 | The gallery's "project" mode is not built; the Project page rhythm is Task 3.4. | Stage 3 |
| R-2-13 | The lightbox has its own focus-trap code (accepted duplication). | In force |
| R-2-14 | No separate `content_status` filter on services. | **Superseded 2026-12-16 by D31:** `Services::published()` hides placeholders unless the booking rule allows them on the environment type |
| R-2-15 | No price, deposit or inclusions on tiles or the list. | In force (Q-6) |
| R-2-16 | "Book this" always prints (`/book/?service={ID}`); 3e handles non-bookable services. | In force (D28, Q-4) |
| R-2-17 | A category card's cover is the category's first portfolio photo. | In force |
| R-2-18 | A testimonial over 600 characters or empty is skipped, never truncated. | In force |
| R-2-19 | Testimonial fixture posts carry consent and approval on dev only and are removed after capture. | In force; removed in this gate (§10) |
| R-2-20 | Share links are WhatsApp, email and copy link. | In force |
| R-2-21 | `front-page.html` (E-2) is pulled forward from Stage 3; Task 3.2 replaces the body. | In force |

Other coordinator rulings recorded during Stage 2: the single section-heading action follows the prototype (no `.ish-actions` wrapper, Task 2.4a); visually hidden headings (`.fo-sr`) lose theme.json heading typography (Task 2.4a); the lightbox dialog's own focus ring is removed (`.fo-lightbox:focus`, Task 2.3c); `border` added to the D33 exception (0px none, currentColor only).

### 9.4 Owner acknowledgements

- **D28:** service anchors are slugs (`/services/#{slug}`) and "Book this" links to `/book/?service={post ID}`. Do not publish the services band, "Book now" or the service list on staging or production before the Stage 3 Services page and the 3e booking page both exist. 3e must read `?service=` as a post ID and treat placeholder, draft or non-bookable services as unknown. Avoid slugs such as `details-title`, `process` or `cta`.
- **D30:** missing or empty service and category data: nothing is invented (no empty paragraphs, a portrait placeholder without a photo, a service with no title or a password is left out).
- **D31:** (a) the service blocks never show a placeholder service on a correctly configured live site; (b) **go-live checklist:** before launch and after every database copy, `wp post list --post_type=ishot_service,ishot_project,ishot_testimonial --post_status=publish --meta_key=content_status --meta_value=placeholder` and `wp post list --post_type=page,ishot_testimonial --post_status=any --meta_key=_ishot_dev_fixture` must be handled (approve or unpublish; the second must return nothing). Run `component-fixtures-dev.php remove` before copying a dev database anywhere.

### 9.5 Production-blocking items (not part of Stage 2)

- **C1 (earlier I-3): privacy erasure with checked writes.** `Anonymiser` can report success while personal data remains after a deadlock, lock-wait timeout or lost connection. Open; blocks production until fixed with regression tests and green CI.
- **C2: expired-hold cleanup time budget.** Public availability requests run the lazy expired-hold release with a 200-hold cap but no time budget. Open; blocks production until fixed with tests and green CI.

### 9.6 Stage 1 owner decisions and their status

| # | Decision (2026-11-22) | Status at the Stage 2 gate |
|---|---|---|
| E-1 | Footer `y`: accepted temporarily; repeat full pages once the bodies exist, no artificial spacing | Still in force: 84 of 96 frame states, footer-relative 0.00 px (§5). Clears route by route in Stages 3–4. |
| E-2 | Home h1: resolve in Task 2.2 | **Resolved:** hero h1 on `front-page.html`; `home` axe 0 violations with the menu closed and open (§6). |
| E-3 | `ishot/spectrum` kept | Kept; frame-only, hidden from the inserter. |
| E-4 | Degraded-footer override accepted, re-verify with real Studio details | Still pending real Studio details from the owner. |
| E-5 | Dev fixtures conditionally accepted on an automated proof | **Proof delivered in Task 2.0:** `DevFixtureEnvironmentTest` runs every dev script under `staging` and `production` and asserts it refuses and writes nothing (part of the booking suite, green in this gate). |

## 10. Dev fixtures removed after capture

After every capture (component gate, axe, e2e), `npx wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php remove` returned exit 0:
- Fixture pages removed: share, founder, testimonials, explore-work, service-details, services-band, portfolio-studio, portfolio-portraits, portfolio, recent-work, contact-list, hero-static, marquee, cta-band-no-text, cta-band, process, why-us, statement, block-styles, strip, ishot-fixtures (21, the same 21 recorded before the gate). Kept: none.
- Services restored to their earlier status: s1–s6.
- Fixture testimonials deleted: fixture-testimonial-1, -2, -3.

Confirmed afterwards on the dev site:
- `wp post list --post_type=any --post_status=any --meta_key=_ishot_dev_fixture`: no rows.
- The go-live query `wp post list --post_type=page,ishot_testimonial --post_status=any --meta_key=_ishot_dev_fixture --format=count`: 0.
- Services: `portrait-session` published; `birthday-portrait`, `weddings-engagements`, `corporate-executive`, `creative-direction`, `video-reels`, `studio-outdoor` back to draft, as imported. No `_ishot_dev_fixture_service_status` record left (count 0). Testimonials: 0.

To review the components in a browser again, re-create the pages with the same script (without `remove`).

## 11. Business content still needed (never invented)

- Web3Forms access key and the studio's enquiry email for the contact form (the form stays "not switched on" until then).
- Email address for booking notifications (currently the prototype's public address; to be confirmed).
- Founder: biography (60–100 words, owner-written) and confirmation of the title ("Founder"; the placeholder state says "Founder & CEO").
- Testimonials: at least 3 real entries with recorded consent (the section stays hidden until then).
- Photos: an approved why-us photo (D1); real photography for every category with consent from the people shown; the about-page photo; vector logo.
- Facebook page and WhatsApp number in Studio details on the live site; services, prices, deposits, session lengths, opening hours and policies (`docs/content-inventory.md`).

## 12. Real-device, screen-reader and reduced-motion checks (B1–B3), still open

Mandatory before production approval (plan §8.1, `docs/outstanding-acceptance.md` §2): B1 real devices (iOS Safari current and −1, Android Chrome, iPad Safari); B2 screen readers (VoiceOver, NVDA: menu dialog, hero and marquee controls, gallery count, lightbox announcements, focus trap and inert page (D23, D27), testimonials, booking steps); B3 the operating-system "Reduce motion" setting (hero paused, no reveals or zooms, menu without animation). None of them can be done in this environment. B4 (keyboard) and B5 (axe) are automated and green for the Stage 2 components.

## 13. Deferred minor items

Summarised from the controller ledger; none blocks Stage 2.

| Area | Item | When |
|---|---|---|
| Dev-fixture proof (2.0) | `DevGuard` host layer has no subprocess test; the subprocess helper reads stdout then stderr with no timeout; the static guard check is a string heuristic; the snapshot counts posts only; dead `class_exists` checks in two dev scripts; the deactivation test changes the shared tests site | Backlog |
| Component harness (2.1a) | Docs overstate "key-sorted at every level" (top level only); `remainingChildren` reports a failed marked delete as owner content; the render check uses the last main-frame response (the root check backs it up) | Backlog |
| Region review | N-2: wait for image decode before component crops | Backlog (harness) |
| Block styles (2.1b) | The text-style button shows no arrow in the editor canvas (cosmetic) | Backlog |
| Section patterns (2.1c) | Heading id de-duplication is per request and for `core/heading` only; pattern copy not translatable (D5) | Stage 3 |
| Hero (2.2) | Test-seam parameter; optional `_prime_post_caches`; the existing 5.9 s e2e slack; the REST focus field pattern; Creative hero "Start a concept" still links to `/book/?service=s4` (prototype URL) | Stage 3 (link), backlog (others) |
| Service blocks (2.4a) | Thumbnail cache priming (at most six services); fixture restore edge cases (dev only, documented in D31) | Backlog |
| Founder and share (2.5) | `multiple: false` is editor-only, so a pattern or template could still place two founder blocks (fixed `founder-title` id); the founder gate compares the real photo with the placeholder frame (crop and focus covered by PHPUnit); in the placeholder state a chosen photo gets the alt "Founder's name, Founder & CEO" (prototype parity); share links print nothing off single views (including Query Loops on archives); in the editor preview Copy link stays hidden (the front end shows all three icons) | Stage 3 review |
| Stage 1 carry-over | Items in the Stage 1 pack §9.3 (tooling, subdirectory installs, `single.html` article wrapper, translations) | As listed there |

## 14. What's left for Stage 3 (not yet authorised)

- **3.1** Activation setup: idempotent pages, front and posts page, `/journal/%postname%/`, services `with_front`.
- **3.2** Front page in the prototype's section order (replaces the minimal `front-page.html` body, R-2-21).
- **3.3** About, Services, Creative direction, Contact (form shell "not switched on yet"; D6 Notes control on the real Contact page; Creative hero button to the real service id, D28).
- **3.4** Portfolio, `taxonomy-ishot_category` (with the `aria-current="page"` e2e), project singles (clears the `work` and `sample-notice` 404s).
- **3.5** Journal home, single (with `<article aria-labelledby>`), archive; prose spacing and the `blog-card` pattern (R-2-9).
- **3.6** Booking shells `page-book`, `page-account`, `page-manage-booking`.
- Editor follow-ups: D10 Site Editor margin; D4 "Section heading (no link)" if the owner wants it.
- Footer `y` (E-1) should then match on each route as its body arrives; full-page comparisons are repeated without artificial spacing.
- Owner decisions in §9.1 before or during Stage 3; C1/C2 and B1–B3 before production.

## 15. How to re-run this gate

From the repository root with Docker and wp-env running (`export NODE_OPTIONS="--require ./wordpress/dev/dns-lookup-shim.cjs"`; Git Bash `MSYS_NO_PATHCONV=1` for wp-cli paths starting with `/`; `VISUAL_WORKERS=1` on a low-memory host):

```sh
npx wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php     # create the fixture pages first
node scripts/visual-reference.mjs --check --target wp --scope component            # component gate
node scripts/visual-reference.mjs --check --target wp --scope frame                # frame scope + alignment
node tests/visual/summarise-frame.mjs                                               # per-state table
node scripts/visual-reference.mjs --check --target wp --scope full --states 404    # 404 full scope
node scripts/run-visual-spec.mjs a11y --target wp --states home,about,404           # axe pages
node scripts/run-visual-spec.mjs a11y --target wp --scope component                 # axe fixtures
npx playwright test --config playwright.e2e.config.mjs --workers=1                  # e2e
npx wp-env run cli wp eval-file wp-content/ishot-dev/component-fixtures-dev.php remove   # afterwards
```
