# Archived visual reference: prototype `50e60f4`

These three files are the visual harness reference generated against the Phase 1 approved prototype,
commit `50e60f4` (preview `lbmvj4229`). They are byte-identical copies of
`tests/visual/reference/{geometry,styles,components}.json` as committed at `c39cea7` (Task 2.1b), the
last commit before the re-pin.

- `geometry.json`, `styles.json`: the 96 page states (16 route states x 3 widths x 2 themes), Task 1.0b.
- `components.json`: the component states (Tasks 2.1a and 2.1b).
- Browser: bundled Chromium 159.0.8154.6.

On 2026-11-28 (Task 2.1b-C1) the harness was re-pinned to `eafae59`, the owner-approved prototype of
2026-11-25 (founder name and photo, Instagram handle, Facebook link). The live reference is in
`tests/visual/reference/`. See `docs/visual-baseline-reconciliation.md` for the change-by-change
reconciliation.

This archive is kept for traceability only. The harness never reads it; `tests/visual/integrity.test.mjs`
checks that no harness source refers to it. Do not edit or regenerate these files.
