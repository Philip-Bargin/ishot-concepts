# Licensing of this repository

The parts of this repository have different licences. This page says which is which. It describes the notices as they stand on 2026-12-29. It transfers no rights, decides nobody's ownership, and is not legal advice. Background: `docs/licensing-audit.md`.

## Software

| Part | Licence | Copyright notice |
|---|---|---|
| React prototype: `src/`, `index.html`, `vite.config.js` | MIT: [LICENSE](LICENSE) | Copyright (c) 2026 Philip Bargin Jr. |
| `scripts/`, `tests/`, configuration files at the root, and the text of the documents in `docs/` | MIT: [LICENSE](LICENSE) | Copyright (c) 2026 Philip Bargin Jr. |
| Theme: `wordpress/wp-content/themes/ishot-concept/` | GPL-2.0-or-later: `LICENSE` in that folder | Copyright 2026 Philip Bargin Jr. |
| Plugins: `wordpress/wp-content/plugins/ishot-booking/` and `wordpress/wp-content/plugins/ishot-blocks/` | GPL-2.0-or-later: `LICENSE` in each folder | Copyright (c) 2026 Philip Bargin Jr. |
| Development scripts for WordPress: `wordpress/dev/` | GPL-2.0-or-later, as the plugins they load | Copyright (c) 2026 Philip Bargin Jr. |
| `tools/` (static analysis, `tools/qa/`) | GPL-2.0-or-later, as `composer.json` says | Copyright (c) 2026 Philip Bargin Jr. |
| `design-system/`: tokens and component styles | Not settled: its source states no licence and no owner. Part of L-2 below | None stated |

- Some files exist in both worlds: the prototype's styles (`src/index.css`) are copied into the theme. The copy in the theme is distributed with the theme, under the GPL; the original stays MIT. MIT permits that.
- Generated copies of the design system's styles are in the theme and in `ishot-booking` (theme: `assets/css/tokens.css`, `bundle.css`, `editor-root.css` and the presets in `theme.json`; plugin: `assets/css/tokens.css` and `assets/email/theme.json`), and in `src/styles/ds/` after a build. They share the open question about `design-system/`; the GPL and MIT notices of those folders do not settle it.
- **`ishot-booking` packaged with its `vendor/` folder** contains Action Scheduler, which is GPL-3.0-or-later. Such a package as a whole can only be distributed under GPL version 3 or later. The plugin's own files stay GPL-2.0-or-later. See `NOTICE.txt` in the plugin.

## Studio material: not licensed

**No licence of any kind is given for these**, also where they lie inside a folder with an MIT or GPL notice. All rights stay with their owners. Using them needs the permission of the owner and, for portraits, of the people shown.

| Material | Where |
|---|---|
| Photographs and portraits | `public/images/`, and wherever they were copied |
| Logos and the aperture mark | `public/brand/`, `public/logo.svg`, `public/favicon.svg`, `design-system/logos/`, `wordpress/wp-content/themes/ishot-concept/assets/brand/` |
| Screenshots and comparison images that show any of these | `docs/`, and the images that the visual tests generate |
| The name iShot Concept, testimonials, the founder's details, and the studio's own texts and business details | Wherever they appear, for example `src/data.js` and `wordpress/seed/prototype-content.json` |

## Third-party material

Each keeps its own copyright and licence. Nothing here changes them.

| Material | Licence | Notice |
|---|---|---|
| Oswald | SIL Open Font License 1.1 | `assets/fonts/OFL-Oswald.txt` in the theme |
| Space Grotesk | SIL Open Font License 1.1 | `assets/fonts/OFL-SpaceGrotesk.txt` in the theme |
| Lucide icons, parts from Feather | ISC, parts MIT | `readme.txt` in the theme, `NOTICE.txt` in each plugin |
| Action Scheduler (installed by Composer, not in this repository) | GPL-3.0-or-later | `NOTICE.txt` in `ishot-booking`, and its own `license.txt` |
| npm and Composer packages (installed, not in this repository) | As each package says | In each package |
| Names and marks of Instagram, Facebook, WhatsApp and Google | Trademarks of their owners | The icons only link to those services |

## Open questions

- **L-2, open:** who owns the custom code under the contract. Written confirmation is needed. Until then the existing credit and copyright notice, Philip Bargin Jr., stays as it is. That the studio is the client changes nothing by itself.
- **L-3, open:** who owns the photographs and the logo, and whether the people shown have agreed to publication. Written confirmation from the studio is needed.

`tests/dev/licences.test.mjs` checks these notices in CI.
