# Visual baseline reconciliation: `50e60f4` to `eafae59`

Task 2.1b-C1, 2026-11-28. Owner authorisation of 2026-11-28: move the visual comparison baseline to the current approved prototype. Only the founder, photo and social-media changes are accepted, and no other design change is approved silently.

- **Phase 1 approved baseline:** `50e60f4` (preview `lbmvj4229`). Its reference (`geometry.json`, `styles.json`, `components.json`) is archived unchanged in `tests/visual/reference/archive/50e60f4/`. The harness never reads the archive.
- **Current reference:** `eafae59` ("React review site: Vercel production config, owner-supplied socials, founder name and photo"). The owner requested and approved it on 2026-11-25. `tests/visual/reference/*.json` are regenerated against it.
- **Guard:** `tests/visual/integrity.mjs` pins `PROTOTYPE_COMMIT = 'eafae59'` and keeps `APPROVED_BASELINE_COMMIT = '50e60f4'`. On every harness run it checks that `git diff --name-only 50e60f4 eafae59 -- src public index.html vite.config.js design-system` equals the frozen nine-path list `RECONCILED_CHANGES` exactly. It fails closed on an extra path, a missing path or a git error. The tracked-diff and untracked-file checks against the pin are unchanged.

## Changes under the prototype paths

`git diff --stat 50e60f4 eafae59 -- src public index.html vite.config.js design-system` shows 9 files. `git diff --name-only eafae59 HEAD` over the same paths is empty: no later commit touches them.

| File | Change | Classification | Authorisation | Expected visual effect |
|---|---|---|---|---|
| `src/data.js` (hunk 1) | `contact.instagram` `@ishotconcept` → `@ishot_concept`; `instagramUrl` → `https://www.instagram.com/ishot_concept/` | content-only | owner 2026-11-25, eafae59 | None measurable. The handle text `contact.instagram` is not rendered anywhere in `src/` (grep), so no handle text changes on screen. Only link `href`s change (Instagram social icon; Home "Instagram ↗" text link). |
| `src/data.js` (hunk 1) | New `contact.facebookUrl` (owner-supplied Facebook page) | content-only | owner 2026-11-25, eafae59 | None on its own; used by the next row. |
| `src/data.js` (hunk 1) | WhatsApp comment updated (number confirmed); `whatsappUrl` value unchanged | content-only (comment) | owner 2026-11-25, eafae59 | None. |
| `src/data.js` (hunk 2) | `socials` Facebook entry `url: null` → `url: contact.facebookUrl` | behavioural (inactive placeholder becomes a real link) | owner 2026-11-25, eafae59 | `SocialLinks` renders the Facebook icon as an active `<a class="fo-icon-btn">` (solid border, full opacity, "Facebook (opens in a new tab)") instead of the inactive `<span class="fo-icon-btn ish-social--pending">` (dashed border, disabled opacity, "link not added yet"). This applies wherever `SocialLinks` is used: header (≥768, every route), menu sheet, footer (every route) and the Contact page. It is an existing component variant; no CSS changed. Social icons are not harness landmarks, so it shows in the PNGs only, not in the JSON. |
| `src/data.js` (hunk 3) | New export `founder` (name "Judah Darlington Lindah", title "Founder", `bio: null`, `photo: "founder"`) | content-only | owner 2026-11-25, eafae59 | Feeds the Founder block (rows below). |
| `src/assets.js` | New `photos.founder` entry (file `founder-judah-lindah`, alt text, focus `60% 25%`, cat `studio`); not added to the portfolio grid order | content-only | owner 2026-11-25, eafae59 | The founder portrait (4:5) replaces the placeholder tile in the Home Founder section. |
| `src/components/Founder.jsx` | When `bio` is null: shows `BIO_PLACEHOLDER` text with `ish-placeholder` and a `PrototypeNotice` "Placeholder biography." Before, the whole profile was a placeholder with the notice "Placeholder profile." | behavioural (placeholder logic per field); markup structure, classes and CSS unchanged | owner 2026-11-25, eafae59 (founder) | Name and title lose `ish-placeholder` (the name colour changes from muted to ink; title uses `fo-muted`). The bio keeps the same placeholder text and class. The notice text changes to "Placeholder biography. The founder's biography is still to be supplied." (shorter, so it can wrap to fewer lines). |
| `src/pages/Home.jsx` | Founder section uses the real `founder` data (`{ ...founder, photo: photos[founder.photo] }`) instead of `founderPlaceholder`; import list updated | content-only (data source) | owner 2026-11-25, eafae59 | Home Founder section shows the real portrait, name and title. Later Home landmarks shift by the section's height change. |
| `public/images/founder-judah-lindah.jpeg` | New source photo | content-only (asset) | owner 2026-11-25, eafae59 | The founder portrait. |
| `public/images/opt/founder-judah-lindah-{480,960,1600,2400}.webp` | New responsive sizes. The 1600 and 2400 files are byte-identical: the source is smaller than 2400 px, so the optimiser caps the size. | content-only (asset) | owner 2026-11-25, eafae59 | The founder portrait `srcset`. |

**No stylesheet, token, layout or component-structure change.** `git diff --name-only 50e60f4 eafae59` returns nothing for `design-system/`, `src/styles/`, `src/index.css`, `index.html`, `vite.config.js`, `src/App.jsx`, `src/components/ui.jsx`, `src/components/SocialLinks.jsx`, `src/components/Header.jsx` and `src/components/Footer.jsx`. No `*.css` file under the prototype paths changed. The six CSS files that differ between the two commits are all under `wordpress/` (the branch's own theme and plugin work), outside the prototype paths. `Founder.jsx` keeps its elements and classes; only which text and notice it shows changed. `eafae59` also adds `vercel.json` and `.vercelignore` and edits `README.md`, `.gitignore` and `docs/content-inventory.md`. None of these is a prototype path, and none is read by the harness.

Every change is founder, photo or social-media content. Nothing else was found.

## Regenerated reference: what changed (old `50e60f4` JSON vs new `eafae59` JSON)

`npm run visual:reference` in the main checkout (no worktree), run twice. The old-vs-new diff was made with a scratch script that compares counts, landmark geometry and computed styles per state key.

- `geometry.json`: 6 of 96 entries changed, all `home` (3 widths x 2 themes). Counts unchanged.
- `styles.json`: 6 of 96 entries changed, all `home`.
- `components.json`: 0 of 60 entries changed.
- `meta` unchanged in all three files (bundled Chromium 159.0.8154.6).

In the `home` landmarks, `section[7]` is the Founder section, `heading[7]` the founder name, `button[7]` "Read our story", `image[16]` the founder portrait, `section[8]` the CTA band and `section[9]` the marquee.

| States | Changed entries | Explanation |
|---|---|---|
| `home@1440@{light,dark}` geometry | `heading[7]` y +10, `button[7]` y +10 | The Founder text column is vertically centred beside the 600 px portrait. The shorter notice is one line instead of two (-20 px), so the column's content moves down 10 px. The section height (729) is unchanged, so nothing below moves. |
| `home@768@{light,dark}` geometry | `heading[7]` height 36 → 72; `section[7]` height 600 → 636; `image[16]` y +18; `button[7]` y +36; `main` height +36; `section[8]`, `section[9]`, `marquee`, `heading[8]`, `button[8]` and all footer landmarks y +36 | "Judah Darlington Lindah" wraps to two lines at 768 where "Founder's name" took one. The section grows by 36. The centred portrait moves by half of that, and every later Home landmark shifts by 36. |
| `home@375@{light,dark}` geometry | `section[7]` height 1052.75 → 1032.75; `main` height -20; `section[8]`, `section[9]`, `marquee`, `heading[8]`, `button[8]` and all footer landmarks y -20 | At 375 the name keeps the same height. The shorter notice drops one line (-20). Every later Home landmark shifts by -20. |
| `home@*` styles (6) | `heading[7]` `color` (and the border colour, which follows `currentColor`): light `rgb(74, 86, 117)` → `rgb(23, 45, 96)`; dark `rgb(170, 179, 199)` → `rgb(244, 246, 250)` | The founder name no longer carries `ish-placeholder` (muted placeholder colour), so it takes the normal heading ink colour. These are existing token colours; no token changed. |

The footer shifts are Home only (by the Founder section's height). No other route changed. The Facebook icon state is not a landmark, so it changes the PNGs, not the JSON. No Instagram handle text is probed or rendered. **No unexplained change remains.**

## Reproducibility

- Run 1: `npm run visual:reference`: 157 passed, 1 skipped (the component determinism test is skipped in reference mode; the page-state determinism test passed), 2.5 min. It wrote 96 page states and 60 components.
- Run 2: same command, 157 passed, 1 skipped, 2.4 min. `geometry.json`, `styles.json` and `components.json` are byte-identical to run 1, and 156 of 156 reference PNGs are byte-identical.

## WordPress side

- The WP dev fixture already carries the owner's socials (commit `863027d`), so the active Facebook icon is common to both sides.
- The Founder section is not yet ported to WordPress (a later Stage 2/3 task). **No current WP check covers the Home founder area.** The frame scope compares the header and footer only. The full scope on `home` fails broadly until the Home body is ported (E-1).
- `VISUAL_TARGET=wp VISUAL_SCOPE=frame VISUAL_STATES=home,contact`: 12 failed, and every failure is a footer-family `y` (8 landmarks x 12 states, `field: "y"` only). This is the accepted E-1 deferral (the WP page bodies are shorter than the prototype's). The expected `home` footer `y` values moved with the Founder section (-20 at 375, +36 at 768), but the failure exists either way. It is an expected, tracked difference: route `home`, landmarks `footer`, `footer-column[0..3]`, `footer-grid`, `footer-legal` and `footer-legal-container`, field `y`. It is not masked.
