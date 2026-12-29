# Copyright and licensing audit

2026-12-24. This is a technical audit, not legal advice; the ownership question in section 4 needs the contract, and ideally a lawyer.

**Update 2026-12-29: the owner conditionally approved L-1, and section 3 is carried out.** The result is `LICENSING.md` at the repository root. No copyright holder was changed. **L-2 and L-3 are still open.** Sections 1 and 2 describe the state before.

## 1. What the notices say today

| Where | Says | Problem |
|---|---|---|
| `LICENSE` (repository root) | MIT, © 2026 Philip Bargin Jr. | No scope. Read plainly, it covers everything in the repository |
| Theme `style.css` | GPL-2.0-or-later, Author: iShot Concept | None |
| Theme `readme.txt` | "GPLv2 or later", © 2026 Philip Bargin Jr. | Same licence, but another author name than `style.css` |
| `ishot-booking`, `ishot-blocks` (plugin headers, `composer.json`), `tools/qa` | GPL-2.0-or-later, Author: iShot Concept | No copyright line, no licence text |
| Site footer | © {year} iShot Concept | A business notice for the site's content; not in conflict with the code's notices |
| `package.json` | `private`, no licence field | Unclear for the prototype |

## 2. Findings, most important first

1. **Studio photos and logos sit in a public repository under an unscoped MIT licence.** `public/images/` (photos, including the founder's portrait), `public/brand/`, `public/logo.svg`, `design-system/logos/`, the theme's `assets/brand/` and about 1,350 evidence screenshots under `docs/` that show those photos. MIT lets anyone reuse and sell what it covers. The studio has not agreed to that, and the people in the photos may not have either.
2. **The theme bundles client-owned material inside a GPL package:** two logo files, and `screenshot.png`, which shows a studio photo.
3. **MIT and GPL overlap.** The theme and plugins are inside the MIT-licensed repository but say GPL. Both can be true only if the root notice says which folders it covers.
4. **Font licence text is missing.** The theme ships six Oswald and Space Grotesk files. The SIL Open Font License asks for its text and the copyright notice to travel with the fonts; `readme.txt` only names and links it.
5. **Lucide's notice is correct** in the generated icon file (ISC text included). It is only summarised in `readme.txt`. *(Correction 2026-12-29: the generated file has the copyright and permission lines but not the disclaimer, and `ishot-booking` prints a few of these icons without any notice. The complete text is now in `readme.txt` and in each plugin's `NOTICE.txt`.)*
6. **Action Scheduler is GPL-3.0-or-later**, installed by Composer into `ishot-booking/vendor` (not committed). GPL-2.0-or-later code may be combined with it, but a plugin ZIP that includes `vendor/` must then be distributed under GPL version 3 or later. Our own files stay GPL-2.0-or-later.
7. **The design system** (`design-system/`) names its source but no licence or owner.

## 3. Proposed structure

| Part | Licence | Copyright line |
|---|---|---|
| Theme `ishot-concept`, plugins `ishot-booking` and `ishot-blocks`, `tools/qa` | GPL-2.0-or-later | © 2026 Philip Bargin Jr. (unchanged, pending section 4) |
| `ishot-booking` distributed with Action Scheduler | The combined package: GPL-3.0-or-later | As above, plus Action Scheduler's own notice |
| React prototype, scripts and tests outside `wordpress/` | MIT (as now) | © 2026 Philip Bargin Jr. (unchanged) |
| Photos, logos, brand name, page texts, and screenshots showing them | **Not licensed.** All rights reserved by their owners; no reuse without the studio's written permission | iShot Concept and/or the photographer, to be confirmed |
| Fonts | SIL OFL 1.1 | Their project authors (unchanged) |
| Lucide icons | ISC (parts from Feather: MIT) | Lucide contributors, Cole Bemis (unchanged) |

**Credit and branding:** Philip Bargin Jr. stays the credited developer in `readme.txt` and the repository. "iShot Concept" stays the site's brand, in the footer and as the public name of the theme and plugins.

**Changes, made on 2026-12-29.** Beyond the list: a scope note below the unchanged MIT text in `LICENSE`, because whoever opens only that file would otherwise read it as covering everything; the licence field in `package.json`; `design-system/` and the copies generated from it are listed as not settled; `wordpress/dev/`, whose files name no licence, is listed as GPL-2.0-or-later like the plugins it loads.

1. Keep the text of `LICENSE`, and add a `LICENSING.md` at the root with the table above. Add a "Licence" section to `README.md` that points to it and says MIT does not cover `wordpress/`, `tools/qa`, the photos, logos or screenshots.
2. Add the GPL-2.0 text as `LICENSE` in the theme and each plugin, and a copyright line to each plugin's main file.
3. Theme `readme.txt`: "GPL-2.0-or-later" in place of "GPLv2 or later"; a paragraph saying the bundled logo and screenshot are the studio's property and not under the GPL.
4. Add `assets/fonts/OFL-Oswald.txt` and `OFL-SpaceGrotesk.txt`, copied from the font packages.
5. Replace `screenshot.png` with one that has no photograph.
6. Add `NOTICE.txt` to `ishot-booking` for Action Scheduler and the combined licence.
7. Add a CI check that these files exist and the headers agree.

## 4. Decisions for the owner

| # | Decision | Recommendation |
|---|---|---|
| L-1 | Approve the structure in section 3? | **Approved with conditions and carried out 2026-12-29** |
| L-2 | **Open.** Who owns the custom code under the contract? | Unknown. Confirm in writing. The holder stays Philip Bargin Jr. until then |
| L-3 | **Open.** Who owns the photographs and logo, and have the people shown agreed to publication? | Confirm in writing with the studio (also open in `docs/content-inventory.md`) |
| L-4 | Should the repository stay public while it holds the studio's photos? | **Make it private**, at least until L-1 to L-3 are settled. A notice cannot recall copies already made, and removing the files from Git history would rewrite the branch. GitHub Actions minutes are limited on private repositories, so check the plan first |
| L-5 | Should the theme or plugins ever be published or sold? | If not, nothing more is needed. If so, take the logos out of the theme and set them through the Site Logo |

The GPL covers the code. It does not oblige the studio to publish it, and it gives no rights to the name, logo or photographs.
