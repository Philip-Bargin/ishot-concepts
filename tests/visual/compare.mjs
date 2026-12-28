// Plan §5.2: A (geometry gate), B (per-region pixel signal), C (style gate).
// compareStates(ref, actual) -> { geometryFailures, styleFailures, regionDiffs, regionStatus, regionNote }
//   ref / actual: { png: Buffer|null, geometry: Landmark[], styles: StyleProbe[], counts?: { [spec]: number } }
// Landmarks are compared in both directions. Each spec's match count must be equal; on a count mismatch
// the spec is reported once and its items are not compared index by index (no cascading failures).
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import pixelmatch from 'pixelmatch';
import { PNG } from 'pngjs';

export const TOLERANCE = Object.freeze({ position: 2, size: 2, textHeight: 4 });
export const PIXEL_THRESHOLD = 0.1; // pixelmatch colour threshold (anti-aliasing tolerant)
export const REGION_FLAG_RATIO = 0.01; // over 1 % of pixels flags a region for manual review

const baseName = (name) => name.replace(/\[\d+\]$/, '');
const r2 = (n) => Math.round(n * 100) / 100;

function countsOf(state) {
  if (state.counts) return state.counts;
  const counts = {};
  for (const l of state.geometry) counts[baseName(l.name)] = (counts[baseName(l.name)] ?? 0) + 1;
  return counts;
}

/** Specs whose match counts differ: [{ name: spec, field: 'count', expected, actual }]. */
export function countMismatches(ref, actual) {
  const a = countsOf(ref);
  const b = countsOf(actual);
  const out = [];
  for (const spec of new Set([...Object.keys(a), ...Object.keys(b)])) {
    const expected = a[spec] ?? 0;
    const got = b[spec] ?? 0;
    if (expected !== got) out.push({ name: spec, field: 'count', expected, actual: got, delta: Math.abs(expected - got), tolerance: 0 });
  }
  return out;
}

export function compareGeometry(refGeometry, actualGeometry, tolerance = TOLERANCE, skip = new Set()) {
  const failures = [];
  const byName = new Map(actualGeometry.map((l) => [l.name, l]));
  for (const exp of refGeometry) {
    if (skip.has(baseName(exp.name))) continue;
    const act = byName.get(exp.name);
    if (!act) {
      failures.push({ name: exp.name, field: 'missing', expected: 'present', actual: 'absent', delta: null, tolerance: null });
      continue;
    }
    const checks = [
      ['x', tolerance.position],
      ['y', tolerance.position],
      ['width', tolerance.size],
      ['height', exp.text ? tolerance.textHeight : tolerance.size],
    ];
    for (const [field, tol] of checks) {
      const delta = Math.abs(act[field] - exp[field]);
      if (delta > tol) failures.push({ name: exp.name, field, expected: exp[field], actual: act[field], delta, tolerance: tol });
    }
  }
  const refNames = new Set(refGeometry.map((l) => l.name));
  for (const act of actualGeometry) {
    if (!skip.has(baseName(act.name)) && !refNames.has(act.name)) {
      failures.push({ name: act.name, field: 'unexpected', expected: 'absent', actual: 'present', delta: null, tolerance: null });
    }
  }
  return failures;
}

export function compareStyles(refStyles, actualStyles, skip = new Set()) {
  const failures = [];
  const byName = new Map(actualStyles.map((s) => [s.name, s]));
  for (const exp of refStyles) {
    if (skip.has(baseName(exp.name))) continue;
    const act = byName.get(exp.name);
    if (!act) {
      failures.push({ name: exp.name, property: 'missing', expected: 'present', actual: 'absent' });
      continue;
    }
    for (const [property, expected] of Object.entries(exp.styles)) {
      if (act.styles[property] !== expected) {
        failures.push({ name: exp.name, property, expected, actual: act.styles[property] });
      }
    }
  }
  return failures;
}

function crop(png, box) {
  if (box.y + box.height <= 0 || box.x + box.width <= 0) return null; // wholly off-screen (e.g. the skip link at y = -80)
  const x0 = Math.max(0, Math.round(box.x));
  const y0 = Math.max(0, Math.round(box.y));
  const w = Math.min(Math.round(box.width), png.width - x0);
  const h = Math.min(Math.round(box.height), png.height - y0);
  if (w <= 0 || h <= 0) return null;
  const out = new PNG({ width: w, height: h });
  PNG.bitblt(png, out, x0, y0, w, h, 0, 0);
  return out;
}

export function compareRegions(refPng, actualPng, refGeometry, actualGeometry, skip = new Set()) {
  const ref = PNG.sync.read(refPng);
  const act = PNG.sync.read(actualPng);
  const byName = new Map(actualGeometry.map((l) => [l.name, l]));
  const diffs = [];
  for (const exp of refGeometry) {
    if (skip.has(baseName(exp.name))) continue;
    const found = byName.get(exp.name);
    if (!found) continue;
    const a = crop(ref, exp);
    // the actual region is cut at its own position, at the reference size
    const b = crop(act, { x: found.x, y: found.y, width: exp.width, height: exp.height });
    if (!a && !b) continue; // region lies outside the page image on both sides (e.g. off-screen carousel item)
    if (!a || !b || a.width !== b.width || a.height !== b.height) {
      diffs.push({ name: exp.name, pixels: null, total: null, ratio: 1, flagged: true, note: 'region size mismatch' });
      continue;
    }
    const pixels = pixelmatch(a.data, b.data, null, a.width, a.height, { threshold: PIXEL_THRESHOLD });
    const total = a.width * a.height;
    const ratio = total ? pixels / total : 0;
    diffs.push({ name: exp.name, pixels, total, ratio, flagged: ratio > REGION_FLAG_RATIO });
  }
  return diffs;
}

/** Applies exceptions.skip (whole landmarks) and exceptions.styles (single properties of one landmark) to one side. */
export function applyExceptions(state, exceptions = {}) {
  const skip = new Set(exceptions.skip ?? []);
  const dropProps = exceptions.styles ?? {};
  const keep = (name) => !skip.has(baseName(name));
  return {
    ...state,
    geometry: state.geometry.filter((l) => keep(l.name)),
    styles: state.styles
      .filter((s) => keep(s.name))
      .map((s) => {
        const drop = dropProps[baseName(s.name)];
        return drop ? { ...s, styles: Object.fromEntries(Object.entries(s.styles).filter(([p]) => !drop.includes(p))) } : s;
      }),
    counts: Object.fromEntries(Object.entries(state.counts ?? {}).filter(([name]) => keep(name))),
  };
}

/** Drops the check A failures named by exceptions.geometry ({ landmark base name: [x|y|width|height] }). */
export const dropGeometryFields = (failures, fields = {}) => failures.filter((f) => !(fields[baseName(f.name)] ?? []).includes(f.field));

/**
 * Route exceptions.rebase (R-3-7): { landmark, contains }. Resolved on the full states (before any scope filter):
 * the landmark must exist on both sides, and a capture-time check (capture.mjs checkRebase, recorded as
 * `rebaseCheck`) must say it contains the `contains` selector on each side that carries one. Returns
 * { landmark, contains, top / bottom: its prototype top and bottom, delta: WordPress height minus prototype height }.
 * With an agreed `delta` (owner decision 2026-12-28) that is the shift, whatever the real difference, so anything else
 * that grows still fails; the capture must have measured that `contains` takes up exactly that height.
 */
export function resolveRebase(ref, actual, rebase) {
  const { landmark, contains } = rebase;
  for (const [side, state] of [['reference', ref], ['actual', actual]]) {
    const check = state.rebaseCheck;
    if (!check) continue;
    if (check.landmark !== landmark || check.contains !== contains) {
      throw new Error(`Rebase check on the ${side} side was made for "${check.landmark}" / "${check.contains}", not "${landmark}" / "${contains}"`);
    }
    if (!check.contained) throw new Error(`Rebase landmark "${landmark}" does not contain "${contains}" on the ${side} side`);
  }
  const a = ref.geometry.find((l) => l.name === landmark);
  const b = actual.geometry.find((l) => l.name === landmark);
  if (!a || !b) throw new Error(`Rebase landmark "${landmark}" not found on the ${a ? 'actual' : 'reference'} side`);
  const box = { landmark, contains, top: r2(a.y), bottom: r2(a.y + a.height) };
  if (rebase.delta === undefined) return { ...box, delta: r2(b.height - a.height) };
  const extent = actual.rebaseCheck?.extent;
  if (typeof extent !== 'number') throw new Error(`Rebase part "${contains}" was not measured`);
  if (Math.abs(extent - rebase.delta) > 0.5) throw new Error(`Rebase part "${contains}" takes up ${r2(extent)} px, not the agreed ${rebase.delta} px`);
  return { ...box, delta: rebase.delta, agreed: true };
}

/** Prototype landmarks at or below the rebased landmark's bottom, with y moved by its height difference (check A only). */
const rebaseGeometry = (geometry, shift) => geometry.map((l) => (l.y >= shift.bottom ? { ...l, y: r2(l.y + shift.delta) } : l));

/**
 * Coordinator ruling (Task 3.2, R-3-7 defect): prototype landmarks that contain the rebased landmark (y at or above
 * its top, bottom at or below its bottom; never the landmark itself). Their height is compared with the same delta
 * added on the prototype side; their y is not shifted and the normal tolerance still gates the field.
 */
const rebaseAncestors = (geometry, shift) =>
  geometry.filter((l) => l.name !== shift.landmark && l.y <= shift.top && r2(l.y + l.height) >= shift.bottom).map((l) => l.name);
const rebaseAncestorHeights = (geometry, shift, ancestors) =>
  geometry.map((l) => (ancestors.includes(l.name) ? { ...l, height: r2(l.height + shift.delta) } : l));

/**
 * opts.exceptions: a route's { skip?, styles?, geometry?, reason, rebase? } (routes.mjs), the component fields plus
 * rebase. opts.rebaseShift: a resolveRebase result computed on the unfiltered states (frame scope drops the rebased
 * landmark); without it the shift is resolved on the states given. With no exceptions the result is unchanged.
 */
export function compareStates(ref, actual, opts = {}) {
  const tolerance = { ...TOLERANCE, ...(opts.tolerance ?? {}) };
  const exceptions = opts.exceptions ?? null;
  const shift = exceptions?.rebase ? opts.rebaseShift ?? resolveRebase(ref, actual, exceptions.rebase) : null;
  const a = exceptions ? applyExceptions(ref, exceptions) : ref;
  const b = exceptions ? applyExceptions(actual, exceptions) : actual;
  const mismatches = countMismatches(a, b);
  const skip = new Set(mismatches.map((m) => m.name));
  const ancestors = shift ? rebaseAncestors(a.geometry, shift) : [];
  const refGeometry = shift ? rebaseAncestorHeights(rebaseGeometry(a.geometry, shift), shift, shift.agreed ? [...ancestors, shift.landmark] : ancestors) : a.geometry;
  let geometry = compareGeometry(refGeometry, b.geometry, tolerance, skip);
  if (exceptions) geometry = dropGeometryFields(geometry, exceptions.geometry);
  if (shift && !shift.agreed) geometry = geometry.filter((f) => !(f.name === shift.landmark && f.field === 'height'));
  const geometryFailures = [...mismatches, ...geometry];
  const styleFailures = compareStyles(a.styles, b.styles, skip);
  const havePngs = Boolean(ref.png && actual.png);
  const result = {
    geometryFailures,
    styleFailures,
    regionDiffs: havePngs ? compareRegions(ref.png, actual.png, a.geometry, b.geometry, skip) : [],
    // never silent: 'not-run' means no pixel comparison happened for this state
    regionStatus: havePngs ? 'compared' : 'not-run',
    regionNote: havePngs ? undefined : ref.regionNote ?? 'reference or actual PNG missing',
  };
  return exceptions ? { ...result, exceptions, rebase: shift ? { ...shift, ancestors } : null } : result;
}

/**
 * Applies the gate. A route with gate: false (review-only, e.g. the search state, whose prototype
 * counterpart is the 404 page) still reports its A and C results but does not fail.
 */
export function evaluateGate(result, { gate = true } = {}) {
  const failures = {
    geometry: result.geometryFailures.length,
    style: result.styleFailures.length,
    alignment: (result.alignmentFailures ?? []).length,
  };
  const failing = failures.geometry + failures.style + failures.alignment > 0;
  return { pass: gate ? !failing : true, reviewOnly: !gate, failures };
}

/**
 * Flagged regions that count towards the region assertion. A review-only state (gate: false) is exempt: its
 * regions are still measured and shown in the report, but never fail the run.
 */
export const flaggedRegions = (result, { gate = true } = {}) => (gate ? result.regionDiffs.filter((r) => r.flagged) : []);

/**
 * Whether flagged regions fail the run. Only the prototype checked against itself (a flagged region there is a
 * nondeterminism bug) and only for gated states. For the WordPress target regions (B) are a review signal:
 * geometry (A), styles (C) and alignment are the gates.
 */
export const regionsGate = ({ gate = true, target = 'prototype' } = {}) => gate && target !== 'wp';

/** Fingerprint of the committed reference JSON; stored beside the reference PNGs to detect stale PNGs. */
export function referenceFingerprint(geometryFile, stylesFile) {
  const hash = crypto.createHash('sha256');
  hash.update(fs.readFileSync(geometryFile));
  hash.update(fs.readFileSync(stylesFile));
  return hash.digest('hex');
}

/** Fingerprint of the committed component reference (components.json), stored beside the component PNGs. */
export function componentReferenceFingerprint(componentsFile) {
  return crypto.createHash('sha256').update(fs.readFileSync(componentsFile)).digest('hex');
}

/** The applied exceptions of a result (route or component) as report lines; [] when it has none. */
export function exceptionLines(exceptions, shift = null) {
  if (!exceptions) return [];
  const lines = [];
  if (exceptions.skip?.length) lines.push(`skip: ${exceptions.skip.join(', ')}`);
  for (const [name, props] of Object.entries(exceptions.styles ?? {})) lines.push(`styles (C) ${name}: ${props.join(', ')}`);
  for (const [name, fields] of Object.entries(exceptions.geometry ?? {})) lines.push(`geometry (A) ${name}: ${fields.join(', ')}`);
  if (exceptions.rebase) {
    const { landmark, contains } = exceptions.rebase;
    const moved = shift ? `: y at or below ${shift.bottom} shifted by ${shift.delta} px, ${shift.agreed ? 'the agreed height of that part' : 'its height excluded'}` : '';
    lines.push(`rebase below ${landmark} (contains ${contains})${moved}`);
    if (shift?.ancestors?.length) lines.push(`height rebased on ancestors: ${shift.ancestors.join(', ')} (${shift.delta} px)`);
  }
  return lines;
}

const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

/**
 * HTML side-by-side report. entries: [{ key, refImage, actualImage, geometryFailures, styleFailures,
 * regionDiffs, regionStatus, regionNote, gate }]. Image paths are relative to the report file.
 */
const exceptionsHtml = (e) => {
  const lines = exceptionLines(e.exceptions, e.rebase ?? null);
  if (!e.exceptions) return '';
  return `<h4>Exceptions applied (${lines.length})</h4><p>Reason: ${esc(e.exceptions.reason ?? '(none given)')}</p><ul>${lines.map((l) => `<li>${esc(l)}</li>`).join('')}</ul>`;
};

export function renderReport(entries) {
  const rows = entries
    .map((e) => {
      const flagged = e.regionDiffs.filter((r) => r.flagged);
      const alignment = e.alignmentFailures ?? [];
      const failing = e.geometryFailures.length || e.styleFailures.length || alignment.length;
      const status = failing ? (e.gate === false ? 'REVIEW-ONLY' : 'FAIL') : flagged.length ? 'REVIEW' : 'PASS';
      const list = (title, items, fmt) =>
        items.length ? `<h4>${title} (${items.length})</h4><ul>${items.slice(0, 40).map((i) => `<li>${esc(fmt(i))}</li>`).join('')}</ul>` : '';
      const notRun =
        e.regionStatus && e.regionStatus !== 'compared'
          ? `<p class="warn">Region comparison NOT RUN: ${esc(e.regionNote ?? e.regionStatus)}</p>`
          : '';
      return `<section id="${esc(e.key)}"><h3>${esc(e.key)} <span class="s ${status}">${status}</span></h3>${notRun}
${list('Geometry failures', e.geometryFailures, (f) => `${f.name} ${f.field}: expected ${f.expected}, got ${f.actual}`)}
${list('Style failures', e.styleFailures, (f) => `${f.name} ${f.property}: expected ${f.expected}, got ${f.actual}`)}
${list('Alignment failures', alignment, (f) => `${f.name} ${f.field} vs ${f.against}: expected ${f.expected}, got ${f.actual}`)}
${list('Regions over 1 %', flagged, (r) => `${r.name}: ${(r.ratio * 100).toFixed(2)} %`)}
${exceptionsHtml(e)}
<div class="pair"><figure><figcaption>Reference</figcaption><img loading="lazy" src="${esc(e.refImage)}"></figure>
<figure><figcaption>Actual</figcaption><img loading="lazy" src="${esc(e.actualImage)}"></figure>
<figure><figcaption>Overlay (50 % blend)</figcaption><div class="overlay"><img loading="lazy" src="${esc(e.refImage)}"><img loading="lazy" src="${esc(e.actualImage)}"></div></figure></div></section>`;
    })
    .join('\n');
  return `<!doctype html><meta charset="utf-8"><title>Visual comparison</title>
<style>body{font:14px system-ui;margin:1rem}.pair{display:flex;gap:1rem;align-items:flex-start}figure{margin:0;flex:1;min-width:0}img{max-width:100%;border:1px solid #ccc}
.s{font-size:12px;padding:2px 6px;border-radius:3px;color:#fff}.PASS{background:#2a7}.REVIEW,.REVIEW-ONLY{background:#c80}.FAIL{background:#c33}.warn{color:#a50;font-weight:600}
.overlay{position:relative;border:1px solid #ccc;line-height:0}.overlay img{display:block;width:100%;max-width:none;border:0}.overlay img+img{position:absolute;inset:0;opacity:.5}</style>
<h1>Visual comparison</h1>${rows}`;
}

export function writeReport(file, entries) {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, renderReport(entries));
}
